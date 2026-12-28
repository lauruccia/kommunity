<?php

namespace App\Notifications;

use App\Models\Referral;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Inviata al cliente e al segnalatore quando il professionista segna il lavoro
 * come concluso: manca solo la conferma del cliente.
 */
class ReferralValueDeclaredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Referral $referral,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** Al cliente si chiede la conferma, al segnalatore si dà solo la notizia. */
    private function isClient(object $notifiable): bool
    {
        return (int) ($notifiable->id ?? 0) === (int) $this->referral->client_user_id;
    }

    private function body(object $notifiable): string
    {
        return __($this->isClient($notifiable) ? 'push.referral_declared_body_client' : 'push.referral_declared_body', [
            'pro' => $this->referral->recipient?->name ?? '',
        ]);
    }

    private function url(object $notifiable): string
    {
        return route('referrals.index', ['tab' => $this->isClient($notifiable) ? 'segnalato' : 'inviate']);
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('push.referral_declared_title'),
            'body'  => $this->body($notifiable),
            'url'   => $this->url($notifiable),
            'tag'   => 'referral-declared-'.$this->referral->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->salutation(__('kmatch.mail_salutation'))
            ->subject(__('push.referral_declared_title'))
            ->line($this->body($notifiable))
            ->action(__('referrals.actions.view'), $this->url($notifiable));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'referral_value_declared',
            'title' => __('push.referral_declared_title'),
            'body'  => $this->body($notifiable),
            'url'   => $this->url($notifiable),
            'icon'  => '🤝',
        ];
    }
}
