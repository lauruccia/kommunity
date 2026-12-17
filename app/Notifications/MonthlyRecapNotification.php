<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email mensile "Il tuo mese": One-to-One, referenze, match e affidabilità. */
class MonthlyRecapNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string,int|null> $stats */
    public function __construct(public readonly array $stats, public readonly string $monthLabel, public readonly string $tip) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $s = $this->stats;
        $mail = (new MailMessage)
            ->subject(__('monthly_recap.subject', ['month' => $this->monthLabel]))
            ->greeting(__('kmatch.mail_greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('monthly_recap.intro', ['month' => $this->monthLabel]))
            ->line('• ' . trans_choice('monthly_recap.one_to_ones', $s['one_to_ones'], ['n' => $s['one_to_ones']]))
            ->line('• ' . trans_choice('monthly_recap.referrals_given', $s['referrals_given'], ['n' => $s['referrals_given']]))
            ->line('• ' . trans_choice('monthly_recap.referrals_recv', $s['referrals_recv'], ['n' => $s['referrals_recv']]));

        if ($s['matches'] !== null) {
            $mail->line('• ' . trans_choice('monthly_recap.matches', $s['matches'], ['n' => $s['matches']]));
        }
        if ($s['reliability'] !== null) {
            $mail->line('• ' . __('monthly_recap.reliability', ['n' => $s['reliability']]));
        }

        $url = match ($this->tip) {
            'tip_answer', 'tip_one_to_one' => route('one-to-ones.index'),
            'tip_matches' => route('kmatch.index'),
            'tip_referral' => route('dashboard'),
            default => route('dashboard'),
        };

        return $mail
            ->line(__('monthly_recap.' . $this->tip, ['n' => $s['to_answer'] ?? 0]))
            ->action(__('monthly_recap.cta_' . $this->tip), $url)
            ->salutation(__('kmatch.mail_salutation'));
    }
}
