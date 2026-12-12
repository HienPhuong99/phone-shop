<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two add-to-cart requests at once could each create a cart for the same
     * user (items in the second one never shown) or a second row for the
     * same variant (each passing the stock check, checkout then failing).
     * Existing duplicates are merged first so the unique keys can be added.
     */
    public function up(): void
    {
        foreach (['user_id', 'session_id'] as $owner) {
            $duplicated = DB::table('carts')->whereNotNull($owner)
                ->groupBy($owner)->havingRaw('count(*) > 1')->pluck($owner);

            foreach ($duplicated as $value) {
                $ids = DB::table('carts')->where($owner, $value)->orderBy('id')->pluck('id');
                $keep = $ids->shift();

                DB::table('cart_items')->whereIn('cart_id', $ids)->update(['cart_id' => $keep]);
                DB::table('carts')->whereIn('id', $ids)->delete();
            }
        }

        $duplicatedItems = DB::table('cart_items')
            ->select('cart_id', 'variant_id')
            ->groupBy('cart_id', 'variant_id')->havingRaw('count(*) > 1')->get();

        foreach ($duplicatedItems as $pair) {
            $rows = DB::table('cart_items')->where('cart_id', $pair->cart_id)
                ->where('variant_id', $pair->variant_id)->orderBy('id')->get();
            $keep = $rows->shift();

            DB::table('cart_items')->where('id', $keep->id)
                ->update(['quantity' => $keep->quantity + $rows->sum('quantity')]);
            DB::table('cart_items')->whereIn('id', $rows->pluck('id'))->delete();
        }

        Schema::table('carts', function (Blueprint $table) {
            $table->unique('user_id');
            $table->unique('session_id');
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->unique(['cart_id', 'variant_id']);
        });
    }

    public function down(): void
    {
        // MySQL drops a foreign key's own index once a unique key can serve it,
        // and refuses to drop that unique key until another index exists.
        $hasPlainIndex = fn (string $table, string $column) => collect(Schema::getIndexes($table))
            ->contains(fn (array $index) => $index['columns'] === [$column] && ! $index['unique']);

        Schema::table('cart_items', function (Blueprint $table) use ($hasPlainIndex) {
            if (! $hasPlainIndex('cart_items', 'cart_id')) {
                $table->index('cart_id');
            }
            $table->dropUnique(['cart_id', 'variant_id']);
        });

        Schema::table('carts', function (Blueprint $table) use ($hasPlainIndex) {
            if (! $hasPlainIndex('carts', 'user_id')) {
                $table->index('user_id');
            }
            $table->dropUnique(['user_id']);
            $table->dropUnique(['session_id']);
        });
    }
};
