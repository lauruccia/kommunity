<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avvisi brevi della Gestione Pianeta. I testi sono in lang/planet_admin:
 * notice_{kind}_title e notice_{kind}_text.
 *
 * kind: removed | free_seat | reminder | proposal | role_given | role_removed
 */
class PlanetNoticeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $kind,
        public readonly array $params,
        public readonly string $url,
        public readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function title(): string
    {
        return __('planet_admin.notice_' . $this->kind . '_title', $this->params);
    }

    private function body(): string
    {
        $text = __('planet_admin.notice_' . $this->kind . '_text', $this->params);

        return filled($this->reason) ? $text . ' ' . __('planet_admin.notify_reason', ['reason' => $this->reason]) : $text;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('events.greeting', ['name' => $notifiable->name]))
            ->line($this->title())
            ->line($this->body())
            ->action(__('planet_admin.notify_open'), $this->url)
            ->salutation(__('events.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return ['title' => '🪐 ' . $this->title(), 'body' => $this->body(), 'url' => $this->url, 'tag' => 'planet-' . $this->kind];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'planet_' . $this->kind, 'title' => $this->title(), 'body' => $this->body(), 'url' => $this->url, 'icon' => '🪐'];
    }
}
