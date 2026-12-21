<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_a_text_field_sent_as_an_array_comes_back_to_a_working_form(): void
    {
        $this->from('/login')->post('/login', ['email' => ['a'], 'password' => 'x'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->get('/login')->assertOk();
    }

    public function test_behind_railway_each_visitor_is_throttled_by_their_own_ip(): void
    {
        $user = User::factory()->create();
        // What Railway's edge sends: the client first, then its own hop.
        $viaEdge = fn (string $client) => $this
            ->withServerVariables(['REMOTE_ADDR' => '100.64.0.2'])
            ->withHeaders([
                'X-Railway-Edge' => 'sin1',
                'X-Real-IP' => $client,
                'X-Forwarded-For' => "{$client}, 152.233.68.98",
            ]);

        // An attacker burns the login attempts for the victim's email...
        for ($i = 0; $i < 5; $i++) {
            $viaEdge('203.0.113.66')->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        // ...which must not lock out the victim behind the same edge hop.
        $viaEdge('198.51.100.80')->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_five_wrong_passwords_lock_that_account_for_a_while_with_a_vietnamese_message(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Vượt quá số lần đăng nhập cho phép. Vui lòng thử lại sau 60 giây.']);
        $this->assertGuest();
    }

    public function test_one_ip_trying_many_emails_is_slowed_down_but_another_ip_is_not(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.66'])
                ->post('/login', ['email' => "nguoi{$i}@example.com", 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.66'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests();
        $this->assertGuest();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.80'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_each_sign_in_page_has_its_own_title(): void
    {
        $this->get('/login')->assertSee('<title>Đăng nhập - ', false);
        $this->get('/register')->assertSee('<title>Đăng ký - ', false);
        $this->get('/forgot-password')->assertSee('<title>Quên mật khẩu - ', false);
    }

    public function test_logging_in_from_checkout_comes_back_to_checkout_but_never_to_another_site(): void
    {
        $user = User::factory()->create();

        $this->get('/login?redirect=/thanh-toan')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/thanh-toan'));
        $this->post('/logout');

        foreach (['//evil.test/x', 'https://evil.test/x', '/\\evil.test', "/gio-hang\nx", "/a\r\nSet-Cookie: x=1"] as $outside) {
            $this->get('/login?redirect='.urlencode($outside))->assertOk();
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route('dashboard', absolute: false));
            $this->post('/logout');
        }
    }

    public function test_a_forged_forwarded_port_does_not_end_up_in_generated_links(): void
    {
        // Railway's edge overwrites X-Forwarded-Host/Proto but passes a client's X-Forwarded-Port through.
        Route::get('/_test-url', fn () => url('/san-pham'));

        $this->withServerVariables(['REMOTE_ADDR' => '100.64.0.2'])
            ->withHeaders([
                'X-Railway-Edge' => 'sin1',
                'X-Real-IP' => '203.0.113.7',
                'X-Forwarded-For' => '203.0.113.7, 152.233.68.98',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'shop.example',
                'X-Forwarded-Port' => '1234',
            ])
            ->get('/_test-url')
            ->assertSeeText('https://shop.example/san-pham');
    }
}
