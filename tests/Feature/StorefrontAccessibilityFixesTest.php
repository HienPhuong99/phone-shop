<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontAccessibilityFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createProductWithColors(array $colors, string $slug = 'iphone-16-pro-max', bool $featured = false): Product
    {
        $category = Category::firstOrCreate(['slug' => 'dien-thoai'], ['name' => 'Điện thoại']);
        $brand = Brand::firstOrCreate(['slug' => 'apple'], ['name' => 'Apple']);
        $series = ProductSeries::firstOrCreate(['slug' => 'iphone-16-series'], ['name' => 'iPhone 16 Series']);

        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'series_id' => $series->id,
            'name' => 'iPhone 16 Pro Max',
            'slug' => $slug,
            'base_price' => 30000000,
            'status' => 'active',
            'is_featured' => $featured,
        ]);

        foreach ($colors as $index => $color) {
            ProductVariant::create([
                'product_id' => $product->id,
                'color' => $color,
                'storage' => '256GB',
                'price' => 30000000 + ($index * 1000000),
                'sku' => 'SKU-'.$slug.'-'.$index,
                'stock_quantity' => 5,
            ]);
        }

        return $product;
    }

    public function test_search_bar_allows_shrinking_at_640px_and_reopens_after_escape(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        // C2: flex-1 wrapper needs min-w-0 so header does not overflow at 640px.
        $this->assertStringContainsString('class="relative flex-1 min-w-0 sm:max-w-xl"', $html);

        // C6: typing or clicking the already-focused desktop search input reopens suggestions after Escape.
        $this->assertMatchesRegularExpression('/<input[^>]*@input="open = true"[^>]*@click="open = true"[^>]*role="combobox"/s', $html);

        // C7: desktop search wrapper has a visible focus-within ring against the brand header.
        $this->assertStringContainsString('focus-within:ring-2 focus-within:ring-white focus-within:ring-offset-2 focus-within:ring-offset-brand', $html);

        // C8: highlighted suggestion series text uses darker slate-700 (>= 4.5:1 contrast on #e7ecf1).
        $this->assertStringContainsString(":class=\"highlighted === index ? 'text-slate-700' : 'text-ink-soft'\"", $html);
        // Ensure mobile overlay (no `index` in loop) kept plain text-ink-soft.
        $this->assertStringContainsString('x-for="item in results"', $html);
        $this->assertSame(1, substr_count($html, ":class=\"highlighted === index ? 'text-slate-700' : 'text-ink-soft'\""));
    }

    public function test_compare_bar_clears_mobile_sticky_bar_and_safe_area_inset(): void
    {
        $html = $this->get(route('products.index'))->assertOk()->getContent();

        // C3: compare bar sits above the mobile bottom/sticky bar including iPhone home indicator inset.
        $this->assertMatchesRegularExpression(
            '/<aside\s+aria-label="So sánh sản phẩm".*?class="[^"]*bottom-\[calc\(env\(safe-area-inset-bottom\)\+4\.5rem\)\][^"]*sm:bottom-4/s',
            $html
        );
    }

    public function test_mobile_stylesheet_sets_scroll_padding_bottom_for_fixed_bottom_bar(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        // C4: mobile (<640px) tabbing keeps focused elements above the fixed bottom bar.
        $this->assertIsString($css);
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*639(?:\.98)?px\)\s*\{[^}]*html\s*\{[^}]*scroll-padding-bottom:\s*calc\(env\(safe-area-inset-bottom\)\s*\+\s*5rem\)/s',
            $css
        );
    }

    public function test_desktop_account_menu_handles_escape_focusout_and_focus_ring(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get(route('home'))->assertOk()->getContent();

        // C5: Escape closes menu and returns focus to trigger button; Tabbing outside closes menu.
        $this->assertStringContainsString('@keydown.escape.stop="$el.querySelector(\'[x-data]\')?.dispatchEvent(new CustomEvent(\'close\', { bubbles: true })); $el.querySelector(\'button\')?.focus()"', $html);
        $this->assertStringContainsString('@focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) $el.querySelector(\'[x-data]\')?.dispatchEvent(new CustomEvent(\'close\', { bubbles: true }))"', $html);

        // C7: desktop account trigger button has a visible focus-visible ring.
        $this->assertMatchesRegularExpression(
            '/<button\s+type="button"\s+class="[^"]*focus-visible:ring-2\s+focus-visible:ring-white\s+focus-visible:ring-offset-2\s+focus-visible:ring-offset-brand/s',
            $html
        );
    }

    public function test_hero_slider_and_product_card_have_unclipped_focus_rings_and_color_swatch_role(): void
    {
        $this->createProductWithColors(['Titan Sa Mạc (Desert)', 'Titan Tự nhiên', 'Titan Đen'], slug: 'iphone-16-pro-max', featured: true);
        $this->createProductWithColors(['Titan Trắng'], slug: 'iphone-16-pro', featured: true);

        $homeHtml = $this->get(route('home'))->assertOk()->getContent();

        // C7: hero slider main link uses inset focus-visible ring so overflow-hidden does not clip it.
        $this->assertStringContainsString('rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand', $homeHtml);
        $this->assertMatchesRegularExpression('/aria-label="Sản phẩm trước"/s', $homeHtml);
        $this->assertStringContainsString('hover:border-brand hover:text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2', $homeHtml);
        $this->assertStringContainsString('box-content h-1.5 p-[9px] bg-clip-content rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand', $homeHtml);

        $listHtml = $this->get(route('products.index'))->assertOk()->getContent();

        // C7: product card link renders an overlaid inset focus-visible ring above child backgrounds.
        $this->assertStringContainsString('focus-visible:after:pointer-events-none focus-visible:after:absolute focus-visible:after:inset-0 focus-visible:after:z-20 focus-visible:after:rounded-2xl focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand', $listHtml);
        $this->assertStringContainsString('border rounded-lg px-2 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 transition', $listHtml);

        // C10: color swatch group exposes role="img" and lists the actual color names in aria-label.
        $this->assertStringContainsString('role="img" aria-label="Màu sắc: Titan Sa Mạc (Desert), Titan Tự nhiên, Titan Đen"', $listHtml);
    }
}
