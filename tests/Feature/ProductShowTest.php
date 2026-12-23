<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductShowTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(array $overrides = []): Product
    {
        $product = Product::create(array_merge([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test-'.uniqid(),
            'base_price' => 15000000,
            'status' => 'active',
        ], $overrides));

        ProductVariant::create([
            'product_id' => $product->id,
            'color' => 'Đen',
            'storage' => '128GB',
            'price' => $product->base_price,
            'sku' => 'SKU-'.uniqid(),
            'stock_quantity' => 10,
        ]);

        return $product;
    }

    public function test_the_page_opens_on_an_option_that_is_in_stock(): void
    {
        $product = $this->makeProduct();
        $product->variants()->first()->update(['stock_quantity' => 0]);
        $inStock = ProductVariant::create([
            'product_id' => $product->id, 'color' => 'Trắng', 'storage' => '256GB',
            'price' => 17000000, 'sku' => 'SKU-'.uniqid(), 'stock_quantity' => 3,
        ]);

        $this->get(route('products.show', $product))->assertSee("selectedId: {$inStock->id},", false);
    }

    public function test_a_refused_add_to_cart_says_why_and_the_stepper_stops_at_what_the_server_takes(): void
    {
        $product = $this->makeProduct();
        $variant = $product->variants()->first();
        $variant->update(['stock_quantity' => 50]);

        $this->from(route('products.show', $product))
            ->post(route('cart.store'), ['variant_id' => $variant->id, 'quantity' => 21])
            ->assertRedirect(route('products.show', $product));

        $this->get(route('products.show', $product))
            ->assertSee('role="alert"', false)
            ->assertSee('Math.min(this.selected?.stock ?? 1, 20)', false);
    }

    public function test_a_name_with_a_script_tag_cannot_break_out_of_the_structured_data(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone </script><script>alert(1)</script>', 'slug' => 'iphone-xss']);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertDontSee('</script><script>alert(1)', false);
    }

    public function test_breadcrumb_includes_a_link_to_the_products_series(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Breadcrumb', 'slug' => 'iphone-breadcrumb']);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee(route('products.index', ['series' => $this->series->slug]), false);
        $response->assertSeeInOrder(['Sản phẩm', 'iPhone 15 Series', 'iPhone Breadcrumb']);
    }

    public function test_shows_discount_and_savings_when_compare_price_is_set(): void
    {
        $product = $this->makeProduct([
            'name' => 'iPhone Giảm Giá', 'slug' => 'iphone-giam-gia',
            'base_price' => 18000000, 'compare_at_price' => 20000000,
        ]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        // The Alpine compareAtPrice binding carries the raw compare price
        // through to the client; savings/strikethrough render from it.
        $response->assertSee('compareAtPrice: 20000000', false);
    }

    public function test_does_not_render_compare_price_when_not_set(): void
    {
        $product = $this->makeProduct([
            'name' => 'iPhone Giá Đủ', 'slug' => 'iphone-gia-du',
            'base_price' => 15000000, 'compare_at_price' => null,
        ]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('compareAtPrice: null', false);
    }

    public function test_shows_related_products_from_the_same_series_excluding_self_and_other_series(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Chính', 'slug' => 'iphone-chinh']);
        $this->makeProduct(['name' => 'iPhone Anh Em', 'slug' => 'iphone-anh-em']);

        $otherSeries = ProductSeries::create(['name' => 'iPhone 14 Series', 'slug' => 'iphone-14-series']);
        $this->makeProduct(['name' => 'iPhone Khác Dòng', 'slug' => 'iphone-khac-dong', 'series_id' => $otherSeries->id]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('Cùng dòng iPhone 15 Series');
        $response->assertSee('iPhone Anh Em');
        $response->assertDontSee('iPhone Khác Dòng');
    }

    public function test_shows_comparison_table_against_the_closest_priced_product(): void
    {
        $product = $this->makeProduct([
            'name' => 'iPhone Chính', 'slug' => 'iphone-chinh', 'base_price' => 15000000,
        ]);
        $product->update(['specifications' => ['Màn hình' => '6.1 inch']]);

        $close = $this->makeProduct([
            'name' => 'iPhone Gần Giá', 'slug' => 'iphone-gan-gia', 'base_price' => 15500000,
        ]);
        $close->update(['specifications' => ['Màn hình' => '6.7 inch']]);

        // Different series so it can't leak into the "Cùng dòng" section
        // and be mistaken for a comparison-table match.
        $otherSeries = ProductSeries::create(['name' => 'iPhone 12 Series', 'slug' => 'iphone-12-series']);
        $far = $this->makeProduct([
            'name' => 'iPhone Xa Giá', 'slug' => 'iphone-xa-gia', 'base_price' => 30000000, 'series_id' => $otherSeries->id,
        ]);
        $far->update(['specifications' => ['Màn hình' => '6.9 inch']]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('So sánh nhanh');
        $response->assertSee('iPhone Gần Giá');
        $response->assertDontSee('iPhone Xa Giá');
    }

    public function test_omits_comparison_table_when_no_shared_spec_labels_exist(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Chính', 'slug' => 'iphone-chinh']);
        $product->update(['specifications' => ['Màn hình' => '6.1 inch']]);

        $other = $this->makeProduct(['name' => 'iPhone Khác Thông Số', 'slug' => 'iphone-khac-thong-so']);
        $other->update(['specifications' => ['Camera' => '48MP']]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertDontSee('So sánh nhanh trong tầm giá');
    }

    public function test_specifications_render_under_their_group_headings(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Nhóm', 'slug' => 'iphone-nhom']);
        $product->update(['specifications' => [
            'Màn hình' => '6.9 inch OLED',
            'Vi xử lý (CPU)' => 'A18 Pro',
            'Pin' => '4.685 mAh',
        ]]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        // Group headings are uppercased by CSS, so the markup keeps their
        // original casing.
        $response->assertSeeInOrder([
            'Màn hình', '6.9 inch OLED',
            'Hiệu năng &amp; Bộ nhớ', 'A18 Pro',
            'Pin &amp; Sạc', '4.685 mAh',
        ], false);
    }

    public function test_highlight_cards_and_summary_rail_render_from_spec_highlights(): void
    {
        // The summary rail sits beside the description as a reading aid, so
        // the product needs one for the rail to have anything to sit next to.
        $product = $this->makeProduct([
            'name' => 'Iphone Noi Bat', 'slug' => 'iphone-noi-bat', 'description' => 'Mô tả máy.',
        ]);
        $product->update(['spec_highlights' => ['Chip' => 'Apple A18 Pro', 'Pin' => '4.685 mAh']]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('Thông số nổi bật');
        $response->assertSee('Tóm tắt máy');
        // Once as a highlight card, once in the sticky summary rail.
        $this->assertSame(2, substr_count($response->getContent(), 'Apple A18 Pro'));
    }

    public function test_a_product_without_highlights_shows_neither_the_cards_nor_the_rail(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Trống', 'slug' => 'iphone-trong', 'description' => 'Mô tả ngắn.']);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertDontSee('Thông số nổi bật');
        $response->assertDontSee('Tóm tắt máy');
    }

    public function test_description_headings_render_above_their_paragraphs(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Mô Tả', 'slug' => 'iphone-mo-ta']);
        $product->update(['description' => implode("\n\n", [
            'Đoạn dẫn giới thiệu máy.',
            'Đề mục chương lớn',
            'Tiêu đề phụ thứ nhất',
            'Nội dung của phần thứ nhất.',
        ])]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSeeInOrder([
            'Đoạn dẫn giới thiệu máy.',
            'Đề mục chương lớn',
            'Tiêu đề phụ thứ nhất',
            'Nội dung của phần thứ nhất.',
        ]);
        $response->assertSee('Xem thêm mô tả');
    }

    public function test_section_tabs_only_link_to_sections_the_page_actually_has(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Tab', 'slug' => 'iphone-tab', 'description' => 'Có mô tả.']);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('href="#mo-ta"', false);
        $response->assertSee('href="#danh-gia"', false);
        // No specifications on this product, so no tab pointing at them.
        $response->assertDontSee('href="#thong-so"', false);
    }

    public function test_a_description_of_only_blank_lines_shows_no_overview_tab_or_empty_section(): void
    {
        // Imported straight into the database, so the form's trimming never ran.
        $product = $this->makeProduct(['name' => 'iPhone Trống', 'slug' => 'iphone-trong', 'description' => "\n   \n\t\n"]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertDontSee('href="#mo-ta"', false);
        $response->assertDontSee('Mô tả sản phẩm');
        $response->assertSee('<meta name="description" content="iPhone Trống cũ xách tay', false);
    }

    public function test_includes_meta_description_and_json_ld_product_schema(): void
    {
        $product = $this->makeProduct([
            'name' => 'iPhone SEO', 'slug' => 'iphone-seo', 'thumbnail' => '/images/products/iphone-seo.svg',
        ]);

        $response = $this->get(route('products.show', $product));

        $response->assertOk();
        $response->assertSee('<meta name="description"', false);
        $response->assertSee('<meta property="og:image"', false);
        $response->assertSee('application/ld+json', false);
        $response->assertSee('"@type":"Product"', false);
        $response->assertSee('"@type":"Offer"', false);
    }

    public function test_a_hidden_product_is_not_found_for_customers(): void
    {
        $product = $this->makeProduct(['status' => 'inactive']);

        $this->get(route('products.show', $product))->assertNotFound();
    }

    public function test_an_admin_can_still_preview_a_hidden_product(): void
    {
        $product = $this->makeProduct(['status' => 'inactive']);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->get(route('products.show', $product))->assertOk();
    }

    public function test_the_page_lists_the_ten_newest_reviews_and_counts_stars_over_all_of_them(): void
    {
        $product = $this->makeProduct();
        foreach (range(1, 12) as $i) {
            $user = User::create(['name' => "Khach {$i}", 'email' => "khach{$i}@example.com", 'password' => 'password']);
            $review = Review::create(['product_id' => $product->id, 'user_id' => $user->id, 'rating' => $i <= 9 ? 5 : 3, 'content' => "Nhan xet so {$i}"]);
            $review->forceFill(['created_at' => now()->addMinutes($i)])->save();
        }

        $this->get(route('products.show', $product))
            ->assertSee('Nhan xet so 12')
            ->assertSee('Nhan xet so 3')
            ->assertDontSee('Nhan xet so 2')
            ->assertViewHas('ratingCounts', fn ($counts) => (int) $counts[5] === 9 && (int) $counts[3] === 3);
    }

    public function test_gallery_thumbnails_and_rating_stars_have_names_for_screen_readers(): void
    {
        $product = $this->makeProduct(['thumbnail' => '/images/a.webp']);
        $product->images()->create(['url' => '/images/b.webp', 'sort_order' => 1]);

        $this->get(route('products.show', $product->slug))
            ->assertSee('aria-label="Xem ảnh 1"', false)
            ->assertSee('aria-label="Xem ảnh 2"', false)
            ->assertSee(':aria-pressed="(selected?.color === color).toString()"', false);
    }

    public function test_a_letter_ending_in_byte_85_does_not_cut_a_sentence_in_two(): void
    {
        $product = new Product(['description' => "Mở đầu dễ dàng.\n\nChương\n\nMục dễ\nChữ dễ đọc."]);

        $this->assertStringContainsString('dễ dàng', json_encode($product->description_blocks, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
