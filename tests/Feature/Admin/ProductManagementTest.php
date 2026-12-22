<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    private Category $category;

    private Brand $brand;

    private ProductSeries $series;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->admin = User::forceCreate([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => 'password',
            'is_admin' => true,
        ]);

        $this->regularUser = User::create([
            'name' => 'User',
            'email' => 'user@test.com',
            'password' => 'password',
        ]);

        $this->category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $this->brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $this->series = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);
    }

    public function test_admin_finds_a_product_by_the_sku_on_the_box(): void
    {
        foreach (['iPhone Hộp' => 'IP15-BLK-128', 'Galaxy Khác' => 'SS-S24-256'] as $name => $sku) {
            $product = Product::create(['category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
                'name' => $name, 'slug' => Str::slug($name), 'base_price' => 1000000, 'status' => 'active']);
            ProductVariant::create(['product_id' => $product->id, 'color' => 'Đen', 'storage' => '128GB', 'price' => 1000000, 'sku' => $sku, 'stock_quantity' => 1]);
        }

        $this->actingAs($this->admin)->get(route('admin.products.index', ['search' => 'ip15-blk']))
            ->assertOk()->assertSee('iPhone Hộp')->assertDontSee('Galaxy Khác');
    }

    public function test_admin_adds_a_brand_once_and_can_remove_one_with_no_products(): void
    {
        $this->actingAs($this->admin)->post(route('admin.brands.store'), ['name' => 'Samsung'])->assertRedirect(route('admin.brands.index'));
        $this->actingAs($this->admin)->post(route('admin.brands.store'), ['name' => 'SAMSUNG'])->assertSessionHasErrors('name');
        $this->assertSame(1, Brand::where('slug', 'samsung')->count());

        $this->actingAs($this->admin)->delete(route('admin.brands.destroy', Brand::firstWhere('slug', 'samsung')))->assertSessionHas('status', 'Đã xoá thương hiệu.');
        $this->assertNull(Brand::firstWhere('slug', 'samsung'));
    }

    public function test_an_empty_category_can_be_deleted_and_leaves_the_menu(): void
    {
        $empty = Category::create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);

        $this->actingAs($this->admin)->delete(route('admin.categories.destroy', $empty))->assertSessionHas('status', 'Đã xoá danh mục.');
        $this->assertNull($empty->fresh());
    }

    public function test_non_admin_cannot_access_admin_panel(): void
    {
        $response = $this->actingAs($this->regularUser)->get('/admin');

        $response->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/admin');

        $response->assertRedirect('/login');
    }

    public function test_admin_can_create_product_with_thumbnail_upload(): void
    {
        $file = UploadedFile::fake()->image('phone.jpg');

        $response = $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'base_price' => 20000000,
            'status' => 'active',
            'thumbnail' => $file,
        ]);

        $product = Product::first();

        $response->assertRedirect(route('admin.products.edit', $product));
        $this->assertNotNull($product->thumbnail);
        Storage::disk('public')->assertExists('products/'.basename($product->thumbnail));
    }

    public function test_admin_can_add_variant_and_image_to_product(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/variants", [
            'color' => 'Đen',
            'storage' => '128GB',
            'price' => 20000000,
            'sku' => 'SKU-TEST-1',
            'stock_quantity' => 10,
        ])->assertRedirect();

        $this->assertSame(1, $product->variants()->count());

        // A slipped "0" must not put a phone on sale for free.
        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/variants", [
            'color' => 'Trắng', 'storage' => '128GB', 'price' => 0,
            'sku' => 'SKU-TEST-0', 'stock_quantity' => 10,
        ])->assertSessionHasErrors('price');
        $this->assertSame(1, $product->variants()->count());

        $image = UploadedFile::fake()->image('gallery.jpg');

        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/images", [
            'images' => [$image],
        ])->assertRedirect();

        $this->assertSame(1, $product->images()->count());
        Storage::disk('public')->assertExists('products/'.basename($product->images()->first()->url));
    }

    public function test_saving_a_variant_keeps_units_sold_while_the_form_was_open(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Stock',
            'slug' => 'iphone-stock',
            'base_price' => 20000000,
            'status' => 'active',
        ]);
        $variant = $product->variants()->create([
            'color' => 'Đen', 'storage' => '128GB', 'price' => 20000000, 'sku' => 'SKU-STOCK', 'stock_quantity' => 5,
        ]);

        // The admin opened the form at 5; two units sold before they saved.
        $variant->decrement('stock_quantity', 2);
        $form = ['color' => 'Đen', 'storage' => '128GB', 'price' => 19000000, 'sku' => 'SKU-STOCK', 'stock_seen' => 5];

        $this->actingAs($this->admin)->patch("/admin/products/{$product->slug}/variants/{$variant->id}", $form + ['stock_quantity' => 5])->assertRedirect();
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertEquals(19000000, $variant->fresh()->price);

        // Adding 4 to what they saw adds 4 to what is there now.
        $this->actingAs($this->admin)->patch("/admin/products/{$product->slug}/variants/{$variant->id}", $form + ['stock_quantity' => 9])->assertRedirect();
        $this->assertSame(7, $variant->fresh()->stock_quantity);
    }

    public function test_admin_can_toggle_product_status_to_hide_and_show_it(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.toggle-status', $product))
            ->assertRedirect();

        $this->assertSame('inactive', $product->fresh()->status);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.toggle-status', $product))
            ->assertRedirect();

        $this->assertSame('active', $product->fresh()->status);
    }

    public function test_admin_can_toggle_product_featured_flag_for_homepage_slider(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->assertFalse($product->is_featured);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.toggle-featured', $product))
            ->assertRedirect();

        $this->assertTrue($product->fresh()->is_featured);

        $this->actingAs($this->admin)
            ->patch(route('admin.products.toggle-featured', $product))
            ->assertRedirect();

        $this->assertFalse($product->fresh()->is_featured);
    }

    public function test_admin_can_set_featured_tagline_when_updating_product(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), [
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => $product->name,
            'base_price' => $product->base_price,
            'status' => 'active',
            'is_featured' => '1',
            'featured_tagline' => 'Camera vượt trội, hiệu năng đỉnh cao.',
        ])->assertRedirect();

        $product->refresh();
        $this->assertTrue($product->is_featured);
        $this->assertSame('Camera vượt trội, hiệu năng đỉnh cao.', $product->featured_tagline);
    }

    public function test_updating_product_rejects_featured_tagline_over_160_characters(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), [
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => $product->name,
            'base_price' => $product->base_price,
            'status' => 'active',
            'featured_tagline' => str_repeat('a', 161),
        ])->assertInvalid(['featured_tagline']);
    }

    public function test_admin_can_set_compare_at_price_to_show_a_discount(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), [
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => $product->name,
            'base_price' => 18000000,
            'compare_at_price' => 20000000,
            'status' => 'active',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('20000000.00', $product->compare_at_price);
        $this->assertSame(10, $product->discount_percent);
    }

    public function test_updating_product_rejects_compare_at_price_not_greater_than_base_price(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), [
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => $product->name,
            'base_price' => 20000000,
            'compare_at_price' => 20000000,
            'status' => 'active',
        ])->assertInvalid(['compare_at_price']);
    }

    public function test_toggling_product_status_busts_category_and_series_nav_cache(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        // Prime both caches while the product is still active.
        $this->assertTrue(Category::navList()->contains('id', $this->category->id));
        $this->assertTrue(ProductSeries::navList()->contains('id', $this->series->id));

        $this->actingAs($this->admin)->patch(route('admin.products.toggle-status', $product))->assertRedirect();

        // Hiding the only product in this category/series should drop both
        // from the nav immediately, not after the cache's 1-hour TTL.
        $this->assertFalse(Category::navList()->contains('id', $this->category->id));
        $this->assertFalse(ProductSeries::navList()->contains('id', $this->series->id));
    }

    public function test_specifications_are_read_one_label_value_per_line(): void
    {
        $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Specs', 'base_price' => 20000000, 'status' => 'active',
            'specifications' => "Màn hình: 6.1 inch\r\nkhông có dấu hai chấm\n\nGiờ sạc: 1:30\nTrống:   \n",
        ]);

        $this->assertSame(['Màn hình' => '6.1 inch', 'Giờ sạc' => '1:30'], Product::firstWhere('name', 'iPhone Specs')->specifications);
    }

    public function test_admin_can_create_a_category(): void
    {
        $this->actingAs($this->admin)->post('/admin/categories', ['name' => 'Phụ kiện'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', ['name' => 'Phụ kiện']);
    }

    public function test_deleting_category_with_products_is_blocked(): void
    {
        Product::create([
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'series_id' => $this->series->id,
            'name' => 'iPhone Test',
            'slug' => 'iphone-test',
            'base_price' => 20000000,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)->delete("/admin/categories/{$this->category->id}");

        $response->assertRedirect();
        $this->assertNotNull($this->category->fresh());

        // Same for its brand and series: the product stays, nothing is deleted with them.
        $this->actingAs($this->admin)->delete("/admin/brands/{$this->brand->id}")->assertSessionHas('error');
        $this->actingAs($this->admin)->delete("/admin/product-series/{$this->series->id}")->assertSessionHas('error');
        $this->assertNotNull($this->brand->fresh());
        $this->assertNotNull($this->series->fresh());
        $this->assertSame(1, Product::count());
    }

    public function test_deleting_an_image_or_its_product_removes_the_files_from_disk(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);
        $upload = fn () => $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [UploadedFile::fake()->image('gallery.jpg')],
        ]);
        $filesOf = fn ($image) => ['products/'.basename($image->url), 'products/'.basename($image->thumb_url)];

        $upload();
        $image = $product->images()->first();
        Storage::disk('public')->assertExists($filesOf($image));

        $this->actingAs($this->admin)->delete(route('admin.products.images.destroy', [$product, $image]));
        Storage::disk('public')->assertMissing($filesOf($image));

        $upload();
        $image = $product->images()->first();
        // A seeded photo hosted elsewhere is not ours to delete and must not trip the cleanup.
        $product->images()->create(['url' => 'https://cdn.example.com/a.jpg', 'thumb_url' => 'https://cdn.example.com/a.jpg', 'sort_order' => 9]);

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product))->assertRedirect();
        Storage::disk('public')->assertMissing($filesOf($image));
    }

    public function test_a_name_that_slugs_like_an_existing_one_is_refused_not_a_server_error(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.brands.store'), ['name' => 'APPLE'])
            ->assertSessionHasErrors('name');

        $other = Category::create(['name' => 'Máy tính bảng', 'slug' => 'may-tinh-bang']);
        $this->actingAs($this->admin)
            ->put(route('admin.categories.update', $other), ['name' => 'Điện Thoại'])
            ->assertSessionHasErrors('name');

        // Saving a record under its own name is not a clash.
        $this->actingAs($this->admin)
            ->put(route('admin.categories.update', $this->category), ['name' => 'Điện thoại'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_replaced_or_deleted_thumbnail_is_removed_from_disk(): void
    {
        $fields = fn (array $extra = []) => array_merge([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'base_price' => 20000000, 'status' => 'active',
        ], $extra);
        $filesOf = fn (Product $p) => ['products/'.basename($p->thumbnail), 'products/'.basename($p->thumbnail_thumb)];

        $this->actingAs($this->admin)->post('/admin/products', $fields(['thumbnail' => UploadedFile::fake()->image('a.jpg')]));
        $product = Product::first();
        $first = $filesOf($product);

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $fields(['thumbnail' => UploadedFile::fake()->image('b.jpg')]));
        Storage::disk('public')->assertMissing($first);
        $second = $filesOf($product->fresh());
        Storage::disk('public')->assertExists($second);

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product));
        Storage::disk('public')->assertMissing($second);
    }

    public function test_prices_and_stock_beyond_what_the_columns_hold_are_refused(): void
    {
        $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => str_repeat('iPhone ', 40), 'base_price' => 329900000000, 'status' => 'active',
        ])->assertSessionHasErrors('base_price');

        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);
        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/variants", [
            'color' => 'Đen', 'storage' => '128GB', 'price' => 329900000000, 'sku' => 'SKU-BIG', 'stock_quantity' => 99999999999,
        ])->assertSessionHasErrors(['price', 'stock_quantity']);

        // MySQL's TEXT column ends at 64 KB: an over-long description is refused, not a 500.
        $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Dài', 'base_price' => 20000000, 'status' => 'active', 'description' => str_repeat('ệ', 20001),
        ])->assertSessionHasErrors('description');

        $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => str_repeat('iPhone ', 36), 'base_price' => 20000000, 'status' => 'active',
        ]);
        $this->assertLessThanOrEqual(255, strlen(Product::latest('id')->first()->slug));
    }

    public function test_errors_name_fields_in_vietnamese_and_prices_show_without_decimals(): void
    {
        $this->actingAs($this->admin)->from('/admin/products/create')->post('/admin/products', ['name' => 'X', 'base_price' => 1, 'status' => 'active'])
            ->assertSessionHasErrors(['category_id' => 'Danh mục không được bỏ trống.']);

        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 23800000, 'status' => 'active',
        ]);
        $product->variants()->create(['color' => 'Đen', 'storage' => '128GB', 'price' => 23800000, 'sku' => 'SKU-DEC', 'stock_quantity' => 1]);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))
            ->assertSee('value="23800000"', false)
            ->assertDontSee('23800000.00');
    }

    public function test_the_list_price_follows_the_cheapest_version(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/variants", ['color' => 'Đen', 'storage' => '256GB', 'price' => 23000000, 'sku' => 'SKU-A', 'stock_quantity' => 1]);
        $this->assertEquals(23000000, $product->fresh()->base_price);

        $this->actingAs($this->admin)->post("/admin/products/{$product->slug}/variants", ['color' => 'Đen', 'storage' => '128GB', 'price' => 21500000, 'sku' => 'SKU-B', 'stock_quantity' => 1]);
        $this->assertEquals(21500000, $product->fresh()->base_price);

        $cheap = $product->variants()->where('sku', 'SKU-B')->first();
        $this->actingAs($this->admin)->delete("/admin/products/{$product->slug}/variants/{$cheap->id}");
        $this->assertEquals(23000000, $product->fresh()->base_price);

        // A price typed in the product form cannot pull it away from the versions.
        $product->update(['base_price' => 1000]);
        $this->assertEquals(23000000, $product->fresh()->base_price);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))->assertSee('Tự lấy theo phiên bản rẻ nhất');
    }

    public function test_a_version_price_rise_past_the_old_price_does_not_block_saving_the_product(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 19000000, 'compare_at_price' => 20000000, 'status' => 'active',
        ]);
        $variant = $product->variants()->create(['color' => 'Đen', 'storage' => '128GB', 'price' => 19000000, 'sku' => 'SKU-C', 'stock_quantity' => 1]);

        // The "was" price is no longer above the price: it would show no badge, only block the form.
        $variant->update(['price' => 21000000]);
        $this->assertNull($product->fresh()->compare_at_price);

        $this->actingAs($this->admin)->put("/admin/products/{$product->slug}", [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test mới', 'base_price' => 21000000, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertSame('iPhone Test mới', $product->fresh()->name);
    }

    public function test_a_phone_photo_taken_upright_is_stored_upright(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);

        // A 40x20 JPEG with EXIF Orientation 6: the phone was held upright, so it shows as 20x40.
        $gd = imagecreatetruecolor(40, 20);
        ob_start();
        imagejpeg($gd);
        $jpeg = ob_get_clean();
        $tiff = "MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00\x00\x00\x00\x00";
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;
        $path = tempnam(sys_get_temp_dir(), 'exif');
        file_put_contents($path, substr($jpeg, 0, 2).$app1.substr($jpeg, 2));

        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [new UploadedFile($path, 'portrait.jpg', 'image/jpeg', null, true)],
        ])->assertSessionHasNoErrors();

        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get('products/'.basename($product->images()->first()->url)));
        $this->assertSame([20, 40], [$width, $height]);
    }

    public function test_iphone_heic_photos_and_huge_images_are_refused_with_a_clear_message(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);

        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [UploadedFile::fake()->create('IMG_0001.heic', 100, 'image/heic')],
        ])->assertSessionHasErrors(['images.0' => 'Chỉ nhận ảnh JPG, PNG, WebP hoặc GIF. Ảnh HEIC từ iPhone: đổi sang JPG trước khi tải lên.']);

        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [UploadedFile::fake()->image('huge.png', 7000, 10)],
        ])->assertSessionHasErrors(['images.0' => 'Ảnh quá lớn (mỗi cạnh tối đa 6000 điểm ảnh) hoặc file không phải ảnh hợp lệ.']);

        // A phone photo of ~10 MB is fine; past 12 MB the message says so in MB, not kilobytes.
        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [UploadedFile::fake()->image('IMG_0002.jpg', 400, 300)->size(10 * 1024)],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), [
            'images' => [UploadedFile::fake()->image('IMG_0003.jpg', 400, 300)->size(13 * 1024)],
        ])->assertSessionHasErrors(['images.0' => 'Ảnh nặng quá 12 MB, hãy chọn ảnh nhẹ hơn.']);

        // An SVG can carry script; it is refused, and the service never stores a file as uploaded.
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($this->admin)->post(route('admin.products.images.store', $product), ['images' => [$svg]])
            ->assertSessionHasErrors('images.0');
        $this->expectException(\InvalidArgumentException::class);
        app(ImageUploadService::class)->store($svg, 'products');
    }

    public function test_a_version_name_cannot_run_script_in_the_delete_prompt(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);
        $product->variants()->create(['color' => "Đen'); alert(1);//", 'storage' => '128GB', 'price' => 20000000, 'sku' => 'SKU-X', 'stock_quantity' => 1]);

        // Inside an onsubmit attribute the browser decodes &#039; back to a quote,
        // so the label must be JS-encoded (\u0027), not only HTML-escaped.
        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))
            ->assertDontSee("confirm('Xoá biến thể Đen&#039;", false)
            ->assertSee('\u0027); alert(1);\/\/', false);
    }

    public function test_a_form_over_the_php_limit_explains_the_photo_size(): void
    {
        $tooBig = ini_parse_quantity(ini_get('post_max_size')) + 1;

        $this->actingAs($this->admin)->call('POST', route('admin.products.store'), server: ['CONTENT_LENGTH' => $tooBig])
            ->assertStatus(413)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('File tải lên quá lớn')
            ->assertSee('12 MB');
    }

    public function test_a_version_is_saved_in_one_spelling_and_only_once(): void
    {
        $product = Product::create([
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 20000000, 'status' => 'active',
        ]);
        $url = "/admin/products/{$product->slug}/variants";
        $form = ['color' => 'Đen', 'storage' => '256 gb', 'price' => 20000000, 'sku' => 'A', 'stock_quantity' => 1];

        $this->actingAs($this->admin)->post($url, $form)->assertSessionHasNoErrors();
        $first = $product->variants()->sole();
        $this->assertSame('256GB', $first->storage);

        // Same pair, other capitals: refused, and the form keeps what was typed.
        $this->from(route('admin.products.edit', $product))->post($url, ['color' => ' đen ', 'sku' => 'GO-LAI'] + $form)->assertSessionHasErrors('storage');
        $this->get(route('admin.products.edit', $product))->assertSee('value="GO-LAI"', false);

        $this->post($url, ['color' => 'đen', 'storage' => '1 tb', 'sku' => 'B'] + $form)->assertSessionHasNoErrors();
        $second = $product->variants()->where('sku', 'B')->sole();
        $this->assertSame(['Đen', '1TB'], [$second->color, $second->storage]);

        // Saving a version as itself is fine; as the other one is not.
        $this->patch("{$url}/{$first->id}", $form)->assertSessionHasNoErrors();
        $this->patch("{$url}/{$second->id}", ['sku' => 'B'] + $form)->assertSessionHasErrors('storage');
    }

    public function test_highlights_can_be_edited_and_uploads_are_saved_without_the_host(): void
    {
        $this->actingAs($this->admin)->post('/admin/products', [
            'category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'series_id' => $this->series->id,
            'name' => 'iPhone Mới', 'base_price' => 20000000, 'status' => 'active',
            'spec_highlights' => "Pin: 3.349 mAh\nCamera sau: 48 + 12 MP", 'thumbnail' => UploadedFile::fake()->image('a.jpg'),
        ])->assertSessionHasNoErrors();

        $product = Product::where('name', 'iPhone Mới')->sole();
        $this->assertSame(['Pin' => '3.349 mAh', 'Camera sau' => '48 + 12 MP'], $product->spec_highlights);
        $this->assertStringStartsWith('/storage/products/', $product->thumbnail);
    }

    public function test_a_date_past_what_the_database_holds_is_refused(): void
    {
        $this->actingAs($this->admin)->post('/admin/coupons', ['code' => 'XA', 'type' => 'fixed', 'value' => 1000, 'expires_at' => '2040-01-01'])->assertSessionHasErrors('expires_at');
        $this->post('/admin/announcements', ['title' => 'Xa', 'starts_at' => '2040-01-01', 'ends_at' => '2041-01-01'])->assertSessionHasErrors(['starts_at', 'ends_at']);
        $this->post('/admin/posts', ['published_at' => '2040-01-01'])->assertSessionHasErrors('published_at');
    }
}
