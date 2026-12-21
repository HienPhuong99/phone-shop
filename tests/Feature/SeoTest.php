<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Brand $brand;

    private ProductSeries $series;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $this->brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $this->series = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);
    }

    public function test_sitemap_lists_active_products_and_published_posts_only(): void
    {
        $this->product('iPhone 15', 'iphone-15');
        $this->product('iPhone cũ đã ẩn', 'iphone-da-an', status: 'inactive');
        Post::factory()->create(['slug' => 'bai-da-dang']);
        Post::factory()->draft()->create(['slug' => 'bai-nhap']);

        $response = $this->get(route('sitemap'));

        $response->assertHeader('Content-Type', 'application/xml');
        $response->assertSee(route('products.show', 'iphone-15'), false);
        $response->assertSee(route('posts.show', 'bai-da-dang'), false);
        $response->assertDontSee(route('products.show', 'iphone-da-an'), false);
        $response->assertDontSee(route('posts.show', 'bai-nhap'), false);
    }

    public function test_sitemap_lists_the_storefront_pages(): void
    {
        $response = $this->get(route('sitemap'));

        $response->assertSee(route('home'), false);
        $response->assertSee(route('posts.index'), false);
        $response->assertSee(route('pages.policies.warranty'), false);
    }

    public function test_robots_keeps_crawlers_out_of_cart_and_search_and_points_at_the_sitemap(): void
    {
        $response = $this->get(route('robots'));

        $response->assertSee('Disallow: /gio-hang');
        $response->assertSee('Disallow: /tim-kiem');
        $response->assertSee('Disallow: /admin');
        $response->assertSee('Sitemap: '.route('sitemap'));
    }

    public function test_product_page_carries_a_canonical_url_and_product_schema(): void
    {
        $product = $this->product('iPhone 15', 'iphone-15');

        $response = $this->get(route('products.show', $product->slug));

        $response->assertSee('<link rel="canonical" href="'.route('products.show', 'iphone-15').'">', false);
        $response->assertSee('"@type":"Product"', false);
        $response->assertSee('"@type":"BreadcrumbList"', false);
    }

    public function test_product_schema_names_its_own_brand_and_the_price_that_can_be_bought(): void
    {
        $product = $this->product('Galaxy S24', 'galaxy-s24');
        $product->update(['brand_id' => Brand::create(['name' => 'Samsung', 'slug' => 'samsung'])->id]);
        ProductVariant::create(['product_id' => $product->id, 'color' => 'Tím', 'storage' => '64GB', 'price' => 15000000, 'stock_quantity' => 0, 'sku' => 'S24-64']);

        $this->get(route('products.show', $product->slug))
            ->assertSee('"brand":{"@type":"Brand","name":"Samsung"}', false)
            ->assertSee('"price":"24990000"', false)
            ->assertSee('giá 24.990.000đ', false)
            // VN/A is Apple's Vietnam model code: a Samsung is just "Chính hãng".
            ->assertDontSee('VN/A');
        $this->get(route('products.show', $this->product('iPhone 16', 'iphone-16')->slug))->assertSee('Chính hãng VN/A');
    }

    public function test_product_schema_reports_the_rating_only_once_the_product_has_reviews(): void
    {
        $product = $this->product('iPhone 15', 'iphone-15');

        $this->get(route('products.show', $product->slug))->assertDontSee('"aggregateRating"', false);

        $user = User::create(['name' => 'Khách', 'email' => 'khach@test.com', 'password' => 'password']);
        Review::create(['product_id' => $product->id, 'user_id' => $user->id, 'rating' => 4]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertSee('"ratingValue":"4"', false);
        $response->assertSee('"reviewCount":"1"', false);
    }

    public function test_filtered_listing_points_its_canonical_back_at_the_plain_listing(): void
    {
        $response = $this->get(route('products.index', ['series' => 'iphone-15-series', 'storage' => '256GB', 'sort' => 'price_asc']));

        $response->assertSee('<link rel="canonical" href="'.route('products.index').'">', false);
    }

    public function test_a_series_or_category_alone_is_its_own_page_with_its_name_and_address(): void
    {
        $this->product('iPhone 15 Pro', 'iphone-15-pro');
        $seriesUrl = route('products.index', ['series' => 'iphone-15-series']);

        $this->get(route('products.index', ['series' => 'iphone-15-series', 'sort' => 'price_asc']))
            ->assertSee('<link rel="canonical" href="'.$seriesUrl.'">', false)
            ->assertSee('<title>Giá iPhone 15 Series mới nhất - phuonghihi</title>', false)
            ->assertSee('<h1 class="font-bold text-3xl text-ink mb-6">iPhone 15 Series</h1>', false);

        $this->get(route('products.index', ['category' => 'dien-thoai']))
            ->assertSee('<link rel="canonical" href="'.route('products.index', ['category' => 'dien-thoai']).'">', false)
            ->assertSee('Điện thoại</h1>', false);

        $topicUrl = route('posts.index', ['chu-de' => 'so-sanh']);
        $this->get($topicUrl)
            ->assertSee('<link rel="canonical" href="'.$topicUrl.'">', false)
            ->assertSee('<title>So sánh iPhone - Tin tức - phuonghihi</title>', false)
            ->assertSee('So sánh</h1>', false);
        $this->get(route('posts.index', ['chu-de' => 'la']))->assertSee('<link rel="canonical" href="'.route('posts.index').'">', false);

        // A series with nothing on sale is an empty page: kept out of the index.
        ProductSeries::create(['name' => 'iPhone 11 Series', 'slug' => 'iphone-11-series']);
        $this->get(route('products.index', ['series' => 'iphone-11-series']))->assertSee('noindex', false);
        $this->get($seriesUrl)->assertDontSee('noindex', false);

        // An unknown slug is not a page of its own.
        $this->get(route('products.index', ['series' => 'khong-co']))
            ->assertSee('<link rel="canonical" href="'.route('products.index').'">', false);

        $this->get(route('sitemap'))
            ->assertSee(e($seriesUrl), false)
            ->assertSee(e(route('products.index', ['category' => 'dien-thoai'])), false)
            ->assertDontSee(e($topicUrl), false);

        Post::factory()->create(['topic' => 'so-sanh']);
        Post::factory()->draft()->create(['topic' => 'huong-dan']);
        $this->get(route('sitemap'))
            ->assertSee(e($topicUrl), false)
            ->assertDontSee(e(route('posts.index', ['chu-de' => 'huong-dan'])), false);
    }

    public function test_second_listing_page_keeps_its_own_canonical(): void
    {
        Product::factory()->count(13)->create(['category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id]);

        $response = $this->get(route('products.index', ['page' => 2]));

        $response->assertSee('<link rel="canonical" href="'.route('products.index').'?page=2">', false);
    }

    public function test_search_results_are_kept_out_of_the_index(): void
    {
        $response = $this->get(route('search', ['q' => 'iphone']));

        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
    }

    public function test_product_page_stays_indexable(): void
    {
        $product = $this->product('iPhone 15', 'iphone-15');

        $response = $this->get(route('products.show', $product->slug));

        $response->assertDontSee('name="robots"', false);
    }

    public function test_home_page_describes_the_shop_for_search_engines(): void
    {
        $response = $this->get(route('home'));

        $response->assertSee('"@type":"Store"', false);
        $response->assertSee(config('shop.phone'), false);
        $response->assertSee('"@type":"WebSite"', false);
        $response->assertSee('<meta name="description"', false);
    }

    public function test_every_static_page_ships_a_meta_description(): void
    {
        foreach (['pages.about', 'pages.contact', 'pages.services', 'pages.installment', 'pages.policies', 'pages.policies.warranty'] as $route) {
            $this->get(route($route))->assertSee('<meta name="description" content="', false);
        }
    }

    private function product(string $name, string $slug, string $status = 'active'): Product
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => $name,
            'slug' => $slug,
            'base_price' => 24990000,
            'status' => $status,
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'color' => 'Đen',
            'storage' => '128GB',
            'price' => 24990000,
            'stock_quantity' => 5,
            'sku' => strtoupper($slug).'-128',
        ]);

        return $product;
    }

    public function test_share_image_and_schema_image_are_absolute_urls(): void
    {
        $product = $this->product('iPhone Ảnh', 'iphone-anh');
        $product->update(['thumbnail' => '/images/products/iphone-15.jpg']);

        $this->get(route('products.show', $product))
            ->assertSee('<meta property="og:image" content="'.url('/images/products/iphone-15.jpg').'">', false)
            ->assertSee('"image":'.json_encode([url('/images/products/iphone-15.jpg')]), false);
    }

    public function test_an_svg_photo_is_not_offered_as_the_share_image(): void
    {
        // Facebook and Zalo show no SVG preview: the shop's PNG stands in.
        $product = $this->product('iPhone Vẽ', 'iphone-ve');
        $product->update(['thumbnail' => '/images/products/iphone-15.svg']);

        $this->get(route('products.show', $product))
            ->assertSee('<meta property="og:image" content="'.asset('images/og-default.png').'">', false);
    }

    public function test_the_shop_phone_comes_from_config_everywhere(): void
    {
        config(['shop.phone' => '028 1234 5678']);
        $product = $this->product('iPhone Gọi', 'iphone-goi');

        $this->get(route('products.show', $product))->assertSee('Gọi đặt mua: 028 1234 5678')->assertSee('tel:02812345678', false);
    }
}
