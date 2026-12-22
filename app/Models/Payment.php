<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_id', 'gateway', 'transaction_id', 'amount', 'status', 'raw_response'])]
class Payment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    /**
     * VNPay signed a message saying money left (or may have left) the
     * customer's account, but its server never confirmed the payment. Not
     * paid, yet not to be cancelled as unpaid: a person has to check it.
     */
    public function needsReview(): bool
    {
        return $this->status === self::STATUS_PENDING && filled($this->transaction_id);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
