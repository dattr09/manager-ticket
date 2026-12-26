<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('[Cánh Cam] Đặt mật khẩu hệ thống ticket')
            ->greeting("Chào {$notifiable->name},")
            ->line('Bấm nút dưới đây để đặt mật khẩu cho tài khoản hệ thống ticket. Liên kết dùng một lần và hết hạn sau '.config('auth.passwords.users.expire').' phút.')
            ->action('Đặt mật khẩu', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line('Nếu bạn không yêu cầu, hãy bỏ qua thư này.')
            ->salutation('Team Support Cánh Cam');
    }
}
