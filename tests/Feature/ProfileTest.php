<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Notifications\EmailChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_a_customer_cannot_make_themselves_an_admin_through_the_profile_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile', [
            'name' => 'Khach',
            'email' => $user->email,
            'is_admin' => 1,
            'email_verified_at' => now()->toDateTimeString(),
        ]);

        $this->assertFalse((bool) $user->fresh()->is_admin);
        $this->actingAs($user->fresh())->get('/admin')->assertForbidden();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'current_password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_deleting_an_account_keeps_the_addresses_its_orders_shipped_to(): void
    {
        $user = User::factory()->create();
        $shipped = Address::create(['user_id' => $user->id, 'recipient_name' => 'A', 'phone' => '0900000000', 'address_line' => '1 Lê Lợi', 'province' => 'Thành phố Hà Nội']);
        $unused = Address::create(['user_id' => $user->id, 'recipient_name' => 'A', 'phone' => '0900000000', 'address_line' => '2 Lê Lợi', 'province' => 'Thành phố Hà Nội']);
        $order = Order::create(['user_id' => $user->id, 'address_id' => $shipped->id, 'order_code' => 'DHADDR0001', 'total_amount' => 1, 'shipping_fee' => 0, 'status' => Order::STATUS_COMPLETED, 'payment_method' => 'cod']);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh());
        $this->assertSame($shipped->id, $order->fresh()->address_id);
        $this->assertNull($shipped->fresh()->user_id);
        $this->assertNull($unused->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_the_only_admin_cannot_delete_their_account_but_one_of_two_can(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->from('/profile')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');
        $this->assertNotNull($admin->fresh());

        User::factory()->create()->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        $this->assertNull($admin->fresh());
    }

    public function test_a_phone_saved_before_the_format_check_does_not_block_saving_the_profile(): void
    {
        $user = User::factory()->create(['phone' => '091-234']);

        $this->actingAs($user)->patch('/profile', ['name' => 'Tên Mới', 'email' => $user->email, 'phone' => '091-234'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Tên Mới', $user->fresh()->name);

        $this->actingAs($user)->patch('/profile', ['name' => 'Tên Mới', 'email' => $user->email, 'phone' => 'abc'])
            ->assertSessionHasErrors('phone');
    }

    public function test_moving_the_sign_in_email_needs_the_password_and_tells_the_old_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'chu@example.com']);

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => 'ke-gian@example.com'])
            ->assertSessionHasErrors(['current_password' => 'Nhập mật khẩu hiện tại để đổi email.']);
        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => 'ke-gian@example.com', 'current_password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        $this->assertSame('chu@example.com', $user->fresh()->email);
        Notification::assertNothingSent();

        $this->actingAs($user)->patch('/profile', ['name' => $user->name, 'email' => 'moi@example.com', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('moi@example.com', $user->fresh()->email);
        Notification::assertSentOnDemand(EmailChanged::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'chu@example.com');
    }

    public function test_a_mail_server_that_is_down_does_not_turn_a_saved_email_change_into_an_error(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $user = User::factory()->create(['email' => 'chu@example.com']);

        $this->actingAs($user)
            ->patch('/profile', ['name' => $user->name, 'email' => 'moi@example.com', 'current_password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors();

        $this->assertSame('moi@example.com', $user->fresh()->email);
    }

    public function test_a_number_written_with_both_84_and_the_leading_zero_keeps_one_zero(): void
    {
        $this->assertSame('0912345678', User::normalizePhone('+84 0912345678'));
        $this->assertSame('0912345678', User::normalizePhone('+84 912 345 678'));
        $this->assertSame('0912345678', User::normalizePhone('0912.345.678'));
    }

    public function test_an_email_sent_as_a_list_is_refused_not_a_server_error(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->patch('/profile', ['name' => 'Test', 'email' => ['a@b.com']])
            ->assertSessionHasErrors('email');
        $this->assertNotEquals('a@b.com', $user->fresh()->email);
    }
}
