<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\EventGuest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email a un ospite (persona non iscritta). Parte subito, senza coda: con i dati di un membro
 * già iscritto ($kind = member) l'ospite non viene salvato e non si potrebbe ricaricare.
 */
class EventGuestNotification extends Notification
{
    use Queueable;

    public const CONFIRMED = 'confirmed';
    public const REMINDER = 'reminder';
    public const AFTER = 'after';
    public const CHANGED = 'changed';
    public const CANCELLED = 'cancelled';
    public const MEMBER = 'member';

    public function __construct(
        public readonly EventGuest $guest,
        public readonly Event $event,
        public readonly string $kind,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = [
            'event' => $this->event->title,
            'when'  => $this->event->starts_at->translatedFormat('l j F, H:i'),
            'name'  => $this->guest->inviter?->name ?? '',
        ];
        $mail = (new MailMessage)
            ->subject(__("event_guests.mail_{$this->kind}_subject", $params))
            ->greeting(__('kmatch.mail_greeting', ['name' => $this->guest->firstName()]))
            ->line(__("event_guests.mail_{$this->kind}_line", $params));

        if (in_array($this->kind, [self::CONFIRMED, self::REMINDER, self::CHANGED], true)) {
            $mail->line('**' . $params['when'] . '**');
            if (filled($this->event->location)) {
                $mail->line(__('event_guests.where') . ' ' . $this->event->location);
            }
            if ($this->event->meeting_url) {
                $mail->line(__('event_guests.mail_link') . ' ' . $this->event->meeting_url);
            }
            $mail->action(__('event_guests.mail_page_cta'), route('event-guests.mine', $this->guest->token))
                ->line(__('event_guests.mail_leave'));
        } elseif ($this->kind === self::AFTER) {
            $mail->line(__('event_guests.mail_after_more'))
                ->action(__('event_guests.mail_after_cta'), route('event-guests.apply', $this->guest->token))
                ->line(__('event_guests.mail_after_last'));
        } elseif ($this->kind === self::MEMBER) {
            $mail->action(__('event_guests.mail_member_cta'), route('events.show', $this->event));
        }

        return $mail->salutation(__('kmatch.mail_salutation'));
    }
}
