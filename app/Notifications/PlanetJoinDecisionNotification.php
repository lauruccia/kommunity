<?php

namespace App\Notifications;

use App\Models\Chapter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Risposta di admin o leader a chi era in attesa di entrare nel Pianeta. */
class PlanetJoinDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Chapter $chapter,
        public readonly bool $accepted,
        public readonly ?string $reason = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function title(): string
    {
        return __($this->accepted ? 'planet_admin.notify_accepted_title' : 'planet_admin.notify_rejected_title', ['planet' => $this->chapter->name]);
    }

    private function body(): string
    {
        $text = __($this->accepted ? 'planet_admin.notify_accepted_text' : 'planet_admin.notify_rejected_text');

        return filled($this->reason) ? $text . ' ' . __('planet_admin.notify_reason', ['reason' => $this->reason]) : $text;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('events.greeting', ['name' => $notifiable->name]))
            ->line($this->title())
            ->line($this->body())
            ->action(__('planet_admin.notify_open'), route('dashboard'))
            ->salutation(__('events.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '🪐 ' . $this->title(),
            'body'  => $this->body(),
            'url'   => route('dashboard'),
            'tag'   => 'planet-decision-' . $this->chapter->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'planet_join_decision',
            'title' => $this->title(),
            'body'  => $this->body(),
            'url'   => route('dashboard'),
            'icon'  => '🪐',
        ];
    }
}
