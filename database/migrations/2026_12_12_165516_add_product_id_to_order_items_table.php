<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which product a line was, kept even after the admin deletes the variant
     * (variant_id then becomes NULL): the right to review it depends on it.
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('variant_id')->constrained()->nullOnDelete();
        });

        DB::table('order_items')->whereNotNull('variant_id')->update([
            'product_id' => DB::raw('(select product_id from product_variants where product_variants.id = order_items.variant_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
