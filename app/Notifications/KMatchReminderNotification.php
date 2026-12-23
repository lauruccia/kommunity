<?php

namespace App\Notifications;

use App\Models\MemberMatch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * $kind = 'reminder' (nessuna azione dopo 7/14 giorni)
 *       | 'feedback' (One-to-One completato: com'è andata?)
 *       | 'contact' (48 ore e nessuno ha scritto: scrivigli)
 *       | 'no_response' (l'altra persona dice di non aver ricevuto risposta)
 *       | 'value' (30/60/90 giorni dopo: è nata una referenza?)
 */
class KMatchReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly MemberMatch $match, public readonly string $kind = 'reminder') {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->match->matchedUser?->name;
        $days = $this->kind === 'no_response'
            ? MemberMatch::NO_RESPONSE_GRACE_DAYS
            : max(1, (int) now()->diffInDays($this->match->expires_at ?? now(), true));

        return (new MailMessage)
            ->subject(__("kmatch.{$this->kind}_subject", ['name' => $name]))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__("kmatch.{$this->kind}_line", ['name' => $name, 'days' => $days, 'score' => $this->match->score]))
            ->action(__("kmatch.{$this->kind}_cta"), $this->url())
            ->salutation(__('kmatch.mail_salutation'));
    }

    private function url(): string
    {
        if ($this->kind === 'feedback' && $this->match->one_to_one_request_id) {
            return route('one-to-ones.show', $this->match->one_to_one_request_id) . '#feedback';
        }

        return $this->kind === 'value' ? route('referrals.index', ['con' => $this->match->matched_user_id]) . '#nuova-referenza' : route('kmatch.show', $this->match);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_' . $this->kind,
            'title' => __("kmatch.{$this->kind}_subject", ['name' => $this->match->matchedUser?->name]),
            'body'  => '',
            'url'   => $this->url(),
            'icon'  => match ($this->kind) {
                'feedback' => '⭐',
                'contact' => '✉️',
                'no_response' => '⚠️',
                'value' => '💶',
                default => '⏳',
            },
        ];
    }
}
