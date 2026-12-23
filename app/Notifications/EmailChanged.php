<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the OLD address, so the owner of a hijacked session learns that
 * their sign-in email was moved somewhere else.
 */
class EmailChanged extends Notification
{
    public function __construct(public string $newEmail) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Email đăng nhập của bạn vừa được đổi')
            ->line('Email đăng nhập tài khoản của bạn tại '.addcslashes(config('app.name'), '\\`*_[]').' vừa được đổi sang '.addcslashes($this->newEmail, '\\`*_[]').'.')
            ->line('Nếu không phải bạn làm, hãy gọi cửa hàng ngay qua số '.config('shop.phone').' để khoá tài khoản.')
            ->action('Liên hệ cửa hàng', route('pages.contact'));
    }
}
