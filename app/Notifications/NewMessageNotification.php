<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;
use App\Services\EmailPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewMessageNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Conversation $conversation,
        private readonly User $sender,
        private readonly string $messagePreview,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->deservesEmail($notifiable) ? ['mail', 'database', 'web_push'] : ['database', 'web_push'];
    }

    /**
     * L'email parte per il primo messaggio non letto della conversazione; i successivi non ne
     * generano altre finché la persona non legge, salvo che ne voglia una per ogni messaggio
     * o che dall'ultimo messaggio non letto sia passato un giorno.
     */
    private function deservesEmail(object $notifiable): bool
    {
        if (! $notifiable instanceof User || EmailPreferences::wantsInstantMessages($notifiable)) {
            return true;
        }

        $readAt = $this->conversation->participants()->whereKey($notifiable->id)->first()?->pivot->last_read_at;

        return $this->conversation->messages()->where('user_id', '!=', $notifiable->id)
            ->where('created_at', '>', now()->subDay())
            ->when($readAt, fn ($q) => $q->where('created_at', '>', $readAt))
            ->count() <= 1;
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => '💬 ' . $this->sender->name,
            'body'  => mb_strimwidth($this->messagePreview, 0, 100, '…'),
            'url'   => route('conversations.show', $this->conversation),
            'tag'   => 'conversation-' . $this->conversation->id, // dedup messaggi in stessa conversazione
            'renotify' => true,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url     = route('conversations.show', $this->conversation);
        $preview = mb_strimwidth($this->messagePreview, 0, 120, '…');

        return (new MailMessage)
            ->subject(__('activity.message_title', ['name' => $this->sender->name]))
            ->greeting(__('digest.greeting', ['name' => explode(' ', trim($notifiable->name))[0]]))
            ->line(__('activity.message_text', ['name' => $this->sender->name]))
            ->line('"' . $preview . '"')
            ->action(__('activity.message_cta'), $url)
            ->salutation(__('kmatch.mail_salutation'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'       => 'new_message',
            'title'      => __('activity.message_title', ['name' => $this->sender->name]),
            'body'       => mb_strimwidth($this->messagePreview, 0, 80, '…'),
            'url'        => route('conversations.show', $this->conversation),
            'icon'       => '💬',
            'actor'      => $this->sender->name,
        ];
    }
}
