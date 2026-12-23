<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when an order is settled: on placing it for cash on delivery, and once
 * VNPay confirms the money for an online payment.
 */
class OrderPlaced extends Notification
{
    public function __construct(public Order $order) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing('items', 'address');
        $money = fn ($amount) => number_format((float) $amount, 0, ',', '.').'đ';
        // Mail lines are Markdown: escape only syntax characters so links and emphasis cannot be injected.
        $text = fn (?string $value) => addcslashes((string) $value, '\\`*_[]');

        $mail = (new MailMessage)
            ->subject("Xác nhận đơn hàng #{$order->order_code}")
            ->greeting('Cảm ơn bạn đã đặt hàng!')
            ->line($order->payment_method === 'vnpay'
                ? "Đơn #{$order->order_code} đã được thanh toán qua VNPay. Cửa hàng sẽ sớm giao hàng cho bạn."
                : "Đơn #{$order->order_code} đã được ghi nhận. Bạn thanh toán khi nhận hàng.");

        foreach ($order->items as $item) {
            $mail->line('- '.$text($item->product_name_snapshot).' ('.$text($item->variant_label_snapshot).") × {$item->quantity}: ".$money($item->price_snapshot * $item->quantity));
        }

        if ((float) $order->discount_amount > 0) {
            $mail->line('Giảm giá: -'.$money($order->discount_amount));
        }

        return $mail
            ->line('Phí vận chuyển: '.((float) $order->shipping_fee > 0 ? $money($order->shipping_fee) : 'Miễn phí'))
            ->line('**Tổng cộng: '.$money($order->total_amount).'**')
            ->line('Giao tới: '.$text("{$order->address->recipient_name}, {$order->address->phone}, {$order->address->address_line}, {$order->address->province}"))
            ->action('Xem đơn hàng', route('orders.show', $order))
            ->line('Cần hỗ trợ? Gọi cửa hàng qua số '.config('shop.phone').'.');
    }
}
