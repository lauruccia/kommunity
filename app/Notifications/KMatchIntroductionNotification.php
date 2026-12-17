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
    private function params(): array
    {
        $this->intro->loadMissing(['requester', 'target', 'introducer']);

        return [
            'requester'  => (string) $this->intro->requester?->name,
            'target'     => (string) $this->intro->target?->name,
            'introducer' => (string) $this->intro->introducer?->name,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->params();
        $mail = (new MailMessage)
            ->subject(__("kmatch_intro.mail_{$this->kind}_subject", $p))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__("kmatch_intro.mail_{$this->kind}_line", $p));

        if ($this->kind === 'request' && filled($this->intro->message)) {
            $mail->line('“' . Str::limit((string) $this->intro->message, 500) . '”');
        }

        return $mail
            ->action(__("kmatch_intro.mail_{$this->kind}_cta"), route('kmatch.introductions'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_intro_' . $this->kind,
            'title' => __("kmatch_intro.mail_{$this->kind}_subject", $this->params()),
            'body'  => '',
            'url'   => route('kmatch.introductions'),
            'icon'  => '🤝',
        ];
    }
}
