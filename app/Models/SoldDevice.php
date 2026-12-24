<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One phone the shop sold, known by its IMEI. */
#[Fillable(['order_item_id', 'imei'])]
class SoldDevice extends Model
{
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * The 15 digits of an IMEI typed or scanned in any spacing, or null when
     * they cannot be one. The last digit is a checksum (Luhn), so a single
     * mistyped digit is caught here instead of voiding someone's warranty.
     */
    public static function normalizeImei(string $typed): ?string
    {
        $imei = (string) preg_replace('/[\s.\-\/]+/u', '', $typed);

        if (! preg_match('/^[0-9]{15}$/D', $imei) || (int) $imei === 0) {
            return null;
        }

        $sum = 0;

        foreach (str_split($imei) as $i => $digit) {
            $value = (int) $digit * ($i % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0 ? $imei : null;
    }
}
