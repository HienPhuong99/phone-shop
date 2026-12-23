<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the shop (SHOP_EMAIL) there is an order to prepare. Sent at the same moment as OrderPlaced. */
class NewOrderForShop extends Notification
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
        $order = $this->order->loadMissing('address');
        // Mail lines are Markdown: the name is typed by the customer and must stay text.
        $name = addcslashes((string) $order->address?->recipient_name, '\\`*_[]');

        return (new MailMessage)
            ->subject("Đơn mới #{$order->order_code}")
            ->greeting('Có đơn hàng mới')
            ->line("Mã đơn: **#{$order->order_code}**")
            ->line('Tổng tiền: **'.number_format((float) $order->total_amount, 0, ',', '.').'đ** ('.($order->payment_method === 'vnpay' ? 'đã trả qua VNPay' : 'thu khi giao hàng').')')
            ->line("Người nhận: {$name}, {$order->address?->phone}")
            // From APP_URL, never the request's Host: whoever places the order
            // can forge that, and this link leads the owner to a login page.
            ->action('Xem đơn hàng', rtrim(config('app.url'), '/').route('admin.orders.show', $order, false));
    }
}
