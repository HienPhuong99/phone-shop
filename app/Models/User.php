<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// is_admin is deliberately not fillable: no request data can ever grant admin.
// Set it with forceFill() (see AdminUserSeeder).
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * A Vietnamese phone number: 0 or +84, then 9–10 digits, spaces, dots
     * or dashes allowed between them ("0912 345 678").
     */
    public const PHONE_RULE = ['nullable', 'string', 'max:20', 'regex:/^(\+?84|0)([ .-]?[0-9]){9,10}$/'];

    /**
     * One spelling per number: '0912 345 678', '0912.345.678', '+84912345678'
     * and '84912345678' all become '0912345678'.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digits, '84') && strlen($digits) >= 11) {
            $national = substr($digits, 2);

            // '+84 0912…' carries the trunk 0 as well: keep just one.
            return str_starts_with($national, '0') ? $national : '0'.$national;
        }

        return $digits;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * The order item that proves this user actually received $product —
     * from a completed order, so a review can be attached to it. Null when
     * there's no such purchase, which is also "not eligible to review yet".
     */
    public function purchasedOrderItemFor(Product $product): ?OrderItem
    {
        return OrderItem::query()
            // product_id is kept on the line: a deleted variant must not take
            // away the right to review what was bought.
            ->where('product_id', $product->id)
            ->whereHas('order', fn ($q) => $q->where('user_id', $this->id)->where('status', Order::STATUS_COMPLETED))
            ->first();
    }

    public function hasReviewed(Product $product): bool
    {
        return $this->reviews()->where('product_id', $product->id)->exists();
    }
}
