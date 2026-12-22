<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_again_leaves_a_live_catalog_alone(): void
    {
        $this->seed();

        $product = Product::first();
        $variantIds = $product->variants()->pluck('id')->all();
        $product->update(['status' => 'inactive', 'compare_at_price' => 99000000]);

        $this->seed();

        $this->assertSame('inactive', $product->fresh()->status);
        $this->assertEquals(99000000, $product->fresh()->compare_at_price);
        $this->assertSame($variantIds, $product->variants()->pluck('id')->all());
    }

    public function test_the_fact_correction_changes_seeded_words_only_and_no_phone_promises_what_it_lacks(): void
    {
        $this->seed();
        $has = fn (string $name, string $text) => str_contains(Product::where('name', $name)->sole()->description, $text);

        foreach (['iPhone 15', 'iPhone 15 Plus'] as $name) {
            $this->assertFalse($has($name, 'Titanium') || $has($name, 'Action Button'));
        }
        foreach (['iPhone 14', 'iPhone 14 Plus'] as $name) {
            $this->assertFalse($has($name, '48MP') || $has($name, 'Dynamic Island') || $has($name, 'Always-On'));
        }
        foreach (['iPhone 13', 'iPhone 13 mini'] as $name) {
            $this->assertFalse($has($name, '120Hz') || $has($name, 'Macro'));
        }
        $this->assertTrue($has('iPhone 15 Pro', 'Titanium'));

        // A saved shop: one phone still on the old camera line, one the owner rewrote.
        $old = Product::where('name', 'iPhone 13')->sole();
        $old->update(['spec_highlights' => ['Camera sau' => '12 + 12 + 12 MP', 'Pin' => 'x']]);
        $own = Product::where('name', 'iPhone 14')->sole();
        $own->update(['description' => 'Tự viết.', 'spec_highlights' => ['Camera sau' => 'Tự ghi']]);
        $own->variants()->first()->update(['storage' => '99 gb']);
        $own->update(['thumbnail' => 'http://cu.test/storage/products/a.webp']);

        (require database_path('migrations/2026_12_22_000002_correct_seeded_product_facts.php'))->up();
        (require database_path('migrations/2026_12_22_000003_tidy_storages_and_upload_urls.php'))->up();

        $this->assertSame(['Camera sau' => '12 + 12 MP', 'Pin' => 'x'], $old->fresh()->spec_highlights);
        $this->assertSame(['Tự viết.', ['Camera sau' => 'Tự ghi'], '/storage/products/a.webp'], array_values($own->fresh()->only('description', 'spec_highlights', 'thumbnail')));
        $this->assertSame(1, $own->variants()->where('storage', '99GB')->count());
    }
}
