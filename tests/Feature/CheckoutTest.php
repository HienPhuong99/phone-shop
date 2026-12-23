<?php

namespace Tests\Feature;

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
use App\Notifications\OrderPlaced;
use App\Services\VnpayService;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'password' => 'password',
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
            'sku' => 'SKU-TEST-0001',
            'stock_quantity' => 5,
        ]);
    }

    private function addToCart(int $quantity = 1): Cart
    {
        $cart = Cart::create(['user_id' => $this->user->id]);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => $quantity]);

        return $cart;
    }

    public function test_typing_the_same_address_again_does_not_save_a_second_copy(): void
    {
        $form = ['recipient_name' => 'Buyer', 'phone' => '0912 345 678', 'address_line' => '1 Le Loi', 'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod'];

        $cart = $this->addToCart();
        $this->actingAs($this->user)->post('/thanh-toan', $form);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->actingAs($this->user)->post('/thanh-toan', ['phone' => '0912345678'] + $form);

        $this->assertSame(2, Order::count());
        $this->assertSame(1, $this->user->addresses()->count());
        $this->assertSame(1, Order::distinct()->count('address_id'));
    }

    public function test_guest_can_access_checkout_page_without_logging_in(): void
    {
        $cart = Cart::create(['session_id' => (string) Str::uuid()]);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->withSession(['cart_session_id' => $cart->session_id]);

        $response = $this->get('/thanh-toan');

        $response->assertOk()->assertSee('shippingFee: 0,', false);
    }

    public function test_checkout_with_empty_cart_redirects_to_cart(): void
    {
        Cart::create(['user_id' => $this->user->id]);

        $response = $this->actingAs($this->user)->get('/thanh-toan');

        $response->assertRedirect(route('cart.index'));
    }

    public function test_a_cart_with_a_line_that_cannot_be_bought_goes_back_to_the_cart_before_the_form(): void
    {
        $this->actingAs($this->user)->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 2]);
        $this->actingAs($this->user)->get('/thanh-toan')->assertOk();

        $this->variant->update(['stock_quantity' => 1]);
        $this->actingAs($this->user)->get('/thanh-toan')->assertRedirect(route('cart.index'))->assertSessionHas('error');

        $this->variant->update(['stock_quantity' => 5]);
        $this->variant->product->update(['status' => 'inactive']);
        $this->actingAs($this->user)->get('/thanh-toan')->assertRedirect(route('cart.index'))->assertSessionHas('error');
    }

    public function test_cod_checkout_creates_order_and_decrements_stock(): void
    {
        $this->addToCart(2);

        $response = $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer',
            'phone' => '0900000000',
            'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
        ]);

        $order = Order::first();

        $response->assertRedirect(route('orders.show', $order));
        $this->assertNotNull($order);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame(1, $order->items()->count());
        $this->assertSame(2, $order->items()->first()->quantity);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
        $this->assertSame(0, $this->user->carts()->first()->items()->count());

        // Snapshots must be captured, not live references.
        $this->assertSame('iPhone Test', $order->items()->first()->product_name_snapshot);
        $this->assertSame('Đen - 128GB', $order->items()->first()->variant_label_snapshot);
    }

    public function test_a_vnpay_checkout_sends_the_customer_to_a_signed_payment_page_for_the_exact_total(): void
    {
        $this->addToCart(2);

        $response = $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'vnpay',
        ]);

        $order = Order::firstOrFail();
        $target = $response->headers->get('Location');
        parse_str((string) parse_url($target, PHP_URL_QUERY), $params);

        $this->assertStringStartsWith(config('vnpay.url'), $target);
        $this->assertSame($order->order_code, $params['vnp_TxnRef']);
        $this->assertSame((string) round((float) $order->total_amount * 100), $params['vnp_Amount']);
        $this->assertTrue(app(VnpayService::class)->isValidSignature($params));
        $this->assertSame(Payment::STATUS_PENDING, $order->payment->status);
        $this->assertSame(3, $this->variant->fresh()->stock_quantity);
        $this->assertSame(0, $this->user->carts()->first()->items()->count());
    }

    public function test_a_cash_on_delivery_order_is_confirmed_by_email(): void
    {
        Notification::fake();
        $this->addToCart();

        $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod',
        ]);

        $order = Order::firstOrFail();
        Notification::assertSentTo($this->user, OrderPlaced::class, function (OrderPlaced $mail) use ($order) {
            $text = implode(' ', $mail->toMail($this->user)->introLines);

            return $mail->order->is($order) && str_contains($text, 'iPhone Test') && str_contains($text, $order->order_code);
        });
    }

    public function test_a_mail_server_failure_does_not_fail_the_order(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('SMTP down'));
        $this->addToCart();

        $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod',
        ])->assertRedirect(route('orders.show', Order::firstOrFail()));
    }

    public function test_checkout_fails_when_stock_is_insufficient_and_does_not_touch_stock_or_create_order(): void
    {
        $this->addToCart(999);

        $response = $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer',
            'phone' => '0900000000',
            'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
        ]);

        $response->assertSessionHasErrors('quantity');
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_total_amount_is_computed_server_side_from_variant_price_not_client_input(): void
    {
        $this->addToCart(1);

        // A malicious client cannot inject total_amount or price overrides — the
        // checkout form never accepts them, so this simply proves the field is ignored.
        $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer',
            'phone' => '0900000000',
            'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
            'total_amount' => 1,
        ]);

        $order = Order::first();

        // 20.000.000đ variant price, free shipping.
        $this->assertEquals(20000000, $order->total_amount);
    }

    public function test_a_second_submit_of_the_same_cart_does_not_place_a_second_order(): void
    {
        $cart = $this->addToCart(2);

        // An earlier submit of this cart (double click, browser retry) commits its
        // order and empties the cart after this request first looked at the cart.
        $raced = false;
        Event::listen(TransactionBeginning::class, function () use (&$raced, $cart) {
            if (! $raced) {
                $raced = true;
                $cart->items()->delete();
            }
        });

        $response = $this->actingAs($this->user)->post('/thanh-toan', [
            'recipient_name' => 'Buyer',
            'phone' => '0900000000',
            'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội',
            'payment_method' => 'cod',
        ]);

        $response->assertRedirect(route('cart.index')); // no earlier order of this customer to point to
        $this->assertSame(0, Order::count());
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
        $this->assertSame(0, $this->user->addresses()->count());
    }

    public function test_two_adds_at_once_share_one_cart(): void
    {
        // Another add for this user creates the cart right after this request
        // looked for it and found none.
        $raced = false;
        DB::listen(function ($query) use (&$raced) {
            if (! $raced && str_starts_with($query->sql, 'select') && preg_match('/["`]carts["`]/', $query->sql)) {
                $raced = true;
                Cart::create(['user_id' => $this->user->id]);
            }
        });

        $this->actingAs($this->user)
            ->post('/gio-hang', ['variant_id' => $this->variant->id, 'quantity' => 1])
            ->assertSessionHas('status', 'Đã thêm vào giỏ hàng.');

        $this->assertTrue($raced);
        $this->assertSame(1, Cart::where('user_id', $this->user->id)->count());
        $this->assertSame(1, (int) Cart::firstWhere('user_id', $this->user->id)->items()->sum('quantity'));
    }

    public function test_adding_to_the_cart_locks_the_cart_before_the_phone_as_checkout_does(): void
    {
        $this->addToCart(1);
        $outside = DB::transactionLevel();
        $inside = [];
        DB::listen(function ($query) use ($outside, &$inside) {
            if (DB::transactionLevel() > $outside) {
                $inside[] = $query->sql;
            }
        });

        $this->actingAs($this->user)->post('/gio-hang', ['variant_id' => $this->variant->id, 'quantity' => 1]);

        // The opposite order deadlocks on MySQL when the same customer is ordering in another tab.
        $this->assertMatchesRegularExpression('/from ["`]carts["`]/', $inside[0]);
        $this->assertMatchesRegularExpression('/from ["`]product_variants["`]/', $inside[1]);
    }

    public function test_merging_the_guest_cart_at_login_moves_lines_only_under_a_lock(): void
    {
        $this->post('/gio-hang', ['variant_id' => $this->variant->id, 'quantity' => 1]);

        $outside = DB::transactionLevel();
        $inside = [];
        DB::listen(function ($query) use ($outside, &$inside) {
            $moves = preg_match('/^(update|delete from) ["`]cart_items/', $query->sql);

            if (DB::transactionLevel() > $outside) {
                if (str_starts_with($query->sql, 'select')) {
                    $inside[] = $query->sql;
                }
            } elseif ($moves) {
                $this->fail('Cart line moved outside the lock: two logins at once lose it.');
            }
        });

        $this->post('/login', ['email' => $this->user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($this->user);
        $this->assertMatchesRegularExpression('/^select .* from ["`]carts["`]/', $inside[0]);
        $this->assertSame(1, (int) Cart::firstWhere('user_id', $this->user->id)->items()->sum('quantity'));
    }

    public function test_a_cart_cannot_hold_two_rows_for_the_same_phone(): void
    {
        $cart = $this->addToCart(1);

        $this->expectException(UniqueConstraintViolationException::class);
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
    }

    public function test_the_unique_cart_migration_merges_existing_duplicates(): void
    {
        $migration = require database_path('migrations/2026_12_12_163055_add_unique_keys_to_carts_and_cart_items.php');
        $migration->down();

        $first = Cart::create(['user_id' => $this->user->id]);
        $second = Cart::create(['user_id' => $this->user->id]);
        $first->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $second->items()->create(['variant_id' => $this->variant->id, 'quantity' => 2]);

        $migration->up();

        $this->assertSame([$first->id], Cart::where('user_id', $this->user->id)->pluck('id')->all());
        $this->assertSame([3], $first->items()->pluck('quantity')->all());
    }

    private function fingerprintFromCheckoutPage(): string
    {
        preg_match('/name="cart_fingerprint" value="([^"]+)"/', $this->actingAs($this->user)->get('/thanh-toan')->getContent(), $m);

        return $m[1];
    }

    public function test_a_price_raised_after_the_checkout_page_loaded_stops_the_order(): void
    {
        $this->addToCart(1);
        $fingerprint = $this->fingerprintFromCheckoutPage();

        $this->variant->update(['price' => 25000000]);

        $this->actingAs($this->user)->from('/thanh-toan')->post('/thanh-toan', [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod', 'cart_fingerprint' => $fingerprint,
        ])->assertRedirect('/thanh-toan')->assertSessionHasErrors('cart');

        $this->assertSame(0, Order::count());
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
    }

    public function test_a_line_removed_after_the_checkout_page_loaded_stops_the_order(): void
    {
        $cart = $this->addToCart(1);
        $other = $this->variant->replicate()->fill(['color' => 'Trắng', 'sku' => 'SKU-TEST-0002']);
        $other->save();
        $cart->items()->create(['variant_id' => $other->id, 'quantity' => 1]);
        $fingerprint = $this->fingerprintFromCheckoutPage();

        $other->delete(); // the admin deletes it; its cart line cascades away

        $this->actingAs($this->user)->from('/thanh-toan')->post('/thanh-toan', [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod', 'cart_fingerprint' => $fingerprint,
        ])->assertSessionHasErrors('cart');

        $this->assertSame(0, Order::count());
    }

    public function test_a_guest_cart_moves_whole_into_an_account_that_had_no_cart(): void
    {
        $guest = Cart::create(['session_id' => 'guest-session-2']);
        $guest->items()->create(['variant_id' => $this->variant->id, 'quantity' => 2]);

        $this->withSession(['cart_session_id' => 'guest-session-2'])
            ->post('/login', ['email' => $this->user->email, 'password' => 'password'])
            ->assertSessionMissing('status');

        $this->assertSame([2], Cart::firstWhere('user_id', $this->user->id)->items()->pluck('quantity')->all());
        $this->assertNull(Cart::find($guest->id));
    }

    public function test_adding_more_of_a_phone_already_in_the_cart_adds_up_and_never_past_the_stock(): void
    {
        $this->addToCart(2); // stock is 5

        $this->actingAs($this->user)->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 2]);
        $this->assertSame([4], $this->user->carts()->first()->items()->pluck('quantity')->all());

        $this->actingAs($this->user)->post(route('cart.store'), ['variant_id' => $this->variant->id, 'quantity' => 2])
            ->assertSessionHas('error', 'Chỉ còn 5 sản phẩm trong kho, giỏ hàng của bạn đã có 4.');

        $item = $this->user->carts()->first()->items()->first();
        $this->actingAs($this->user)->patch(route('cart.update', $item), ['quantity' => 6])
            ->assertSessionHas('error', 'Chỉ còn 5 sản phẩm trong kho.');
        $this->assertSame(4, $item->fresh()->quantity);

        // Sold out while it sat in the cart: say so, not "only 0 left".
        $this->variant->update(['stock_quantity' => 0]);
        $this->actingAs($this->user)->patch(route('cart.update', $item), ['quantity' => 1])
            ->assertSessionHas('error', 'Phiên bản này đã hết hàng, vui lòng xoá khỏi giỏ.');
    }

    public function test_merging_the_guest_cart_at_login_does_not_go_past_the_stock(): void
    {
        $this->addToCart(3); // the account's saved cart; stock is 5
        $guest = Cart::create(['session_id' => 'guest-session-1']);
        $guest->items()->create(['variant_id' => $this->variant->id, 'quantity' => 4]);

        $this->withSession(['cart_session_id' => 'guest-session-1'])
            ->post('/login', ['email' => $this->user->email, 'password' => 'password'])
            ->assertSessionHas('status', 'Giỏ hàng đã được gộp; một số sản phẩm được giảm số lượng cho khớp hàng còn trong kho.');

        $this->assertSame([5], Cart::firstWhere('user_id', $this->user->id)->items()->pluck('quantity')->all());
        $this->assertNull(Cart::find($guest->id));
    }

    public function test_logging_in_with_a_guest_cart_that_is_already_gone_changes_nothing(): void
    {
        // The session still names a cart that was cleaned up or merged meanwhile.
        $this->withSession(['cart_session_id' => 'guest-session-gone'])
            ->post('/login', ['email' => $this->user->email, 'password' => 'password'])
            ->assertRedirect()
            ->assertSessionMissing('status');

        $this->assertAuthenticatedAs($this->user);
        $this->assertSame(0, Cart::count());
    }

    public function test_the_second_of_a_double_submit_lands_on_the_order_the_first_one_placed(): void
    {
        $data = [
            'recipient_name' => 'Buyer', 'phone' => '0900000000', 'address_line' => '123 Test Street',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod',
        ];

        $this->addToCart(1);
        $this->actingAs($this->user)->post('/thanh-toan', $data);
        $first = Order::sole();

        // The second submit arrives after the first emptied the cart.
        $this->actingAs($this->user)->post('/thanh-toan', $data)
            ->assertRedirect(route('orders.show', $first));
        $this->assertSame(1, Order::count());

        // A VNPay order still unpaid: the second submit goes on to paying it.
        $first->update(['payment_method' => 'vnpay']);
        $this->actingAs($this->user)->post('/thanh-toan', array_merge($data, ['payment_method' => 'vnpay']))
            ->assertRedirectContains('vnp_TxnRef='.$first->order_code);
        $this->assertSame(1, Order::count());
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'recipient_name' => 'Trần Thị Hòa', 'phone' => '0900000000', 'address_line' => '123 Lê Lợi',
            'province' => 'Thành phố Hà Nội', 'payment_method' => 'cod',
        ];
    }

    public function test_an_address_retyped_with_accents_ships_to_the_new_spelling(): void
    {
        $cart = $this->addToCart();
        $this->actingAs($this->user)->post('/thanh-toan', $this->form(['recipient_name' => 'Tran Thi Hoa']));
        $cart->items()->create(['variant_id' => $this->variant->id, 'quantity' => 1]);
        $this->actingAs($this->user)->post('/thanh-toan', $this->form());

        $this->assertSame('Trần Thị Hòa', Order::latest('id')->first()->address->recipient_name);
    }

    public function test_a_coupon_worth_less_after_the_checkout_page_loaded_stops_the_order(): void
    {
        $coupon = Coupon::create(['code' => 'GIAM10', 'type' => 'percent', 'value' => 10, 'active' => true]);
        $this->addToCart();
        $this->actingAs($this->user)->post(route('cart.coupon.apply'), ['code' => 'GIAM10']);
        $fingerprint = $this->fingerprintFromCheckoutPage();
        $coupon->update(['value' => 5]);

        $this->actingAs($this->user)->post('/thanh-toan', $this->form(['cart_fingerprint' => $fingerprint]))->assertSessionHasErrors('cart');
        $this->assertSame(0, Order::count());

        $this->actingAs($this->user)->post('/thanh-toan', $this->form(['cart_fingerprint' => $this->fingerprintFromCheckoutPage()]))->assertSessionHasNoErrors();
        $this->assertSame(1, Order::count());
    }

    public function test_leaving_vnpay_without_paying_offers_the_phones_back_and_only_while_unpaid(): void
    {
        $this->addToCart(2);
        $this->actingAs($this->user)->post('/thanh-toan', $this->form(['payment_method' => 'vnpay']));
        $order = Order::firstOrFail();

        $this->get(route('orders.show', $order))->assertSee('Chưa thanh toán');
        $this->get(route('cart.index'))->assertSee('Huỷ đơn và đưa lại vào giỏ');
        // Choosing cash now must not send them back to VNPay.
        $this->post('/thanh-toan', $this->form())->assertRedirect(route('cart.index'));

        $this->post(route('cart.reclaim'))->assertRedirect(route('cart.index'));
        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(5, $this->variant->fresh()->stock_quantity);
        $this->assertSame([2], $this->user->carts()->first()->items()->pluck('quantity')->all());

        // A second order, paid before the button is pressed: nothing is cancelled.
        $this->post('/thanh-toan', $this->form(['payment_method' => 'vnpay']));
        $paid = Order::latest('id')->first();
        $paid->update(['status' => Order::STATUS_PAID]);
        $this->post(route('cart.reclaim'))->assertSessionHas('error');
        $this->assertSame(Order::STATUS_PAID, $paid->fresh()->status);
        $this->get(route('cart.index'))->assertDontSee('Huỷ đơn và đưa lại vào giỏ');
    }
}
