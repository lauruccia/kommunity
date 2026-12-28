<?php

namespace App\Notifications;

use App\Models\GiftInvite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * "Regala un incontro", ai membri.
 * - a chi invita: accepted (l'invito è partito), joined (la persona si è iscritta)
 * - al membro da incontrare: asked, proposed, booked, moved, cancelled, reminder
 */
class GiftMeetingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const ASKED = 'asked';
    public const ACCEPTED = 'accepted';
    public const JOINED = 'joined';
    public const PROPOSED = 'proposed';
    public const BOOKED = 'booked';
    public const MOVED = 'moved';
    public const CANCELLED = 'cancelled';
    public const REMINDER = 'reminder';

    /** Se l'invito sparisce prima dell'invio, la notifica in coda si scarta. */
    public bool $deleteWhenMissingModels = true;

    /** Copiati subito: alla chiusura dell'invito i dati della persona si cancellano. */
    private string $guest;
    private string $job;
    private ?string $note;

    public function __construct(public readonly GiftInvite $invite, public readonly string $kind, private readonly ?string $when = null)
    {
        $this->guest = $invite->guest_name;
        $this->job = $invite->guest_job;
        $this->note = $invite->note;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string,string> */
    private function params(): array
    {
        return ['name' => (string) $this->invite->user?->name, 'member' => (string) $this->invite->member?->name,
            'guest' => $this->guest, 'job' => $this->job,
            'when' => $this->when ? Carbon::parse($this->when)->translatedFormat('l j F, H:i') : ''];
    }

    private function line(): string
    {
        $key = $this->kind === self::JOINED && $this->invite->one_to_one_request_id ? 'joined_booked' : $this->kind;

        return __("gift_meeting.mail_{$key}_line", $this->params());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__("gift_meeting.mail_{$this->kind}_subject", $this->params()))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line($this->line());
        if ($this->kind === self::ASKED) {
            $mail->line('“' . $this->invite->reason . '”')->line(__('gift_meeting.asked_private'));
        }
        if (in_array($this->kind, [self::PROPOSED, self::BOOKED], true) && filled($this->note)) {
            $mail->line('“' . $this->note . '”');
        }
        if (in_array($this->kind, [self::BOOKED, self::MOVED, self::REMINDER], true)) {
            $mail->line(__('gift_meeting.video_link') . ' ' . $this->invite->meeting_link);
        }

        return $mail->action(__("gift_meeting.mail_{$this->kind}_cta"), route('gift-meetings.index'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'gift_meeting_' . $this->kind,
            'title' => __("gift_meeting.mail_{$this->kind}_subject", $this->params()),
            'body'  => $this->line(),
            'url'   => route('gift-meetings.index'),
            'icon'  => '🎁',
        ];
    }
}
