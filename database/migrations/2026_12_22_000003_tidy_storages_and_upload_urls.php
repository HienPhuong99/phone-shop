<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PICTURES = [
        'products' => ['thumbnail', 'thumbnail_thumb'],
        'product_images' => ['url', 'thumb_url'],
        'posts' => ['thumbnail', 'thumbnail_thumb'],
    ];

    public function up(): void
    {
        // The admin form now saves "256 GB" as "256GB"; bring saved rows into
        // line once. One that would double an existing version stays as it is.
        foreach (DB::table('product_variants')->get(['id', 'product_id', 'color', 'storage']) as $variant) {
            if (! preg_match('/^(\d+)\s*(gb?|tb?)$/i', trim($variant->storage), $match)) {
                continue;
            }

            $storage = $match[1].(strtoupper($match[2][0]) === 'T' ? 'TB' : 'GB');

            if ($storage !== $variant->storage && DB::table('product_variants')
                ->where(['product_id' => $variant->product_id, 'color' => $variant->color, 'storage' => $storage])->doesntExist()) {
                DB::table('product_variants')->where('id', $variant->id)->update(['storage' => $storage]);
            }
        }

        // Uploads were saved with the shop's address of that day in front.
        foreach (self::PICTURES as $table => $columns) {
            foreach ($columns as $column) {
                foreach (DB::table($table)->where($column, 'like', 'http%/storage/%')->get(['id', $column]) as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        $column => preg_replace('#^https?://[^/]+(?=/storage/(products|posts)/)#', '', $row->{$column}),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Both spellings mean the same; nothing to undo.
    }
};
