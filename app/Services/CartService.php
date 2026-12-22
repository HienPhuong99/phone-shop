<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartService
{
    private const SESSION_KEY = 'cart_session_id';

    private const COUPON_SESSION_KEY = 'coupon_code';

    /** The VNPay order this browser last left for the payment page with. */
    public const UNPAID_ORDER_SESSION_KEY = 'vnpay_unpaid_order';

    /**
     * Not saved until something is added (see CartController::store): viewing
     * the cart or checkout must not insert a row per visitor or crawler hit.
     */
    public function currentCart(Request $request): Cart
    {
        if ($request->user()) {
            return Cart::firstOrNew(['user_id' => $request->user()->id]);
        }

        $sessionId = $request->session()->get(self::SESSION_KEY);

        if (! $sessionId) {
            $sessionId = (string) Str::uuid();
            $request->session()->put(self::SESSION_KEY, $sessionId);
        }

        return Cart::firstOrNew([
            'session_id' => $sessionId,
            'user_id' => null,
        ]);
    }

    public function mergeGuestCartIntoUser(Request $request, User $user): void
    {
        $sessionId = $request->session()->get(self::SESSION_KEY);

        if (! $sessionId) {
            return;
        }

        $guestCart = Cart::where('session_id', $sessionId)->whereNull('user_id')->first();

        if (! $guestCart) {
            return;
        }

        $userCart = Cart::createOrFirst(['user_id' => $user->id]);

        // One merge at a time: logging in from two tabs at once, the second
        // took the lines the first had just moved for duplicates of its own
        // and deleted them, emptying the cart.
        $trimmed = DB::transaction(function () use ($guestCart, $userCart) {
            if (! Cart::whereKey($guestCart->id)->lockForUpdate()->first()) {
                return false;
            }

            Cart::whereKey($userCart->id)->lockForUpdate()->first();
            $trimmed = false;

            foreach ($guestCart->items()->with('variant')->get() as $guestItem) {
                $existing = $userCart->items()->where('variant_id', $guestItem->variant_id)->first();

                if ($existing) {
                    // The same phone in both carts: add up, but not past the stock
                    // (nor below what the account's cart already held).
                    $sum = $existing->quantity + $guestItem->quantity;
                    $quantity = min($sum, max($existing->quantity, (int) $guestItem->variant?->stock_quantity));
                    $trimmed = $trimmed || $quantity < $sum;

                    $existing->update(['quantity' => $quantity]);
                    $guestItem->delete();
                } else {
                    $guestItem->update(['cart_id' => $userCart->id]);
                }
            }

            $guestCart->delete();

            return $trimmed;
        });

        $request->session()->forget(self::SESSION_KEY);

        if ($trimmed) {
            $request->session()->flash('status', 'Giỏ hàng đã được gộp; một số sản phẩm được giảm số lượng cho khớp hàng còn trong kho.');
        }
    }

    /**
     * Puts an unpaid order's phones back in the visitor's cart, as many as
     * are still in stock. Returns how many lines went back, so the page does
     * not promise a cart that someone else's purchase has since emptied.
     */
    public function restoreFromOrder(Request $request, Order $order): int
    {
        $restored = 0;

        $cart = $this->currentCart($request);

        if (! $cart->exists) {
            $cart = Cart::createOrFirst($cart->getAttributes());
        }

        foreach ($order->items()->with('variant')->get() as $item) {
            if (! $item->variant || $item->variant->stock_quantity < 1) {
                continue;
            }

            $line = $cart->items()->firstOrNew(['variant_id' => $item->variant_id]);
            $line->quantity = min(max($line->quantity ?? 0, $item->quantity), $item->variant->stock_quantity);
            $line->save();
            $restored++;
        }

        // The order's coupon use was handed back with its stock; without this
        // the second try would quietly cost the full price.
        if ($restored > 0 && $order->coupon_code) {
            $this->applyCoupon($request, $order->coupon_code);
        }

        return $restored;
    }

    /**
     * The order this visitor went to VNPay with and has not paid: pressing Back
     * there leads to an empty cart, its phones held by that order.
     */
    public function unpaidOrder(Request $request): ?Order
    {
        $id = $request->session()->get(self::UNPAID_ORDER_SESSION_KEY);
        $order = $id ? Order::with('payment')->find($id) : null;

        return $order?->isAwaitingPayment() ? $order : null;
    }

    /**
     * A VNPay order from this browser session that was already closed by a
     * failed payment or the expiry job and has not yet been restored to the cart.
     */
    public function cancelledUnpaidOrder(Request $request): ?Order
    {
        $id = $request->session()->get(self::UNPAID_ORDER_SESSION_KEY);
        $order = $id ? Order::with('payment')->find($id) : null;

        if (! $order
            || $order->status !== Order::STATUS_CANCELLED
            || $order->payment?->status !== Payment::STATUS_FAILED
            || $request->session()->has('vnpay_cart_restored.'.$order->order_code)) {
            return null;
        }

        return $order;
    }

    /**
     * The header badge runs on every storefront page, so it only reads:
     * going through currentCart() here would insert a cart row for every
     * first-time visitor and crawler hit, none of which is ever cleaned up.
     */
    public function itemCount(Request $request): int
    {
        $sessionId = $request->session()->get(self::SESSION_KEY);

        $cart = match (true) {
            $request->user() !== null => Cart::where('user_id', $request->user()->id)->first(),
            $sessionId !== null => Cart::where('session_id', $sessionId)->whereNull('user_id')->first(),
            default => null,
        };

        return (int) ($cart?->items()->sum('quantity') ?? 0);
    }

    /**
     * The coupon code stored in session, applied earlier in the cart page —
     * re-validated against $subtotal every time (never trust the session
     * blindly), so it silently stops applying the moment it goes invalid
     * (expired, used up, or the cart dropped below its minimum).
     */
    public function couponCode(Request $request): ?string
    {
        return $request->session()->get(self::COUPON_SESSION_KEY);
    }

    public function appliedCoupon(Request $request, float $subtotal): ?Coupon
    {
        $code = $this->couponCode($request);

        if (! $code) {
            return null;
        }

        $coupon = Coupon::where('code', $code)->first();

        return $coupon && $coupon->isValidFor($subtotal) ? $coupon : null;
    }

    /**
     * Why the stored coupon doesn't apply to $subtotal, or null when there
     * is none or it applies.
     */
    public function couponProblem(Request $request, float $subtotal): ?string
    {
        $code = $this->couponCode($request);

        if (! $code) {
            return null;
        }

        $coupon = Coupon::where('code', $code)->first();

        return $coupon ? $coupon->problemFor($subtotal) : "Mã giảm giá {$code} không tồn tại.";
    }

    public function applyCoupon(Request $request, string $code): void
    {
        $request->session()->put(self::COUPON_SESSION_KEY, strtoupper(trim($code)));
    }

    public function removeCoupon(Request $request): void
    {
        $request->session()->forget(self::COUPON_SESSION_KEY);
    }
}
