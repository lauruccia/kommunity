<?php

namespace App\Notifications;

use App\Models\MembershipApplication;
use App\Models\User;
use App\Support\PlanetLeaders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avvisa gli admin e i leader del Pianeta che è arrivata
 * una nuova candidatura di ammissione da approvare o rifiutare.
 *
 * Canali: email + campanella (database) + push PWA.
 */
class NewMembershipApplicationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly MembershipApplication $application,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database', 'web_push'];
    }

    /** L'admin decide da /admin, il leader dalla Gestione Pianeta. */
    private function reviewUrl(object $notifiable): string
    {
        return $notifiable instanceof User && ! PlanetLeaders::isAdmin($notifiable) && $this->application->chapter_id
            ? route('planet-admin.show', $this->application->chapter_id)
            : url('/admin/membership-applications');
    }

    public function toWebPush(object $notifiable): array
    {
        return [
            'title' => __('push.membership_application_title'),
            'body'  => __('push.membership_application_body', ['name' => $this->application->name]),
            'url'   => $this->reviewUrl($notifiable),
            'tag'   => 'membership-application-' . $this->application->getKey(),
            'requireInteraction' => true,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app      = $this->application;
        $adminUrl = $this->reviewUrl($notifiable);

        $presenterLine = $app->presenter
            ? $app->presenter->name . ' (dalla sua card)'
            : ($app->referrer_name ?: '—');

        return (new MailMessage)
            ->subject('📥 Nuova candidatura Kommunity — ' . $app->name)
            ->greeting('Ciao ' . $notifiable->name . '!')
            ->line('È arrivata una nuova candidatura di ammissione a Kommunity:')
            ->line('• **Nome:** ' . $app->name)
            ->line('• **Email:** ' . $app->email)
            ->line('• **Telefono:** ' . $app->phone)
            ->line('• **Tipo:** ' . ($app->isCompany() ? 'Azienda' : 'Privato') . ($app->vat_number ? ' — P.IVA ' . $app->vat_number : ''))
            ->line('• **Professione/attività:** ' . ($app->profession ?: '—'))
            ->line('• **Provenienza:** ' . $app->sourceLabel())
            ->line('• **Presentato da:** ' . $presenterLine)
            ->line('• **Pianeta proposto:** ' . ($app->chapter?->name ?? '—') . ($app->chapter ? ' (membri: ' . $app->chapter->occupancyLabel() . ')' : ''))
            ->action('Valuta la candidatura', $adminUrl)
            ->line('Dal pannello puoi approvare o rifiutare la richiesta.')
            ->salutation('Il sistema Kommunity');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type'           => 'membership_application',
            'title'          => 'Nuova candidatura: ' . $this->application->name,
            'body'           => 'Da valutare: ' . $this->application->sourceLabel()
                . ' → ' . ($this->application->chapter?->name ?? 'nessun Pianeta proposto'),
            'url'            => $this->reviewUrl($notifiable),
            'icon'           => '📥',
            'actor'          => $this->application->name,
            'application_id' => $this->application->getKey(),
        ];
    }
}
