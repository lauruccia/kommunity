<?php

namespace App\Console\Commands;

use App\Models\MemberContact;
use App\Notifications\ContactReminderNotification;
use App\Services\Features;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Promemoria della rubrica "I miei contatti": ogni mattina, per i promemoria di oggi (o arretrati). */
class SendContactReminders extends Command
{
    protected $signature = 'kommunity:contact-reminders';

    protected $description = 'Invia i promemoria "ricontattare" della rubrica personale';

    public function handle(): int
    {
        if (! Features::enabled('my_contacts') || ! Schema::hasTable('member_contacts')) {
            $this->info('Rubrica spenta (feature flag my_contacts).');

            return self::SUCCESS;
        }

        $sent = 0;
        MemberContact::query()
            ->whereNotNull('remind_at')
            ->whereDate('remind_at', '<=', today())
            ->whereDate('remind_at', '>=', today()->subDays(7)) // non recuperare promemoria troppo vecchi
            ->whereNull('reminded_at')
            ->with('owner', 'contactUser:id,name')
            ->chunkById(200, function ($contacts) use (&$sent): void {
                foreach ($contacts as $contact) {
                    try {
                        if ($contact->owner) {
                            $locale = $contact->owner->locale ?: config('app.locale');
                            $contact->owner->notify((new ContactReminderNotification($contact->id, $contact->displayName(), $contact->remind_note))->locale($locale));
                            $sent++;
                        }
                        $contact->forceFill(['reminded_at' => now()])->saveQuietly();
                    } catch (\Throwable $e) {
                        Log::warning('Promemoria contatto non inviato', ['contact' => $contact->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        $this->info("Promemoria contatti: {$sent} inviati.");

        return self::SUCCESS;
    }
}
