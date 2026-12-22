<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuestCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 15000000, 'status' => 'active',
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $product->id, 'color' => 'Đen', 'storage' => '128GB',
            'price' => 15000000, 'sku' => 'SKU-TEST-0001', 'stock_quantity' => 5,
        ]);
    }

    /**
     * Simulates the guest cart a real browser session would already have —
     * CartController@store builds this the same way via CartService.
     */
    private function guestAddToCart(int $quantity = 1): void
    {
        $sessionId = (string) Str::uuid();
        $cart = Cart::create(['session_id' => $sessionId]);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => $quantity]);
        $this->withSession(['cart_session_id' => $sessionId]);
    }

    /**
     * @return array<string, string>
     */
    private function shippingDetails(): array
    {
        return [
            'recipient_name' => 'Khách Vãng Lai',
            'phone' => '0911222333',
            'address_line' => '45 Nguyễn Trãi',
            'province' => 'Thành phố Hồ Chí Minh',
            'payment_method' => 'cod',
        ];
    }

    public function test_looking_at_the_cart_or_checkout_stores_no_cart_until_something_is_added(): void
    {
        $this->get(route('cart.index'))->assertOk();
        $this->followingRedirects()->get(route('checkout.index'))
            ->assertSee('Hãy thêm sản phẩm vào giỏ trước khi thanh toán.')
            ->assertSeeTextInOrder(['Giỏ hàng của bạn đang trống.']);
        $this->post(route('cart.coupon.apply'), ['code' => 'KHONGCO']);
        $this->assertDatabaseCount('carts', 0);

        $this->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 1])->assertSessionHas('status');
        $this->get(route('cart.index'))->assertSee($this->variant->product->name);
        $this->assertDatabaseCount('carts', 1);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_a_hidden_product_cannot_be_added_to_the_cart(): void
    {
        $this->variant->product->update(['status' => 'inactive']);

        $this->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_adding_more_than_is_left_says_what_the_cart_already_holds(): void
    {
        $this->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 5])->assertSessionHas('status');
        $this->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertSessionHas('error', 'Chỉ còn 5 sản phẩm trong kho, giỏ hàng của bạn đã có 5.');

        $this->variant->update(['stock_quantity' => 0]);
        $this->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertSessionHas('error', 'Phiên bản này đã hết hàng.');
    }

    public function test_cart_warns_about_items_that_can_no_longer_be_bought(): void
    {
        $this->guestAddToCart(2);

        $this->variant->update(['stock_quantity' => 1]);
        $this->get(route('cart.index'))->assertOk()->assertSee('Chỉ còn 1 sản phẩm');

        $this->variant->update(['stock_quantity' => 0]);
        $this->get(route('cart.index'))->assertSee('Đã hết hàng');

        $this->variant->product->update(['status' => 'inactive']);
        $this->get(route('cart.index'))->assertSee('Sản phẩm đã ngừng bán')
            // ...and no link to its page, which is now a 404.
            ->assertDontSee('href="'.route('products.show', $this->variant->product->slug).'"', false);
    }

    public function test_checkout_refuses_a_product_hidden_after_it_went_into_the_cart(): void
    {
        $this->guestAddToCart();
        $this->variant->product->update(['status' => 'inactive']);

        $this->from('/thanh-toan')
            ->post('/thanh-toan', ['payment_method' => 'vnpay'] + $this->shippingDetails())
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseCount('orders', 0);
        // The failed order must not leave its new address behind.
        $this->assertDatabaseCount('addresses', 0);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);

        // Back on the form, the customer's choices are still there.
        $this->variant->product->update(['status' => 'active']);
        $this->get('/thanh-toan')
            ->assertOk()
            ->assertSee("paymentMethod: 'vnpay'", false)
            ->assertSee("newProvince: 'Thành phố Hồ Chí Minh'", false);
    }

    public function test_vnpay_is_neither_offered_nor_accepted_until_it_is_configured(): void
    {
        config(['vnpay.hash_secret' => null]);
        $this->guestAddToCart();

        $this->get('/thanh-toan')->assertOk()->assertDontSee('Thanh toán qua VNPay');
        $this->from('/thanh-toan')
            ->post('/thanh-toan', ['payment_method' => 'vnpay'] + $this->shippingDetails())
            ->assertSessionHasErrors('payment_method');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_typing_in_the_search_box_does_not_use_up_the_checkout_limit(): void
    {
        $this->guestAddToCart();

        // Each keystroke asks for suggestions; that budget is separate from checkout's.
        for ($i = 0; $i < 15; $i++) {
            $this->get(route('search.suggest', ['q' => 'iph']))->assertOk();
        }

        $this->post('/thanh-toan', $this->shippingDetails())->assertRedirect();
        $this->assertSame(1, Order::count());
    }

    public function test_the_order_button_uses_the_shared_submit_lock_that_lets_go_again(): void
    {
        $view = file_get_contents(resource_path('views/checkout/index.blade.php'));

        // Its own Alpine lock never released: stopping a slow load left "Đặt hàng" dead until a refresh.
        $this->assertStringContainsString('data-busy-label="Đang đặt hàng…"', $view);
        $this->assertStringNotContainsString('sending', $view);
    }

    public function test_guest_can_complete_a_cod_order_without_an_account(): void
    {
        $this->guestAddToCart();

        $response = $this->post('/thanh-toan', [
            'recipient_name' => 'Khách Vãng Lai',
            'phone' => '0911222333',
            'address_line' => '45 Nguyễn Trãi',
            'province' => 'Thành phố Hồ Chí Minh',
            'payment_method' => 'cod',
        ]);

        $order = Order::first();

        $this->assertNotNull($order);
        $this->assertNull($order->user_id);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        // Redirected to the signed one-time confirmation link, not the
        // auth-only "my orders" page a guest could never reach.
        $response->assertRedirectToSignedRoute('orders.guest-show', ['order' => $order->id]);
    }

    public function test_guest_cannot_reuse_a_saved_address_id(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'password']);
        $address = $owner->addresses()->create([
            'recipient_name' => 'Owner', 'phone' => '0900000000', 'address_line' => 'X', 'province' => 'Thành phố Hà Nội',
        ]);

        $this->guestAddToCart();

        $response = $this->post('/thanh-toan', [
            'address_id' => $address->id,
            'payment_method' => 'cod',
        ]);

        $response->assertForbidden();
    }

    public function test_guest_order_confirmation_requires_a_valid_signature(): void
    {
        $this->guestAddToCart();

        $this->post('/thanh-toan', [
            'recipient_name' => 'Khách Vãng Lai',
            'phone' => '0911222333',
            'address_line' => '45 Nguyễn Trãi',
            'province' => 'Thành phố Hồ Chí Minh',
            'payment_method' => 'cod',
        ]);

        $order = Order::first();

        // A guessed URL without the signature query param shows nothing; it
        // goes to the lookup form, which asks for the phone number.
        $response = $this->get(route('orders.guest-show', ['order' => $order->id]));

        $response->assertRedirect(route('orders.lookup'));
    }

    public function test_guest_order_confirmation_shows_the_order_with_a_valid_signature(): void
    {
        $this->guestAddToCart();

        $this->post('/thanh-toan', [
            'recipient_name' => 'Khách Vãng Lai',
            'phone' => '0911222333',
            'address_line' => '45 Nguyễn Trãi',
            'province' => 'Thành phố Hồ Chí Minh',
            'payment_method' => 'cod',
        ]);

        $order = Order::first();
        $signedUrl = URL::signedRoute('orders.guest-show', ['order' => $order->id]);

        $response = $this->get($signedUrl);

        $response->assertOk();
        $response->assertSee($order->order_code);
        // Name, phone and address: on a shared phone, Back must not bring it back from cache.
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // The link checkout hands out lapses after 30 days.
        $guestUrl = $order->guestUrl();
        $this->get($guestUrl)->assertOk();
        // Shared through Facebook or Zalo, the link comes back with a tracker on it.
        $this->get($guestUrl.'&fbclid=IwAR0x&utm_source=zalo')->assertOk();
        $this->get($guestUrl.'&extra=1')->assertRedirect(route('orders.lookup'));
        $this->travel(31)->days();
        $this->get($guestUrl)->assertRedirect(route('orders.lookup'));
    }

    public function test_a_logged_in_user_still_gets_the_normal_order_confirmation(): void
    {
        $user = User::create(['name' => 'Buyer', 'email' => 'buyer@example.com', 'password' => 'password']);
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);

        $response = $this->actingAs($user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer',
            'phone' => '0900000000',
            'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
        ]);

        $order = Order::first();

        $this->assertSame($user->id, $order->user_id);
        $response->assertRedirect(route('orders.show', $order));
    }

    public function test_old_guest_carts_are_pruned_but_customer_carts_are_kept(): void
    {
        $user = User::factory()->create();
        $old = Cart::create(['session_id' => 'old-guest']);
        $old->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $recent = Cart::create(['session_id' => 'recent-guest']);
        $customer = Cart::create(['user_id' => $user->id]);
        Cart::whereKey([$old->id, $customer->id])->update(['updated_at' => now()->subDays(8)]);

        $this->artisan('model:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertModelExists($recent);
        $this->assertModelExists($customer);
    }

    public function test_a_guest_cart_made_long_ago_but_used_today_is_kept(): void
    {
        $cart = Cart::create(['session_id' => 'long-shopper']);
        Cart::whereKey($cart->id)->update(['updated_at' => now()->subDays(8)]);

        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->artisan('model:prune')->assertSuccessful();

        $this->assertModelExists($cart);
    }

    public function test_the_guest_order_page_is_kept_out_of_search_engines(): void
    {
        $this->guestAddToCart();
        $this->post('/thanh-toan', $this->shippingDetails());

        $this->get(Order::first()->guestUrl())->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_missing_shipping_fields_are_named_in_plain_vietnamese(): void
    {
        $this->guestAddToCart();

        $response = $this->from('/thanh-toan')->post('/thanh-toan', ['payment_method' => 'cod']);

        $response->assertSessionHasErrors([
            'recipient_name' => 'Vui lòng nhập họ tên người nhận.',
            'phone' => 'Vui lòng nhập số điện thoại.',
            'address_line' => 'Vui lòng nhập địa chỉ giao hàng.',
        ]);
        $this->assertStringNotContainsString('address id', implode(' ', session('errors')->all()));
    }

    public function test_checkout_rejects_a_phone_that_is_not_a_phone_and_stores_one_spelling(): void
    {
        $this->guestAddToCart();

        $this->from('/thanh-toan')->post('/thanh-toan', array_merge($this->shippingDetails(), ['phone' => 'abc']))
            ->assertSessionHasErrors(['phone' => 'Số điện thoại không hợp lệ, ví dụ 0912 345 678.']);
        $this->assertSame(0, Order::count());

        $this->post('/thanh-toan', array_merge($this->shippingDetails(), ['phone' => '+84 912.345.678']));
        $this->assertSame('0912345678', Order::sole()->address->phone);
    }

    public function test_a_guest_link_minted_later_still_expires_thirty_days_after_the_order(): void
    {
        $this->guestAddToCart();
        $this->post('/thanh-toan', $this->shippingDetails());
        $order = Order::sole();

        $this->travel(31)->days();

        // e.g. reopening the VNPay result page, which mints a fresh link each visit
        $this->get($order->guestUrl())->assertRedirect(route('orders.lookup'));
    }
}
