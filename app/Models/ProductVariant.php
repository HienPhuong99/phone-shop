<?php

namespace App\Models;

use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'color', 'storage', 'price', 'sku', 'stock_quantity'])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Saving the product re-reads the cheapest version into base_price.
        static::saved(fn (self $variant) => $variant->product?->save());
        static::deleted(fn (self $variant) => $variant->product?->save());
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getLabelAttribute(): string
    {
        return "{$this->color} - {$this->storage}";
    }

    public function getInStockAttribute(): bool
    {
        return $this->stock_quantity > 0;
    }
}
