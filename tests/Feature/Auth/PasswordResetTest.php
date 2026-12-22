<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);
            // The token is in the page: not kept in the browser cache.
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_the_reset_link_points_at_the_shop_whatever_host_the_request_claims(): void
    {
        Notification::fake();
        config(['app.url' => 'https://shop.example']);
        $user = User::factory()->create();

        $this->withHeaders(['X-Forwarded-Host' => 'evil.example'])->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://shop.example/reset-password/') && ! str_contains($url, 'evil.example');
        });
    }

    public function test_a_mail_server_that_is_down_gives_a_message_and_allows_an_immediate_retry(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $user = User::factory()->create();

        foreach ([1, 2] as $attempt) {
            $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
                ->assertRedirect('/forgot-password')
                ->assertSessionHasErrors(['email' => 'Chưa gửi được email đặt lại mật khẩu. Vui lòng thử lại sau ít phút.']);
        }

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }
}
