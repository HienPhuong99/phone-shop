<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_again_never_resets_the_admin_password(): void
    {
        config(['shop.admin_password' => 'mat-khau-ban-dau-123']);
        $this->seed(AdminUserSeeder::class);

        $admin = User::firstWhere('email', config('shop.admin_email'));
        $admin->update(['password' => 'mat-khau-da-doi-456']);

        $this->seed(AdminUserSeeder::class);

        $this->assertTrue(Hash::check('mat-khau-da-doi-456', $admin->fresh()->password));
        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_a_server_without_admin_password_does_not_get_the_public_default(): void
    {
        config(['shop.admin_password' => null]);

        $this->seed(AdminUserSeeder::class);

        $admin = User::firstWhere('email', config('shop.admin_email'));
        $this->assertTrue($admin->is_admin);
        $this->assertFalse(Hash::check('password', $admin->password));
    }
}
