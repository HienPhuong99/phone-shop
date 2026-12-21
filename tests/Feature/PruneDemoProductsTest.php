<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PruneDemoProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_removes_only_factory_demo_rows_never_products_added_in_the_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $real = Product::count();

        $demo = Product::factory()->create(['name' => 'iPhone 15 Pro 4821', 'slug' => 'iphone-15-pro-4821']);
        $added = Product::factory()->create(['name' => 'iPhone 17 Pro', 'slug' => 'iphone-17-pro']);
        $addedWithYear = Product::factory()->create(['name' => 'iPhone 17 Pro 2025', 'slug' => 'iphone-17-pro-2025']);

        $this->artisan('products:prune-demo', ['--force' => true])->assertSuccessful();

        $this->assertModelMissing($demo);
        $this->assertModelExists($added);
        $this->assertModelExists($addedWithYear);
        $this->assertSame($real + 2, Product::count());
    }

    public function test_pruning_refreshes_the_category_and_series_menus(): void
    {
        $this->seed(DatabaseSeeder::class);
        Product::factory()->create(['name' => 'iPhone 15 Pro 4821', 'slug' => 'iphone-15-pro-4821']);
        Cache::put(Category::NAV_CACHE_KEY, ['stale']);
        Cache::put(ProductSeries::NAV_CACHE_KEY, ['stale']);

        $this->artisan('products:prune-demo', ['--force' => true])->assertSuccessful();

        $this->assertFalse(Cache::has(Category::NAV_CACHE_KEY));
        $this->assertFalse(Cache::has(ProductSeries::NAV_CACHE_KEY));
    }

    public function test_with_nothing_to_prune_or_the_prompt_declined_nothing_is_deleted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $count = Product::count();

        $this->artisan('products:prune-demo')->expectsOutput('Khong co san pham demo nao can xoa.')->assertSuccessful();

        $demo = Product::factory()->create(['name' => 'iPhone 15 Pro 4821', 'slug' => 'iphone-15-pro-4821']);
        $this->artisan('products:prune-demo')
            ->expectsConfirmation('Xac nhan xoa?', 'no')
            ->expectsOutput('Da huy.')
            ->assertSuccessful();
        $this->assertModelExists($demo);
        $this->assertSame($count + 1, Product::count());
    }
}
