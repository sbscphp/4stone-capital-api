<?php

namespace App\Notifications\Admin;

use App\Enums\UserTypeEnum;
use App\Models\Admin;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a new staff member to set their password. Encrypted on the queue because the payload
 * holds a usable token.
 */
class AdminInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function __construct(#[\SensitiveParameter] public readonly string $token)
    {
        $this->onQueue('notifications');
    }

    /**
     * @return array<int, string>
     */
    public function via(Admin $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Admin $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_urls.'.UserTypeEnum::ADMIN->value), '/')
            .'/accept-invitation?'.http_build_query(['token' => $this->token]);

        return (new MailMessage)
            ->subject('You have been invited to the back office')
            ->greeting("Hello {$notifiable->first_name},")
            ->line('An account has been created for you in the back office. Set your password to activate it.')
            ->action('Set password', $url)
            ->line("This link expires on {$notifiable->invitation_expires_at?->format('j F Y, H:i T')}.")
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
