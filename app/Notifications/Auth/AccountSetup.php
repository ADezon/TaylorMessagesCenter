<?php

namespace App\Notifications\Auth;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class AccountSetup extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Set up your account'))
            ->line(__('An administrator has created an account for you. Click the button below to set your password and complete your account setup.'))
            ->action(__('Set Up Account'), $this->resetUrl($notifiable))
            ->line(__('This account setup link will expire in :count minutes.', [
                'count' => config('auth.passwords.users.expire'),
            ]));
    }
}
