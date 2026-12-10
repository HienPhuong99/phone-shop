<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireUnpaidOrders extends Command
{
    /**
     * A VNPay link stops taking money after 15 minutes. An order still
     * waiting well after that was abandoned at the payment page, yet it
     * holds its stock and coupon use; this hands them back.
     */
    public const MINUTES = 30;

    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Cancel VNPay orders left unpaid for '.self::MINUTES.' minutes and release their stock and coupon';

    public function handle(): int
    {
        $ids = Order::where('status', Order::STATUS_PENDING)
            ->where('payment_method', 'vnpay')
            ->where('created_at', '<', now()->subMinutes(self::MINUTES))
            // An admin may move a paid order back to "pending"; it is still paid.
            ->whereDoesntHave('payment', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS))
            ->pluck('id');

        $expired = 0;

        foreach ($ids as $id) {
            $expired += DB::transaction(function () use ($id) {
                // Re-read under lock: an IPN may have settled it since the query above.
                $order = Order::whereKey($id)->lockForUpdate()->first();

                if ($order?->status !== Order::STATUS_PENDING
                    || $order->payment()->where('status', Payment::STATUS_SUCCESS)->exists()) {
                    return 0;
                }

                $order->update(['status' => Order::STATUS_CANCELLED]);
                $order->payment()->where('status', Payment::STATUS_PENDING)->update(['status' => Payment::STATUS_FAILED]);
                $order->releaseStockAndCoupon();

                return 1;
            });
        }

        $this->info("Da huy {$expired} don VNPay qua han thanh toan.");

        return self::SUCCESS;
    }
}
