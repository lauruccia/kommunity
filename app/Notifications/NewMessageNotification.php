<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;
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
        // Con il riepilogo settimanale acceso, l'email arriva solo a chi la vuole per ogni messaggio.
        $instant = $notifiable instanceof \App\Models\User
            ? \App\Services\EmailPreferences::wantsInstantMessages($notifiable)
            : true;

        return $instant ? ['mail', 'database', 'web_push'] : ['database', 'web_push'];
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
            ->subject('Nuovo messaggio da ' . $this->sender->name)
            ->greeting('Ciao ' . $notifiable->name . '!')
            ->line($this->sender->name . ' ti ha inviato un messaggio su Kommunity.')
            ->line('"' . $preview . '"')
            ->action('Leggi e rispondi', $url)
            ->salutation('Il team Kommunity');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'       => 'new_message',
            'title'      => 'Nuovo messaggio da ' . $this->sender->name,
            'body'       => mb_strimwidth($this->messagePreview, 0, 80, '…'),
            'url'        => route('conversations.show', $this->conversation),
            'icon'       => '💬',
            'actor'      => $this->sender->name,
        ];
    }
}
