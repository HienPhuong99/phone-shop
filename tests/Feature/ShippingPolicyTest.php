<?php

namespace Tests\Feature;

use App\Services\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShippingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_policy_page_shows_the_fees_checkout_charges(): void
    {
        $shipping = new ShippingService;

        $this->get(route('pages.policies.shipping'))
            ->assertOk()
            ->assertDontSee('Đồng giá 30.000đ')
            ->assertSee(number_format($shipping->feeFor('Thành phố Hà Nội'), 0, ',', '.').'đ')
            ->assertSee(number_format($shipping->feeFor('Thành phố Đà Nẵng'), 0, ',', '.').'đ')
            ->assertSee(number_format($shipping->feeFor('Tỉnh Lào Cai'), 0, ',', '.').'đ');
    }

    public function test_the_migration_fixes_the_seeded_post_but_leaves_a_rewritten_one(): void
    {
        $migration = require database_path('migrations/2026_12_21_000002_fix_flat_shipping_fee_in_shipping_post.php');

        DB::table('posts')->insert([
            'title' => 'Giao hàng', 'slug' => 'giao-hang-va-thanh-toan-tai-phuonghihi', 'topic' => 'tin-moi', 'status' => 'published',
            'excerpt' => 'Phí giao hàng đồng giá, thời gian giao theo khu vực.',
            'body' => "Đồng giá 30.000đ cho mọi địa chỉ trên toàn quốc. Phí này hiện ở bước thanh toán.\nĐoạn chủ shop tự viết.",
            'faqs' => json_encode([['question' => 'Phí?', 'answer' => 'Đồng giá 30.000đ toàn quốc. Phí hiện rõ ở bước thanh toán.']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration->up();

        $post = DB::table('posts')->where('slug', 'giao-hang-va-thanh-toan-tai-phuonghihi')->first();
        $this->assertStringNotContainsString('30.000đ', $post->body.$post->excerpt.$post->faqs);
        $this->assertStringContainsString('35.000đ', $post->body);
        $this->assertStringContainsString('Đoạn chủ shop tự viết.', $post->body);
        $this->assertStringContainsString('35.000đ', json_decode($post->faqs, true)[0]['answer']);
    }
}
