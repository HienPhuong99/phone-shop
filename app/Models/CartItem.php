<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cart_id', 'variant_id', 'quantity'])]
class CartItem extends Model
{
    /** A cart in use stays fresh, so the weekly prune of idle guest carts leaves it alone. */
    protected $touches = ['cart'];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function getSubtotalAttribute(): string
    {
        return (string) ($this->quantity * $this->variant->price);
    }
}
