<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    public function test_b1_coupon_active_checkbox_has_hidden_zero_and_stays_unchecked_after_validation_failure(): void
    {
        $coupon = Coupon::create([
            'code' => 'SALE10',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 10,
            'active' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.coupons.create'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="active" value="0">', false);

        $this->actingAs($this->admin)
            ->get(route('admin.coupons.edit', $coupon))
            ->assertOk()
            ->assertSee('<input type="hidden" name="active" value="0">', false);

        // Create form: unchecked active (hidden 0) + invalid percent value 150
        $createResponse = $this->actingAs($this->admin)
            ->from(route('admin.coupons.create'))
            ->post(route('admin.coupons.store'), [
                'code' => 'BADPCT',
                'type' => Coupon::TYPE_PERCENT,
                'value' => 150,
                'active' => '0',
            ]);
        $createResponse->assertRedirect(route('admin.coupons.create'));
        $createResponse->assertSessionHasErrors('value');

        $createHtml = $this->actingAs($this->admin)->get(route('admin.coupons.create'))->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="active" value="1"(?!\s+checked\b)/', $createHtml);

        // Edit form: unchecked active (hidden 0) on active coupon + invalid percent value 150
        $editResponse = $this->actingAs($this->admin)
            ->from(route('admin.coupons.edit', $coupon))
            ->patch(route('admin.coupons.update', $coupon), [
                'code' => 'SALE10',
                'type' => Coupon::TYPE_PERCENT,
                'value' => 150,
                'active' => '0',
            ]);
        $editResponse->assertRedirect(route('admin.coupons.edit', $coupon));
        $editResponse->assertSessionHasErrors('value');

        $editHtml = $this->actingAs($this->admin)->get(route('admin.coupons.edit', $coupon))->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="active" value="1"(?!\s+checked\b)/', $editHtml);
    }

    public function test_b1_announcement_active_checkbox_has_hidden_zero_and_stays_unchecked_after_validation_failure(): void
    {
        $announcement = Announcement::create([
            'title' => 'Thông báo cũ',
            'message' => 'Nội dung cũ',
            'active' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.announcements.create'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="active" value="0">', false);

        $this->actingAs($this->admin)
            ->get(route('admin.announcements.edit', $announcement))
            ->assertOk()
            ->assertSee('<input type="hidden" name="active" value="0">', false);

        // Create form: unchecked active + invalid cta_url without label
        $createResponse = $this->actingAs($this->admin)
            ->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), [
                'title' => 'Thông báo mới',
                'message' => 'Nội dung mới',
                'cta_label' => 'Xem',
                'cta_url' => '',
                'active' => '0',
            ]);
        $createResponse->assertRedirect(route('admin.announcements.create'));
        $createResponse->assertSessionHasErrors('cta_url');

        $createHtml = $this->actingAs($this->admin)->get(route('admin.announcements.create'))->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="active" value="1"(?!\s+checked\b)/', $createHtml);

        // Edit form: unchecked active on active announcement + invalid ends_at before starts_at
        $editResponse = $this->actingAs($this->admin)
            ->from(route('admin.announcements.edit', $announcement))
            ->patch(route('admin.announcements.update', $announcement), [
                'title' => 'Thông báo cũ',
                'message' => 'Nội dung cũ',
                'starts_at' => '2026-12-20T10:00',
                'ends_at' => '2026-12-10T10:00',
                'active' => '0',
            ]);
        $editResponse->assertRedirect(route('admin.announcements.edit', $announcement));
        $editResponse->assertSessionHasErrors('ends_at');

        $editHtml = $this->actingAs($this->admin)->get(route('admin.announcements.edit', $announcement))->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="active" value="1"(?!\s+checked\b)/', $editHtml);
    }

    public function test_b1_product_is_featured_checkbox_has_hidden_zero_and_stays_unchecked_after_validation_failure(): void
    {
        $product = $this->makeProduct(['is_featured' => true]);

        $this->actingAs($this->admin)
            ->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('<input type="hidden" name="is_featured" value="0">', false);

        $this->actingAs($this->admin)
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('<input type="hidden" name="is_featured" value="0">', false);

        $editResponse = $this->actingAs($this->admin)
            ->from(route('admin.products.edit', $product))
            ->patch(route('admin.products.update', $product), [
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
                'series_id' => $product->series_id,
                'name' => $product->name,
                'base_price' => 20000000,
                'compare_at_price' => 15000000,
                'status' => 'active',
                'is_featured' => '0',
            ]);
        $editResponse->assertRedirect(route('admin.products.edit', $product));
        $editResponse->assertSessionHasErrors('compare_at_price');

        $editHtml = $this->actingAs($this->admin)->get(route('admin.products.edit', $product))->getContent();
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="is_featured" value="1"(?!\s+checked\b)/', $editHtml);
    }

    public function test_b2_compare_at_price_validation_error_names_the_right_fields(): void
    {
        $product = $this->makeProduct();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.products.edit', $product))
            ->patch(route('admin.products.update', $product), [
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
                'series_id' => $product->series_id,
                'name' => $product->name,
                'base_price' => 20000000,
                'compare_at_price' => 15000000,
                'status' => 'active',
            ]);

        $response->assertSessionHasErrors([
            'compare_at_price' => 'Giá trước khi giảm phải lớn hơn 20000000.',
        ]);
    }

    public function test_b3_category_with_child_categories_cannot_be_deleted(): void
    {
        $parent = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $child = Category::create(['name' => 'iPhone cũ', 'slug' => 'iphone-cu', 'parent_id' => $parent->id]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $parent));

        $response->assertRedirect(route('admin.categories.index'));
        $response->assertSessionHas('error', 'Không thể xoá danh mục vì vẫn còn sản phẩm hoặc danh mục con thuộc danh mục này.');
        $this->assertModelExists($parent);
        $this->assertSame($parent->id, $child->fresh()->parent_id);
    }

    public function test_b4_prune_demo_keeps_admin_product_whose_slug_has_four_digit_suffix(): void
    {
        $this->seed(DatabaseSeeder::class);

        $demo = Product::factory()->create([
            'name' => 'iPhone 15 Pro 4821',
            'slug' => 'iphone-15-pro-4821',
        ]);
        $adminAdded = Product::factory()->create([
            'name' => 'iPhone 15 Pro',
            'slug' => 'iphone-15-pro-1234',
        ]);

        $this->artisan('products:prune-demo', ['--force' => true])->assertSuccessful();

        $this->assertModelMissing($demo);
        $this->assertModelExists($adminAdded);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai']);
        $brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);
        $series = ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series']);

        return Product::create(array_merge([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'series_id' => $series->id,
            'name' => 'iPhone 15',
            'slug' => 'iphone-15',
            'base_price' => 20000000,
            'status' => 'active',
            'is_featured' => false,
        ], $overrides));
    }
}
