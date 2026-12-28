<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use App\Services\Calendar\IcsCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avviso semplice su un'attività: email, campanella e push con gli stessi testi.
 * I testi sono in lang/{it,en}/activity.php: "{key}_title", "{key}_text", "{key}_cta".
 * $category è la categoria delle preferenze email; null = email di servizio, parte sempre.
 */
class ActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Se l'evento viene eliminato prima dell'invio, l'avviso in coda si scarta. */
    public bool $deleteWhenMissingModels = true;

    /**
     * @param  array<string,string|int|null>  $params
     * @param  Event|null  $event  data nella lingua di chi riceve (:when) e invito per il calendario
     */
    public function __construct(
        public readonly string $key,
        public readonly array $params,
        public readonly string $url,
        public readonly ?string $category = null,
        public readonly string $icon = '🔔',
        public readonly ?Event $event = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function params(): array
    {
        return $this->params + ($this->event ? [
            'event' => $this->event->title,
            'when'  => $this->event->starts_at?->translatedFormat('l j F, H:i') ?? '—',
        ] : []);
    }

    private function text(string $part): string
    {
        return __("activity.{$this->key}_{$part}", $this->params());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->text('title'))
            ->greeting(__('digest.greeting', ['name' => $notifiable instanceof User ? explode(' ', trim($notifiable->name))[0] : '']))
            ->line($this->text('text'));

        if ($this->event) {
            if (filled($this->event->location)) {
                $mail->line(__('activity.where', ['place' => $this->event->location]));
            }
            if ($this->event->meeting_url) {
                $mail->line(__('activity.link', ['url' => $this->event->meeting_url]));
            }
            $item = IcsCalendar::forEvent($this->event);
            $mail->line(__('calendar.mail_add', ['google' => IcsCalendar::googleUrl($item), 'outlook' => IcsCalendar::outlookUrl($item)]))
                ->attachData(IcsCalendar::ics($item), 'evento.ics', ['mime' => 'text/calendar; charset=utf-8; method=PUBLISH']);
        }

        return $mail->action($this->text('cta'), $this->url)->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => $this->icon . ' ' . $this->text('title'),
            'body'  => $this->text('text'),
            'url'   => $this->url,
            'tag'   => 'activity-' . $this->key . '-' . substr(md5($this->url), 0, 8),
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'activity_' . $this->key,
            'title' => $this->text('title'),
            'body'  => $this->text('text'),
            'url'   => $this->url,
            'icon'  => $this->icon,
        ];
    }
}
