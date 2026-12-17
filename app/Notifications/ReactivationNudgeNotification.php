<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Ci manchi": messaggio gentile a chi non entra da un mese, con 3 cose concrete che lo aspettano. */
class ReactivationNudgeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string,mixed> $h vedi MemberReactivation::highlights() */
    public function __construct(public readonly array $h, public readonly int $days) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** @return array<int,string> massimo 3 righe, dalle più concrete */
    public function items(): array
    {
        $h = $this->h;
        $items = [];
        if (($h['unread'] ?? 0) > 0) {
            $items[] = trans_choice('reactivation.item_unread', $h['unread'], ['n' => $h['unread']]);
        }
        if (($h['open_matches'] ?? 0) > 0) {
            $items[] = trans_choice('reactivation.item_matches', $h['open_matches'], ['n' => $h['open_matches']]);
        }
        if (! empty($h['board_title'])) {
            $items[] = __('reactivation.item_board', ['title' => $h['board_title']]);
        } elseif (($h['board_count'] ?? 0) > 0) {
            $items[] = trans_choice('reactivation.item_board_count', $h['board_count'], ['n' => $h['board_count']]);
        }
        if (! empty($h['event_title'])) {
            $items[] = __('reactivation.item_event', ['title' => $h['event_title'], 'date' => $h['event_date']]);
        }
        if ($items === []) {
            $items[] = __('reactivation.item_profile');
        }

        return array_slice($items, 0, 3);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('reactivation.subject'))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('reactivation.intro'));

        foreach ($this->items() as $item) {
            $mail->line('• ' . $item);
        }

        return $mail
            ->action(__('reactivation.cta'), route('dashboard'))
            ->line(__('reactivation.outro'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '👋 ' . __('reactivation.push_title'),
            'body'  => $this->items()[0] ?? __('reactivation.intro'),
            'url'   => route('dashboard'),
            'tag'   => 'reactivation',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'reactivation',
            'title' => __('reactivation.push_title'),
            'body'  => implode(' · ', $this->items()),
            'url'   => route('dashboard'),
            'icon'  => '👋',
        ];
    }
}
