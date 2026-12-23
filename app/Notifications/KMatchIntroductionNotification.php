<?php

namespace App\Notifications;

use App\Models\MemberIntroduction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Presentazione calda.
 * $kind = 'request' (all'intermediario: "X vorrebbe conoscere Y, li presenti?")
 *       | 'declined' (a chi ha chiesto: l'intermediario non può presentarvi)
 *       | 'offer' ("Vi presento", a ognuna delle due persone)
 *       | 'offer_made' (a chi presenta: hanno accettato entrambe)
 *       | 'offer_closed' (a chi presenta: non va avanti, senza dire chi ha rifiutato)
 *       | 'met' (a chi presenta: si sono incontrate) | 'referral' (a chi presenta: è nata una referenza)
 */
class KMatchIntroductionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly MemberIntroduction $intro, public readonly string $kind = 'request') {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string,string> */
    private function params(object $notifiable): array
    {
        $this->intro->loadMissing(['requester', 'target', 'introducer']);

        return [
            'requester'  => (string) $this->intro->requester?->name,
            'target'     => (string) $this->intro->target?->name,
            'introducer' => (string) $this->intro->introducer?->name,
            'other'      => (string) $this->intro->otherFor((int) $notifiable->id)?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->params($notifiable);
        $mail = (new MailMessage)
            ->subject(__("kmatch_intro.mail_{$this->kind}_subject", $p))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__("kmatch_intro.mail_{$this->kind}_line", $p));

        if ($this->kind === 'request' && filled($this->intro->message)) {
            $mail->line('“' . Str::limit((string) $this->intro->message, 500) . '”');
        }

        if ($this->kind === 'offer') {
            $mail->line('“' . $this->intro->introducer_note . '”')->line(__('kmatch_intro.mail_offer_after', $p));
        }

        return $mail
            ->action(__("kmatch_intro.mail_{$this->kind}_cta"), route('kmatch.introductions'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_intro_' . $this->kind,
            'title' => __("kmatch_intro.mail_{$this->kind}_subject", $this->params($notifiable)),
            'body'  => '',
            'url'   => route('kmatch.introductions'),
            'icon'  => '🤝',
        ];
    }
}
