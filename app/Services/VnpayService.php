<?php

namespace App\Services;

use App\Models\Order;

class VnpayService
{
    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * Build the full VNPay payment URL for the given order, signed with
     * HMAC-SHA512 over the sorted query string, urlencode()d (a space is
     * "+") exactly as VNPay's own sample code builds it.
     */
    public function buildPaymentUrl(Order $order, string $ipAddress): string
    {
        $params = [
            'vnp_Version' => config('vnpay.version'),
            'vnp_Command' => config('vnpay.command'),
            'vnp_TmnCode' => config('vnpay.tmn_code'),
            'vnp_Amount' => (int) round($order->total_amount * 100),
            'vnp_CurrCode' => config('vnpay.curr_code'),
            'vnp_TxnRef' => $order->order_code,
            'vnp_OrderInfo' => 'Thanh toan don hang '.$order->order_code,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => config('vnpay.locale'),
            // Unset in .env: the shop's own return page on APP_URL (never the request's Host).
            'vnp_ReturnUrl' => config('vnpay.return_url') ?: rtrim(config('app.url'), '/').route('vnpay.return', [], false),
            'vnp_IpAddr' => $ipAddress,
            // VNPay reads both dates as GMT+7, whatever the app runs in.
            'vnp_CreateDate' => now(self::TIMEZONE)->format('YmdHis'),
            'vnp_ExpireDate' => now(self::TIMEZONE)->addMinutes(15)->format('YmdHis'),
        ];

        ksort($params);

        $hashData = $this->buildQueryString($params);
        $secureHash = hash_hmac('sha512', $hashData, (string) config('vnpay.hash_secret'));

        return config('vnpay.url').'?'.$hashData.'&vnp_SecureHash='.$secureHash;
    }

    /**
     * Verify that the vnp_SecureHash sent back by VNPay (on the return URL
     * or the IPN callback) matches a hash we recompute from the other
     * params using our hash secret. This is the only trustworthy way to
     * confirm a response actually came from VNPay.
     */
    public function isValidSignature(array $params): bool
    {
        $receivedHash = $params['vnp_SecureHash'] ?? null;

        // With no secret the HMAC key is '', which anyone can sign with.
        // A callback for another merchant code was not meant for this shop.
        if (! $receivedHash || ! $this->isEnabled()
            || ($params['vnp_TmnCode'] ?? null) !== config('vnpay.tmn_code')) {
            return false;
        }

        // VNPay signs only its own vnp_ fields: a tracker or app tacking
        // ?fbclid= onto the return URL must not void a real payment.
        $params = array_filter($params, fn ($key) => str_starts_with((string) $key, 'vnp_'), ARRAY_FILTER_USE_KEY);
        unset($params['vnp_SecureHash'], $params['vnp_SecureHashType']);

        ksort($params);

        $hashData = $this->buildQueryString($params);
        $expectedHash = hash_hmac('sha512', $hashData, (string) config('vnpay.hash_secret'));

        // Hex in either case; an array (vnp_SecureHash[]=) is refused, not a 500.
        return is_string($receivedHash) && hash_equals($expectedHash, strtolower($receivedHash));
    }

    /**
     * VNPay is only offered once the merchant code and secret are set.
     */
    public function isEnabled(): bool
    {
        return filled(config('vnpay.tmn_code')) && filled(config('vnpay.hash_secret'));
    }

    private function buildQueryString(array $params): string
    {
        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }
}
