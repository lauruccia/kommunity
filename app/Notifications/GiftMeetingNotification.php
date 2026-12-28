<?php

namespace App\Notifications;

use App\Models\GiftInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Regala un incontro"
 * - asked:    al membro, si può fare il suo nome?
 * - accepted: a chi invita, il membro ha detto sì
 * - joined:   a chi invita, la persona si è iscritta
 */
class GiftMeetingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const ASKED = 'asked';
    public const ACCEPTED = 'accepted';
    public const JOINED = 'joined';

    /** Se l'invito sparisce prima dell'invio, la notifica in coda si scarta. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly GiftInvite $invite, public readonly string $kind) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string,string> */
    private function params(): array
    {
        return ['name' => (string) $this->invite->user?->name, 'member' => (string) $this->invite->member?->name,
            'guest' => $this->invite->guest_name, 'job' => $this->invite->guest_job];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__("gift_meeting.mail_{$this->kind}_subject", $this->params()))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__("gift_meeting.mail_{$this->kind}_line", $this->params()));
        if ($this->kind === self::ASKED) {
            $mail->line('“' . $this->invite->reason . '”')->line(__('gift_meeting.asked_private'));
        }

        return $mail->action(__("gift_meeting.mail_{$this->kind}_cta"), route('gift-meetings.index'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'gift_meeting_' . $this->kind,
            'title' => __("gift_meeting.mail_{$this->kind}_subject", $this->params()),
            'body'  => __("gift_meeting.mail_{$this->kind}_line", $this->params()),
            'url'   => route('gift-meetings.index'),
            'icon'  => '🎁',
        ];
    }
}
