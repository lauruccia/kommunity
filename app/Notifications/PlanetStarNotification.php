<?php

namespace App\Notifications;

use App\Models\PlanetStar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PlanetStarNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly PlanetStar $star) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->star->breakdown ?? [];

        return (new MailMessage)
            ->subject(__('kmatch_extra.star_subject', ['name' => __('kmatch_extra.star_name'), 'planet' => $this->star->chapter?->name, 'month' => $this->star->monthLabel()]))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('kmatch_extra.star_line', ['name' => __('kmatch_extra.star_name'), 'planet' => $this->star->chapter?->name, 'month' => $this->star->monthLabel()]))
            ->line(__('kmatch_extra.star_breakdown', [
                'referrals' => $b['referrals'] ?? 0, 'one_to_ones' => $b['one_to_ones'] ?? 0,
                'introductions' => $b['introductions'] ?? 0,
            ]))
            ->action(__('kmatch_extra.star_cta'), route('dashboard'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'planet_star',
            'title' => __('kmatch_extra.star_subject', ['name' => __('kmatch_extra.star_name'), 'planet' => $this->star->chapter?->name, 'month' => $this->star->monthLabel()]),
            'body'  => '',
            'url'   => route('dashboard'),
            'icon'  => '⭐',
        ];
    }
}
