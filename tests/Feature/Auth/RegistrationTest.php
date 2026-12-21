<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
