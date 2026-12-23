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
use App\Notifications\OrderPlaced;
use Database\Seeders\PostSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What the shop promises (owner's answers, 23/12/2026): used hand-carried
 * iPhones, 12 months one-for-one, free shipping, no instalments for now.
 */
class ShopTermsTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_CLAIMS = '/trả góp|tra-gop|7 ngày kể từ|trong 7 ngày|30 ngày đầu|nguyên seal,|máy mới cùng model|iPhone chính hãng, |bảo hành chính hãng|2[05]\.000đ|35\.000đ/iu';

    public function test_no_page_or_live_article_repeats_the_old_promises(): void
    {
        $this->seed(PostSeeder::class);

        foreach (['home', 'products.index', 'pages.about', 'pages.contact', 'pages.services', 'pages.trade-in', 'pages.policies', 'pages.policies.warranty', 'pages.policies.returns', 'pages.policies.shipping'] as $route) {
            $this->assertDoesNotMatchRegularExpression(self::OLD_CLAIMS, $this->get(route($route))->assertOk()->getContent(), $route);
        }

        // Scheduled articles count too: they go live by themselves.
        foreach (Post::where('status', 'published')->get() as $post) {
            $text = implode("\n", [$post->title, $post->excerpt, $post->body, json_encode($post->faqs, JSON_UNESCAPED_UNICODE)]);
            $this->assertDoesNotMatchRegularExpression(self::OLD_CLAIMS, $text, $post->slug);
        }
    }

    public function test_instalments_are_hidden_until_switched_on(): void
    {
        $this->get('/tra-gop')->assertRedirect(route('pages.services'));
        $this->get('/sitemap.xml')->assertDontSee('/tra-gop');

        $product = route('products.show', $this->product());
        $this->get($product)->assertOk()->assertDontSee('Trả góp 0%');

        config(['shop.installment' => true]);

        $this->get($product)->assertSee('Trả góp 0%');

        $this->get('/tra-gop')->assertOk();
        $this->get('/sitemap.xml')->assertSee('/tra-gop');
        $this->get(route('pages.services'))->assertSee('/tra-gop');
    }

    public function test_the_product_page_states_the_condition_and_the_warranty(): void
    {
        $product = $this->product();
        $page = $this->get(route('products.show', $product))->assertOk()
            ->assertSee('Bảo hành 12 tháng, 1 đổi 1 nếu lỗi phần cứng do nhà sản xuất')
            ->assertSee('<meta name="description" content="iPhone Test cũ xách tay, bảo hành 12 tháng. Màn hình đẹp.', false);

        $this->post(route('cart.store'), ['variant_id' => $product->variants()->value('id'), 'quantity' => 1]);

        foreach ([$page, $this->get(route('cart.index'))->assertSee('iPhone Test'), $this->get(route('checkout.index'))->assertOk()] as $response) {
            $this->assertDoesNotMatchRegularExpression(self::OLD_CLAIMS, $response->getContent());
        }
    }

    public function test_new_orders_ship_free_and_old_orders_keep_the_fee_they_paid(): void
    {
        $customer = User::factory()->create();
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);

        $address = Address::create(['recipient_name' => 'Khách', 'phone' => '0900000000', 'address_line' => '1 Kim Mã', 'province' => 'Thành phố Hà Nội']);

        foreach ([0 => 'Miễn phí', 25000 => '25.000đ'] as $fee => $shown) {
            $order = Order::create(['user_id' => $customer->id, 'address_id' => $address->id, 'order_code' => 'DHPHI'.$fee, 'total_amount' => 1000000, 'shipping_fee' => $fee, 'status' => Order::STATUS_PENDING, 'payment_method' => 'cod']);
            $this->flushSession();
            $line = '/Phí vận chuyển:?\s*(<[^>]*>\s*)*'.$shown.'/u';

            $this->assertMatchesRegularExpression($line, $this->actingAs($customer)->get(route('orders.show', $order))->assertOk()->getContent());
            $this->flushSession();
            $this->assertMatchesRegularExpression($line, $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()->getContent());
            $this->assertMatchesRegularExpression($line, implode("\n", (new OrderPlaced($order))->toMail($customer)->introLines));
        }
    }

    public function test_the_migration_swaps_the_seeded_text_but_keeps_what_the_owner_wrote(): void
    {
        $row = ['topic' => 'tu-van', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()];
        DB::table('posts')->insert($row + [
            'title' => 'Bảo hành', 'slug' => 'bao-hanh', 'excerpt' => 'Tự viết.',
            'body' => "## Đổi máy mới trong 30 ngày đầu là thế nào?\nĐoạn chủ shop tự viết.",
            'faqs' => json_encode([['question' => 'iPhone lỗi trong tháng đầu có được đổi máy mới không?', 'answer' => 'Có. Nếu máy lỗi phần cứng do nhà sản xuất trong 30 ngày đầu kể từ ngày mua, phuonghihi đổi máy mới cùng model và cấu hình, không mất phí.']]),
        ]);
        DB::table('posts')->insert($row + ['title' => 'Giao hàng', 'slug' => 'giao-hang',
            'excerpt' => 'Phí giao hàng theo khu vực, thời gian giao theo khu vực, ba cách thanh toán và điều kiện của từng cách, cùng cách tra cứu đơn hàng và nhận hoàn tiền nếu cần.',
            'faqs' => json_encode([
                ['question' => 'Có trả góp được không?', 'answer' => 'Chủ shop tự trả lời.'],
                ['question' => 'Giá iPhone đã gồm phí giao hàng chưa?', 'answer' => 'Chưa. Phí giao hàng được tính riêng và hiện rõ ở bước thanh toán trước khi đặt hàng, không phát sinh thêm khoản nào khi nhận máy.'],
            ]),
            'body' => "Đoạn tự viết.\r\n## Cách 3: Trả góp\r\nÁp dụng cho đơn từ 3.000.000đ, qua thẻ tín dụng Visa hoặc Mastercard, hoặc qua công ty tài chính liên kết. Không cần chứng minh thu nhập và được xét duyệt trong ngày. Tính trước số tiền mỗi tháng ở [trang trả góp](/tra-gop), rồi liên hệ cửa hàng để làm hồ sơ.\r\n## Đoạn sau"]);
        DB::table('posts')->insert($row + ['title' => 'Trả góp', 'slug' => 'mua-iphone-tra-gop-can-giay-to-gi', 'excerpt' => 'x', 'body' => 'x', 'faqs' => null]);

        (require database_path('migrations/2026_12_23_000002_apply_shop_policy_to_articles.php'))->up();

        $post = DB::table('posts')->where('slug', 'bao-hanh')->first();
        $this->assertSame("## 1 đổi 1 trong 12 tháng là thế nào?\nĐoạn chủ shop tự viết.", $post->body);
        $this->assertSame('iPhone lỗi trong thời gian bảo hành có được đổi máy không?', json_decode($post->faqs, true)[0]['question']);
        $this->assertSame('published', $post->status);

        $shipping = DB::table('posts')->where('slug', 'giao-hang')->first();
        $this->assertSame("Đoạn tự viết.\n## Đoạn sau", $shipping->body);
        $this->assertStringContainsString('Miễn phí giao hàng', $shipping->excerpt);
        $faqs = json_decode($shipping->faqs, true);
        $this->assertSame(['question' => 'Có trả góp được không?', 'answer' => 'Chủ shop tự trả lời.'], $faqs[0]);
        $this->assertStringStartsWith('Rồi.', $faqs[1]['answer']);
        $this->assertSame('draft', DB::table('posts')->where('slug', 'mua-iphone-tra-gop-can-giay-to-gi')->value('status'));
    }

    private function product(): Product
    {
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 15000000, 'status' => 'active', 'description' => 'Màn hình đẹp.',
        ]);
        ProductVariant::create(['product_id' => $product->id, 'color' => 'Đen', 'storage' => '128GB', 'price' => 15000000, 'sku' => 'SKU-1', 'stock_quantity' => 3]);

        return $product;
    }
}
