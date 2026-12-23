<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** "X dice che vi siete conosciuti all'evento": solo campanella e push, dopo un evento possono essere tante. */
class EventAcquaintanceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Event $event, public readonly User $from) {}

    public function via(object $notifiable): array
    {
        return ['database', 'web_push'];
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
