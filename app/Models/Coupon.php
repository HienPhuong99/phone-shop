<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'type', 'value', 'min_order_amount', 'max_uses', 'used_count', 'expires_at', 'active'])]
class Coupon extends Model
{
    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'active' => 'boolean',
        ];
    }

    /**
     * Whether this coupon can currently be applied to an order of
     * $orderAmount (the cart subtotal, before shipping) — active, not
     * expired, not past its use limit, and the order meets any minimum.
     */
    public function isValidFor(float $orderAmount): bool
    {
        return $this->problemFor($orderAmount) === null;
    }

    /**
     * Why this coupon can't be used on an order of $orderAmount, in words
     * for the customer (how much more to buy, for a minimum), or null.
     */
    public function problemFor(float $orderAmount): ?string
    {
        if (! $this->active || ($this->expires_at && $this->expires_at->isPast())) {
            return "Mã giảm giá {$this->code} đã hết hạn.";
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return "Mã giảm giá {$this->code} đã hết lượt dùng.";
        }

        if ($this->min_order_amount !== null && $orderAmount < (float) $this->min_order_amount) {
            $vnd = fn (float $amount) => number_format($amount, 0, ',', '.').'đ';

            return "Mã giảm giá {$this->code} dùng cho đơn từ {$vnd((float) $this->min_order_amount)}, giỏ hàng còn thiếu {$vnd((float) $this->min_order_amount - $orderAmount)}.";
        }

        return null;
    }

    /**
     * The discount amount in VND for an order of $orderAmount — capped at
     * the order amount itself so a fixed-value coupon never goes negative.
     */
    public function discountFor(float $orderAmount): float
    {
        $discount = $this->type === self::TYPE_PERCENT
            ? $orderAmount * (float) $this->value / 100
            : (float) $this->value;

        // Whole đồng: a half-đồng discount makes the order lines not add up
        // and asks VNPay and the courier for an amount nobody can pay.
        return min(floor($discount), $orderAmount);
    }
}
