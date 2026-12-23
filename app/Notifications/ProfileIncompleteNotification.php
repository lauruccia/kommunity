<?php

namespace App\Notifications;

use App\Services\ProfileEssentials;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Mancano solo…": dice cosa manca al profilo e porta alla pagina breve. */
class ProfileIncompleteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array<int,string> $missing vedi ProfileEssentials::FIELDS
     * @param int $step 1, 2 o 3
     */
    public function __construct(public readonly array $missing, public readonly int $step) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('profile_essentials.mail_subject_' . $this->step))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('profile_essentials.mail_intro_' . $this->step))
            ->line(__('profile_essentials.mail_missing', ['fields' => ProfileEssentials::sentence($this->missing)]))
            ->line(__('profile_essentials.mail_why'))
            ->action(__('profile_essentials.mail_cta'), route('profile.essentials'))
            ->line(__('profile_essentials.mail_password', ['url' => route('password.request')]))
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('profile_essentials.push_title'),
            'body'  => $this->body(),
            'url'   => route('profile.essentials'),
            'tag'   => 'profile-incomplete',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'profile_incomplete',
            'title' => __('profile_essentials.push_title'),
            'body'  => $this->body(),
            'url'   => route('profile.essentials'),
            'icon'  => '📝',
        ];
    }

    private function body(): string
    {
        return __('profile_essentials.push_body', ['fields' => ProfileEssentials::sentence($this->missing)]);
    }
}
