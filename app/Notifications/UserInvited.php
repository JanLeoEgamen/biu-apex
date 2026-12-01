<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Sent when an admin creates a user on /users. Not queued, so the admin hears at once if it fails
// (and a long sync cannot hold it back). It carries no password or token: only a link to sign in.
class UserInvited extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $mail = (new MailMessage)
            ->subject("You are invited to {$app}")
            ->greeting('Hello,')
            ->line("You have been invited to sign in to {$app}.");

        if (config('services.google.client_id')) {
            $mail->line("Open the sign-in page and choose \"Continue with Google\" with {$notifiable->email}.");
        }

        return $mail
            ->action('Sign in', route('login'))
            ->line('To use a password instead, choose "Forgot your password?" on the sign-in page.');
    }
}
