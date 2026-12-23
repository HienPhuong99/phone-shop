<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'is_admin' => true,
        ]);

        $this->regularUser = User::create([
            'name' => 'User',
            'email' => 'user@test.com',
            'password' => 'password',
        ]);
    }

    public function test_the_keep_alive_ping_answers_only_admins_and_the_layout_uses_it(): void
    {
        $this->actingAs($this->admin)->get(route('admin.keep-alive'))->assertNoContent();
        $this->actingAs($this->regularUser)->get(route('admin.keep-alive'))->assertRedirect();
        $this->actingAs($this->admin)->get('/admin')->assertSee('admin\\/keep-alive', false);
    }

    public function test_admin_can_view_dashboard_with_empty_widgets(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin');

        $response->assertOk();
        $response->assertSee('+ Thêm sản phẩm');
        $response->assertSee('+ Thêm dòng sản phẩm');
        $response->assertSee('Đơn chờ xử lý');
        $response->assertSee('Đơn hàng gần đây');
        $response->assertSee('Chưa có đơn hàng nào.');
        $response->assertSee('Cảnh báo sắp hết hàng');
        $response->assertSee('Không có biến thể nào sắp hết hàng.');
        $response->assertSee('Sản phẩm bán chạy tháng này');
        $response->assertSee('Chưa có dữ liệu bán hàng tháng này.');
    }

    public function test_admin_dashboard_displays_recent_orders_low_stock_and_top_products(): void
    {
        $category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $series = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);

        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'series_id' => $series->id,
            'name' => 'iPhone 15 Pro',
            'slug' => 'iphone-15-pro',
            'base_price' => 28000000,
            'status' => 'active',
        ]);

        $lowStockVariant = ProductVariant::create([
            'product_id' => $product->id,
            'color' => 'Titan Tự Nhiên',
            'storage' => '128GB',
            'price' => 28000000,
            'sku' => 'IP15P-128-NAT',
            'stock_quantity' => 2,
        ]);

        $order = Order::create([
            'user_id' => $this->regularUser->id,
            'order_code' => 'ORD-2026-TEST',
            'total_amount' => 28000000,
            'shipping_fee' => 0,
            'status' => Order::STATUS_PAID,
            'payment_method' => 'cod',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'variant_id' => $lowStockVariant->id,
            'product_name_snapshot' => 'iPhone 15 Pro',
            'variant_label_snapshot' => 'Titan Tự Nhiên - 128GB',
            'price_snapshot' => 28000000,
            'quantity' => 3,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin');

        $response->assertOk();
        $response->assertSee('ORD-2026-TEST');
        $response->assertSee('iPhone 15 Pro');
        $response->assertSee('Titan Tự Nhiên - 128GB');
        $response->assertSee('Còn 2');
        $response->assertSee('3');
        $response->assertSee('đã bán');
    }

    public function test_revenue_keeps_a_paid_online_order_while_it_ships_but_not_cod_until_delivered(): void
    {
        $make = fn (string $code, string $status, string $method, int $amount) => Order::create([
            'order_code' => $code, 'total_amount' => $amount, 'shipping_fee' => 0, 'status' => $status, 'payment_method' => $method,
        ]);

        $vnpayShipping = $make('DHREV00001', Order::STATUS_SHIPPING, 'vnpay', 1000000);
        Payment::create(['order_id' => $vnpayShipping->id, 'gateway' => 'vnpay', 'amount' => 1000000, 'status' => Payment::STATUS_SUCCESS]);
        $make('DHREV00002', Order::STATUS_SHIPPING, 'cod', 2000000);
        $make('DHREV00003', Order::STATUS_COMPLETED, 'cod', 4000000);
        $make('DHREV00004', Order::STATUS_CANCELLED, 'cod', 8000000);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('totalRevenue', fn ($total) => (float) $total === 5000000.0);
    }

    public function test_the_week_chart_today_and_month_figures_count_the_right_days(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(15, 0));
        $make = function (string $code, int $amount, string $at) {
            $order = Order::create(['order_code' => $code, 'total_amount' => $amount, 'shipping_fee' => 0, 'status' => Order::STATUS_COMPLETED, 'payment_method' => 'cod']);
            $order->forceFill(['created_at' => $at])->save();
        };

        $make('DHDAY00001', 100, '2026-12-10 00:00:00');
        $make('DHDAY00002', 200, '2026-12-10 14:59:00');
        $make('DHDAY00003', 400, '2026-12-08 23:59:59');
        $make('DHDAY00004', 800, '2026-12-01 08:00:00');
        $make('DHDAY00005', 1600, '2026-11-30 23:59:59');

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertViewHas('chartLabels', fn ($labels) => $labels->all() === ['04/12', '05/12', '06/12', '07/12', '08/12', '09/12', '10/12'])
            ->assertViewHas('chartValues', fn ($values) => $values->all() === [0.0, 0.0, 0.0, 0.0, 400.0, 0.0, 300.0])
            ->assertViewHas('ordersToday', 2)
            ->assertViewHas('revenueThisMonth', fn ($sum) => (float) $sum === 1500.0);
    }

    public function test_the_live_site_lists_settings_still_at_their_sample_value(): void
    {
        $this->app['env'] = 'production';
        config(['shop.phone' => '0900 300 300', 'mail.default' => 'log', 'vnpay.tmn_code' => '', 'app.url' => 'http://localhost', 'app.debug' => true, 'session.secure' => null, 'shop.email' => 'hotro@phuonghihi.example', 'mail.from.address' => 'hello@example.com']);
        $this->admin->forceFill(['email' => 'admin@phoneshop.test'])->save();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertSee('Cài đặt còn để mặc định')
            ->assertSee('SHOP_PHONE')
            ->assertSee('MAIL_MAILER=log')
            ->assertSee('VNPAY_TMN_CODE')
            ->assertSee('APP_URL vẫn là localhost')
            ->assertSee('APP_DEBUG=false')
            ->assertSee('SESSION_SECURE_COOKIE=true')
            ->assertSee('SHOP_EMAIL')
            ->assertSee('MAIL_FROM_ADDRESS')
            ->assertSee('Tài khoản quản trị này vẫn dùng email mẫu')
            ->assertDontSee('VNPay đang ở chế độ thử');

        config(['vnpay.tmn_code' => 'REAL', 'vnpay.url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html']);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('VNPay đang ở chế độ thử');

        config(['shop.phone' => '028 1234 5678', 'mail.default' => 'smtp', 'vnpay.url' => 'https://pay.vnpay.vn/vpcpay.html', 'app.url' => 'https://shop.vn', 'app.debug' => false, 'session.secure' => true, 'shop.email' => 'lienhe@shop.vn', 'mail.from.address' => 'donhang@shop.vn']);
        $this->admin->forceFill(['email' => 'chu@shop.vn'])->save();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertDontSee('Cài đặt còn để mặc định');
    }

    public function test_the_low_stock_list_skips_hidden_phones(): void
    {
        $make = fn (string $name, string $status) => Product::create([
            'category_id' => Category::firstOrCreate(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::firstOrCreate(['name' => 'iPhone', 'slug' => 'iphone'])->id,
            'name' => $name, 'slug' => $name, 'base_price' => 1000, 'status' => $status,
        ])->variants()->create(['color' => 'Đen', 'storage' => '64GB', 'price' => 1000, 'sku' => $name, 'stock_quantity' => 0]);
        $make('may-an', 'inactive');
        $make('may-ban', 'active');

        $this->actingAs($this->admin)->get('/admin')->assertSee('may-ban')->assertDontSee('may-an');
    }
}
