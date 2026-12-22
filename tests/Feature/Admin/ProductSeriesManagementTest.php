<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSeriesManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/admin/product-series');

        $response->assertRedirect('/login');
    }

    public function test_non_admin_cannot_access_product_series(): void
    {
        $response = $this->actingAs($this->regularUser)->get('/admin/product-series');

        $response->assertForbidden();
    }

    public function test_admin_can_view_product_series_index(): void
    {
        ProductSeries::create([
            'name' => 'iPhone 15 Series',
            'slug' => 'iphone-15-series',
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/product-series');

        $response->assertOk();
        $response->assertSee('iPhone 15 Series');
    }

    public function test_save_and_error_messages_are_announced_inside_the_main_region(): void
    {
        $saved = $this->actingAs($this->admin)->followingRedirects()->post('/admin/product-series', ['name' => 'Dòng Khác'])->getContent();
        $failed = $this->actingAs($this->admin)->followingRedirects()->from('/admin/product-series/create')->post('/admin/product-series', ['name' => ''])->getContent();

        // Outside <main> and without a role, a screen reader never hears "saved".
        $this->assertMatchesRegularExpression('#<main[^>]*>\s*<div role="status"#', $saved);
        $this->assertMatchesRegularExpression('#<main[^>]*>\s*<div role="alert"#', $failed);
    }

    public function test_admin_can_create_product_series(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/product-series', [
            'name' => 'iPhone 16 Series',
            'description' => 'Thế hệ iPhone mới nhất',
            'sort_order' => '',
        ]);

        $response->assertRedirect(route('admin.product-series.index'));
        $response->assertSessionHas('status', 'Đã tạo dòng sản phẩm.');

        $series = ProductSeries::where('name', 'iPhone 16 Series')->first();
        $this->assertNotNull($series);
        $this->assertSame('iphone-16-series', $series->slug);
        $this->assertSame('Thế hệ iPhone mới nhất', $series->description);
        $this->assertSame(1, $series->sort_order);
    }

    public function test_a_description_longer_than_its_column_is_refused_not_a_server_error(): void
    {
        $this->actingAs($this->admin)->post('/admin/product-series', [
            'name' => 'iPhone 17 Series', 'description' => str_repeat('a', 256),
        ])->assertSessionHasErrors('description');
    }

    public function test_admin_can_update_product_series(): void
    {
        $series = ProductSeries::create([
            'name' => 'iPhone 14 Series',
            'slug' => 'iphone-14-series',
            'sort_order' => 5,
        ]);

        $response = $this->actingAs($this->admin)->patch("/admin/product-series/{$series->id}", [
            'name' => 'iPhone 14 Series Pro',
            'description' => 'Cập nhật mô tả',
            'sort_order' => 10,
        ]);

        $response->assertRedirect(route('admin.product-series.index'));
        $response->assertSessionHas('status', 'Đã cập nhật dòng sản phẩm.');

        $series->refresh();
        $this->assertSame('iPhone 14 Series Pro', $series->name);
        $this->assertSame('iphone-14-series', $series->slug); // shared links keep working
        $this->assertSame(10, $series->sort_order);
    }

    public function test_admin_can_delete_unused_product_series(): void
    {
        $series = ProductSeries::create([
            'name' => 'iPhone 13 Series',
            'slug' => 'iphone-13-series',
        ]);

        $response = $this->actingAs($this->admin)->delete("/admin/product-series/{$series->id}");

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Đã xoá dòng sản phẩm.');
        $this->assertDatabaseMissing('product_series', ['id' => $series->id]);
    }

    public function test_deleting_product_series_with_products_is_blocked(): void
    {
        $category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $series = ProductSeries::create([
            'name' => 'iPhone 15 Series',
            'slug' => 'iphone-15-series',
        ]);

        Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'series_id' => $series->id,
            'name' => 'iPhone 15 Pro Max',
            'slug' => 'iphone-15-pro-max',
            'base_price' => 30000000,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)->delete("/admin/product-series/{$series->id}");

        $response->assertRedirect();
        $response->assertSessionHas('error', 'Không thể xoá dòng sản phẩm vì vẫn còn sản phẩm thuộc dòng này.');
        $this->assertDatabaseHas('product_series', ['id' => $series->id]);
    }

    public function test_a_name_with_no_letters_or_digits_is_refused(): void
    {
        $this->actingAs($this->admin)->post(route('admin.brands.store'), ['name' => '???'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => '📱'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post(route('admin.product-series.store'), ['name' => '—'])->assertSessionHasErrors('name');
    }

    public function test_renaming_a_category_or_series_updates_product_search(): void
    {
        $category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $series = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);
        Product::create([
            'category_id' => $category->id, 'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => $series->id, 'name' => 'Máy A', 'slug' => 'may-a', 'base_price' => 1, 'status' => 'active',
        ]);

        $this->actingAs($this->admin)->put(route('admin.categories.update', $category), ['name' => 'Smartphone']);
        $this->actingAs($this->admin)->put(route('admin.product-series.update', $series), ['name' => 'Dòng Mới']);

        $this->assertSame(1, Product::search('smartphone')->count());
        $this->assertSame(1, Product::search('dong moi')->count());
        $this->assertSame(0, Product::search('dien thoai')->count());
    }

    public function test_products_in_a_subcategory_show_under_the_parent_category(): void
    {
        $parent = Category::create(['name' => 'Máy cũ', 'slug' => 'may-cu']);
        $child = Category::create(['name' => 'iPhone cũ', 'slug' => 'iphone-cu', 'parent_id' => $parent->id]);
        Product::create([
            'category_id' => $child->id, 'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 13 Series', 'slug' => 'iphone-13-series'])->id,
            'name' => 'iPhone 13 Cũ', 'slug' => 'iphone-13-cu', 'base_price' => 1, 'status' => 'active',
        ]);

        $this->get('/san-pham')->assertSee('value="may-cu"', false);
        $this->get('/san-pham?category=may-cu')->assertSee('iPhone 13 Cũ');
    }

    public function test_a_category_cannot_be_its_own_parent_or_nest_two_levels_deep(): void
    {
        $top = Category::create(['name' => 'Máy cũ', 'slug' => 'may-cu']);
        $child = Category::create(['name' => 'iPhone cũ', 'slug' => 'iphone-cu', 'parent_id' => $top->id]);

        $this->actingAs($this->admin)->put(route('admin.categories.update', $top), ['name' => 'Máy cũ', 'parent_id' => $top->id])
            ->assertSessionHasErrors('parent_id');
        $this->actingAs($this->admin)->put(route('admin.categories.update', $top), ['name' => 'Máy cũ', 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Cấp ba', 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');
        $other = Category::create(['name' => 'Phụ kiện', 'slug' => 'phu-kien']);
        $this->actingAs($this->admin)->put(route('admin.categories.update', $top), ['name' => 'Máy cũ', 'parent_id' => $other->id])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_a_name_that_slugs_like_another_series_is_refused_but_a_series_keeps_its_own(): void
    {
        $series = ProductSeries::create(['name' => 'iPhone 16 Series', 'slug' => 'iphone-16-series']);

        $this->actingAs($this->admin)->from('/admin/product-series/create')
            ->post('/admin/product-series', ['name' => 'IPHONE 16 series'])
            ->assertSessionHasErrors(['name' => 'Đã có dòng sản phẩm khác trùng tên này, hoặc từng mang tên này.']);
        $this->assertSame(1, ProductSeries::where('slug', 'iphone-16-series')->count());

        $this->actingAs($this->admin)->put("/admin/product-series/{$series->id}", ['name' => 'iPhone 16 Series'])
            ->assertSessionHasNoErrors();
    }
}
