<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Riepilogo del giorno: solo email, è pensato per chi non è entrato nel sito. */
class DailyActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<string,mixed> $data vedi DailyActivity::forUser() */
    public function __construct(public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->data;
        $planet = $d['planet'] ?: 'Kommunity';
        $mail = (new MailMessage)
            ->subject(__('activity.daily_subject', ['planet' => $planet]))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('activity.daily_intro', ['planet' => $planet]));

        if ($d['chat']) {
            $this->section($mail, 'chat', [$this->link(
                trans_choice('activity.daily_chat_line', $d['chat']['count'], ['n' => $d['chat']['count'], 'names' => $d['chat']['names']]),
                $d['chat']['url']
            )]);
        }
        $this->section($mail, 'registrations', array_map(fn (array $r) => $this->link(
            trans_choice('activity.daily_registrations_line', $r['count'], ['n' => $r['count'], 'names' => $r['names'], 'event' => $r['title']]),
            $r['url']
        ), $d['registrations']));
        foreach (['events', 'board', 'threads', 'members'] as $key) {
            $this->section($mail, $key, array_map(
                fn (array $row) => $this->link($row['title'], $row['url']) . (! empty($row['by']) ? ' · ' . $this->plain($row['by']) : ''),
                $d[$key]
            ));
        }

        return $mail->action(__('activity.daily_cta'), route('dashboard'))
            ->line(__('activity.daily_footer'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    /** @param array<int,string> $lines */
    private function section(MailMessage $mail, string $key, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $mail->line('**' . __('activity.daily_' . $key) . '**');
        foreach ($lines as $line) {
            $mail->line('• ' . $line);
        }
    }

    private function link(string $text, string $url): string
    {
        return '[' . $this->plain($text) . '](' . $url . ')';
    }

    /** Testi scritti dai membri: niente formattazione né link nell'email. */
    private function plain(string $text): string
    {
        return trim(preg_replace('/[\s\[\]<>*_`\\\\]+/', ' ', $text));
    }
}
