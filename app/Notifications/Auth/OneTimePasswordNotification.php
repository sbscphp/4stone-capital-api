<?php

namespace App\Notifications\Auth;

use App\Enums\OtpPurposeEnum;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails a one-time code, worded for its purpose. Encrypted on the queue because the payload holds the code.
 */
class OneTimePasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [5, 30];

    public function __construct(#[\SensitiveParameter] public readonly string $code, public readonly OtpPurposeEnum $purpose)
    {
        $this->onQueue('notifications');
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        ['subject' => $subject, 'instruction' => $instruction, 'warning' => $warning] = $this->purpose->emailContent();

        return (new MailMessage)
            ->subject($subject)
            ->line($instruction)
            ->line("**{$this->code}**")
            ->line('It expires in '.config('auth.otp.expire').' minutes. Never share it with anyone, including our staff.')
            ->line($warning);
    }
}
