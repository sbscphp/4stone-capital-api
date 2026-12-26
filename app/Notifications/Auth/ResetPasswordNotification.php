<?php

namespace App\Notifications\Auth;

use App\Enums\UserTypeEnum;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Emails a link to the matching frontend's reset page. Encrypted on the queue because the payload
 * holds a usable reset token. The link leaves out the email (no personal data in URLs, spec §8.4),
 * so the reset page asks for it.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function __construct(#[\SensitiveParameter] string $token, public readonly UserTypeEnum $userType)
    {
        parent::__construct($token);

        $this->onQueue('notifications');
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $account = $this->userType === UserTypeEnum::ADMIN ? 'back office' : 'customer portal';
        $minutes = config("auth.passwords.{$this->userType->passwordBroker()}.expire");

        return (new MailMessage)
            ->subject('Reset your password')
            ->line("We received a request to reset the password for your {$account} account.")
            ->action('Reset password', $url)
            ->line("This link expires in {$minutes} minutes.")
            ->line('If you did not request a password reset, you can ignore this email.');
    }

    protected function resetUrl($notifiable): string
    {
        return rtrim((string) config("app.frontend_urls.{$this->userType->value}"), '/')
            .'/reset-password?'.http_build_query(['token' => $this->token]);
    }
}
