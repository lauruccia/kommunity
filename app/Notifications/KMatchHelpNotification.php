<?php

namespace App\Notifications;

use App\Models\KMatchHelpReply;
use App\Models\KMatchHelpRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Puoi aiutare qualcuno?"
 * - asked:   a chi potrebbe aiutare
 * - offered: a chi cerca, quando qualcuno si offre
 */
class KMatchHelpNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const ASKED = 'asked';
    public const OFFERED = 'offered';

    /** Se la richiesta sparisce prima dell'invio, la notifica in coda si scarta. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly KMatchHelpRequest $request,
        public readonly string $kind,
        public readonly ?KMatchHelpReply $reply = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** @return array<string,string> */
    private function params(): array
    {
        return [
            'name' => (string) ($this->kind === self::ASKED ? $this->request->user : $this->reply?->user)?->name,
            'need' => $this->request->need,
        ];
    }

    private function line(): string
    {
        $suffix = $this->kind === self::ASKED && $this->request->mode === 'introduce' ? '_introduce' : '';

        return __("kmatch_help.mail_{$this->kind}_line{$suffix}", $this->params());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__("kmatch_help.mail_{$this->kind}_subject", $this->params()))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line($this->line())
            ->line('“' . $this->request->need . '”');

        if ($this->kind === self::ASKED) {
            $mail->line(__('kmatch_help.private'));
        } elseif (filled($this->reply?->note)) {
            $mail->line(__('kmatch_help.mail_offered_note') . ' “' . $this->reply->note . '”');
        }

        return $mail->action(__("kmatch_help.mail_{$this->kind}_cta"), route('kmatch.help'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __("kmatch_help.mail_{$this->kind}_subject", $this->params()),
            'body'  => $this->request->need,
            'url'   => route('kmatch.help'),
            'tag'   => 'kmatch-help-' . $this->request->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'kmatch_help_' . $this->kind,
            'title' => __("kmatch_help.mail_{$this->kind}_subject", $this->params()),
            'body'  => $this->request->need,
            'url'   => route('kmatch.help'),
            'icon'  => '🙋',
        ];
    }
}
