<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // From now on base_price follows the cheapest version (see Product::booted);
    // bring the products already saved into line once.
    public function up(): void
    {
        DB::table('product_variants')->select('product_id', DB::raw('MIN(price) as cheapest'))
            ->groupBy('product_id')->get()
            ->each(fn ($row) => DB::table('products')->where('id', $row->product_id)->update(['base_price' => $row->cheapest]));
    }

    public function down(): void
    {
        // The old prices were not kept; nothing to undo.
    }
};
