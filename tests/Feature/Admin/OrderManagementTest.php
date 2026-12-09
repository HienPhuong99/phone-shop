<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);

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

    public function test_a_cancelled_order_cannot_be_reopened(): void
    {
        $this->order->update(['status' => Order::STATUS_CANCELLED]);

        $this->actingAs($this->admin)
            ->patch(route('admin.orders.update', $this->order), ['status' => 'pending'])
            ->assertSessionHas('error');

        $this->assertSame(Order::STATUS_CANCELLED, $this->order->fresh()->status);
    }
}
