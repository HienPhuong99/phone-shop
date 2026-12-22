<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded IMEI guide wrapped *#06# in **\*#06#**, which Post::inlineHtml()
 * cannot unescape, so readers saw literal asterisks and a backslash. Swap only
 * that exact broken snippet so what the owner has since rewritten stays.
 */
return new class extends Migration
{
    private const SWAPS = [
        '**\\*#06#**' => '*#06#',
    ];

    public function up(): void
    {
        foreach (DB::table('posts')->where('slug', 'cach-kiem-tra-iphone-chinh-hang')->get(['id', 'body', 'faqs']) as $post) {
            $faqs = json_decode((string) $post->faqs, true);

            if (is_array($faqs)) {
                array_walk_recursive($faqs, function (&$text): void {
                    $text = is_string($text) ? strtr($text, self::SWAPS) : $text;
                });
            }

            DB::table('posts')->where('id', $post->id)->update([
                'body' => strtr((string) $post->body, self::SWAPS),
                'faqs' => is_array($faqs) ? json_encode($faqs) : $post->faqs,
            ]);
        }
    }

    public function down(): void
    {
        // Markup fix only; the old snippet rendered literal asterisks and a backslash, nothing to restore.
    }
};
