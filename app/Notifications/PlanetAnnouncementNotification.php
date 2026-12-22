<?php

namespace App\Notifications;

use App\Models\PlanetAnnouncement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Comunicazione del leader ai membri del Pianeta: campanella e push, più email se scelta. */
class PlanetAnnouncementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Comunicazione cancellata prima dell'invio: il lavoro in coda si scarta senza errori. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly PlanetAnnouncement $announcement) {}

    public function via(object $notifiable): array
    {
        return $this->announcement->sent_by_email
            ? ['mail', 'database', 'web_push']
            : ['database', 'web_push'];
    }

    private function url(): string
    {
        return route('planet.announcements', $this->announcement->chapter_id);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->announcement->chapter->name . ': ' . $this->announcement->title)
            ->greeting(__('events.greeting', ['name' => $notifiable->name]));

        foreach (preg_split('/\R+/', trim($this->announcement->body)) as $line) {
            $mail->line($line);
        }

        return $mail
            ->action(__('planet_admin.notify_open'), $this->url())
            ->salutation(($this->announcement->author?->name ?? 'Kommunity') . ', ' . $this->announcement->chapter->name);
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '📣 ' . $this->announcement->chapter->name,
            'body'  => $this->announcement->title,
            'url'   => $this->url(),
            'tag'   => 'planet-announcement-' . $this->announcement->id,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'  => 'planet_announcement',
            'title' => $this->announcement->chapter->name . ': ' . $this->announcement->title,
            'body'  => Str::limit($this->announcement->body, 140),
            'url'   => $this->url(),
            'icon'  => '📣',
        ];
    }
}
