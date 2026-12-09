<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFilterParamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_refuse_array_filters_instead_of_crashing(): void
    {
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);

        $pages = [
            'admin.orders.index' => 'status',
            'admin.products.index' => 'search',
            'admin.posts.index' => 'trang-thai',
            'admin.customers.index' => 'q',
            'admin.reviews.index' => 'q',
        ];

        foreach ($pages as $route => $param) {
            $this->actingAs($admin)->get(route($route, [$param => 'abc']))->assertOk();
            $this->actingAs($admin)->get(route($route, [$param => ['abc']]))->assertStatus(400);
        }

        $this->actingAs($admin)
            ->post(route('admin.coupons.store'), ['code' => ['X'], 'type' => 'fixed', 'value' => 1000])
            ->assertSessionHasErrors('code');
    }
}
