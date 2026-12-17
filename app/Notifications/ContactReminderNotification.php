<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Promemoria della rubrica: "oggi ricontatta Mario Rossi". */
class ContactReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $contactId,
        public readonly string $contactName,
        public readonly ?string $note,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function url(): string
    {
        return route('contacts.index') . '#c-' . $this->contactId;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('contacts.reminder_subject', ['name' => $this->contactName]))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('contacts.reminder_line', ['name' => $this->contactName]));

        if ($this->note) {
            $mail->line('“' . $this->note . '”');
        }

        return $mail
            ->action(__('contacts.reminder_cta'), $this->url())
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '📇 ' . __('contacts.reminder_push', ['name' => $this->contactName]),
            'body'  => $this->note ?: __('contacts.reminder_line', ['name' => $this->contactName]),
            'url'   => $this->url(),
            'tag'   => 'contact-' . $this->contactId,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'contact_reminder',
            'title' => __('contacts.reminder_push', ['name' => $this->contactName]),
            'body'  => $this->note ?: __('contacts.reminder_line', ['name' => $this->contactName]),
            'url'   => $this->url(),
            'icon'  => '📇',
        ];
    }
}
