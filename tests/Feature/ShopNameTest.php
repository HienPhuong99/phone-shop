<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\OrderPlaced;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The shop is renamed with APP_NAME alone, and promises only what is switched on.
 */
class ShopNameTest extends TestCase
{
    use RefreshDatabase;

    // "&" shows up as "&amp;amp;" wherever a page escapes the name twice.
    private const NAME = 'A & B Mobile';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.name' => self::NAME, 'shop.legal_name' => self::NAME, 'shop.email' => 'hotro@ab.example', 'shop.installment' => true]);
    }

    public function test_every_page_shows_the_new_name_once_escaped_and_never_the_old_one(): void
    {
        $product = $this->product();
        $post = Post::factory()->create(['title' => 'Bài viết ngắn']);
        $customer = User::factory()->create();
        $order = $this->order($customer);

        $guestPages = [
            route('home'), route('products.index'), route('products.index', ['series' => 'iphone-15-series']), route('products.show', $product),
            route('search', ['q' => 'iphone']), route('compare.show'), route('cart.index'), route('orders.lookup'), route('posts.index'),
            route('posts.index', ['chu-de' => 'so-sanh']), route('posts.show', $post), route('login'), route('register'), route('password.request'),
            route('pages.about'), route('pages.contact'), route('pages.services'), route('pages.trade-in'), route('pages.installment'),
            route('pages.policies'), route('pages.policies.warranty'), route('pages.policies.returns'), route('pages.policies.shipping'), route('pages.policies.privacy'),
        ];
        foreach ($guestPages as $url) {
            $this->assertShowsNewName($this->get($url)->assertOk()->getContent(), $url);
        }

        $this->assertShowsNewName($this->get('/khong-co-trang-nay')->assertNotFound()->getContent(), '404');

        $this->actingAs($customer);
        foreach ([route('dashboard'), route('orders.index'), route('wishlist.index'), route('orders.show', $order)] as $url) {
            $this->assertShowsNewName($this->get($url)->assertOk()->getContent(), $url);
        }

        $this->post(route('cart.store'), ['variant_id' => $product->variants()->value('id'), 'quantity' => 1]);
        $this->assertShowsNewName($this->get(route('checkout.index'))->assertOk()->getContent(), 'checkout');

        $this->flushSession();
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);
        $this->assertStringContainsString('A &amp; B Mobile</span>', $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent());
    }

    public function test_the_data_sent_to_google_carries_the_new_name_unescaped(): void
    {
        config(['shop.legal_name' => 'Công ty TNHH A & B']);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get(route('home'))->getContent(), $blocks);
        [$store, $site] = array_map(fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $blocks[1]);

        $this->assertSame([self::NAME, 'Công ty TNHH A & B', self::NAME], [$store['name'], $store['legalName'], $site['name']]);
    }

    public function test_emails_carry_the_new_name(): void
    {
        $customer = User::factory()->create();

        foreach ([new OrderPlaced($this->order($customer)), new EmailChanged('moi@test.com'), new ResetPassword('token')] as $notification) {
            $this->assertShowsNewName((string) $notification->toMail($customer)->render(), $notification::class);
        }
    }

    public function test_vnpay_is_promised_only_when_it_is_switched_on(): void
    {
        $pages = [route('home'), route('pages.policies.shipping'), route('pages.policies.privacy')];

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('VNPay');
        }

        config(['vnpay.tmn_code' => '']);

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('VNPay');
        }
    }

    public function test_the_search_box_suggests_only_series_that_have_phones_on_sale(): void
    {
        $this->product();
        ProductSeries::create(['name' => 'iPhone 13 Series', 'slug' => 'iphone-13-series']);

        $this->get(route('cart.index'))
            ->assertSee(route('products.index', ['series' => 'iphone-15-series']), false)
            ->assertDontSee('iPhone 13')
            ->assertDontSee('iPhone 16 Pro Max');
    }

    private function assertShowsNewName(string $html, string $where): void
    {
        $this->assertStringContainsString('A &amp; B Mobile', $html, $where);
        $this->assertStringNotContainsString('&amp;amp;', $html, $where);
        $this->assertDoesNotMatchRegularExpression('/hihi|Laravel/i', $html, $where);
        $this->assertMatchesRegularExpression('#<title>[^<]*A &amp; B Mobile[^<]*</title>#', $html, $where);
    }

    private function product(): Product
    {
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone 15', 'slug' => 'iphone-15', 'base_price' => 15000000, 'status' => 'active',
        ]);
        ProductVariant::create(['product_id' => $product->id, 'storage' => '128GB', 'color' => 'Đen', 'price' => 15000000, 'stock_quantity' => 5, 'sku' => 'IP15']);

        return $product;
    }

    private function order(User $customer): Order
    {
        $address = Address::create(['recipient_name' => 'Khách', 'phone' => '0900000000', 'address_line' => '1 Kim Mã', 'province' => 'Thành phố Hà Nội']);

        return Order::create(['user_id' => $customer->id, 'address_id' => $address->id, 'order_code' => 'DHTEN1', 'total_amount' => 1000000, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);
    }
}
