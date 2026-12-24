<?php

namespace App\Models;

use App\Notifications\NewOrderForShop;
use App\Notifications\OrderPlaced;
use App\Notifications\OrderStatusChanged;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

use function Illuminate\Support\defer;

#[Fillable(['user_id', 'order_code', 'address_id', 'total_amount', 'shipping_fee', 'coupon_code', 'discount_amount', 'status', 'payment_method'])]
class Order extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_SHIPPING = 'shipping';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    /** The policy pages promise the same number of months: change both together. */
    public const WARRANTY_MONTHS = 12;

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    /** Last day the phones are covered, counted from the day of purchase as the policy says. */
    public function warrantyEndsOn(): CarbonInterface
    {
        return $this->created_at->copy()->addMonthsNoOverflow(self::WARRANTY_MONTHS)->endOfDay();
    }

    /**
     * A guest's way back to this order without an account: signed, and
     * lapsing after 30 days so a shared or forgotten link stops showing the
     * buyer's name, phone and address. Order lookup (code + phone) still works.
     */
    public function guestUrl(): string
    {
        // 30 days from the order, not from now: the VNPay return URL never
        // expires, and each visit to it mints a link, which must not keep the
        // order readable forever.
        return URL::temporarySignedRoute('orders.guest-show', ($this->created_at ?? now())->copy()->addDays(30), ['order' => $this]);
    }

    /**
     * Orders whose money the shop has: marked paid, delivered, or on the
     * way after an online payment went through. A COD order on the way is
     * not counted yet — its cash is still with the courier.
     */
    public function scopeRevenue(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('status', [self::STATUS_PAID, self::STATUS_COMPLETED])
            ->orWhere(fn (Builder $q) => $q
                ->where('status', self::STATUS_SHIPPING)
                ->whereHas('payment', fn (Builder $p) => $p->where('status', Payment::STATUS_SUCCESS))));
    }

    /** Waiting for a VNPay payment that nothing says was ever made. */
    public function isAwaitingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->payment_method === 'vnpay'
            && $this->payment?->status !== Payment::STATUS_SUCCESS
            && ! $this->payment?->needsReview();
    }

    /**
     * Closes an order that was never paid and hands its stock and coupon back.
     * Checked under the same lock as VNPay's callback, so whichever comes
     * first settles the order and the other changes nothing.
     */
    public function cancelUnpaid(): bool
    {
        return DB::transaction(function () {
            $order = self::whereKey($this->id)->lockForUpdate()->first();

            if (! $order?->isAwaitingPayment()) {
                return false;
            }

            $order->payment?->update(['status' => Payment::STATUS_FAILED]);
            $order->update(['status' => self::STATUS_CANCELLED]);
            $order->releaseStockAndCoupon();

            return true;
        });
    }

    /**
     * Give back what this order was holding — its items to stock, its coupon
     * use to the coupon and its phones' IMEIs, which must not keep a warranty
     * or block the next sale — for an order that is being cancelled.
     * Call it inside the same transaction that sets the cancelled status.
     */
    public function releaseStockAndCoupon(): void
    {
        // By id, the order checkout locks them in: two different orders can deadlock.
        foreach ($this->items->sortBy('variant_id') as $item) {
            if ($item->variant_id) {
                ProductVariant::whereKey($item->variant_id)->increment('stock_quantity', $item->quantity);
            }
        }

        SoldDevice::whereIn('order_item_id', $this->items->modelKeys())->delete();

        if ($this->coupon_code) {
            Coupon::where('code', $this->coupon_code)->where('used_count', '>', 0)->decrement('used_count');
        }
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Chờ xử lý',
            self::STATUS_PAID => 'Đã thanh toán',
            self::STATUS_SHIPPING => 'Đang giao',
            self::STATUS_COMPLETED => 'Hoàn thành',
            self::STATUS_CANCELLED => 'Đã huỷ',
            default => ucfirst($this->status),
        };
    }

    /**
     * Email the customer their order. Mail trouble must never undo or fail an
     * order that is already placed, so it is logged instead of thrown. Guests
     * leave no email at checkout, so only account holders get one.
     */
    public function sendStatusUpdate(): void
    {
        if (! $this->user || ! in_array($this->status, [self::STATUS_SHIPPING, self::STATUS_COMPLETED, self::STATUS_CANCELLED], true)) {
            return;
        }

        defer(function () {
            try {
                $this->user->notify(new OrderStatusChanged($this));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** The order is settled: tell the shop, and the customer if they have an account. */
    public function sendConfirmation(): void
    {
        $shopEmail = (string) config('shop.email');

        // The sample address reaches nobody; the dashboard says it is still set.
        if ($shopEmail !== '' && ! str_ends_with($shopEmail, '.example')) {
            defer(function () use ($shopEmail) {
                try {
                    Notification::route('mail', $shopEmail)->notify(new NewOrderForShop($this));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        if (! $this->user) {
            return;
        }

        // Sent once the page has gone back, so a slow mail server delays
        // neither the customer's checkout nor VNPay's callback.
        defer(function () {
            try {
                $this->user->notify(new OrderPlaced($this));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
