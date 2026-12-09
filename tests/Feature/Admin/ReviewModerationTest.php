<?php

namespace Tests\Feature\Admin;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);
        $this->regularUser = User::create(['name' => 'User', 'email' => 'user@test.com', 'password' => 'password']);

        $this->product = $this->createProduct('iPhone Moderation', 'iphone-moderation');
    }

    private function createProduct(string $name, string $slug): Product
    {
        return Product::create([
            'category_id' => Category::firstOrCreate(['slug' => 'dien-thoai'], ['name' => 'Điện thoại'])->id,
            'brand_id' => Brand::firstOrCreate(['slug' => 'apple'], ['name' => 'Apple'])->id,
            'series_id' => ProductSeries::firstOrCreate(['slug' => 'iphone-series'], ['name' => 'iPhone Series'])->id,
            'name' => $name, 'slug' => $slug, 'base_price' => 20000000, 'status' => 'active',
        ]);
    }

    private function createReview(string $content, int $rating = 5, bool $hidden = false, ?Product $product = null): Review
    {
        $reviewer = User::create([
            'name' => 'Reviewer '.$content,
            'email' => uniqid().'@test.com',
            'password' => 'password',
        ]);

        return Review::create([
            'product_id' => ($product ?? $this->product)->id,
            'user_id' => $reviewer->id,
            'rating' => $rating,
            'content' => $content,
            'is_hidden' => $hidden,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/reviews')->assertRedirect('/login');
    }

    public function test_non_admin_cannot_access_reviews(): void
    {
        $this->actingAs($this->regularUser)->get('/admin/reviews')->assertForbidden();
    }

    public function test_admin_sees_review_list_with_product_and_user(): void
    {
        $this->createReview('May dung rat muot');

        $this->actingAs($this->admin)->get(route('admin.reviews.index'))
            ->assertOk()
            ->assertSee('May dung rat muot')
            ->assertSee('iPhone Moderation')
            ->assertSee('Reviewer May dung rat muot');
    }

    public function test_status_filter_shows_only_hidden_or_visible_reviews(): void
    {
        $this->createReview('Noi dung dang hien');
        $this->createReview('Noi dung da bi an', hidden: true);

        $this->actingAs($this->admin)->get(route('admin.reviews.index', ['status' => 'hidden']))
            ->assertSee('Noi dung da bi an')
            ->assertDontSee('Noi dung dang hien');

        $this->actingAs($this->admin)->get(route('admin.reviews.index', ['status' => 'visible']))
            ->assertSee('Noi dung dang hien')
            ->assertDontSee('Noi dung da bi an');
    }

    public function test_rating_and_product_name_filters_narrow_the_list(): void
    {
        $other = $this->createProduct('Galaxy Khac', 'galaxy-khac');
        $this->createReview('Review nam sao', rating: 5);
        $this->createReview('Review mot sao', rating: 1);
        $this->createReview('Review san pham khac', product: $other);

        $this->actingAs($this->admin)->get(route('admin.reviews.index', ['rating' => 1]))
            ->assertSee('Review mot sao')
            ->assertDontSee('Review nam sao');

        $this->actingAs($this->admin)->get(route('admin.reviews.index', ['q' => 'Galaxy']))
            ->assertSee('Review san pham khac')
            ->assertDontSee('Review mot sao');
    }

    public function test_toggle_hidden_hides_then_unhides_with_messages(): void
    {
        $review = $this->createReview('Can an di');

        $this->actingAs($this->admin)->patch(route('admin.reviews.toggle-hidden', $review))
            ->assertSessionHas('status', 'Đã ẩn đánh giá.');
        $this->assertTrue($review->fresh()->is_hidden);

        $this->actingAs($this->admin)->patch(route('admin.reviews.toggle-hidden', $review))
            ->assertSessionHas('status', 'Đã hiện lại đánh giá.');
        $this->assertFalse($review->fresh()->is_hidden);
    }

    public function test_non_admin_cannot_toggle_or_delete_a_review(): void
    {
        $review = $this->createReview('Khong duoc dong vao');

        $this->actingAs($this->regularUser)->patch(route('admin.reviews.toggle-hidden', $review))->assertForbidden();
        $this->actingAs($this->regularUser)->delete(route('admin.reviews.destroy', $review))->assertForbidden();

        $this->assertFalse($review->fresh()->is_hidden);
    }

    public function test_admin_can_delete_a_review(): void
    {
        $review = $this->createReview('Xoa di');

        $this->actingAs($this->admin)->delete(route('admin.reviews.destroy', $review))
            ->assertSessionHas('status', 'Đã xoá đánh giá.');

        $this->assertModelMissing($review);
    }

    public function test_hidden_review_is_not_shown_on_product_page(): void
    {
        $this->createReview('Binh luan hien thi', rating: 4);
        $this->createReview('Binh luan bi an', rating: 2, hidden: true);

        $this->get(route('products.show', $this->product))
            ->assertOk()
            ->assertSee('Binh luan hien thi')
            ->assertDontSee('Binh luan bi an')
            ->assertSee('1 đánh giá');
    }
}
