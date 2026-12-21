<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);
        $this->regularUser = User::create(['name' => 'User', 'email' => 'user@test.com', 'password' => 'password']);
    }

    private function createCustomer(string $name, string $email, ?string $phone = null): User
    {
        return User::create(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => 'password']);
    }

    private function createOrder(User $user, int $total, string $status, ?string $code = null): Order
    {
        return Order::create([
            'user_id' => $user->id,
            'order_code' => $code ?? 'ORD-'.uniqid(),
            'total_amount' => $total,
            'payment_method' => 'cod',
            'status' => $status,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/customers')->assertRedirect('/login');
    }

    public function test_non_admin_cannot_access_customers(): void
    {
        $this->actingAs($this->regularUser)->get('/admin/customers')->assertForbidden();
    }

    public function test_index_lists_customers_and_excludes_admins(): void
    {
        $this->createCustomer('Khach Hang Mot', 'khach1@test.com');
        User::forceCreate(['name' => 'Quan Tri Khac', 'email' => 'otheradmin@test.com', 'password' => 'password', 'is_admin' => true]);

        $this->actingAs($this->admin)->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Khach Hang Mot')
            ->assertSee('khach1@test.com')
            ->assertDontSee('otheradmin@test.com');
    }

    public function test_total_spent_excludes_cancelled_orders(): void
    {
        $customer = $this->createCustomer('Khach Mua Nhieu', 'nhieu@test.com');
        $this->createOrder($customer, 25000000, Order::STATUS_COMPLETED);
        $this->createOrder($customer, 10000000, Order::STATUS_CANCELLED);

        $this->actingAs($this->admin)->get(route('admin.customers.index'))
            ->assertSee('25.000.000đ')
            ->assertDontSee('35.000.000đ');
    }

    public function test_search_matches_name_email_or_phone(): void
    {
        $this->createCustomer('Nguyen Van A', 'a@test.com', '0901111111');
        $this->createCustomer('Tran Thi B', 'b@test.com', '0902222222');

        $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => '0902222']))
            ->assertSee('Tran Thi B')
            ->assertDontSee('Nguyen Van A');

        $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => 'a@test']))
            ->assertSee('Nguyen Van A')
            ->assertDontSee('Tran Thi B');

        $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => 'Tran Thi']))
            ->assertSee('Tran Thi B')
            ->assertDontSee('Nguyen Van A');

        // "%" is searched as text, not "everyone".
        $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => '%']))
            ->assertDontSee('Tran Thi B')
            ->assertDontSee('Nguyen Van A');
    }

    public function test_show_displays_orders_and_reviews(): void
    {
        $customer = $this->createCustomer('Khach Chi Tiet', 'chitiet@test.com');
        $this->createOrder($customer, 5000000, Order::STATUS_COMPLETED, 'ORD-CHITIET-1');

        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone Series', 'slug' => 'iphone-series'])->id,
            'name' => 'iPhone Chi Tiet', 'slug' => 'iphone-chi-tiet', 'base_price' => 5000000, 'status' => 'active',
        ]);
        Review::create(['product_id' => $product->id, 'user_id' => $customer->id, 'rating' => 5, 'content' => 'Danh gia cua khach chi tiet']);

        $this->actingAs($this->admin)->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Khach Chi Tiet')
            ->assertSee('chitiet@test.com')
            ->assertSee('ORD-CHITIET-1')
            ->assertSee('Danh gia cua khach chi tiet');
    }

    public function test_show_returns_404_for_an_admin_user(): void
    {
        $this->actingAs($this->admin)->get(route('admin.customers.show', $this->admin))->assertNotFound();
    }

    public function test_a_customer_is_found_by_their_number_however_it_was_typed(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        User::factory()->create(['name' => 'Chị Lan', 'phone' => '0912 345 678']);
        User::factory()->create(['name' => 'Anh Hùng', 'phone' => '+84 987 654 321']);

        foreach (['0912345678' => 'Chị Lan', '+84912345678' => 'Chị Lan', '0987.654.321' => 'Anh Hùng', '987654' => 'Anh Hùng'] as $term => $name) {
            $this->actingAs($admin)->get(route('admin.customers.index', ['q' => $term]))->assertSee($name);
        }

        $this->actingAs($admin)->get(route('admin.customers.index', ['q' => '0912345678']))->assertDontSee('Anh Hùng');
    }
}
