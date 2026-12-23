<?php

namespace App\Notifications;

use App\Models\OneToOneCommitment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Primo passo dopo il 1:1:
 * - created: a chi lo riceve, appena scritto (solo campanella e push)
 * - due:     a chi l'ha scritto, il giorno scelto
 * - ask:     a chi lo riceve, una settimana dopo ("com'è andata?")
 * - kept:    a chi l'ha scritto, quando l'altro conferma (solo campanella e push)
 */
class OneToOneCommitmentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const CREATED = 'created';
    public const DUE = 'due';
    public const ASK = 'ask';
    public const KEPT = 'kept';

    /** Se il passo viene tolto prima dell'invio, la notifica in coda si scarta. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly OneToOneCommitment $commitment,
        public readonly string $stage,
    ) {}

    public function via(object $notifiable): array
    {
        return in_array($this->stage, [self::DUE, self::ASK], true)
            ? ['mail', 'database', 'web_push']
            : ['database', 'web_push'];
    }

    private function params(object $notifiable): array
    {
        $other = (int) $notifiable->id === (int) $this->commitment->author_id ? $this->commitment->recipient : $this->commitment->author;

        return [
            'name' => (string) ($other?->name ?? '…'),
            'text' => $this->commitment->text,
            'date' => $this->commitment->due_on->translatedFormat('j F'),
        ];
    }

    private function url(): string
    {
        return route('one-to-ones.show', $this->commitment->one_to_one_request_id) . '#primi-passi';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = $this->params($notifiable);

        return (new MailMessage)
            ->subject(__("oto.step_{$this->stage}_subject", $params))
            ->greeting(__('one_to_one.greeting', ['name' => $notifiable->name]))
            ->line(__("oto.step_{$this->stage}_line", $params))
            ->line('“' . $this->commitment->text . '”')
            ->line(__("oto.step_{$this->stage}_why", $params))
            ->action(__("oto.step_{$this->stage}_cta"), $this->url())
            ->salutation(__('one_to_one.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        $params = $this->params($notifiable);

        return [
            'title' => __("oto.step_{$this->stage}_push", $params),
            'body'  => $this->commitment->text,
            'url'   => $this->url(),
            'tag'   => "one-to-one-step-{$this->stage}-{$this->commitment->id}",
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'one_to_one_commitment',
            'title' => __("oto.step_{$this->stage}_push", $this->params($notifiable)),
            'body'  => $this->commitment->text,
            'url'   => $this->url(),
            'icon'  => '🤝',
        ];
    }
}
