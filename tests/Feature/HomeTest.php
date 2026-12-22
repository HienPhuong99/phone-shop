<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeTest extends TestCase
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

    public function test_home_shows_featured_product_with_tagline_in_hero_slider(): void
    {
        Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone 17 Pro Max',
            'slug' => 'iphone-17-pro-max',
            'base_price' => 34990000,
            'status' => 'active',
            'is_featured' => true,
            'featured_tagline' => 'Camera vượt trội, hiệu năng đỉnh cao.',
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('iPhone 17 Pro Max');
        $response->assertSee('Camera vượt trội, hiệu năng đỉnh cao.');
    }

    public function test_home_hero_shows_the_newest_phones_when_none_is_featured(): void
    {
        Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Thường',
            'slug' => 'iphone-thuong',
            'base_price' => 15000000,
            'status' => 'active',
            'is_featured' => false,
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertViewHas('heroProducts', fn ($products) => $products->pluck('slug')->all() === ['iphone-thuong']);
    }

    public function test_home_shows_the_placeholder_only_with_no_products_at_all(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('Sản phẩm nổi bật');
    }

    public function test_home_hero_slider_excludes_inactive_products_even_if_featured(): void
    {
        Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Ngừng Bán',
            'slug' => 'iphone-ngung-ban',
            'base_price' => 15000000,
            'status' => 'inactive',
            'is_featured' => true,
        ]);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('iPhone Ngừng Bán');
    }

    public function test_a_page_without_a_photo_still_has_a_png_share_image(): void
    {
        $this->get(route('home'))->assertSee('<meta property="og:image" content="'.asset('images/og-default.png').'">', false);
        $this->assertFileExists(public_path('images/og-default.png'));
    }

    public function test_browsing_the_storefront_does_not_create_a_cart(): void
    {
        $this->get(route('home'))->assertOk();
        $this->get(route('products.index'))->assertOk();

        $this->assertDatabaseCount('carts', 0);
    }

    public function test_pages_carry_browser_security_headers(): void
    {
        $response = $this->get(route('home'));
        // A public page may be cached; a signed-in one (orders, addresses) may not,
        // or Back after logout on a shared phone shows it again.
        $this->assertStringNotContainsString('no-store', $response->headers->get('Cache-Control'));
        $user = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'password']);
        $this->assertStringContainsString('no-store', $this->actingAs($user)->get(route('orders.index'))->headers->get('Cache-Control'));

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
