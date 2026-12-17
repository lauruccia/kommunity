<?php

namespace App\Notifications;

use App\Models\OneToOneRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Richiesta One-to-One scaduta senza risposta: avvisa chi l'aveva proposta
 * e lo invita a proporre una nuova data.
 */
class OneToOneExpiredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly OneToOneRequest $oneToOneRequest,
        private readonly string $otherName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    private function useLocale(object $notifiable): void
    {
        if (! empty($notifiable->locale)) {
            app()->setLocale($notifiable->locale);
        }
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->useLocale($notifiable);
        $url = route('one-to-ones.index', ['compose' => 1, 'member' => $this->otherUserId($notifiable)]);

        return (new MailMessage)
            ->subject(__('one_to_one_expiry.subject', ['name' => $this->otherName]))
            ->greeting(__('one_to_one_expiry.greeting', ['name' => $notifiable->name]))
            ->line(__('one_to_one_expiry.line', ['name' => $this->otherName]))
            ->line(__('one_to_one_expiry.line2'))
            ->action(__('one_to_one_expiry.cta'), $url)
            ->salutation(__('one_to_one_expiry.salutation'));
    }

    public function toArray(object $notifiable): array
    {
        $this->useLocale($notifiable);

        return [
            'type'  => 'one_to_one_expired',
            'icon'  => '⌛',
            'title' => __('one_to_one_expiry.title', ['name' => $this->otherName]),
            'body'  => __('one_to_one_expiry.body'),
            'url'   => route('one-to-ones.index', ['compose' => 1, 'member' => $this->otherUserId($notifiable)]),
        ];
    }

    private function otherUserId(object $notifiable): int
    {
        $r = $this->oneToOneRequest;

        return (int) ($r->requester_id === $notifiable->id ? $r->recipient_id : $r->requester_id);
    }
}
