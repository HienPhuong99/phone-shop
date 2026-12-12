<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'session_id'])]
class Cart extends Model
{
    use MassPrunable;

    /**
     * A guest cart is reachable only through its session, which expires after
     * SESSION_LIFETIME (120 min); a week later nobody can open it again.
     * Items go with it (cart_items cascade on delete).
     */
    public function prunable(): Builder
    {
        return static::whereNull('user_id')->where('updated_at', '<', now()->subWeek());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function getTotalAttribute(): string
    {
        return (string) $this->items->sum(fn (CartItem $item) => $item->quantity * $item->variant->price);
    }
}
