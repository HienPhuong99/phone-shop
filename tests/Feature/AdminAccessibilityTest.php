<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSeries;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    private function createProduct(string $name, string $slug, bool $isFeatured): Product
    {
        $category = Category::firstOrCreate(['slug' => 'dien-thoai'], ['name' => 'Điện thoại']);
        $brand = Brand::firstOrCreate(['slug' => 'apple'], ['name' => 'Apple']);
        $series = ProductSeries::firstOrCreate(['slug' => 'iphone-15-series'], ['name' => 'iPhone 15 Series']);

        return Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'series_id' => $series->id,
            'name' => $name,
            'slug' => $slug,
            'base_price' => 15000000,
            'status' => 'active',
            'is_featured' => $isFeatured,
        ]);
    }

    public function test_admin_posts_search_input_has_accessible_name(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.posts.index'))
            ->assertOk()
            ->getContent();

        $inputs = $this->xpath($html)->query('//input[@type="search" and @name="search"]');
        $this->assertSame(1, $inputs->length);
        $this->assertSame('Tìm bài viết', $inputs->item(0)->getAttribute('aria-label'));
    }

    public function test_admin_post_faq_inputs_have_accessible_names(): void
    {
        $admin = $this->admin();
        $post = Post::factory()->create([
            'faqs' => [['question' => 'Có bảo hành không?', 'answer' => 'Bảo hành 12 tháng.']],
        ]);

        foreach ([route('admin.posts.create'), route('admin.posts.edit', $post)] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $xp = $this->xpath($html);

            for ($i = 0; $i < 3; $i++) {
                $q = $xp->query('//input[@name="faqs['.$i.'][question]"]');
                $a = $xp->query('//textarea[@name="faqs['.$i.'][answer]"]');

                $this->assertSame(1, $q->length, "$url: missing question $i");
                $this->assertSame('Câu hỏi thường gặp '.($i + 1), $q->item(0)->getAttribute('aria-label'), $url);

                $this->assertSame(1, $a->length, "$url: missing answer $i");
                $this->assertSame('Câu trả lời thường gặp '.($i + 1), $a->item(0)->getAttribute('aria-label'), $url);
            }
        }
    }

    public function test_admin_layout_has_skip_link_and_aria_current_on_active_nav_link(): void
    {
        $admin = $this->admin();

        $html = $this->actingAs($admin)->get(route('admin.products.index'))->assertOk()->getContent();
        $xp = $this->xpath($html);

        $skipLinks = $xp->query('//a[@href="#admin-main"]');
        $this->assertSame(1, $skipLinks->length);
        $skipClass = $skipLinks->item(0)->getAttribute('class');
        $this->assertStringContainsString('sr-only', $skipClass);
        $this->assertStringContainsString('focus:not-sr-only', $skipClass);
        $this->assertSame('Bỏ qua tới nội dung chính', trim($skipLinks->item(0)->textContent));

        $main = $xp->query('//main[@id="admin-main"]');
        $this->assertSame(1, $main->length);

        $active = $xp->query('//nav[@aria-label="Quản trị"]//a[@aria-current="page"]');
        $this->assertSame(1, $active->length);
        $this->assertSame('Sản phẩm', trim($active->item(0)->textContent));

        $navLinks = $xp->query('//nav[@aria-label="Quản trị"]//a');
        $this->assertGreaterThan(0, $navLinks->length);
        foreach ($navLinks as $link) {
            $this->assertStringContainsString('focus-visible:ring-2', $link->getAttribute('class'));
        }

        $postsHtml = $this->actingAs($admin)->get(route('admin.posts.index'))->assertOk()->getContent();
        $postsActive = $this->xpath($postsHtml)->query('//nav[@aria-label="Quản trị"]//a[@aria-current="page"]');
        $this->assertSame(1, $postsActive->length);
        $this->assertSame('Tin tức', trim($postsActive->item(0)->textContent));
    }

    public function test_admin_products_featured_toggle_exposes_aria_pressed(): void
    {
        $featured = $this->createProduct('iPhone Nổi Bật', 'iphone-noi-bat', true);
        $regular = $this->createProduct('iPhone Thường', 'iphone-thuong', false);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.products.index'))
            ->assertOk()
            ->getContent();
        $xp = $this->xpath($html);

        $featuredBtn = $xp->query('//form[@action="'.route('admin.products.toggle-featured', $featured).'"]//button[@type="submit"]');
        $this->assertSame(1, $featuredBtn->length);
        $this->assertSame('true', $featuredBtn->item(0)->getAttribute('aria-pressed'));

        $regularBtn = $xp->query('//form[@action="'.route('admin.products.toggle-featured', $regular).'"]//button[@type="submit"]');
        $this->assertSame(1, $regularBtn->length);
        $this->assertSame('false', $regularBtn->item(0)->getAttribute('aria-pressed'));

        foreach ([$featuredBtn->item(0), $regularBtn->item(0)] as $btn) {
            $svgs = $xp->query('.//svg', $btn);
            $this->assertSame(1, $svgs->length);
            $this->assertSame('true', $svgs->item(0)->getAttribute('aria-hidden'));
        }
    }

    public function test_admin_product_edit_image_delete_button_has_enlarged_hit_target_and_focus_ring(): void
    {
        $product = $this->createProduct('iPhone Ảnh', 'iphone-anh', false);
        ProductImage::create([
            'product_id' => $product->id,
            'url' => '/images/logo-icon.svg',
            'thumb_url' => '/images/logo-icon.svg',
            'sort_order' => 1,
        ]);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->getContent();
        $buttons = $this->xpath($html)->query('//button[@aria-label="Xoá ảnh"]');

        $this->assertSame(1, $buttons->length);
        $classes = preg_split('/\s+/', trim($buttons->item(0)->getAttribute('class')));

        foreach (['relative', 'flex', 'items-center', 'justify-center', 'w-7', 'h-7', 'before:absolute', 'before:-inset-2', 'focus-visible:ring-2', 'focus-visible:ring-red-600'] as $required) {
            $this->assertContains($required, $classes, "Missing class: $required");
        }
        $this->assertNotContains('w-5', $classes);
        $this->assertNotContains('h-5', $classes);
    }
}
