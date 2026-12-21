<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the customer when the shop sends the order out, marks it delivered or
 * cancels it — otherwise a cancelled order is only found by checking the site.
 */
class OrderStatusChanged extends Notification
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
        $code = $this->order->order_code;

        [$subject, $line] = match ($this->order->status) {
            Order::STATUS_SHIPPING => ["Đơn #{$code} đang được giao", 'Cửa hàng đã gửi đơn hàng của bạn đi. Bạn để ý điện thoại để nhận hàng nhé.'],
            Order::STATUS_COMPLETED => ["Đơn #{$code} đã giao xong", 'Cảm ơn bạn đã mua hàng! Bạn có thể đánh giá sản phẩm trên trang đơn hàng.'],
            default => ["Đơn #{$code} đã bị huỷ", 'Cửa hàng đã huỷ đơn hàng này.'
                .($this->order->payment?->status === Payment::STATUS_SUCCESS ? ' Bạn đã thanh toán qua VNPay, cửa hàng sẽ liên hệ để hoàn tiền.' : '')],
        };

        return (new MailMessage)
            ->subject($subject)
            ->line($line)
            ->action('Xem đơn hàng', route('orders.show', $this->order))
            ->line('Cần hỗ trợ? Gọi cửa hàng qua số '.config('shop.phone').'.');
    }
}
