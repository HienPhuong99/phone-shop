<?php

namespace Tests\Feature;

use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
