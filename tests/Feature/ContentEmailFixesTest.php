<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Post;
use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\OrderPlaced;
use Database\Seeders\PostSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContentEmailFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_imei_article_renders_ussd_code_without_stray_markdown(): void
    {
        $this->seed(PostSeeder::class);

        $post = Post::where('slug', 'cach-kiem-tra-iphone-chinh-hang')->firstOrFail();

        $this->assertStringNotContainsString('**\*#06#**', $post->body);
        $this->assertStringContainsString('Bấm gọi *#06# để máy hiện số IMEI', $post->body);

        $this->get(route('posts.show', $post->slug))
            ->assertOk()
            ->assertSee('Bấm gọi *#06# để máy hiện số IMEI')
            ->assertDontSee('**\*#06#**', false)
            ->assertDontSee('\*#06#', false);
    }

    public function test_migration_fixes_imei_markdown_without_touching_rewritten_text(): void
    {
        $migration = require database_path('migrations/2026_12_22_000005_fix_imei_markdown_in_post.php');

        DB::table('posts')->insert([
            'title' => 'Cách kiểm tra iPhone chính hãng',
            'slug' => 'cach-kiem-tra-iphone-chinh-hang',
            'topic' => 'huong-dan',
            'status' => 'published',
            'excerpt' => 'Tóm tắt.',
            'body' => "Bấm gọi **\\*#06#** để máy hiện số IMEI.\nĐoạn chủ shop tự viết.",
            'faqs' => json_encode([
                ['question' => 'Bấm gì?', 'answer' => 'Bấm **\\*#06#** để xem IMEI.'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $post = DB::table('posts')->where('slug', 'cach-kiem-tra-iphone-chinh-hang')->first();
        $this->assertStringContainsString('Bấm gọi *#06# để máy hiện số IMEI.', $post->body);
        $this->assertStringContainsString('Đoạn chủ shop tự viết.', $post->body);
        $this->assertStringNotContainsString('**\*#06#**', $post->body);
        $this->assertSame('Bấm *#06# để xem IMEI.', json_decode($post->faqs, true)[0]['answer']);

        $migration->up();
        $afterRerun = DB::table('posts')->where('slug', 'cach-kiem-tra-iphone-chinh-hang')->first();
        $this->assertSame($post->body, $afterRerun->body);
        $this->assertSame($post->faqs, $afterRerun->faqs);

        $migration->down();
        $afterDown = DB::table('posts')->where('slug', 'cach-kiem-tra-iphone-chinh-hang')->first();
        $this->assertSame($post->body, $afterDown->body);
        $this->assertSame($post->faqs, $afterDown->faqs);
    }

    public function test_plain_text_and_html_emails_do_not_over_escape_punctuation(): void
    {
        $user = User::factory()->create();
        $address = Address::create([
            'user_id' => $user->id,
            'recipient_name' => 'Nguyễn Văn A - Phòng IT',
            'phone' => '0912345678',
            'address_line' => '12/34 Lê Lợi (Q.1)',
            'province' => 'TP. Hồ Chí Minh',
        ]);
        $order = Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'order_code' => 'DHESC01',
            'total_amount' => 34990000,
            'shipping_fee' => 20000,
            'payment_method' => 'cod',
            'status' => Order::STATUS_PENDING,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_name_snapshot' => 'iPhone 16 Pro Max',
            'variant_label_snapshot' => 'Titan Sa Mạc (Desert) - 512GB',
            'price_snapshot' => 34970000,
            'quantity' => 1,
        ]);

        $orderMessage = (new OrderPlaced($order))->toMail($user);
        $orderHtml = (string) $orderMessage->render();
        $orderText = (string) app(Markdown::class)->renderText($orderMessage->markdown, $orderMessage->data());

        $this->assertStringContainsString('Titan Sa Mạc (Desert) - 512GB', $orderText);
        $this->assertStringContainsString('Titan Sa Mạc (Desert) - 512GB', $orderHtml);
        $this->assertStringNotContainsString('\(Desert\)', $orderText);
        $this->assertStringNotContainsString('\- 512GB', $orderText);
        $this->assertStringContainsString('Nguyễn Văn A - Phòng IT', $orderText);
        $this->assertStringContainsString('12/34 Lê Lợi (Q.1), TP. Hồ Chí Minh', $orderText);
        $this->assertStringNotContainsString('Q\.1', $orderText);
        $this->assertStringNotContainsString('TP\. Hồ Chí Minh', $orderText);

        $newEmail = 'user.name+tag@example.com';
        $emailMessage = (new EmailChanged($newEmail))->toMail($user);
        $emailHtml = (string) $emailMessage->render();
        $emailText = (string) app(Markdown::class)->renderText($emailMessage->markdown, $emailMessage->data());

        $this->assertStringContainsString($newEmail, $emailText);
        $this->assertStringContainsString($newEmail, $emailHtml);
        $this->assertStringNotContainsString('\.', $emailText);
        $this->assertStringNotContainsString('\+', $emailText);
    }

    public function test_markdown_link_injection_remains_blocked_in_order_and_email_changed_mails(): void
    {
        $user = User::factory()->create();
        $address = Address::create([
            'user_id' => $user->id,
            'recipient_name' => '[x](http://evil.test) *Khách*',
            'phone' => '0912345678',
            'address_line' => '1 Lê Lợi',
            'province' => 'Thành phố Hà Nội',
        ]);
        $order = Order::create([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'order_code' => 'DHSEC01',
            'total_amount' => 1020000,
            'shipping_fee' => 20000,
            'payment_method' => 'cod',
            'status' => Order::STATUS_PENDING,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_name_snapshot' => '[x](http://evil.test) iPhone',
            'variant_label_snapshot' => '[x](http://evil.test) _Titan_',
            'price_snapshot' => 1000000,
            'quantity' => 1,
        ]);

        $orderHtml = (string) (new OrderPlaced($order))->toMail($user)->render();
        $emailHtml = (string) (new EmailChanged('"[x](http://evil.test)"@gmail.com'))->toMail($user)->render();

        foreach ([$orderHtml, $emailHtml] as $html) {
            $this->assertStringNotContainsString('href="http://evil.test', $html);
            $this->assertStringContainsString('[x](http://evil.test)', $html);
        }

        $this->assertStringNotContainsString('<em>Khách</em>', $orderHtml);
        $this->assertStringNotContainsString('<em>Titan</em>', $orderHtml);
    }
}
