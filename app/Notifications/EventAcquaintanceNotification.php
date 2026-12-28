<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "X dice che vi siete conosciuti all'evento": email solo per la prima persona di ogni evento, dopo possono essere tante. */
class EventAcquaintanceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Event $event, public readonly User $from, public readonly bool $withMail = true) {}

    public function via(object $notifiable): array
    {
        return $this->withMail ? ['mail', 'database', 'web_push'] : ['database', 'web_push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->content();

        return (new MailMessage)
            ->subject($content['title'])
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line($content['title'] . '.')
            ->line($content['body'])
            ->action(__('activity.event_registered_cta'), $content['url'])
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return $this->content() + ['tag' => 'event-met-' . $this->event->id];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'event_acquaintance', 'icon' => '👋'] + $this->content();
    }

    private function content(): array
    {
        return [
            'title' => __('kmatch_events.notify_title', ['name' => $this->from->name]),
            'body'  => __('kmatch_events.notify_body', ['event' => $this->event->title]),
            'url'   => route('events.show', $this->event) . '#conosciuti',
        ];
    }
}
