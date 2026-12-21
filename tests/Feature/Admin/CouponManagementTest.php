<?php

namespace Tests\Feature\Admin;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);
        $this->regularUser = User::create(['name' => 'User', 'email' => 'user@test.com', 'password' => 'password']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/coupons')->assertRedirect('/login');
    }

    public function test_non_admin_cannot_access_coupons(): void
    {
        $this->actingAs($this->regularUser)->get('/admin/coupons')->assertForbidden();
    }

    public function test_admin_can_create_a_coupon(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/coupons', [
            'code' => 'tet2026',
            'type' => 'fixed',
            'value' => 500000,
            'active' => '1',
        ]);

        $response->assertRedirect(route('admin.coupons.index'));
        $this->assertDatabaseHas('coupons', ['code' => 'TET2026', 'type' => 'fixed', 'value' => 500000]);

        // A code that takes nothing off would tell the customer it "worked".
        $this->actingAs($this->admin)->post('/admin/coupons', ['code' => 'KHONGGIAM', 'type' => 'percent', 'value' => 0, 'active' => '1'])
            ->assertSessionHasErrors('value');

        // Numbers past what the columns hold are refused, not a MySQL error.
        $this->actingAs($this->admin)->post('/admin/coupons', ['code' => 'QUALON', 'type' => 'fixed', 'value' => 1e12, 'min_order_amount' => 1e12, 'max_uses' => 5000000000, 'active' => '1'])
            ->assertSessionHasErrors(['value', 'min_order_amount', 'max_uses']);
    }

    public function test_a_coupon_still_works_through_the_whole_of_its_expiry_day(): void
    {
        $this->actingAs($this->admin)->post('/admin/coupons', [
            'code' => 'CUOINAM', 'type' => 'fixed', 'value' => 100000, 'active' => '1',
            'expires_at' => '2026-12-31',
        ]);

        $coupon = Coupon::firstWhere('code', 'CUOINAM');

        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(21, 0));
        $this->assertTrue($coupon->isValidFor(1000000));

        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(0, 0, 1));
        $this->assertFalse($coupon->isValidFor(1000000));
    }

    public function test_percent_coupon_over_100_is_rejected(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/coupons', [
            'code' => 'QUANHIEU',
            'type' => 'percent',
            'value' => 150,
        ]);

        $response->assertInvalid(['value']);
        $this->assertDatabaseCount('coupons', 0);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        Coupon::create(['code' => 'GIAM10', 'type' => 'percent', 'value' => 10]);

        $response = $this->actingAs($this->admin)->post('/admin/coupons', [
            'code' => 'giam10',
            'type' => 'percent',
            'value' => 5,
        ]);

        $response->assertInvalid(['code']);
    }

    public function test_the_edit_form_shows_what_is_saved_so_saving_it_changes_nothing(): void
    {
        $coupon = Coupon::create([
            'code' => 'TET2027', 'type' => 'fixed', 'value' => 500000, 'min_order_amount' => 15000000,
            'max_uses' => 50, 'expires_at' => '2027-02-05 23:59:59', 'active' => true,
        ]);

        $this->actingAs($this->admin)->get("/admin/coupons/{$coupon->id}/edit")
            ->assertOk()
            ->assertSee('value="TET2027"', false)
            ->assertSee('value="fixed" selected', false)
            ->assertSee('value="500000"', false)
            ->assertSee('value="15000000"', false)
            ->assertSee('value="50"', false)
            ->assertSee('value="2027-02-05"', false);
    }

    public function test_admin_can_update_a_coupon(): void
    {
        $coupon = Coupon::create(['code' => 'GIAM10', 'type' => 'percent', 'value' => 10, 'active' => true]);

        $response = $this->actingAs($this->admin)->patch("/admin/coupons/{$coupon->id}", [
            'code' => 'GIAM10',
            'type' => 'percent',
            'value' => 15,
        ]);

        $response->assertRedirect(route('admin.coupons.index'));
        $this->assertEquals(15, $coupon->fresh()->value);
        $this->assertFalse($coupon->fresh()->active); // "active" checkbox omitted = unchecked
    }

    public function test_admin_can_delete_a_coupon(): void
    {
        $coupon = Coupon::create(['code' => 'GIAM10', 'type' => 'percent', 'value' => 10]);

        $response = $this->actingAs($this->admin)->delete("/admin/coupons/{$coupon->id}");

        $response->assertRedirect();
        $this->assertDatabaseCount('coupons', 0);
    }
}
