<?php

namespace App\Notifications;

use App\Models\ChapterJoinRequest;
use App\Models\User;
use App\Support\PlanetLeaders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avviso ad admin e leader: una persona aspetta la loro decisione perché il Pianeta è oltre un limite. */
class PlanetJoinRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ChapterJoinRequest $joinRequest) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    private function url(object $notifiable): string
    {
        return $notifiable instanceof User && ! PlanetLeaders::isAdmin($notifiable)
            ? route('planet-admin.show', $this->joinRequest->chapter_id)
            : url('/admin/chapter-join-requests');
    }

    private function title(): string
    {
        return __('planet_admin.notify_request_title', [
            'name' => $this->joinRequest->user?->name,
            'planet' => $this->joinRequest->chapter?->name,
        ]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('events.greeting', ['name' => $notifiable->name]))
            ->line($this->title())
            ->line($this->joinRequest->message)
            ->line(__('planet_admin.occupancy') . ': ' . $this->joinRequest->chapter?->occupancyLabel())
            ->action(__('planet_admin.notify_request_cta'), $this->url($notifiable))
            ->salutation(__('events.salutation'));
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '🪐 ' . $this->joinRequest->chapter?->name,
            'body'  => $this->title(),
            'url'   => $this->url($notifiable),
            'tag'   => 'planet-request-' . $this->joinRequest->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'planet_join_request',
            'title' => $this->title(),
            'body'  => $this->joinRequest->message,
            'url'   => $this->url($notifiable),
            'icon'  => '🪐',
        ];
    }
}
