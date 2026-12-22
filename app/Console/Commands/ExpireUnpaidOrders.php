<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Console\Command;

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
        $orders = Order::where('status', Order::STATUS_PENDING)
            ->where('payment_method', 'vnpay')
            ->where('created_at', '<', now()->subMinutes(self::MINUTES))
            // An admin may move a paid order back to "pending"; it is still paid.
            // One VNPay named a transaction for may have been paid too: the shop
            // checks it by hand (see Payment::needsReview).
            ->whereDoesntHave('payment', fn ($q) => $q->where('status', Payment::STATUS_SUCCESS)->orWhereNotNull('transaction_id'))
            ->get();

        $expired = $orders->filter(fn (Order $order) => $order->cancelUnpaid())->count();

        $this->info("Da huy {$expired} don VNPay qua han thanh toan.");

        return self::SUCCESS;
    }
}
