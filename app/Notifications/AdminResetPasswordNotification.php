<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class AdminResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = route('admin.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('Reset your NARA admin password')
            ->line('A password reset was requested for your NARA administrator account.')
            ->action('Reset admin password', $url)
            ->line('This link expires in 60 minutes. If you did not request it, ignore this email and review the admin activity log.');
    }
}
