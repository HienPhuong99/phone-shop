<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ShippingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sixty seeded-random checkouts — 1-3 lines, percent or fixed coupons with
 * and without a minimum, any province — each must charge items + shipping -
 * discount in whole đồng, apply exactly the coupons it qualifies for, and
 * take exactly the ordered quantity off stock.
 */
class CheckoutMoneyInvariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_random_checkouts_always_add_up(): void
    {
        $this->seed(DatabaseSeeder::class);
        mt_srand(42);
        $ship = new ShippingService;
        $bad = [];
        $placed = 0;
        for ($n = 0; $n < 60; $n++) {
            $this->app['cache']->flush(); // the coupon throttle is per IP
            $u = User::factory()->create();
            $variants = ProductVariant::where('stock_quantity', '>', 0)->whereHas('product', fn ($q) => $q->active())->inRandomOrder()->limit(mt_rand(1, 3))->get();
            foreach ($variants as $v) {
                $this->actingAs($u)->post(route('cart.store'), ['variant_id' => $v->id, 'quantity' => mt_rand(1, max(1, min(3, (int) $v->stock_quantity)))]);
            }
            $code = null;
            if (mt_rand(0, 2)) {
                $code = 'C'.$n;
                $percent = mt_rand(0, 1);
                Coupon::create(['code' => $code, 'type' => $percent ? 'percent' : 'fixed', 'value' => $percent ? mt_rand(1, 100) : mt_rand(1, 60) * 1000000 + mt_rand(0, 999), 'min_order_amount' => mt_rand(0, 1) ? mt_rand(0, 40) * 1000000 : null, 'active' => true]);
                $this->actingAs($u)->post(route('cart.coupon.apply'), ['code' => $code]);
            }
            $province = ShippingService::PROVINCES[mt_rand(0, count(ShippingService::PROVINCES) - 1)];
            $stockBefore = ProductVariant::whereIn('id', $variants->pluck('id'))->pluck('stock_quantity', 'id');
            $this->actingAs($u)->post(route('checkout.store'), ['recipient_name' => 'A', 'phone' => '0912345678', 'address_line' => 'x', 'province' => $province, 'payment_method' => 'cod']);
            $o = Order::where('user_id', $u->id)->with('items')->first();
            if (! $o) {
                $bad[] = "#$n no order";

                continue;
            }
            $placed++;
            $items = $o->items->sum(fn ($i) => $i->quantity * $i->price_snapshot);
            $c = $code ? Coupon::where('code', $code)->first() : null;
            $expDisc = ($c && $o->coupon_code) ? min(floor($c->type === 'percent' ? $items * $c->value / 100 : $c->value), $items) : 0;
            if ($c && ! $o->coupon_code && (! $c->min_order_amount || $items >= $c->min_order_amount)) {
                $bad[] = "#$n eligible coupon dropped";
            }
            if ($c && $o->coupon_code && $c->min_order_amount && $items < $c->min_order_amount) {
                $bad[] = "#$n coupon below min applied";
            }
            if ((float) $o->shipping_fee !== (float) $ship->feeFor($province)) {
                $bad[] = "#$n ship {$o->shipping_fee} vs ".$ship->feeFor($province);
            }
            if ((float) $o->discount_amount !== (float) $expDisc) {
                $bad[] = "#$n disc {$o->discount_amount} vs $expDisc";
            }
            if (abs($o->total_amount - ($items + $o->shipping_fee - $o->discount_amount)) > 0.001) {
                $bad[] = "#$n total mismatch";
            }
            if ($o->total_amount < 0 || $o->total_amount != floor($o->total_amount)) {
                $bad[] = "#$n total {$o->total_amount}";
            }
            foreach ($o->items as $i) {
                $now = ProductVariant::find($i->variant_id)?->stock_quantity;
                $was = $stockBefore[$i->variant_id] ?? null;
                if ($now === null || $was === null || $now !== $was - $i->quantity || $now < 0) {
                    $bad[] = "#$n stock $was->$now q{$i->quantity}";
                }
            }
            $this->app['auth']->forgetGuards();
        }
        $this->assertSame(60, $placed);
        $this->assertSame([], $bad);
    }
}
