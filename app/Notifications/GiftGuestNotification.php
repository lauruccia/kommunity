<?php

namespace App\Notifications;

use App\Models\GiftInvite;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * "Regala un incontro", alla persona non iscritta. Parte subito, senza coda: alla chiusura
 * dell'invito nome ed email si cancellano. Ogni email ha il collegamento "Non scrivermi più".
 */
class GiftGuestNotification extends Notification
{
    use Queueable;

    public const INVITE = 'invite';
    public const EXPIRING = 'expiring';
    public const BOOKED = 'booked';
    public const REMINDER = 'reminder';
    public const OTHER_TIMES = 'other_times';
    public const CANCELLED = 'cancelled';
    public const CLOSED = 'closed';

    public function __construct(
        public readonly GiftInvite $invite,
        public readonly string $kind,
        public readonly ?CarbonInterface $when = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->invite->member?->memberProfile?->professions->first()?->name;
        $params = [
            'name'   => (string) $this->invite->user?->name,
            'member' => (string) $this->invite->member?->name,
            'job'    => $job ? ' (' . $job . ')' : '',
            'when'   => $this->when?->copy()->locale(app()->getLocale())->translatedFormat('l j F, H:i') ?? '',
            'until'  => $this->invite->expires_at->copy()->locale(app()->getLocale())->translatedFormat('j F Y'),
        ];
        $stop = route('gift-guest.stop', $this->invite->token);
        $mail = (new MailMessage)
            ->subject(__("gift_guest.mail_{$this->kind}_subject", $params))
            ->greeting(__('kmatch.mail_greeting', ['name' => $this->invite->firstName()]))
            ->line(__("gift_guest.mail_{$this->kind}_line", $params));

        if ($this->kind === self::INVITE) {
            $mail->line('“' . $this->invite->reason . '”')->line(__('gift_guest.mail_invite_how', $params));
        }
        if (in_array($this->kind, [self::BOOKED, self::REMINDER], true)) {
            $mail->line('**' . $params['when'] . '**')->line(__('gift_guest.mail_video') . ' ' . $this->invite->meeting_link);
        }
        if ($this->kind !== self::CLOSED) {
            $mail->action(__("gift_guest.mail_{$this->kind}_cta"), route('gift-guest.show', $this->invite->token));
        }
        if (in_array($this->kind, [self::INVITE, self::EXPIRING], true)) {
            $mail->line(__('gift_guest.mail_until', $params));
        }

        return $mail->line(__('gift_guest.mail_why', $params) . ' [' . __('gift_guest.stop_link') . '](' . $stop . ')')
            ->withSymfonyMessage(fn (Email $message) => $message->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $stop . '>'))
            ->salutation(__('kmatch.mail_salutation'));
    }
}
