<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avviso agli iscritti quando un evento viene annullato.
 */
class EventCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Event $event,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function when(): string
    {
        return $this->event->starts_at?->format('d/m/Y H:i') ?? '—';
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('events.cancelled_title', ['title' => $this->event->title]),
            'body'  => __('events.cancelled_when', ['when' => $this->when()]),
            'url'   => route('events.index'),
            'tag'   => 'event-cancelled-' . $this->event->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('events.cancelled_subject', ['title' => $this->event->title]))
            ->greeting(__('events.greeting', ['name' => $notifiable->name]))
            ->line(__('events.cancelled_line'))
            ->line('**' . $this->event->title . '**')
            ->line(__('events.cancelled_when', ['when' => $this->when()]))
            ->action(__('events.cancelled_cta'), route('events.index'))
            ->line(__('events.cancelled_sorry'))
            ->salutation(__('events.salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'event_cancelled',
            'title' => __('events.cancelled_title', ['title' => $this->event->title]),
            'body'  => __('events.cancelled_when', ['when' => $this->when()]),
            'url'   => route('events.index'),
            'icon'  => '📅',
            'actor' => 'Kommunity',
        ];
    }
}
