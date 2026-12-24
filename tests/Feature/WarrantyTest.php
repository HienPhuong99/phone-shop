<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SoldDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '490154203237518';

    private const OTHER_IMEI = '356938035643809';

    private const THIRD_IMEI = '353918057993715';

    private function order(string $code, int $quantity = 1, string $status = Order::STATUS_COMPLETED): OrderItem
    {
        $order = Order::create([
            'order_code' => $code, 'total_amount' => 12345000, 'shipping_fee' => 0, 'status' => $status, 'payment_method' => 'cod',
            'address_id' => Address::create(['recipient_name' => 'Trần Thị Mai', 'phone' => '0912345678', 'address_line' => '1 Lê Lợi', 'province' => 'Thành phố Hà Nội'])->id,
        ]);

        return OrderItem::create([
            'order_id' => $order->id, 'product_name_snapshot' => 'iPhone 13 Pro', 'variant_label_snapshot' => 'Xanh - 256GB',
            'price_snapshot' => 12345000, 'quantity' => $quantity,
        ]);
    }

    private function save(OrderItem $item, string $imeis)
    {
        $admin = User::where('is_admin', true)->first() ?? User::factory()->create()->forceFill(['is_admin' => true]);
        $admin->save();

        return $this->actingAs($admin)->from(route('admin.orders.show', $item->order_id))
            ->put(route('admin.orders.devices.update', $item->order_id), ['imeis' => [$item->id => $imeis]]);
    }

    /** @return array<string, array{string, ?string}> */
    public static function typedImeis(): array
    {
        return [
            'plain' => [self::IMEI, self::IMEI],
            'as the iPhone shows it' => [' 49 015420 323751 8 ', self::IMEI],
            'dashes' => ['49-015420-323751-8', self::IMEI],
            'one digit mistyped' => ['490154203237519', null],
            'two digits swapped' => ['940154203237518', null],
            'too short' => ['49015420323751', null],
            'too long' => ['4901542032375180', null],
            'letters' => ['49015420323751X', null],
            'all zeros' => ['000000000000000', null],
            'full-width digits' => ['４90154203237518', null],
            'broken UTF-8' => ["\xff490154203237518", null],
        ];
    }

    #[DataProvider('typedImeis')]
    public function test_an_imei_is_read_in_any_spacing_and_checked_by_its_last_digit(string $typed, ?string $imei): void
    {
        $this->assertSame($imei, SoldDevice::normalizeImei($typed));
    }

    public function test_a_customer_sees_the_warranty_of_a_phone_but_nothing_about_its_buyer(): void
    {
        $this->travelTo('2026-02-28 10:00');
        $this->save($this->order('DHSECRET01'), self::IMEI)->assertSessionHasNoErrors();
        auth()->logout();

        $this->travelTo('2027-02-28 23:00');
        $this->post(route('warranty.show'), ['imei' => '49 015420 323751 8'])
            ->assertOk()->assertSee('Còn bảo hành')->assertSee('iPhone 13 Pro')->assertSee('28/02/2026')->assertSee('28/02/2027')
            ->assertDontSee('DHSECRET01')->assertDontSee('Trần Thị Mai')->assertDontSee('0912345678')->assertDontSee('12.345.000');

        $this->travelTo('2027-03-01 00:01');
        $this->post(route('warranty.show'), ['imei' => self::IMEI])->assertSee('Đã hết bảo hành')->assertDontSee('Còn bảo hành');
    }

    public function test_an_unknown_or_mistyped_imei_gets_its_own_answer(): void
    {
        $this->get(route('warranty.create'))->assertOk()->assertDontSee('Chưa thấy máy này');
        $this->post(route('warranty.show'), ['imei' => self::IMEI])->assertOk()->assertSee('Chưa thấy máy này');
        $this->post(route('warranty.show'), ['imei' => '490154203237519'])->assertOk()->assertSee('Số IMEI chưa đúng');
        $this->post(route('warranty.show'), ['imei' => ['x']])->assertSessionHasErrors('imei');
        $this->post(route('warranty.show'), [])->assertSessionHasErrors('imei');
    }

    public function test_guessing_imeis_is_throttled(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('warranty.show'), ['imei' => self::IMEI])->assertOk();
        }

        $this->post(route('warranty.show'), ['imei' => self::IMEI])->assertTooManyRequests();
    }

    public function test_only_an_admin_records_imeis(): void
    {
        $item = $this->order('DHA');
        $url = route('admin.orders.devices.update', $item->order_id);

        $this->put($url, ['imeis' => [$item->id => self::IMEI]])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->put($url, ['imeis' => [$item->id => self::IMEI]])->assertForbidden();
        $this->assertDatabaseCount('sold_devices', 0);
    }

    public function test_the_admin_records_swaps_and_clears_phones_and_finds_the_order_by_imei(): void
    {
        $item = $this->order('DHA', 2);
        $this->order('DHB');

        $this->save($item, self::IMEI."\r\n".self::OTHER_IMEI."\r\n")->assertSessionHasNoErrors();
        $this->get(route('admin.orders.show', $item->order_id))->assertSee('Đã ghi 2/2')->assertSee(self::OTHER_IMEI);
        $this->get(route('admin.orders.index', ['q' => '49 015420 323751 8']))->assertSee('DHA')->assertDontSee('DHB');

        // A 1-for-1 exchange: one phone replaced, the other untouched.
        $kept = SoldDevice::firstWhere('imei', self::OTHER_IMEI)->id;
        $this->save($item, self::THIRD_IMEI."\n".self::OTHER_IMEI)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([self::THIRD_IMEI, self::OTHER_IMEI], $item->devices()->pluck('imei')->all());
        $this->assertSame($kept, SoldDevice::firstWhere('imei', self::OTHER_IMEI)->id);

        $this->save($item, '')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sold_devices', 0);
    }

    public function test_a_bad_list_is_refused_and_changes_nothing(): void
    {
        $item = $this->order('DHA', 2);
        $this->save($item, self::IMEI);
        $this->save($other = $this->order('DHB'), self::OTHER_IMEI);

        foreach ([
            'one digit wrong' => ['490154203237519', 'không phải IMEI đúng'],
            'more phones than sold' => [self::IMEI."\n".self::THIRD_IMEI."\n".self::OTHER_IMEI, 'bán 2 máy nhưng có 3'],
            'same phone twice' => [self::THIRD_IMEI."\n".self::THIRD_IMEI, 'nhập hai lần'],
            'phone of another order' => [self::OTHER_IMEI, 'đã ghi cho đơn #DHB'],
        ] as $case => [$typed, $message]) {
            $this->save($item, $typed)->assertRedirect(route('admin.orders.show', $item->order_id))->assertSessionHasErrors('imeis');
            $this->assertStringContainsString($message, session('errors')->first('imeis'), $case);
            $this->assertSame([self::IMEI], $item->devices()->pluck('imei')->all(), $case);
            $this->assertSame([self::OTHER_IMEI], $other->devices()->pluck('imei')->all(), $case);
        }
    }

    public function test_a_refused_list_stays_in_the_box_to_be_corrected(): void
    {
        $item = $this->order('DHA', 2);
        $typed = self::IMEI."\n356938035643808";

        $this->save($item, $typed);
        $this->get(route('admin.orders.show', $item->order_id))->assertOk()->assertSee($typed.'</textarea>', false);
    }

    public function test_malformed_imei_input_never_crashes_the_order_page(): void
    {
        $item = $this->order('DHA');
        $this->save($item, self::IMEI);

        foreach (['x', [$item->id => ['x']], [$item->id => [['x']]], ['abc' => 'x'], [[]]] as $imeis) {
            $this->from(route('admin.orders.show', $item->order_id))
                ->put(route('admin.orders.devices.update', $item->order_id), ['imeis' => $imeis])->assertRedirect();
            $this->get(route('admin.orders.show', $item->order_id))->assertOk()->assertSee(self::IMEI);
        }
    }

    public function test_lines_of_other_orders_in_the_request_are_ignored(): void
    {
        $item = $this->order('DHA');
        $other = $this->order('DHB');
        $this->save($other, self::OTHER_IMEI);

        $this->put(route('admin.orders.devices.update', $item->order_id), ['imeis' => [$item->id => self::IMEI, $other->id => '']])->assertSessionHasNoErrors();
        $this->assertSame([self::OTHER_IMEI], $other->devices()->pluck('imei')->all());
    }

    public function test_cancelling_an_order_frees_its_phones_for_the_next_sale(): void
    {
        $item = $this->order('DHA', 1, Order::STATUS_SHIPPING);
        $this->save($item, self::IMEI);

        $this->patch(route('admin.orders.update', $item->order_id), ['status' => Order::STATUS_CANCELLED]);
        $this->assertDatabaseCount('sold_devices', 0);
        $this->save($item, self::IMEI)->assertSessionHasErrors('imeis');
        $this->save($this->order('DHB'), self::IMEI)->assertSessionHasNoErrors();
    }

    public function test_the_buyer_sees_the_imei_and_warranty_on_their_order(): void
    {
        $this->travelTo('2026-12-24 10:00');
        $this->save($this->order('DHA'), self::IMEI);
        auth()->logout();

        $this->post(route('orders.lookup.show'), ['order_code' => 'DHA', 'phone' => '0912345678'])
            ->assertOk()->assertSee('IMEI '.self::IMEI)->assertSee('24/12/2027');
    }

    public function test_the_policy_and_the_footer_lead_to_the_lookup_pages(): void
    {
        $this->get(route('pages.policies.warranty'))->assertSee(Order::WARRANTY_MONTHS.' tháng kể từ ngày mua')->assertSee(route('warranty.create'), false);
        $this->get(route('home'))->assertSee(route('warranty.create'), false)->assertSee(route('orders.lookup'), false);
        $this->get('/sitemap.xml')->assertSee(route('warranty.create'), false);
    }
}
