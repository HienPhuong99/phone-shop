<?php

namespace Tests\Feature\Admin;

use App\Console\Commands\ExpireUnpaidOrders;
use App\Models\Address;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\OrderStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProductVariant $variant;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);

        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 15000000, 'status' => 'active',
        ]);

        // 2 already left the shelf for this order at checkout.
        $this->variant = ProductVariant::create([
            'product_id' => $product->id, 'color' => 'Đen', 'storage' => '128GB',
            'price' => 15000000, 'sku' => 'SKU-TEST-0001', 'stock_quantity' => 3,
        ]);

        $this->order = Order::create([
            'order_code' => 'DHTEST0001', 'total_amount' => 30000000, 'shipping_fee' => 0,
            'status' => Order::STATUS_PENDING, 'payment_method' => 'cod',
        ]);

        OrderItem::create([
            'order_id' => $this->order->id, 'variant_id' => $this->variant->id,
            'product_name_snapshot' => 'iPhone Test', 'variant_label_snapshot' => 'Đen - 128GB',
            'price_snapshot' => 15000000, 'quantity' => 2,
        ]);
    }

    public function test_admin_finds_an_order_by_code_phone_or_recipient_name(): void
    {
        $address = Address::create(['recipient_name' => 'Trần Thị Mai', 'phone' => '0912345678', 'address_line' => '1 Lê Lợi', 'province' => 'Thành phố Hà Nội']);
        $this->order->update(['address_id' => $address->id]);
        Order::create(['order_code' => 'DHOTHER001', 'total_amount' => 1, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);

        foreach (['#dhtest0001', '0912 345 678', '+84912345678', 'thị mai'] as $term) {
            $this->actingAs($this->admin)->get(route('admin.orders.index', ['q' => $term]))
                ->assertOk()->assertSee('DHTEST0001', false)->assertDontSee('DHOTHER001', false);
        }

        $this->actingAs($this->admin)->get(route('admin.orders.index', ['q' => 'khong-co']))->assertSee('Không có đơn nào khớp.');
    }

    public function test_the_customer_is_emailed_when_the_order_ships_is_delivered_or_is_cancelled(): void
    {
        Notification::fake();
        $customer = User::factory()->create();
        $this->order->update(['user_id' => $customer->id]);

        foreach (['paid' => 0, 'shipping' => 1, 'completed' => 2] as $status => $sent) {
            $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => $status]);
            Notification::assertSentToTimes($customer, OrderStatusChanged::class, $sent);
        }

        $other = Order::create(['order_code' => 'DHHUY00001', 'user_id' => $customer->id, 'total_amount' => 1, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $other), ['status' => 'cancelled']);
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $other), ['status' => 'cancelled']);

        Notification::assertSentToTimes($customer, OrderStatusChanged::class, 3);
        Notification::assertSentTo($customer, fn (OrderStatusChanged $n) => $n->order->is($other)
            && str_contains($n->toMail($customer)->subject, 'đã bị huỷ') && ! str_contains(implode(' ', $n->toMail($customer)->introLines), 'hoàn tiền'));
    }

    public function test_each_status_email_says_what_happened_and_a_mail_failure_does_not_stop_the_update(): void
    {
        $customer = User::factory()->create();
        $this->order->update(['user_id' => $customer->id, 'payment_method' => 'vnpay']);
        $this->order->payment()->create(['amount' => 30000000, 'status' => Payment::STATUS_SUCCESS, 'gateway' => 'vnpay']);
        $mail = fn (string $status) => (new OrderStatusChanged($this->order->fresh()->forceFill(['status' => $status])))->toMail($customer);

        $this->assertStringContainsString('đang được giao', $mail('shipping')->subject);
        $this->assertStringContainsString('đã giao xong', $mail('completed')->subject);
        $this->assertStringContainsString('hoàn tiền', implode(' ', $mail('cancelled')->introLines));

        // The mail server is down: the order still moves on.
        Exceptions::fake();
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]);
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => 'shipping'])->assertSessionHasNoErrors();
        $this->assertSame(Order::STATUS_SHIPPING, $this->order->fresh()->status);
        Exceptions::assertReported(TransportException::class);
    }

    public function test_cancelling_an_order_puts_its_items_back_in_stock_once(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => 'cancelled']);
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => 'cancelled']);

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_moving_an_order_along_does_not_touch_stock(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => 'shipping']);

        $this->assertSame(Order::STATUS_SHIPPING, $this->order->fresh()->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_completed_order_cannot_be_cancelled(): void
    {
        $this->order->update(['status' => Order::STATUS_COMPLETED]);

        $this->actingAs($this->admin)
            ->patch(route('admin.orders.update', $this->order), ['status' => 'cancelled'])
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_COMPLETED, $this->order->fresh()->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_completed_order_cannot_be_cancelled_by_first_moving_it_back(): void
    {
        $this->order->update(['status' => Order::STATUS_COMPLETED]);

        foreach (['pending', 'cancelled'] as $status) {
            $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => $status]);
        }

        $this->assertSame(Order::STATUS_COMPLETED, $this->order->fresh()->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_cancelled_order_cannot_be_reopened(): void
    {
        $this->order->update(['status' => Order::STATUS_CANCELLED]);

        $this->actingAs($this->admin)
            ->patch(route('admin.orders.update', $this->order), ['status' => 'pending'])
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
    }

    public function test_cancelling_an_order_gives_its_coupon_use_back(): void
    {
        $coupon = Coupon::create(['code' => 'GIAM10', 'type' => Coupon::TYPE_PERCENT, 'value' => 10, 'max_uses' => 1, 'used_count' => 1, 'active' => true]);
        $this->order->update(['coupon_code' => 'GIAM10']);

        $this->actingAs($this->admin)->patch(route('admin.orders.update', $this->order), ['status' => 'cancelled']);

        $this->assertSame(0, $coupon->fresh()->used_count);
    }

    public function test_unpaid_vnpay_orders_expire_and_release_what_they_held(): void
    {
        $this->order->update(['payment_method' => 'vnpay', 'coupon_code' => 'GIAM10']);
        $this->order->forceFill(['created_at' => now()->subMinutes(ExpireUnpaidOrders::MINUTES + 1)])->save();
        Payment::create(['order_id' => $this->order->id, 'gateway' => 'vnpay', 'amount' => 30000000, 'status' => Payment::STATUS_PENDING]);
        $coupon = Coupon::create(['code' => 'GIAM10', 'type' => Coupon::TYPE_PERCENT, 'value' => 10, 'used_count' => 1, 'active' => true]);

        // Fresh VNPay order and an old COD order: both must be left alone.
        $fresh = Order::create(['order_code' => 'DHFRESH001', 'total_amount' => 1, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'vnpay']);
        $cod = Order::create(['order_code' => 'DHCOD00001', 'total_amount' => 1, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);
        $cod->forceFill(['created_at' => now()->subDay()])->save();

        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
        $this->assertSame(Payment::STATUS_FAILED, $this->order->payment->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
        $this->assertSame(0, $coupon->fresh()->used_count);
        $this->assertSame(Order::STATUS_PENDING, $fresh->fresh()->status);
        $this->assertSame(Order::STATUS_PENDING, $cod->fresh()->status);
    }

    public function test_a_paid_vnpay_order_moved_back_to_pending_is_not_expired(): void
    {
        $this->order->update(['payment_method' => 'vnpay']);
        $this->order->forceFill(['created_at' => now()->subMinutes(ExpireUnpaidOrders::MINUTES + 1)])->save();
        Payment::create(['order_id' => $this->order->id, 'gateway' => 'vnpay', 'amount' => 30000000, 'status' => Payment::STATUS_SUCCESS]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame(Order::STATUS_PENDING, $this->order->fresh()->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
    }

    public function test_an_order_paid_after_the_expiry_list_was_read_is_left_alone(): void
    {
        $this->order->update(['payment_method' => 'vnpay']);
        $this->order->forceFill(['created_at' => now()->subMinutes(ExpireUnpaidOrders::MINUTES + 1)])->save();

        // VNPay's IPN settles the order right after the command picked it.
        $paid = false;
        DB::listen(function ($query) use (&$paid) {
            if (! $paid && str_starts_with(str_replace(['"', '`'], '', $query->sql), 'select * from orders where status')) {
                $paid = true;
                DB::table('orders')->where('id', $this->order->id)->update(['status' => Order::STATUS_PAID]);
            }
        });

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertTrue($paid);
        $this->assertSame(Order::STATUS_PAID, $this->order->fresh()->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
    }

    public function test_the_order_page_shows_the_delivery_province(): void
    {
        $address = Address::create([
            'recipient_name' => 'Khách', 'phone' => '0900000000', 'address_line' => '1 Lê Lợi', 'province' => 'Thành phố Hà Nội',
        ]);
        $this->order->update(['address_id' => $address->id]);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order))
            ->assertSee('1 Lê Lợi, Thành phố Hà Nội');
    }
}
