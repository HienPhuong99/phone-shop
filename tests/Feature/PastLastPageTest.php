<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PastLastPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_past_the_end_goes_to_the_last_page_and_keeps_the_filters(): void
    {
        $this->get('/san-pham?sort=price_asc&page=9999')->assertRedirect('/san-pham?sort=price_asc&page=1');
        $this->get('/san-pham?page=1')->assertOk();
        $this->get('/san-pham?page=abc')->assertOk();
    }

    public function test_deleting_the_last_row_of_the_last_admin_page_does_not_leave_an_empty_list(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        foreach (range(1, 21) as $i) {
            Brand::create(['name' => "Hang {$i}", 'slug' => "hang-{$i}"]);
        }

        $this->actingAs($admin)->get('/admin/brands?page=2')->assertOk();
        Brand::orderByDesc('name')->first()->delete();

        $this->actingAs($admin)->get('/admin/brands?page=2')->assertRedirect('/admin/brands?page=1');
    }
}
