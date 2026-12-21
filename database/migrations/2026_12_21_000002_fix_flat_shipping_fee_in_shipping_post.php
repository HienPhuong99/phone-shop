<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded shipping post promised a flat 30.000đ fee, but checkout has
 * always charged by region (20.000đ / 25.000đ / 35.000đ). Swap only the
 * original sentences, so a post the owner has since rewritten is left alone.
 */
return new class extends Migration
{
    private const SWAPS = [
        'Phí giao hàng đồng giá, thời gian' => 'Phí giao hàng theo khu vực, thời gian',
        'Phí giao hàng đồng giá 30.000đ toàn quốc, hiện rõ trước khi đặt.' => 'Phí giao hàng từ 20.000đ đến 35.000đ tuỳ khu vực, hiện rõ trước khi đặt.',
        'Đồng giá 30.000đ cho mọi địa chỉ trên toàn quốc. Phí này hiện' => 'Hà Nội và TP. Hồ Chí Minh 20.000đ; Đà Nẵng, Hải Phòng, Cần Thơ, Huế 25.000đ; các tỉnh thành khác 35.000đ. Phí này hiện',
        'Đồng giá 30.000đ toàn quốc. Phí hiện rõ' => 'Từ 20.000đ đến 35.000đ tuỳ khu vực: Hà Nội và TP. Hồ Chí Minh 20.000đ, Đà Nẵng, Hải Phòng, Cần Thơ, Huế 25.000đ, nơi khác 35.000đ. Phí hiện rõ',
    ];

    public function up(): void
    {
        $post = DB::table('posts')->where('slug', 'giao-hang-va-thanh-toan-tai-phuonghihi')->first();

        if (! $post) {
            return;
        }

        $swap = fn (?string $text) => $text === null ? null : strtr($text, self::SWAPS);
        $faqs = json_decode((string) $post->faqs, true);

        DB::table('posts')->where('id', $post->id)->update([
            'excerpt' => $swap($post->excerpt),
            'body' => $swap($post->body),
            'faqs' => is_array($faqs)
                ? json_encode(array_map(fn ($faq) => is_array($faq) ? array_map(fn ($v) => is_string($v) ? $swap($v) : $v, $faq) : $faq, $faqs))
                : $post->faqs,
        ]);
    }

    public function down(): void
    {
        // Text fix only; the old sentences were wrong, nothing to restore.
    }
};
