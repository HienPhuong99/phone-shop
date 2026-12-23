<?php

namespace Tests\Feature;

use App\Console\Commands\ExpireUnpaidOrders;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderStatusChanged;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentCartFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private User $admin;

    private ProductVariant $variant;

    private ProductVariant $otherVariant;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('vnpay.tmn_code', 'TESTCODE');
        Config::set('vnpay.hash_secret', 'TESTSECRET123');
        Config::set('vnpay.url', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html');

        $this->buyer = User::create([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'password',
        ]);

        $this->admin = User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'is_admin' => true,
        ]);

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
            'sku' => 'SKU-PAY-0001',
            'stock_quantity' => 5,
        ]);

        $this->otherVariant = ProductVariant::create([
            'product_id' => $product->id,
            'color' => 'Trắng',
            'storage' => '256GB',
            'price' => 24000000,
            'sku' => 'SKU-PAY-0002',
            'stock_quantity' => 5,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function checkoutForm(array $overrides = []): array
    {
        return array_merge([
            'recipient_name' => 'Nguyễn Văn A',
            'phone' => '0912345678',
            'address_line' => '1 Lê Lợi',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
        ], $overrides);
    }

    private function addToCart(ProductVariant $variant, int $quantity = 1): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $this->buyer->id]);
        $cart->items()->create(['variant_id' => $variant->id, 'quantity' => $quantity]);

        return $cart;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function signedVnpayParams(Order $order, array $overrides = []): array
    {
        $params = array_merge([
            'vnp_TmnCode' => 'TESTCODE',
            'vnp_TxnRef' => $order->order_code,
            'vnp_Amount' => (int) round((float) $order->total_amount * 100),
            'vnp_ResponseCode' => '00',
            'vnp_TransactionNo' => '14000001',
            'vnp_TransactionStatus' => '00',
        ], $overrides);

        ksort($params);
        $hashData = http_build_query($params, '', '&', PHP_QUERY_RFC1738);
        $params['vnp_SecureHash'] = hash_hmac('sha512', $hashData, 'TESTSECRET123');

        return $params;
    }

    public function test_a1_cod_submit_after_failed_vnpay_order_does_not_redirect_to_cancelled_order_and_restores_cart(): void
    {
        $this->addToCart($this->variant, 1);

        // Tab 1 submits VNPay order.
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']))
            ->assertRedirectContains('vnp_TxnRef=');

        $vnpayOrder = Order::sole();

        // VNPay IPN reports insufficient funds -> order cancelled, payment failed.
        $this->get('/vnpay/ipn?'.http_build_query($this->signedVnpayParams($vnpayOrder, [
            'vnp_ResponseCode' => '51',
            'vnp_TransactionStatus' => '02',
        ])))->assertJson(['RspCode' => '00']);

        $this->assertSame(Order::STATUS_CANCELLED, $vnpayOrder->fresh()->status);

        // Tab 2 submits COD within 2 minutes: must go to cart (not cancelled order with "order_placed").
        $response = $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'cod']));
        $response->assertRedirect(route('cart.index'));
        $response->assertSessionMissing('order_placed');
        $response->assertSessionMissing('error');

        // Following redirect to /gio-hang restores items so the buyer can place COD.
        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee("Đơn #{$vnpayOrder->order_code} đã huỷ vì chưa thanh toán, sản phẩm đã quay lại giỏ.");

        $this->assertSame([1], Cart::firstWhere('user_id', $this->buyer->id)->items()->pluck('quantity')->all());
        $this->assertSame(1, Order::count());
    }

    public function test_a2_cancelling_on_vnpay_return_after_reclaim_unpaid_does_not_restore_items_or_coupon_twice(): void
    {
        $coupon = Coupon::create([
            'code' => 'GIAM10',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 10,
            'max_uses' => 5,
            'used_count' => 0,
            'active' => true,
        ]);

        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post(route('cart.coupon.apply'), ['code' => 'GIAM10']);

        // Place VNPay order and leave the VNPay tab open.
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $vnpayOrder = Order::sole();

        // In another tab, click "Huỷ đơn và đưa lại vào giỏ" and place COD.
        $this->actingAs($this->buyer)->post(route('cart.reclaim'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('status');

        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'cod']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Order::count());
        $this->assertSame(0, Cart::firstWhere('user_id', $this->buyer->id)->items()->count());
        $this->assertNull(session('coupon_code'));

        // Return to the old VNPay tab and cancel payment (code 24, status 02).
        $returnParams = $this->signedVnpayParams($vnpayOrder, [
            'vnp_ResponseCode' => '24',
            'vnp_TransactionStatus' => '02',
        ]);

        $this->actingAs($this->buyer)->get('/vnpay/return?'.http_build_query($returnParams))
            ->assertOk()
            ->assertDontSee('sản phẩm đã quay lại giỏ hàng');

        $this->assertSame(0, Cart::firstWhere('user_id', $this->buyer->id)->items()->count());
        $this->assertNull(session('coupon_code'));
        $this->assertSame(1, $coupon->fresh()->used_count);
    }

    public function test_a3_admin_marking_vnpay_order_paid_syncs_payment_success_for_revenue_review_refund_email_and_dashboard(): void
    {
        Notification::fake();

        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $order = Order::sole();

        // Return success arrives without IPN -> payment stays pending with transaction_id ("Cần kiểm tra").
        $returnParams = $this->signedVnpayParams($order, ['vnp_TransactionNo' => '14999999']);
        $this->actingAs($this->buyer)->get('/vnpay/return?'.http_build_query($returnParams))->assertOk();
        $this->assertTrue($order->payment()->first()->needsReview());

        // Admin marks order as paid -> payment must become success and clear needsReview.
        $this->flushSession();
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['status' => Order::STATUS_PAID])
            ->assertSessionHas('status');

        $payment = $order->payment()->first();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->status);
        $this->assertFalse($payment->needsReview());

        // Moving to shipping keeps the order in revenue.
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['status' => Order::STATUS_SHIPPING]);
        $this->assertSame(1, Order::revenue()->whereKey($order->id)->count());

        // Moving to cancelled sends refund email and flags refund on dashboard.
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['status' => Order::STATUS_CANCELLED]);

        Notification::assertSentTo($this->buyer, OrderStatusChanged::class, function (OrderStatusChanged $mail) use ($order) {
            return $mail->order->is($order)
                && str_contains(implode(' ', $mail->toMail($this->buyer)->introLines), 'hoàn tiền');
        });

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($order->order_code);
    }

    public function test_a3_late_ipn_saves_transaction_id_when_payment_is_already_success_without_one(): void
    {
        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $order = Order::sole();

        // Admin marks VNPay order paid before return/IPN ever arrived -> payment is success, transaction_id is null.
        $this->flushSession();
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['status' => Order::STATUS_PAID])
            ->assertSessionHas('status');

        $payment = $order->payment()->first();
        $this->assertSame(Payment::STATUS_SUCCESS, $payment->status);
        $this->assertNull($payment->transaction_id);

        // Late IPN arrives with real vnp_TransactionNo -> must still record transaction_id.
        $ipnParams = $this->signedVnpayParams($order, ['vnp_TransactionNo' => '15000123']);
        $this->get('/vnpay/ipn?'.http_build_query($ipnParams))
            ->assertJson(['RspCode' => '00']);

        $this->assertSame('15000123', $order->payment()->first()->transaction_id);
        $this->assertSame(Payment::STATUS_SUCCESS, $order->payment()->first()->status);

        // A subsequent duplicate IPN is now idempotent (RspCode 02).
        $this->get('/vnpay/ipn?'.http_build_query($ipnParams))
            ->assertJson(['RspCode' => '02']);
    }

    public function test_a4_opening_cart_after_failed_ipn_or_expiry_restores_items_and_flashes_message_once(): void
    {
        // Scenario 1: IPN failure.
        $coupon = Coupon::create([
            'code' => 'BACK10',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 10,
            'max_uses' => 5,
            'used_count' => 0,
            'active' => true,
        ]);

        $this->addToCart($this->variant, 2);
        $this->actingAs($this->buyer)->post(route('cart.coupon.apply'), ['code' => 'BACK10']);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $order = Order::sole();

        $this->get('/vnpay/ipn?'.http_build_query($this->signedVnpayParams($order, [
            'vnp_ResponseCode' => '51',
            'vnp_TransactionStatus' => '02',
        ])))->assertJson(['RspCode' => '00']);

        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee("Đơn #{$order->order_code} đã huỷ vì chưa thanh toán, sản phẩm đã quay lại giỏ.")
            ->assertSee('BACK10');

        $this->assertSame([2], Cart::firstWhere('user_id', $this->buyer->id)->items()->pluck('quantity')->all());
        $this->assertNull(session(CartService::UNPAID_ORDER_SESSION_KEY));
        $this->assertTrue(session()->has('vnpay_cart_restored.'.$order->order_code));

        // Reloading /gio-hang must not restore again or repeat the flash message.
        Cart::firstWhere('user_id', $this->buyer->id)->items()->delete();
        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertDontSee('đã huỷ vì chưa thanh toán');
        $this->assertSame(0, Cart::firstWhere('user_id', $this->buyer->id)->items()->count());

        // Scenario 2: orders:expire-unpaid cancels after 30 minutes.
        $this->addToCart($this->otherVariant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $expiredOrder = Order::latest('id')->first();
        $expiredOrder->forceFill(['created_at' => now()->subMinutes(ExpireUnpaidOrders::MINUTES + 1)])->save();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee("Đơn #{$expiredOrder->order_code} đã huỷ vì chưa thanh toán, sản phẩm đã quay lại giỏ.");
        $this->assertSame([1], Cart::firstWhere('user_id', $this->buyer->id)->items()->pluck('quantity')->all());
    }

    public function test_a4_opening_cart_after_failed_order_when_stock_is_gone_shows_out_of_stock_error(): void
    {
        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $order = Order::sole();

        $this->get('/vnpay/ipn?'.http_build_query($this->signedVnpayParams($order, [
            'vnp_ResponseCode' => '51',
            'vnp_TransactionStatus' => '02',
        ])))->assertJson(['RspCode' => '00']);

        $this->variant->update(['stock_quantity' => 0]);

        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee("Đơn #{$order->order_code} đã huỷ vì chưa thanh toán, nhưng sản phẩm vừa hết hàng.")
            ->assertDontSee('sản phẩm đã quay lại giỏ');
        $this->assertSame(0, Cart::firstWhere('user_id', $this->buyer->id)->items()->count());
    }

    public function test_a5_cancelling_older_vnpay_order_a_keeps_unpaid_session_banner_for_newer_order_b(): void
    {
        // Place VNPay order A.
        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $orderA = Order::latest('id')->first();

        // Add another item and place VNPay order B (now session tracks B).
        $this->addToCart($this->otherVariant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $orderB = Order::latest('id')->first();

        $this->assertSame($orderB->id, session(CartService::UNPAID_ORDER_SESSION_KEY));

        // Cancel order A via VNPay return.
        $cancelParamsA = $this->signedVnpayParams($orderA, [
            'vnp_ResponseCode' => '24',
            'vnp_TransactionStatus' => '02',
        ]);
        $this->actingAs($this->buyer)->get('/vnpay/return?'.http_build_query($cancelParamsA))->assertOk();

        // Session must still point to order B, and /gio-hang must still offer reclaiming B.
        $this->assertSame($orderB->id, session(CartService::UNPAID_ORDER_SESSION_KEY));
        $this->actingAs($this->buyer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee($orderB->order_code)
            ->assertSee('Huỷ đơn và đưa lại vào giỏ');
    }

    private function failedVnpayOrder(): Order
    {
        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm(['payment_method' => 'vnpay']));
        $order = Order::sole();
        $this->get('/vnpay/ipn?'.http_build_query($this->signedVnpayParams($order, [
            'vnp_ResponseCode' => '51',
            'vnp_TransactionStatus' => '02',
        ])))->assertJson(['RspCode' => '00']);

        return $order;
    }

    public function test_going_back_to_checkout_after_a_failed_payment_only_says_the_phones_are_back(): void
    {
        $order = $this->failedVnpayOrder();

        $this->actingAs($this->buyer)->followingRedirects()->get('/thanh-toan')
            ->assertSee("Đơn #{$order->order_code} đã huỷ vì chưa thanh toán, sản phẩm đã quay lại giỏ.")
            ->assertDontSee('Hãy thêm sản phẩm vào giỏ trước khi thanh toán.');
    }

    public function test_a_failed_order_replaced_by_a_new_one_does_not_come_back_into_the_cart(): void
    {
        $this->failedVnpayOrder();

        $this->addToCart($this->variant, 1);
        $this->actingAs($this->buyer)->post('/thanh-toan', $this->checkoutForm());
        $this->assertSame(2, Order::count());

        $this->actingAs($this->buyer)->get(route('cart.index'))->assertDontSee('đã quay lại giỏ');
        $this->assertSame(0, Cart::firstWhere('user_id', $this->buyer->id)->items()->count());
    }
}
