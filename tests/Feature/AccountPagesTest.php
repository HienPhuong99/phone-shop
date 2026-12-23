<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_only_the_customers_own_recent_orders(): void
    {
        $customer = User::factory()->create(['name' => 'Khách A']);
        $other = User::factory()->create();

        Order::create(['user_id' => $customer->id, 'order_code' => 'DHMINE0001', 'total_amount' => 1000000, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);
        Order::create(['user_id' => $other->id, 'order_code' => 'DHOTHER001', 'total_amount' => 2000000, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);

        $this->actingAs($customer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Xin chào, Khách A')
            ->assertSee('DHMINE0001')
            ->assertDontSee('DHOTHER001')
            ->assertDontSee("You're logged in!");
    }

    public function test_a_delivered_order_links_each_phone_to_its_review_form(): void
    {
        $customer = User::factory()->create();
        $product = Product::factory()->create([
            'name' => 'iPhone Giao Rồi', 'status' => 'active',
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
        ]);
        $order = Order::create(['user_id' => $customer->id, 'order_code' => 'DHGIAO0001', 'total_amount' => 1000000, 'shipping_fee' => 0, 'status' => Order::STATUS_SHIPPING, 'payment_method' => 'cod']);
        $order->items()->create(['product_id' => $product->id, 'product_name_snapshot' => 'iPhone Giao Rồi', 'variant_label_snapshot' => 'Đen - 128GB', 'price_snapshot' => 1000000, 'quantity' => 1]);
        $link = route('products.show', $product).'#danh-gia';

        $this->actingAs($customer)->get(route('orders.show', $order))->assertDontSee($link, false);

        $order->update(['status' => Order::STATUS_COMPLETED]);
        $this->actingAs($customer)->get(route('orders.show', $order))->assertSee($link, false);

        // The email says so: following it, the form is there.
        $this->actingAs($customer)->get($link)->assertSee('id="danh-gia"', false);

        $this->actingAs($customer)->post(route('reviews.store', $product), ['rating' => 5]);
        $this->actingAs($customer)->get(route('orders.show', $order))->assertDontSee($link, false)->assertSee('Đã đánh giá');
    }

    public function test_a_customer_cannot_open_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $order = Order::create(['user_id' => $owner->id, 'order_code' => 'DHKHAC0001', 'total_amount' => 1000000, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);

        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertForbidden();
    }

    public function test_order_page_thanks_the_customer_only_right_after_checkout(): void
    {
        $customer = User::factory()->create();
        $order = Order::create(['user_id' => $customer->id, 'order_code' => 'DHOLD00001', 'total_amount' => 1000000, 'shipping_fee' => 0, 'status' => Order::STATUS_CANCELLED, 'payment_method' => 'vnpay']);

        $this->actingAs($customer)->get(route('orders.show', $order))
            ->assertOk()
            ->assertDontSee('Đặt hàng thành công')
            ->assertSee('Thanh toán qua VNPay')
            ->assertSee('Tạm tính')
            ->assertSee(route('orders.index'), false);

        $this->actingAs($customer)->withSession(['order_placed' => true])->get(route('orders.show', $order))
            ->assertSee('Đặt hàng thành công');
    }

    public function test_sign_in_page_is_in_vietnamese_and_links_to_sign_up(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Đăng nhập')
            ->assertSee(route('register'))
            ->assertDontSee('fonts.bunny.net');
    }

    public function test_validation_messages_name_fields_in_vietnamese(): void
    {
        $this->from(route('register'))
            ->post(route('register'), ['name' => '', 'email' => 'not-an-email', 'password' => 'x', 'password_confirmation' => 'y'])
            ->assertSessionHasErrors(['name' => 'Tên không được bỏ trống.']);
    }

    public function test_no_request_data_can_make_an_account_admin(): void
    {
        $this->assertFalse(User::create(['name' => 'X', 'email' => 'x@test.com', 'password' => 'password', 'is_admin' => true])->fresh()->is_admin);

        $user = User::factory()->create();
        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Y', 'email' => $user->email, 'is_admin' => 1]);
        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_saving_the_profile_shows_a_message_not_a_status_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->followingRedirects()
            ->patch(route('profile.update'), ['name' => 'Khách Mới', 'email' => $user->email])
            ->assertSee('Đã lưu.')
            ->assertDontSee('profile-updated');

        $this->actingAs($user)->followingRedirects()
            ->put(route('password.update'), ['current_password' => 'password', 'password' => 'mat-khau-moi-123', 'password_confirmation' => 'mat-khau-moi-123'])
            ->assertDontSee('password-updated');
    }

    public function test_account_emails_have_vietnamese_subjects(): void
    {
        $user = User::factory()->create();

        $this->assertSame('Đặt lại mật khẩu', (new ResetPassword('token'))->toMail($user)->subject);
        $this->assertSame('Xác minh địa chỉ email', (new VerifyEmail)->toMail($user)->subject);
    }

    public function test_password_guesses_are_limited_across_every_form_that_asks_for_it(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($user)->post('/confirm-password', ['password' => 'sai-'.$i])->assertSessionHasErrors('password');
            $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'sai-'.$i]);
        }

        // Six wrong guesses spread over two forms: the third form is now closed too.
        $this->actingAs($user)->put(route('password.update'), ['current_password' => 'password', 'password' => 'moi-12345678', 'password_confirmation' => 'moi-12345678'])
            ->assertStatus(429);
        $this->assertNotNull($user->fresh());
    }

    public function test_reset_link_requests_are_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('password.email'), ['email' => "nguoi{$i}@test.com"])->assertStatus(302);
        }

        $this->post(route('password.email'), ['email' => 'nguoi7@test.com'])->assertStatus(429);
    }

    public function test_calculator_fields_are_labelled(): void
    {
        $this->get(route('pages.trade-in'))
            ->assertSee('<label for="tradein-product"', false)->assertSee('id="tradein-product"', false)
            ->assertSee('name="tradein-condition"', false);
        config(['shop.installment' => true]);
        $this->get(route('pages.installment'))
            ->assertSee('<label for="installment-price"', false)->assertSee('id="installment-price"', false);
    }
}
