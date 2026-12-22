<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\VnpayService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class VnpayServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('vnpay.tmn_code', 'TESTCODE');
        Config::set('vnpay.hash_secret', 'TESTSECRET123');
        Config::set('vnpay.url', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');
        Config::set('vnpay.return_url', 'http://localhost/vnpay/return');
        Config::set('vnpay.version', '2.1.0');
        Config::set('vnpay.command', 'pay');
        Config::set('vnpay.curr_code', 'VND');
        Config::set('vnpay.locale', 'vn');
    }

    /**
     * VNPay's own PHP sample signs urlencode()d pairs (a space is "+"): a
     * URL hashed any other way is refused with "Sai chữ ký", and so is
     * every callback when the order description has a space.
     */
    public function test_an_unset_return_url_falls_back_to_the_shops_own_return_page(): void
    {
        Config::set('vnpay.return_url', null);
        Config::set('app.url', 'https://shop.example');

        $url = (new VnpayService)->buildPaymentUrl(new Order(['order_code' => 'DH1', 'total_amount' => 1000]), '127.0.0.1');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        $this->assertSame('https://shop.example/vnpay/return', $params['vnp_ReturnUrl']);
    }

    public function test_signs_the_way_vnpays_sample_code_does(): void
    {
        $url = (new VnpayService)->buildPaymentUrl(new Order(['order_code' => 'DH1', 'total_amount' => 1000]), '127.0.0.1');
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        $sent = $params['vnp_SecureHash'];
        unset($params['vnp_SecureHash']);
        ksort($params);

        $hashData = '';
        foreach ($params as $key => $value) {
            $hashData .= ($hashData === '' ? '' : '&').urlencode($key).'='.urlencode($value);
        }

        $this->assertStringContainsString('vnp_OrderInfo=Thanh+toan+don+hang+DH1', $url);
        $this->assertSame(hash_hmac('sha512', $hashData, 'TESTSECRET123'), $sent);

        // And a callback VNPay signed that way, with its hash in upper case, is accepted.
        $params['vnp_SecureHash'] = strtoupper(hash_hmac('sha512', $hashData, 'TESTSECRET123'));
        $this->assertTrue((new VnpayService)->isValidSignature($params));
    }

    public function test_signature_round_trips_through_generated_payment_url(): void
    {
        $order = new Order([
            'order_code' => 'DH123456',
            'total_amount' => 250000,
        ]);

        $service = new VnpayService;
        $url = $service->buildPaymentUrl($order, '127.0.0.1');

        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        $this->assertSame('TESTCODE', $params['vnp_TmnCode']);
        $this->assertSame('25000000', $params['vnp_Amount']);
        $this->assertTrue($service->isValidSignature($params));
    }

    public function test_extra_non_vnpay_fields_on_the_return_url_do_not_void_the_signature(): void
    {
        $service = new VnpayService;
        $url = $service->buildPaymentUrl(new Order(['order_code' => 'DH123456', 'total_amount' => 250000]), '127.0.0.1');
        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        // An in-app browser or tracker adds its own fields; VNPay never signed them.
        $this->assertTrue($service->isValidSignature($params + ['fbclid' => 'abc', 'utm_source' => 'zalo']));
        // A vnp_ field VNPay did not send is still tampering.
        $this->assertFalse($service->isValidSignature($params + ['vnp_Extra' => '1']));
    }

    public function test_create_and_expire_dates_are_in_vietnam_time_whatever_the_app_timezone(): void
    {
        Config::set('app.timezone', 'UTC');
        date_default_timezone_set('UTC');
        $this->travelTo(Carbon::parse('2026-12-09 01:00:00', 'UTC'));

        $url = (new VnpayService)->buildPaymentUrl(new Order(['order_code' => 'DH1', 'total_amount' => 1000]), '127.0.0.1');
        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        $this->assertSame('20261209080000', $params['vnp_CreateDate']);
        $this->assertSame('20261209081500', $params['vnp_ExpireDate']);
    }

    public function test_signature_is_rejected_when_amount_is_tampered_with(): void
    {
        $order = new Order([
            'order_code' => 'DH123456',
            'total_amount' => 250000,
        ]);

        $service = new VnpayService;
        $url = $service->buildPaymentUrl($order, '127.0.0.1');

        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        $params['vnp_Amount'] = '1';

        $this->assertFalse($service->isValidSignature($params));
    }

    public function test_signature_is_rejected_when_hash_secret_differs(): void
    {
        $order = new Order([
            'order_code' => 'DH123456',
            'total_amount' => 250000,
        ]);

        $service = new VnpayService;
        $url = $service->buildPaymentUrl($order, '127.0.0.1');

        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        Config::set('vnpay.hash_secret', 'A_DIFFERENT_SECRET');

        $this->assertFalse($service->isValidSignature($params));
    }

    public function test_missing_secure_hash_is_rejected(): void
    {
        $service = new VnpayService;

        $this->assertFalse($service->isValidSignature(['vnp_TxnRef' => 'DH123456']));
    }
}
