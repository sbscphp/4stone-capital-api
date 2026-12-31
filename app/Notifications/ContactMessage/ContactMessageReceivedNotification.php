<?php

namespace App\Notifications\ContactMessage;

use App\Models\Admin;
use App\Notifications\StaffNotification;

/**
 * Tells staff there is a message from the contact form. It repeats nothing the visitor typed, so a
 * stranger cannot put a link of theirs in an email that comes from us.
 */
class ContactMessageReceivedNotification extends StaffNotification
{
    public function __construct(public readonly string $messageId)
    {
        parent::__construct();
    }

    public function databaseType(Admin $notifiable): string
    {
        return 'contact_message.received';
    }

    protected function title(): string
    {
        return 'New message from the website';
    }

    protected function message(): string
    {
        return 'Someone sent a message through the contact form.';
    }

    protected function path(): string
    {
        return "/contact-messages/{$this->messageId}";
    }

    protected function data(): array
    {
        return ['contact_message_id' => $this->messageId];
    }
}
