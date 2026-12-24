<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'variant_id', 'product_id', 'product_name_snapshot', 'variant_label_snapshot', 'price_snapshot', 'quantity'])]
class OrderItem extends Model
{
    /**
     * Remember the product as well as the variant: the variant may be deleted
     * later, and the customer's right to review must not go with it.
     */
    protected static function booted(): void
    {
        static::creating(function (OrderItem $item) {
            $item->product_id ??= $item->variant?->product_id;
        });
    }

    protected function casts(): array
    {
        return [
            'price_snapshot' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** The phones handed over for this line, once the shop has recorded them. */
    public function devices(): HasMany
    {
        return $this->hasMany(SoldDevice::class);
    }

    public function getSubtotalAttribute(): string
    {
        return (string) ($this->quantity * $this->price_snapshot);
    }
}
