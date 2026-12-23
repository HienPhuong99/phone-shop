<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Upgrade the remaining 7 active models (iPhone 12 series, 13 Pro/Pro Max,
 * 14 Pro/Pro Max) from procedural 3D renders to 1400px studio front+back WebP
 * photos. Only rows still pointing at the seeded 3D render move; any photo
 * uploaded by the shop is left alone.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const SLUGS = [
        'iphone-12',
        'iphone-12-pro',
        'iphone-12-pro-max',
        'iphone-13-pro',
        'iphone-13-pro-max',
        'iphone-14-pro',
        'iphone-14-pro-max',
    ];

    public function up(): void
    {
        foreach (self::SLUGS as $slug) {
            DB::table('products')
                ->where('thumbnail', "/images/products/{$slug}.webp")
                ->update([
                    'thumbnail' => "/images/products/studio/{$slug}.webp",
                    'thumbnail_thumb' => "/images/products/studio/{$slug}-thumb.webp",
                ]);
        }
    }

    public function down(): void
    {
        foreach (self::SLUGS as $slug) {
            DB::table('products')
                ->where('thumbnail', "/images/products/studio/{$slug}.webp")
                ->update([
                    'thumbnail' => "/images/products/{$slug}.webp",
                    'thumbnail_thumb' => "/images/products/{$slug}-thumb.webp",
                ]);
        }
    }
};
