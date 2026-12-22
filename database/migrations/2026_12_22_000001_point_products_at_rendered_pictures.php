<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded drawings (SVG) became 3D renders (WebP). Only rows still on
 * their seeded drawing move; a photo the shop uploaded is left alone.
 */
return new class extends Migration
{
    private const NAMES = [
        'iphone-2g',
        'iphone-3g',
        'iphone-3gs',
        'iphone-4',
        'iphone-4s',
        'iphone-5',
        'iphone-5c',
        'iphone-5s',
        'iphone-6',
        'iphone-6-plus',
        'iphone-6s',
        'iphone-6s-plus',
        'iphone-se-2016',
        'iphone-7',
        'iphone-7-plus',
        'iphone-8',
        'iphone-8-plus',
        'iphone-x',
        'iphone-xr',
        'iphone-xs',
        'iphone-xs-max',
        'iphone-11',
        'iphone-11-pro',
        'iphone-11-pro-max',
        'iphone-se-2-2020',
        'iphone-12-mini',
        'iphone-12',
        'iphone-12-pro',
        'iphone-12-pro-max',
        'iphone-13-mini',
        'iphone-13',
        'iphone-13-pro',
        'iphone-13-pro-max',
        'iphone-se-3-2022',
        'iphone-14',
        'iphone-14-plus',
        'iphone-14-pro',
        'iphone-14-pro-max',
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
        foreach (self::NAMES as $name) {
            DB::table('products')->where('thumbnail', "/images/products/{$name}.svg")->update([
                'thumbnail' => "/images/products/{$name}.webp",
                'thumbnail_thumb' => "/images/products/{$name}-thumb.webp",
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::NAMES as $name) {
            DB::table('products')->where('thumbnail', "/images/products/{$name}.webp")->update([
                'thumbnail' => "/images/products/{$name}.svg",
                'thumbnail_thumb' => null,
            ]);
        }
    }
};
