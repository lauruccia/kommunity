<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Riepilogo settimanale del Pianeta: nuovi membri, annunci in bacheca adatti a te,
 * prossimi eventi e messaggi non letti raggruppati per persona.
 * Email (categoria "digest"), campanella e push.
 */
class WeeklyDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string,mixed>  $data  versione serializzabile di PlanetDigest::forUser()
     */
    public function __construct(public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->data;
        $mail = (new MailMessage)
            ->subject(__('digest.subject', ['planet' => $d['planet'] ?: 'Kommunity']))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('digest.intro', ['planet' => $d['planet'] ?: 'Kommunity']));

        if ($d['unread']) {
            $mail->line('**' . trans_choice('digest.unread_title', $d['unread_total'], ['n' => $d['unread_total']]) . '**');
            foreach ($d['unread'] as $u) {
                $mail->line('• ' . trans_choice('digest.unread_from', $u['count'], ['n' => $u['count'], 'name' => $u['name']]));
            }
        }

        if ($d['new_members']) {
            $mail->line('**' . __('digest.new_members_title') . '**');
            foreach ($d['new_members'] as $m) {
                $mail->line('• ' . $m['name'] . ($m['profession'] ? ' — ' . $m['profession'] : '') . ($m['company'] ? ' (' . $m['company'] . ')' : ''));
            }
        }

        if ($d['board']) {
            $mail->line('**' . __('digest.board_title') . '**');
            foreach ($d['board'] as $p) {
                $mail->line('• ' . __('digest.board_' . $p['type']) . ': ' . $p['title'] . ' — ' . $p['author']);
            }
        }

        if ($d['events']) {
            $mail->line('**' . __('digest.events_title') . '**');
            foreach ($d['events'] as $e) {
                $mail->line('• ' . $e['date'] . ' — ' . $e['title']);
            }
        }

        if (! empty($d['network'])) {
            $mail->line('**' . __('digest.network_title') . '**');
            foreach ($d['network'] as $n) {
                $mail->line('• ' . trans_choice('digest.network_line', $n['count'], ['n' => $n['count'], 'name' => $n['name']]) . ' [' . __('digest.network_cta') . '](' . $n['url'] . ')');
            }
        }

        if (($d['open_matches'] ?? 0) > 0) {
            $mail->line(trans_choice('digest.open_matches', $d['open_matches'], ['n' => $d['open_matches']]));
        }

        if (($d['favors'] ?? 0) > 0) {
            $mail->line(trans_choice('digest.favors', $d['favors'], ['n' => $d['favors']]) . ' [' . __('digest.favors_cta') . '](' . route('kmatch.favors') . ')');
        }

        return $mail
            ->action(__('digest.cta'), route('dashboard'))
            ->line(__('digest.footer_hint'))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '🪐 ' . __('digest.push_title'),
            'body'  => $this->summary(),
            'url'   => route('dashboard'),
            'tag'   => 'weekly-digest',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'weekly_digest',
            'title' => __('digest.push_title'),
            'body'  => $this->summary(),
            'url'   => route('dashboard'),
            'icon'  => '🪐',
        ];
    }

    private function summary(): string
    {
        $d = $this->data;
        $parts = [];
        if ($d['unread_total'] > 0) {
            $parts[] = trans_choice('digest.sum_unread', $d['unread_total'], ['n' => $d['unread_total']]);
        }
        if ($n = count($d['new_members'])) {
            $parts[] = trans_choice('digest.sum_members', $n, ['n' => $n]);
        }
        if ($n = count($d['board'])) {
            $parts[] = trans_choice('digest.sum_board', $n, ['n' => $n]);
        }
        if ($n = count($d['events'])) {
            $parts[] = trans_choice('digest.sum_events', $n, ['n' => $n]);
        }

        if (! empty($d['network'])) {
            $parts[] = __('digest.sum_network');
        }

        return $parts ? implode(' · ', $parts) : __('digest.sum_none');
    }
}
