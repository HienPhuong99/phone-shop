<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VnpayIpnTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('vnpay.hash_secret', 'TESTSECRET123');

        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $product->id,
            'color' => 'Đen',
            'storage' => '128GB',
            'price' => 20000000,
            'sku' => 'SKU-TEST-0001',
            'stock_quantity' => 5,
        ]);

        $user = User::create([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'password',
        ]);

        $this->order = Order::create([
            'user_id' => $user->id,
            'order_code' => 'DHTEST0001',
            'total_amount' => 20030000,
            'shipping_fee' => 30000,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'vnpay',
        ]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'variant_id' => $this->variant->id,
            'product_name_snapshot' => 'iPhone Test',
            'variant_label_snapshot' => 'Đen - 128GB',
            'price_snapshot' => 20000000,
            'quantity' => 1,
        ]);

        // Stock was already decremented at order-creation time, mirroring the real checkout flow.
        $this->variant->decrement('stock_quantity', 1);

        Payment::create([
            'order_id' => $this->order->id,
            'gateway' => 'vnpay',
            'amount' => $this->order->total_amount,
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    private function signedIpnParams(array $overrides = []): array
    {
        $params = array_merge([
            'vnp_TmnCode' => 'TESTCODE',
            'vnp_TxnRef' => $this->order->order_code,
            'vnp_Amount' => (int) round($this->order->total_amount * 100),
            'vnp_ResponseCode' => '00',
            'vnp_TransactionNo' => '14000001',
            'vnp_TransactionStatus' => '00',
        ], $overrides);

        ksort($params);
        $hashData = http_build_query($params, '', '&', PHP_QUERY_RFC1738);
        $params['vnp_SecureHash'] = hash_hmac('sha512', $hashData, 'TESTSECRET123');

        return $params;
    }

    public function test_ipn_confirms_successful_payment_and_marks_order_paid(): void
    {
        $response = $this->get('/vnpay/ipn?'.http_build_query($this->signedIpnParams()));

        $response->assertJson(['RspCode' => '00']);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
        $this->assertSame(Payment::STATUS_SUCCESS, $this->order->payment->fresh()->status);
        $this->assertSame(4, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_genuine_callback_with_empty_or_padded_fields_is_still_verified(): void
    {
        // VNPay signs the values exactly as sent; Laravel's global middleware
        // would turn '' into null and trim spaces, breaking the signature.
        $params = $this->signedIpnParams(['vnp_BankTranNo' => '', 'vnp_OrderInfo' => 'Thanh toan don hang ']);

        $this->get('/vnpay/ipn?'.http_build_query($params, '', '&', PHP_QUERY_RFC1738))->assertJson(['RspCode' => '00']);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);

        $this->get('/vnpay/return?'.http_build_query($params, '', '&', PHP_QUERY_RFC1738))->assertOk()->assertSee($this->order->order_code)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_ipn_rejects_tampered_signature(): void
    {
        $params = $this->signedIpnParams();
        $params['vnp_Amount'] = 1;

        $response = $this->get('/vnpay/ipn?'.http_build_query($params));

        $response->assertJson(['RspCode' => '97']);
        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);
    }

    public function test_a_correctly_signed_callback_for_the_wrong_amount_does_not_pay_the_order(): void
    {
        // A payment link for a cheaper basket, replayed against this order.
        $params = $this->signedIpnParams(['vnp_Amount' => 100000]);

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '04']);
        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);
        $this->assertNotSame(Payment::STATUS_SUCCESS, $this->order->payment->fresh()->status);
    }

    public function test_ipn_is_idempotent_and_does_not_reprocess_a_confirmed_order(): void
    {
        $params = $this->signedIpnParams();

        $first = $this->get('/vnpay/ipn?'.http_build_query($params));
        $first->assertJson(['RspCode' => '00']);

        $second = $this->get('/vnpay/ipn?'.http_build_query($params));
        $second->assertJson(['RspCode' => '02']);

        // Stock must only ever be touched once, not once per duplicate IPN call.
        $this->assertSame(4, $this->variant->fresh()->stock_quantity);
    }

    public function test_the_customer_is_emailed_once_when_vnpay_confirms_the_money(): void
    {
        Notification::fake();
        $params = $this->signedIpnParams();

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);
        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '02']);

        Notification::assertSentTimes(OrderPlaced::class, 1);
    }

    public function test_no_confirmation_email_for_a_failed_payment(): void
    {
        Notification::fake();

        $this->get('/vnpay/ipn?'.http_build_query($this->signedIpnParams(['vnp_ResponseCode' => '24'])));

        Notification::assertNothingSent();
    }

    public function test_failed_payment_restores_stock_and_cancels_order(): void
    {
        $params = $this->signedIpnParams([
            'vnp_ResponseCode' => '24',
            'vnp_TransactionStatus' => '02',
        ]);

        $response = $this->get('/vnpay/ipn?'.http_build_query($params));

        $response->assertJson(['RspCode' => '00']);
        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $this->order->payment->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_ipn_rejects_unknown_order(): void
    {
        $params = $this->signedIpnParams(['vnp_TxnRef' => 'DOES-NOT-EXIST']);

        $response = $this->get('/vnpay/ipn?'.http_build_query($params));

        $response->assertJson(['RspCode' => '01']);
    }

    public function test_late_failed_ipn_does_not_restore_stock_of_an_order_the_admin_already_cancelled(): void
    {
        // The admin's cancel has already put the item back on the shelf.
        $this->order->update(['status' => Order::STATUS_CANCELLED]);
        $this->variant->increment('stock_quantity', 1);

        $params = $this->signedIpnParams(['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']);

        $response = $this->get('/vnpay/ipn?'.http_build_query($params));

        $response->assertJson(['RspCode' => '02']);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_payment_is_not_successful_unless_the_transaction_status_is_also_00(): void
    {
        $params = $this->signedIpnParams(['vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '02']);

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
    }

    public function test_with_no_secret_configured_a_callback_signed_with_an_empty_key_changes_nothing(): void
    {
        Config::set('vnpay.hash_secret', '');
        $params = $this->signedIpnParams();
        unset($params['vnp_SecureHash']);
        ksort($params);
        $params['vnp_SecureHash'] = hash_hmac('sha512', http_build_query($params, '', '&', PHP_QUERY_RFC1738), '');

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '97']);
        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);

        $this->get('/vnpay/return?'.http_build_query($params))->assertOk()->assertDontSee($this->order->order_code)
            // A guest has no "my orders": point them at the order lookup, not a login page.
            ->assertSee(route('orders.lookup'), false)
            // Someone who may have been charged is told which number to call.
            ->assertSee('href="tel:', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_a_callback_for_another_merchant_code_is_refused(): void
    {
        $this->get('/vnpay/ipn?'.http_build_query($this->signedIpnParams(['vnp_TmnCode' => 'OTHERSHOP'])))
            ->assertJson(['RspCode' => '97']);

        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);
    }

    public function test_money_arriving_for_an_order_cancelled_meanwhile_is_recorded_for_a_refund(): void
    {
        // The expiry job (or the admin) closed the order and released its stock
        // before VNPay's success callback arrived.
        $this->order->update(['status' => Order::STATUS_CANCELLED]);
        $this->order->payment->update(['status' => Payment::STATUS_FAILED]);
        $this->variant->increment('stock_quantity', 1);
        $params = $this->signedIpnParams();

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);

        $payment = $this->order->payment()->first();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->status);
        $this->assertSame($params['vnp_TransactionNo'], $payment->transaction_id);
        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);

        // A retried copy of the same callback changes nothing more.
        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '02']);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin)->get(route('admin.orders.show', $this->order))
            ->assertSee('cần hoàn tiền cho khách');
    }

    public function test_a_cancelled_payment_closes_the_order_and_puts_the_phone_back_in_the_cart(): void
    {
        $buyer = $this->order->user;
        $params = $this->signedIpnParams(['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02']);

        $this->actingAs($buyer)->get('/vnpay/return?'.http_build_query($params))
            ->assertOk()
            ->assertSee('sản phẩm đã quay lại giỏ hàng')
            ->assertSee(route('cart.index'), false);

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $this->order->payment()->first()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
        $this->assertSame([1], Cart::firstWhere('user_id', $buyer->id)->items()->pluck('quantity')->all());

        // Reloading the page, or VNPay's own failure IPN afterwards, changes nothing more.
        $this->actingAs($buyer)->get('/vnpay/return?'.http_build_query($params))->assertDontSee('sản phẩm đã quay lại giỏ hàng');
        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '02']);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
        $this->assertSame([1], Cart::firstWhere('user_id', $buyer->id)->items()->pluck('quantity')->all());
    }

    public function test_the_cart_is_restored_even_when_the_failure_ipn_closed_the_order_first(): void
    {
        $buyer = $this->order->user;
        $params = $this->signedIpnParams(['vnp_ResponseCode' => '51', 'vnp_TransactionStatus' => '02']);

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);
        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);

        $this->actingAs($buyer)->get('/vnpay/return?'.http_build_query($params))
            ->assertSee('sản phẩm đã quay lại giỏ hàng');
        $this->assertSame([1], Cart::firstWhere('user_id', $buyer->id)->items()->pluck('quantity')->all());

        // The customer removes it, then reloads the result page: it stays removed.
        Cart::firstWhere('user_id', $buyer->id)->items()->delete();
        $this->actingAs($buyer)->get('/vnpay/return?'.http_build_query($params))->assertDontSee('sản phẩm đã quay lại giỏ hàng');
        $this->assertSame(0, Cart::firstWhere('user_id', $buyer->id)->items()->count());
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_late_success_for_an_order_the_admin_already_marked_paid_keeps_its_transaction_id(): void
    {
        $this->order->update(['status' => Order::STATUS_SHIPPING]); // moved on by hand before the IPN came
        $params = $this->signedIpnParams();

        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);

        $payment = $this->order->payment()->first();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->status);
        $this->assertSame('14000001', $payment->transaction_id);
        $this->assertSame(Order::STATUS_SHIPPING, $this->order->fresh()->status);
        $this->assertSame(4, $this->variant->fresh()->stock_quantity);
    }

    public function test_no_back_in_your_cart_promise_when_the_phone_sold_out_before_the_customer_returned(): void
    {
        $buyer = $this->order->user;
        $params = $this->signedIpnParams(['vnp_ResponseCode' => '51', 'vnp_TransactionStatus' => '02']);

        // The failure IPN put the phone back on sale, and someone else bought every one.
        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);
        $this->variant->update(['stock_quantity' => 0]);

        $this->actingAs($buyer)->get('/vnpay/return?'.http_build_query($params))
            ->assertOk()
            ->assertDontSee('sản phẩm đã quay lại giỏ hàng');
        $this->assertSame(0, Cart::firstWhere('user_id', $buyer->id)?->items()->count() ?? 0);
    }

    private function admin(): User
    {
        return User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'is_admin' => true]);
    }

    private function expire(): void
    {
        $this->order->forceFill(['created_at' => now()->subHours(2)])->save();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
    }

    public function test_money_held_for_fraud_checks_keeps_the_order_until_the_shop_has_looked(): void
    {
        $params = $this->signedIpnParams(['vnp_ResponseCode' => '07', 'vnp_TransactionStatus' => '07']);

        $this->actingAs($this->order->user)->get('/vnpay/return?'.http_build_query($params))
            ->assertSee('đừng thanh toán lại')
            ->assertDontSee('chưa bị trừ tiền');
        $this->get('/vnpay/ipn?'.http_build_query($params))->assertJson(['RspCode' => '00']);
        $this->expire();

        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);
        $this->assertSame(4, $this->variant->fresh()->stock_quantity);
        $this->actingAs($this->order->user)->get(route('orders.show', $this->order))->assertSee('đang được kiểm tra');

        $this->flushSession(); // another browser
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('cần kiểm tra tiền');
        $this->actingAs($admin)->get(route('admin.orders.show', $this->order))->assertSee('có thể đã bị trừ tiền');

        // No money came: cancelling settles it, and a reload does not raise it again.
        $this->actingAs($admin)->patch(route('admin.orders.update', $this->order), ['status' => 'cancelled']);
        $this->get('/vnpay/return?'.http_build_query($params));
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee('cần kiểm tra tiền');
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_payment_vnpay_never_confirmed_is_not_cancelled_as_unpaid(): void
    {
        $this->actingAs($this->order->user)->get('/vnpay/return?'.http_build_query($this->signedIpnParams()))->assertOk();
        $this->assertSame(Payment::STATUS_PENDING, $this->order->payment()->first()->status);
        $this->expire();
        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);

        // The confirmation arriving late still settles it as usual.
        $this->get('/vnpay/ipn?'.http_build_query($this->signedIpnParams()))->assertJson(['RspCode' => '00']);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
    }

    public function test_an_unsigned_or_wrong_amount_return_marks_nothing(): void
    {
        $forged = ['vnp_SecureHash' => 'x'] + $this->signedIpnParams();
        $this->get('/vnpay/return?'.http_build_query($forged));
        $this->get('/vnpay/return?'.http_build_query($this->signedIpnParams(['vnp_Amount' => 100])));

        $this->assertNull($this->order->payment()->first()->transaction_id);
    }

    public function test_a_customer_who_paid_for_a_cancelled_order_is_told_about_the_refund(): void
    {
        $this->order->update(['status' => Order::STATUS_CANCELLED]);
        $params = $this->signedIpnParams();
        $this->get('/vnpay/ipn?'.http_build_query($params));

        $this->actingAs($this->order->user)->get('/vnpay/return?'.http_build_query($params))->assertSee('hoàn tiền cho bạn');
        $this->actingAs($this->order->user)->get(route('orders.show', $this->order))->assertSee('hoàn tiền cho bạn');
    }

    public function test_the_coupon_comes_back_to_the_cart_with_the_phone(): void
    {
        Coupon::create(['code' => 'GIAM10', 'type' => 'percent', 'value' => 10, 'active' => true, 'used_count' => 1]);
        $this->order->update(['coupon_code' => 'GIAM10']);

        $this->actingAs($this->order->user)->get('/vnpay/return?'.http_build_query($this->signedIpnParams(['vnp_ResponseCode' => '24', 'vnp_TransactionStatus' => '02'])));
        $this->actingAs($this->order->user)->get(route('cart.index'))->assertSee('GIAM10');
    }
}
