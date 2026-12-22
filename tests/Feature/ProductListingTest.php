<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductListingTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Brand $brand;

    private ProductSeries $series15;

    private ProductSeries $series14;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $this->brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $this->series15 = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);
        $this->series14 = ProductSeries::create(['name' => 'iPhone 14 Series', 'slug' => 'iphone-14-series']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series15->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test-'.uniqid(),
            'base_price' => 15000000,
            'status' => 'active',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeVariant(Product $product, array $overrides = []): ProductVariant
    {
        return ProductVariant::create(array_merge([
            'product_id' => $product->id,
            'color' => 'Đen',
            'storage' => '128GB',
            'price' => $product->base_price,
            'sku' => 'SKU-'.uniqid(),
            'stock_quantity' => 10,
        ], $overrides));
    }

    public function test_filtering_by_multiple_series_returns_products_from_either(): void
    {
        // Names deliberately don't echo their series number — the sidebar
        // always lists every active series regardless of the filter, so a
        // product named "iPhone 13" would false-positive against the
        // "iPhone 13 Series" checkbox label elsewhere on the same page.
        $this->makeProduct(['name' => 'Máy Thuộc Dòng 15', 'slug' => 'may-dong-15', 'series_id' => $this->series15->id]);
        $this->makeProduct(['name' => 'Máy Thuộc Dòng 14', 'slug' => 'may-dong-14', 'series_id' => $this->series14->id]);
        $this->makeProduct(['name' => 'Máy Thuộc Dòng 13', 'slug' => 'may-dong-13', 'series_id' => ProductSeries::create(['name' => 'iPhone 13 Series', 'slug' => 'iphone-13-series'])->id]);

        $response = $this->get(route('products.index', ['series' => ['iphone-15-series', 'iphone-14-series']]));

        $response->assertOk();
        $response->assertSee('Máy Thuộc Dòng 15');
        $response->assertSee('Máy Thuộc Dòng 14');
        $response->assertDontSee('Máy Thuộc Dòng 13');
    }

    public function test_filtering_by_storage_only_returns_products_with_that_variant(): void
    {
        $has256 = $this->makeProduct(['name' => 'iPhone Có 256', 'slug' => 'iphone-co-256']);
        $this->makeVariant($has256, ['storage' => '256GB']);

        $only128 = $this->makeProduct(['name' => 'iPhone Chỉ 128', 'slug' => 'iphone-chi-128']);
        $this->makeVariant($only128, ['storage' => '128GB']);

        $response = $this->get(route('products.index', ['storage' => ['256GB']]));

        $response->assertOk();
        $response->assertSee('iPhone Có 256');
        $response->assertDontSee('iPhone Chỉ 128');
    }

    public function test_filtering_by_color_only_returns_products_with_that_variant(): void
    {
        $black = $this->makeProduct(['name' => 'iPhone Đen', 'slug' => 'iphone-den']);
        $this->makeVariant($black, ['color' => 'Đen']);

        $white = $this->makeProduct(['name' => 'iPhone Trắng', 'slug' => 'iphone-trang']);
        $this->makeVariant($white, ['color' => 'Trắng']);

        $response = $this->get(route('products.index', ['color' => ['Trắng']]));

        $response->assertOk();
        $response->assertSee('iPhone Trắng');
        $response->assertDontSee('iPhone Đen');
    }

    public function test_in_stock_filter_excludes_products_with_zero_stock(): void
    {
        $inStock = $this->makeProduct(['name' => 'iPhone Còn Hàng', 'slug' => 'iphone-con-hang']);
        $this->makeVariant($inStock, ['stock_quantity' => 5]);

        $outOfStock = $this->makeProduct(['name' => 'iPhone Hết Hàng', 'slug' => 'iphone-het-hang']);
        $this->makeVariant($outOfStock, ['stock_quantity' => 0]);

        $response = $this->get(route('products.index', ['in_stock' => '1']));

        $response->assertOk();
        $response->assertSee('iPhone Còn Hàng');
        $response->assertDontSee('iPhone Hết Hàng');
    }

    public function test_category_nav_hides_categories_with_no_active_products(): void
    {
        $this->makeProduct();
        $emptyCategory = Category::create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('Điện thoại');
        $response->assertDontSee('Phụ kiện');
    }

    public function test_series_nav_hides_series_with_no_active_products(): void
    {
        $this->makeProduct(['series_id' => $this->series15->id]);
        // series14 has no products at all — should not appear in the filter.

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('iPhone 15 Series');
        $response->assertDontSee('iPhone 14 Series');
    }

    public function test_series_nav_hides_series_whose_only_products_are_inactive(): void
    {
        $this->makeProduct(['series_id' => $this->series15->id]);
        $this->makeProduct(['series_id' => $this->series14->id, 'status' => 'inactive', 'slug' => 'iphone-hidden']);

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('iPhone 15 Series');
        $response->assertDontSee('iPhone 14 Series');
    }

    public function test_product_card_shows_discount_badge_only_when_compare_price_is_higher(): void
    {
        $discounted = $this->makeProduct([
            'name' => 'iPhone Giảm Giá',
            'slug' => 'iphone-giam-gia',
            'base_price' => 18000000,
            'compare_at_price' => 20000000,
        ]);
        $this->makeVariant($discounted);

        $fullPrice = $this->makeProduct([
            'name' => 'iPhone Giá Đủ',
            'slug' => 'iphone-gia-du',
            'base_price' => 15000000,
            'compare_at_price' => null,
        ]);
        $this->makeVariant($fullPrice);

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('Giảm 10%');
        // "20.000.000đ" only appears struck through next to the discounted product.
        $response->assertSeeInOrder(['iPhone Giảm Giá', '20.000.000đ']);
    }

    public function test_price_sorts_follow_the_price_shown_on_each_card(): void
    {
        // Created middle, cheap, dear: "newest" alone would give the reverse.
        foreach (['iPhone Giá Vừa' => 20000000, 'iPhone Giá Rẻ' => 10000000, 'iPhone Giá Cao' => 30000000] as $name => $price) {
            $this->makeVariant($this->makeProduct(['name' => $name, 'base_price' => $price]), ['price' => $price]);
            $this->travel(1)->minute();
        }

        $this->get(route('products.index', ['sort' => 'price_asc']))->assertSeeInOrder(['iPhone Giá Rẻ', 'iPhone Giá Vừa', 'iPhone Giá Cao']);
        $this->get(route('products.index', ['sort' => 'price_desc']))->assertSeeInOrder(['iPhone Giá Cao', 'iPhone Giá Vừa', 'iPhone Giá Rẻ']);
        $this->get(route('products.index'))->assertSeeInOrder(['iPhone Giá Cao', 'iPhone Giá Rẻ', 'iPhone Giá Vừa']);
    }

    public function test_sort_by_discount_orders_highest_percent_off_first(): void
    {
        $small = $this->makeProduct([
            'name' => 'iPhone Giảm Ít', 'slug' => 'iphone-giam-it',
            'base_price' => 19000000, 'compare_at_price' => 20000000,
        ]);
        $this->makeVariant($small);

        $big = $this->makeProduct([
            'name' => 'iPhone Giảm Nhiều', 'slug' => 'iphone-giam-nhieu',
            'base_price' => 15000000, 'compare_at_price' => 20000000,
        ]);
        $this->makeVariant($big);

        $response = $this->get(route('products.index', ['sort' => 'discount']));

        $response->assertOk();
        $response->assertSeeInOrder(['iPhone Giảm Nhiều', 'iPhone Giảm Ít']);
    }

    public function test_sort_by_best_selling_excludes_cancelled_orders(): void
    {
        $lowSeller = $this->makeProduct(['name' => 'iPhone Ít Bán', 'slug' => 'iphone-it-ban']);
        $lowVariant = $this->makeVariant($lowSeller);

        $bestSeller = $this->makeProduct(['name' => 'iPhone Bán Chạy', 'slug' => 'iphone-ban-chay']);
        $bestVariant = $this->makeVariant($bestSeller);

        // Real (paid) demand: 5 units of the eventual best seller.
        $paidOrder = Order::create([
            'order_code' => 'ORD-PAID-1',
            'total_amount' => 5 * $bestVariant->price,
            'payment_method' => 'cod',
            'status' => Order::STATUS_PAID,
        ]);
        OrderItem::create([
            'order_id' => $paidOrder->id,
            'variant_id' => $bestVariant->id,
            'product_name_snapshot' => $bestSeller->name,
            'variant_label_snapshot' => $bestVariant->label,
            'price_snapshot' => $bestVariant->price,
            'quantity' => 5,
        ]);

        // A cancelled order for 100 units — must not count toward "bán chạy".
        $cancelledOrder = Order::create([
            'order_code' => 'ORD-CANCELLED-1',
            'total_amount' => 100 * $lowVariant->price,
            'payment_method' => 'cod',
            'status' => Order::STATUS_CANCELLED,
        ]);
        OrderItem::create([
            'order_id' => $cancelledOrder->id,
            'variant_id' => $lowVariant->id,
            'product_name_snapshot' => $lowSeller->name,
            'variant_label_snapshot' => $lowVariant->label,
            'price_snapshot' => $lowVariant->price,
            'quantity' => 100,
        ]);

        $response = $this->get(route('products.index', ['sort' => 'best_selling']));

        $response->assertOk();
        $response->assertSeeInOrder(['iPhone Bán Chạy', 'iPhone Ít Bán']);
    }

    public function test_a_hand_edited_query_string_is_a_bad_request_not_a_server_error(): void
    {
        foreach (['sort[]=x', 'series[0][]=x', 'color[][]=1', 'q[]=a'] as $query) {
            $this->get('/san-pham?'.$query)->assertBadRequest();
            $this->get('/tim-kiem?'.$query)->assertBadRequest();
        }
    }

    public function test_array_params_on_other_storefront_pages_are_ignored(): void
    {
        $this->get('/so-sanh?slugs[]=a')->assertOk();
        $this->get('/tin-tuc?chu-de[]=a')->assertOk();
        $this->getJson('/tim-kiem/goi-y?q[]=ab')->assertOk()->assertJson(['total' => 0]);
    }

    public function test_storage_colour_stock_and_price_must_all_fit_one_version(): void
    {
        // Has a 1TB (black, 40tr) and a pink one (128GB, 20tr) — but no pink 1TB.
        $mixed = $this->makeProduct(['name' => 'iPhone Không Có Hồng 1TB']);
        $this->makeVariant($mixed, ['storage' => '1TB', 'color' => 'Đen', 'price' => 40000000]);
        $this->makeVariant($mixed, ['storage' => '128GB', 'color' => 'Hồng', 'price' => 20000000]);

        $fits = $this->makeProduct(['name' => 'iPhone Hồng 1TB']);
        $this->makeVariant($fits, ['storage' => '1TB', 'color' => 'Hồng', 'price' => 28000000]);

        $this->get('/san-pham?storage=1TB&color=H%E1%BB%93ng')->assertSee('iPhone Hồng 1TB')->assertDontSee('iPhone Không Có Hồng 1TB');
        // The 1TB costs 40tr: its cheap 128GB sibling does not pull it under 30tr.
        $this->get('/san-pham?storage=1TB&max_price=30000000')->assertSee('iPhone Hồng 1TB')->assertDontSee('iPhone Không Có Hồng 1TB');

        // The card prices the version that matched, not the 128GB.
        $this->get('/san-pham?storage=1TB')->assertSee('40.000.000đ')->assertDontSee('20.000.000đ');
        $this->get('/tim-kiem?q=iphone&storage=1TB')->assertSee('40.000.000đ')->assertDontSee('20.000.000đ');
        $this->get('/san-pham')->assertSee('20.000.000đ');

        // Stock is that version's, and a sold-out cheaper 1TB gives way to one in stock.
        $fits->variants()->first()->update(['stock_quantity' => 7]);
        $this->get('/san-pham?storage=1TB&color=H%E1%BB%93ng')->assertSee('Còn 7 máy');
        $this->makeVariant($fits, ['storage' => '1TB', 'color' => 'Xanh', 'price' => 25000000, 'stock_quantity' => 0]);
        $this->get('/san-pham?storage=1TB')->assertSee('28.000.000đ')->assertDontSee('25.000.000đ');

        // ...and opens on that version.
        $oneTb = $mixed->variants()->firstWhere('storage', '1TB');
        $link = route('products.show', ['product' => $mixed->slug, 'phien-ban' => $oneTb->id]);
        $this->get('/san-pham?storage=1TB')->assertSee(e($link), false);
        $this->get($link)->assertSee('selectedId: '.$oneTb->id.',', false);
        $this->get(route('products.show', ['product' => $mixed->slug, 'phien-ban' => 999999]))->assertOk()->assertDontSee('selectedId: null', false);

        // The only 1TB left in stock is sold out.
        $fits->variants()->update(['stock_quantity' => 0]);
        $this->get('/san-pham?storage=1TB&in_stock=1')->assertDontSee('iPhone Hồng 1TB')->assertSee('iPhone Không Có Hồng 1TB');
    }

    public function test_a_sold_out_cheaper_version_is_not_the_price_on_the_card_or_the_one_the_page_opens_on(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Hết Bản Rẻ']);
        $this->makeVariant($product, ['storage' => '256GB', 'price' => 22000000, 'stock_quantity' => 3]);
        $soldOut = $this->makeVariant($product, ['storage' => '128GB', 'price' => 18000000, 'stock_quantity' => 0]);
        $inStock = $this->makeVariant($product, ['storage' => '512GB', 'price' => 20000000, 'stock_quantity' => 3]);

        $this->get('/san-pham')->assertSee('20.000.000đ')->assertDontSee('18.000.000đ');
        $this->get(route('products.show', $product->slug))->assertSee('selectedId: '.$inStock->id.',', false);
        $this->assertNotSame($soldOut->id, $inStock->id);

        // Sorted by that same price: 20tr sits above a 19tr phone only when cheapest-first is reversed.
        $this->makeVariant($nineteen = $this->makeProduct(['name' => 'iPhone Mười Chín']), ['price' => 19000000]);
        $this->get('/san-pham?sort=price_asc')->assertSeeInOrder(['iPhone Mười Chín', 'iPhone Hết Bản Rẻ']);
        $this->get('/san-pham?sort=price_desc')->assertSeeInOrder(['iPhone Hết Bản Rẻ', 'iPhone Mười Chín']);

        // The same price on the compare page and in the trade-in estimate.
        $this->get('/so-sanh?slugs='.$product->slug.','.$nineteen->slug)->assertSee('20.000.000đ')->assertDontSee('18.000.000đ');
        $this->get(route('pages.trade-in'))->assertSee('20000000')->assertDontSee('18000000');
    }

    public function test_the_was_price_and_badge_only_go_with_the_cheapest_version(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Đang Giảm']);
        $this->makeVariant($product, ['storage' => '128GB', 'price' => 24000000]);
        $this->makeVariant($product, ['storage' => '256GB', 'price' => 26000000]);
        $product->update(['compare_at_price' => 28000000]);

        $this->get('/san-pham')->assertSee('Giảm 14%')->assertSee('28.000.000đ');
        // The 256GB is not on sale, though it costs less than the "was" price.
        $this->get('/san-pham?storage=256GB')->assertSee('26.000.000đ')->assertDontSee('Giảm 14%')->assertDontSee('28.000.000đ');
    }

    public function test_quick_compare_picks_the_phone_closest_to_the_price_on_offer(): void
    {
        $product = $this->makeProduct(['name' => 'iPhone Gốc']);
        $this->makeVariant($product, ['price' => 18000000, 'stock_quantity' => 0]);
        $this->makeVariant($product, ['price' => 20000000]);
        $this->makeVariant($this->makeProduct(['name' => 'iPhone Mười Tám']), ['price' => 18000000]);
        $closest = $this->makeProduct(['name' => 'iPhone Hai Mốt']);
        $this->makeVariant($closest, ['price' => 21000000]);

        // On offer at 20tr (the 18tr is sold out): 21tr is nearer than 18tr.
        $this->get(route('products.show', $product->slug))
            ->assertViewHas('comparisonProduct', fn ($p) => $p->is($closest));
    }

    public function test_a_price_range_typed_the_wrong_way_round_still_finds_phones(): void
    {
        $this->makeVariant($this->makeProduct(['name' => 'iPhone Tam Trung', 'base_price' => 15000000]));
        $this->makeVariant($this->makeProduct(['name' => 'iPhone Cao Cap', 'base_price' => 40000000]));

        $this->get('/san-pham?min_price=20000000&max_price=10000000')
            ->assertSee('iPhone Tam Trung')
            ->assertDontSee('iPhone Cao Cap');
    }

    public function test_ordinary_typing_in_search_and_price_boxes_is_not_an_error(): void
    {
        $this->get('/tim-kiem?q='.urlencode(str_repeat('iPhone ', 30)))->assertOk();
        $this->get('/san-pham?min_price=-1&max_price=abc')->assertOk();
        $this->get('/san-pham?min_price=10.000.000')->assertOk()->assertSee('value="10000000"', false);
    }

    public function test_error_pages_are_in_vietnamese_and_lead_somewhere(): void
    {
        $this->get('/san-pham/khong-co-that')
            ->assertNotFound()
            ->assertSee('<html lang="vi">', false)
            ->assertSee('Không tìm thấy trang')
            ->assertSee('href="'.url('/san-pham').'"', false);

        $this->get('/logout')->assertStatus(405)->assertSee('Không mở được trang này');
    }

    public function test_the_best_selling_sort_does_not_re_add_up_all_sales_on_every_view(): void
    {
        $this->get(route('products.index', ['sort' => 'best_selling']))->assertOk();

        DB::enableQueryLog();
        $this->get(route('products.index', ['sort' => 'best_selling']))->assertOk();

        $this->assertEmpty(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'order_items')));
    }

    public function test_the_mobile_filter_toggle_can_take_keyboard_focus(): void
    {
        $this->get(route('products.index'))
            ->assertSee('id="filter-toggle" class="peer sr-only lg:hidden"', false)
            ->assertDontSee('id="filter-toggle" class="peer hidden"', false);
    }

    public function test_server_errors_and_maintenance_use_the_shop_error_page(): void
    {
        config(['app.debug' => false]);
        Route::get('/_test-loi', fn () => throw new \RuntimeException('boom'));
        Route::get('/_test-bao-tri', fn () => abort(503));

        $this->get('/_test-loi')
            ->assertStatus(500)
            ->assertSee('<html lang="vi">', false)
            ->assertSee('Cửa hàng đang gặp sự cố')
            ->assertSee('href="'.url('/san-pham').'"', false);

        $this->get('/_test-bao-tri')
            ->assertStatus(503)
            ->assertSee('<html lang="vi">', false)
            ->assertSee('Cửa hàng đang bảo trì');
    }

    public function test_an_unknown_nested_query_parameter_does_not_break_the_sort_form(): void
    {
        $this->get('/san-pham?tag[x][y]=1')->assertOk();
        $this->get('/tim-kiem?q=iphone&tag[x][y]=1')->assertOk();
    }

    public function test_price_sort_uses_the_version_the_storage_filter_asks_for(): void
    {
        // Cheaper overall, dearer at 256GB.
        $a = $this->makeProduct(['name' => 'iPhone Alpha']);
        $this->makeVariant($a, ['price' => 10000000]);
        $this->makeVariant($a, ['price' => 30000000, 'storage' => '256GB']);
        $b = $this->makeProduct(['name' => 'iPhone Beta']);
        $this->makeVariant($b, ['price' => 15000000]);
        $this->makeVariant($b, ['price' => 20000000, 'storage' => '256GB']);

        $filter = ['storage' => ['256GB'], 'color' => ['Đen'], 'min_price' => 1000];
        $this->get(route('products.index', ['sort' => 'price_asc'] + $filter))->assertSeeInOrder(['iPhone Beta', 'iPhone Alpha']);
        $this->get(route('products.index', ['sort' => 'price_desc'] + $filter))->assertSeeInOrder(['iPhone Alpha', 'iPhone Beta']);
        $this->get(route('products.index', ['sort' => 'price_asc']))->assertSeeInOrder(['iPhone Alpha', 'iPhone Beta']);
    }
}
