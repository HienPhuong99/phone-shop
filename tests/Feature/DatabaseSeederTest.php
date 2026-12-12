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
        $product->update(['status' => 'inactive', 'base_price' => 1000000]);

        $this->seed();

        $this->assertSame('inactive', $product->fresh()->status);
        $this->assertEquals(1000000, $product->fresh()->base_price);
        $this->assertSame($variantIds, $product->variants()->pluck('id')->all());
    }
}
