<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avviso al leader: membri del suo Pianeta che non entrano da 60 giorni,
 * con il link "Scrivi a …" per ognuno. Un solo avviso per giro, anche se i membri sono tanti.
 */
class LeaderInactiveMemberNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const MAX_LISTED = 10;

    /**
     * @param  array<int, array{id:int, name:string, days:int}>  $members
     */
    public function __construct(public readonly array $members, public readonly string $planetName) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    public static function writeUrl(int $memberId): string
    {
        return route('conversations.index', ['to' => $memberId]);
    }

    private function url(): string
    {
        return count($this->members) === 1
            ? self::writeUrl($this->members[0]['id'])
            : (\Illuminate\Support\Facades\Route::has('leader-stats.index') ? route('leader-stats.index') : route('dashboard'));
    }

    private function summary(): string
    {
        if (count($this->members) === 1) {
            $m = $this->members[0];

            return __('reactivation.leader_line', ['name' => $m['name'], 'planet' => $this->planetName, 'days' => $m['days']]);
        }

        return trans_choice('reactivation.leader_many', count($this->members), ['n' => count($this->members), 'planet' => $this->planetName]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(count($this->members) === 1
                ? __('reactivation.leader_subject', ['name' => $this->members[0]['name']])
                : trans_choice('reactivation.leader_subject_many', count($this->members), ['n' => count($this->members)]))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line($this->summary());

        if (count($this->members) > 1) {
            foreach (array_slice($this->members, 0, self::MAX_LISTED) as $m) {
                $mail->line('• ' . __('reactivation.leader_item', ['name' => $m['name'], 'days' => $m['days'], 'url' => self::writeUrl($m['id'])]));
            }
            if (count($this->members) > self::MAX_LISTED) {
                $mail->line(__('reactivation.leader_more', ['n' => count($this->members) - self::MAX_LISTED]));
            }
        }

        $mail->line(__('reactivation.leader_tip'));

        return $mail
            ->action(count($this->members) === 1
                ? __('reactivation.leader_cta', ['name' => explode(' ', trim($this->members[0]['name']))[0]])
                : __('reactivation.leader_cta_many'), $this->url())
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '🪐 ' . __('reactivation.leader_push_title'),
            'body'  => $this->summary(),
            'url'   => $this->url(),
            'tag'   => 'leader-inactive',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'leader_inactive_member',
            'title' => __('reactivation.leader_push_title'),
            'body'  => $this->summary(),
            'url'   => $this->url(),
            'icon'  => '🪐',
        ];
    }
}
