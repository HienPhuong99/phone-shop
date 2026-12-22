<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_an_email_typed_with_capitals_is_stored_lowercase_and_works_everywhere(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Khách', 'email' => 'Khach.Moi@Gmail.COM',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $user = User::firstWhere('email', 'khach.moi@gmail.com');
        $this->assertNotNull($user);
        $this->post('/logout');

        $this->post('/login', ['email' => 'KHACH.MOI@gmail.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);

        // Saving the profile with the address as autofill wrote it is no change.
        $this->patch('/profile', ['name' => 'Khách Mới', 'email' => 'Khach.Moi@Gmail.com'])->assertSessionHasNoErrors();
        $this->assertSame('khach.moi@gmail.com', $user->fresh()->email);
        Notification::assertNothingSent();
    }

    public function test_the_phone_must_look_like_a_phone_number_and_can_be_changed_on_the_profile(): void
    {
        $this->post('/register', [
            'name' => 'Khách', 'email' => 'sdt@example.com', 'phone' => 'abc xyz !!',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors(['phone' => 'Số điện thoại không hợp lệ, ví dụ 0912 345 678.']);
        $this->assertGuest();

        $this->post('/register', [
            'name' => 'Khách', 'email' => 'sdt@example.com', 'phone' => '0912 345 678',
            'password' => 'password', 'password_confirmation' => 'password',
        ]);
        $user = User::firstWhere('email', 'sdt@example.com');

        $this->actingAs($user)->get('/profile')->assertSee('value="0912 345 678"', false);
        $this->actingAs($user)->patch('/profile', ['name' => 'Khách', 'email' => 'sdt@example.com', 'phone' => '+84987654321']);
        $this->assertSame('+84987654321', $user->fresh()->phone);
    }

    public function test_the_same_registration_sent_twice_at_once_gets_a_message_not_an_error_page(): void
    {
        // The other request creates the account right after this one found the email free.
        $raced = false;
        DB::listen(function ($query) use (&$raced) {
            if (! $raced && str_contains($query->sql, 'count(*)') && preg_match('/from ["`]users["`]/', $query->sql)) {
                $raced = true;
                User::factory()->create(['email' => 'twice@example.com']);
            }
        });

        $this->from('/register')->post('/register', [
            'name' => 'Khách', 'email' => 'twice@example.com', 'password' => 'Password-123', 'password_confirmation' => 'Password-123',
        ])->assertRedirect('/register')->assertSessionHasErrors(['email' => 'Email này đã có tài khoản. Hãy đăng nhập hoặc dùng email khác.']);

        $this->assertTrue($raced);
        $this->assertSame(1, User::where('email', 'twice@example.com')->count());
    }

    public function test_registering_on_the_way_to_a_page_returns_there(): void
    {
        $this->withSession(['url.intended' => route('checkout.index')])->post('/register', [
            'name' => 'Test User', 'email' => 'test@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect(route('checkout.index'));
    }
}
