<?php

namespace App\Notifications;

use App\Models\OneToOneRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dopo l'incontro: "Vi siete visti? Conferma con un clic e lascia il feedback".
 * Stage 'first' (2 ore dopo) o 'last' (3 giorni dopo, ultimo promemoria).
 * Il link porta alla pagina del 1:1, direttamente al modulo "Com'è andata?".
 *
 * Interruttore: feature flag one_to_one_followup.
 */
class OneToOneFollowupNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly OneToOneRequest $oneToOneRequest,
        public readonly string $stage = 'first',
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function otherName(object $notifiable): string
    {
        $r = $this->oneToOneRequest;
        $other = (int) $notifiable->id === (int) $r->requester_id ? $r->recipient : $r->requester;

        return (string) ($other?->name ?? '…');
    }

    private function url(): string
    {
        return route('one-to-ones.show', $this->oneToOneRequest->id) . '#feedback';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->otherName($notifiable);
        $when = $this->oneToOneRequest->requested_at?->translatedFormat('l j F, H:i');

        return (new MailMessage)
            ->subject(__($this->stage === 'last' ? 'oto.followup_last_subject' : 'oto.followup_subject', ['name' => $name]))
            ->greeting(__('one_to_one.greeting', ['name' => $notifiable->name]))
            ->line(__($this->stage === 'last' ? 'oto.followup_last_line' : 'oto.followup_line', ['name' => $name, 'when' => $when ?? '—']))
            ->line(__('oto.followup_why'))
            ->action(__('oto.followup_cta'), $this->url())
            ->line(__('oto.followup_not_met'))
            ->salutation(__('one_to_one.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('oto.followup_push_title'),
            'body'  => __('oto.followup_push_body', ['name' => $this->otherName($notifiable)]),
            'url'   => $this->url(),
            'tag'   => 'one-to-one-followup-' . $this->oneToOneRequest->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'one_to_one_followup',
            'title' => __('oto.followup_push_title'),
            'body'  => __('oto.followup_push_body', ['name' => $this->otherName($notifiable)]),
            'url'   => $this->url(),
            'icon'  => '⭐',
        ];
    }
}
