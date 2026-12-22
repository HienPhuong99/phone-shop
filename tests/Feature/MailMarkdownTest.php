<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\OrderPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mail lines are Markdown. A name or an email address typed as "[x](http://…)"
 * must reach the reader as text, never as a link in a mail the shop sent.
 */
class MailMarkdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_typed_text_cannot_become_a_link_in_the_shops_mails(): void
    {
        $user = User::factory()->create();
        $address = Address::create(['user_id' => $user->id, 'recipient_name' => '[Bấm](http://evil.test) *An*', 'phone' => '0912345678', 'address_line' => '1 Lê Lợi', 'province' => 'Thành phố Hà Nội']);
        $order = Order::create(['user_id' => $user->id, 'address_id' => $address->id, 'order_code' => 'DHMAIL1', 'total_amount' => 20000, 'shipping_fee' => 20000, 'payment_method' => 'cod', 'status' => 'pending']);

        $orderMail = (string) (new OrderPlaced($order))->toMail($user)->render();
        $changedMail = (string) (new EmailChanged('"[Bấm](http://evil.test)"@gmail.com'))->toMail($user)->render();

        foreach ([$orderMail, $changedMail] as $html) {
            $this->assertStringNotContainsString('href="http://evil.test', $html);
            $this->assertStringContainsString('[Bấm](http://evil.test)', $html);
            // A long word (model code, pasted link) wraps on a phone instead of widening the mail.
            $this->assertMatchesRegularExpression('/<p[^>]*word-break: break-word/', $html);
        }
    }
}
