<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Login details for a student account. Parents sign in with their child's
 * account, so the email is addressed to the family.
 */
class StudentAccountCreated extends Notification
{
    use Queueable;

    public function __construct(public string $plainPassword) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $studentName = trim($notifiable->first_name.' '.$notifiable->last_name);

        return (new MailMessage)
            ->subject('Portal login for '.$studentName.' | '.config('app.name'))
            ->greeting('Hello,')
            ->line('A school portal account has been created for '.$studentName.'. Parents and guardians can use it to follow attendance, results, payments and school notices.')
            ->line('**Email:** '.$notifiable->email)
            ->line('**Password:** '.$this->plainPassword)
            ->action('Sign in', route('login'))
            ->line('For your security, please change the password after your first sign-in.');
    }
}
