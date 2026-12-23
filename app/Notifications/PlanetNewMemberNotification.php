<?php

namespace App\Notifications;

use App\Models\Chapter;
use App\Models\User;
use App\Support\PlanetAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avviso ai leader: una nuova persona è entrata nel loro Pianeta. */
class PlanetNewMemberNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Chapter $chapter,
        public readonly User $member,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** Gestione Pianeta; l'elenco dei membri per i leader a cui l'admin ha tolto ogni permesso. */
    private function url(object $notifiable): string
    {
        return in_array($this->chapter->id, PlanetAccess::chapterIds($notifiable), true)
            ? route('planet-admin.show', $this->chapter->id)
            : route('directory.index');
    }

    private function title(): string
    {
        return __('planet_admin.new_member_title', ['name' => $this->member->name, 'planet' => $this->chapter->name]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $profile = $this->member->memberProfile;

        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting(__('events.greeting', ['name' => $notifiable->name]))
            ->line(__('planet_admin.new_member_text'));

        $details = array_filter([
            'name' => $this->member->name,
            'email' => $this->member->email,
            'phone' => $profile?->phone,
            'profession' => $profile?->profession?->name ?? $profile?->profession_other,
            'invited_by' => $this->member->invitedBy?->name ?? $this->member->invited_by_name,
        ], filled(...));
        foreach ($details as $key => $value) {
            $mail->line(__('planet_admin.new_member_' . $key, ['value' => $value]));
        }

        return $mail
            ->action(__('planet_admin.new_member_cta'), $this->url($notifiable))
            ->salutation(__('events.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '🪐 ' . $this->chapter->name,
            'body'  => $this->title(),
            'url'   => $this->url($notifiable),
            'tag'   => 'planet-new-member-' . $this->member->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'planet_new_member',
            'title' => $this->title(),
            'body'  => __('planet_admin.new_member_text'),
            'url'   => $this->url($notifiable),
            'icon'  => '🪐',
        ];
    }
}
