<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\CartService;
use App\Services\VnpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class VnpayController extends Controller
{
    public function __construct(
        private readonly VnpayService $vnpay,
        private readonly CartService $cartService,
    ) {}

    /**
     * The query string exactly as VNPay signed it. $request->query() has
     * already been through the global TrimStrings / ConvertEmptyStringsToNull
     * middleware, so an empty or space-padded field would no longer match
     * the signature and a genuine payment would be refused.
     */
    private function signedParams(Request $request): array
    {
        parse_str((string) $request->server('QUERY_STRING'), $params);

        return $params;
    }

    /**
     * Browser-facing redirect target after the customer finishes on VNPay.
     * This is only ever used to show the customer a status message — it is
     * NOT trusted to confirm payment, because it can be spoofed by simply
     * visiting the URL with crafted query params. The IPN callback below is
     * the only authoritative source of truth for payment status.
     */
    public function return(Request $request): View
    {
        $params = $this->signedParams($request);
        $isValid = $this->vnpay->isValidSignature($params);
        $order = $isValid ? Order::where('order_code', $params['vnp_TxnRef'] ?? null)->first() : null;
        $success = $isValid && $this->isPaid($params);
        $held = $isValid && $this->moneyMayBeTaken($params);

        // The IPN alone marks an order paid. But if it never arrives (its
        // address not registered with VNPay, say), this signed message is the
        // only trace of the money: keep it, so the order is checked by hand
        // instead of being cancelled as unpaid half an hour later.
        if ($order && ($success || $held) && $this->amountMatches($order, $params)) {
            $this->flagForReview($order, $params);
            $order->refresh();
        }

        // A failed or cancelled payment, signed by VNPay, cannot succeed later
        // under the same order code. Close the order now (as a failed IPN
        // would) instead of holding its stock for the 30-minute expiry, and
        // put the phones back in the cart so the customer can order again.
        // VNPay's failure IPN often arrives first and has already closed the
        // order, so restore for an order closed by a failed payment too, once
        // per browser (a reload must not refill what was removed since).
        $restored = false;

        if ($isValid && ! $success && ! $held && $order) {
            $closedNow = $order->cancelUnpaid();
            $order->refresh();
            $closedByFailure = $order->status === Order::STATUS_CANCELLED
                && $order->payment?->status === Payment::STATUS_FAILED;
            $onceKey = 'vnpay_cart_restored.'.$order->order_code;

            if (($closedNow || $closedByFailure) && ! $request->session()->has($onceKey)) {
                $restored = $this->cartService->restoreFromOrder($request, $order) > 0;

                if ($request->session()->get(CartService::UNPAID_ORDER_SESSION_KEY) === $order->id) {
                    $request->session()->forget(CartService::UNPAID_ORDER_SESSION_KEY);
                }

                $request->session()->put($onceKey, true);
            }
        }

        // A guest order has no account to view "my orders" on — sign a
        // one-off link to the same confirmation page instead. Safe to mint
        // here regardless of who's viewing: it only ever reveals the one
        // order this valid, signature-verified VNPay callback already named.
        $orderUrl = $order
            ? ($order->user_id ? route('orders.show', $order) : $order->guestUrl())
            : null;

        return view('vnpay.return', [
            'success' => $success,
            'held' => $held,
            'isValid' => $isValid,
            'order' => $order,
            'orderUrl' => $orderUrl,
            'restored' => $restored,
        ]);
    }

    /** VNPay counts a payment as successful only when both codes are 00. */
    private function isPaid(array $params): bool
    {
        return ($params['vnp_ResponseCode'] ?? null) === '00'
            && ($params['vnp_TransactionStatus'] ?? null) === '00';
    }

    /**
     * Not a success, yet the bank did charge the customer: 07 is money taken
     * but held on suspicion of fraud, status 04 a charge being reversed.
     */
    private function moneyMayBeTaken(array $params): bool
    {
        return ($params['vnp_ResponseCode'] ?? null) === '07'
            || in_array($params['vnp_TransactionStatus'] ?? null, ['04', '07'], true);
    }

    private function amountMatches(Order $order, array $params): bool
    {
        return (int) ($params['vnp_Amount'] ?? 0) === (int) round($order->total_amount * 100);
    }

    /** Records the transaction on a payment not known to have succeeded; the order and its stock stay as they are. */
    private function flagForReview(Order $order, array $params): bool
    {
        return DB::transaction(function () use ($order, $params) {
            Order::whereKey($order->id)->lockForUpdate()->first();
            $payment = $order->payment()->first();

            $transactionId = ($params['vnp_TransactionNo'] ?? null) ?: 'không rõ';

            // Known already, maybe even checked and closed by the shop:
            // reloading the result page must not raise it again.
            if ($payment?->status === Payment::STATUS_SUCCESS || $payment?->transaction_id === $transactionId) {
                return false;
            }

            Payment::updateOrCreate(['order_id' => $order->id], [
                'gateway' => 'vnpay',
                'transaction_id' => $transactionId,
                'amount' => $order->total_amount,
                'status' => Payment::STATUS_PENDING,
                'raw_response' => json_encode($params),
            ]);

            return true;
        });
    }

    /**
     * Server-to-server webhook — the authoritative confirmation of payment
     * status. Verifies the HMAC-SHA512 signature, checks the order and
     * amount match, and is idempotent (a duplicate IPN call for an already
     * -confirmed order does not get reprocessed / double-charge stock).
     */
    public function ipn(Request $request): JsonResponse
    {
        $params = $this->signedParams($request);

        if (! $this->vnpay->isValidSignature($params)) {
            // Anyone can call this address: keep only a short order code of what they sent.
            $code = $params['vnp_TxnRef'] ?? null;
            Log::warning('VNPay IPN refused: invalid signature', ['order_code' => is_string($code) ? preg_replace('/[^A-Za-z0-9]/', '', mb_substr($code, 0, 30)) : null]);

            return response()->json(['RspCode' => '97', 'Message' => 'Invalid signature']);
        }

        Log::info('VNPay IPN received', $params);

        $order = Order::where('order_code', $params['vnp_TxnRef'] ?? null)->first();

        if (! $order) {
            return response()->json(['RspCode' => '01', 'Message' => 'Order not found']);
        }

        if (! $this->amountMatches($order, $params)) {
            return response()->json(['RspCode' => '04', 'Message' => 'Invalid amount']);
        }

        $isSuccess = $this->isPaid($params);

        if ($this->moneyMayBeTaken($params)) {
            if ($this->flagForReview($order, $params)) {
                Log::warning('VNPay charged the customer but holds the transaction: check by hand', [
                    'order_code' => $order->order_code,
                    'transaction_id' => $params['vnp_TransactionNo'] ?? null,
                ]);
            }

            return response()->json(['RspCode' => '00', 'Message' => 'Confirm Success']);
        }

        // The check and the update share one locked transaction: VNPay
        // retries an IPN it got no answer to, and two copies arriving
        // together must not both pass the check and restore stock twice.
        // Only a still-pending order is settled here — one the admin has
        // already cancelled (stock restored) or moved on must not be
        // flipped by a late callback.
        $processed = DB::transaction(function () use ($order, $params, $isSuccess) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            $existingPayment = $order->payment;

            if ($order->status !== Order::STATUS_PENDING
                || ($existingPayment && $existingPayment->status !== Payment::STATUS_PENDING)) {
                // Money taken for an order that was already moved on (cancelled
                // by the admin or the expiry job, or marked paid by hand) must
                // still be recorded with its transaction id; a cancelled one
                // also needs a refund. The order and its stock stay as they are.
                $wasAlreadySuccess = $existingPayment?->status === Payment::STATUS_SUCCESS;
                $needsTransactionId = $wasAlreadySuccess
                    && blank($existingPayment?->transaction_id)
                    && filled($params['vnp_TransactionNo'] ?? null);

                if ($isSuccess && (! $wasAlreadySuccess || $needsTransactionId)) {
                    Payment::updateOrCreate(
                        ['order_id' => $order->id],
                        [
                            'gateway' => 'vnpay',
                            'transaction_id' => $params['vnp_TransactionNo'] ?? null,
                            'amount' => $order->total_amount,
                            'status' => Payment::STATUS_SUCCESS,
                            'raw_response' => json_encode($params),
                        ]
                    );

                    return ! $wasAlreadySuccess && $order->status === Order::STATUS_CANCELLED ? 'refund' : 'recorded';
                }

                return false;
            }

            Payment::updateOrCreate(
                ['order_id' => $order->id],
                [
                    'gateway' => 'vnpay',
                    'transaction_id' => $params['vnp_TransactionNo'] ?? null,
                    'amount' => $order->total_amount,
                    'status' => $isSuccess ? Payment::STATUS_SUCCESS : Payment::STATUS_FAILED,
                    'raw_response' => json_encode($params),
                ]
            );

            if ($isSuccess) {
                $order->update(['status' => Order::STATUS_PAID]);
            } else {
                $order->update(['status' => Order::STATUS_CANCELLED]);
                $order->releaseStockAndCoupon();
            }

            return true;
        });

        if ($processed === 'refund') {
            Log::warning('VNPay payment received for a cancelled order: refund needed', [
                'order_code' => $order->order_code,
                'transaction_id' => $params['vnp_TransactionNo'] ?? null,
            ]);
        }

        if (! $processed) {
            return response()->json(['RspCode' => '02', 'Message' => 'Order already confirmed']);
        }

        if ($processed === true && $isSuccess) {
            $order->sendConfirmation();
        }

        return response()->json(['RspCode' => '00', 'Message' => 'Confirm Success']);
    }
}
