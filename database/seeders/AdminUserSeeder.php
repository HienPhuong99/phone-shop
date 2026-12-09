<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the first admin account — once. Re-running db:seed must never
     * reset an existing admin's password: the repository is public, so a
     * known default password on a live server is an open admin panel.
     */
    public function run(): void
    {
        $email = config('shop.admin_email');

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Tai khoan admin {$email} da co, giu nguyen mat khau.");

            return;
        }

        $configuredPassword = config('shop.admin_password');
        $password = $configuredPassword ?: (app()->isLocal() ? 'password' : Str::password(20, symbols: false));

        $admin = new User([
            'name' => 'Admin',
            'email' => $email,
            'password' => $password,
        ]);
        $admin->forceFill(['email_verified_at' => now(), 'is_admin' => true])->save();

        if (! $configuredPassword && ! app()->isLocal()) {
            $this->command?->warn("Mat khau admin {$email}: {$password} — luu lai ngay, se khong hien lan nua.");
        }
    }
}
