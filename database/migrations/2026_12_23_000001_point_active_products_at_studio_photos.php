<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Upgrade 13 active models from procedural 3D renders to photorealistic
 * studio front+back WebP photos. Only rows still pointing at the seeded 3D
 * render move; any photo uploaded by the shop is left alone.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const SLUGS = [
        'iphone-13-mini',
        'iphone-13',
        'iphone-se-3-2022',
        'iphone-14',
        'iphone-14-plus',
        'iphone-15',
        'iphone-15-plus',
        'iphone-15-pro',
        'iphone-15-pro-max',
        'iphone-16',
        'iphone-16-plus',
        'iphone-16-pro',
        'iphone-16-pro-max',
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
