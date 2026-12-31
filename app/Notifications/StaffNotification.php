<?php

namespace App\Notifications;

use App\Enums\UserTypeEnum;
use App\Models\Admin;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something staff should act on, sent by email and shown in the back office. Subclasses hold plain
 * values, not models, so one still makes sense when the record is gone by the time it is sent.
 */
abstract class StaffNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    /**
     * What the back office tells kinds apart by, e.g. `content.submitted`.
     */
    abstract public function databaseType(Admin $notifiable): string;

    abstract protected function title(): string;

    abstract protected function message(): string;

    /**
     * Page of the back office that shows the record, e.g. `/contact-messages/{id}`.
     */
    abstract protected function path(): string;

    /**
     * Ids the back office needs to open the record itself.
     *
     * @return array<string, string>
     */
    abstract protected function data(): array;

    /**
     * @return array<int, string>
     */
    public function via(Admin $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(Admin $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting("Hello {$notifiable->first_name},")
            ->line($this->message())
            ->action('Open in the back office', rtrim((string) config('app.frontend_urls.'.UserTypeEnum::ADMIN->value), '/').$this->path());
    }

    /**
     * @return array{title: string, message: string, data: array<string, string>}
     */
    public function toArray(Admin $notifiable): array
    {
        return ['title' => $this->title(), 'message' => $this->message(), 'data' => $this->data()];
    }
}
