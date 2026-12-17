<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Funzioni "networking" del 17/12/2026, ognuna col suo interruttore in Admin › Feature flags (tutte spente):
 * - weekly_digest: riepilogo settimanale del Pianeta (email + push), messaggi raggruppati
 * - member_reactivation: messaggio ai membri fermi da 30 giorni, avviso ai leader a 60
 *   (member_profiles.reactivation_nudged_at, leader_alerted_at)
 * - my_contacts: rubrica personale con note, etichette e promemoria (member_contacts)
 * - share_success: "Condividi su LinkedIn" per referenze, Stella del Pianeta ed eventi
 * - calendar_feed: calendario personale sincronizzato (users.calendar_token)
 * La ricerca "Chi può aiutarmi?" della directory non ha tabelle né interruttore.
 */
return new class extends Migration
{
    public const FLAGS = [
        ['weekly_digest', 'Riepilogo settimanale del Pianeta', 'Una volta a settimana (venerdì 9:00): nuovi membri del Pianeta, annunci in bacheca adatti a te, prossimi eventi e messaggi non letti raggruppati. Con questo acceso, l\'email per ogni singolo messaggio arriva solo a chi la sceglie in Notifiche.', null],
        ['member_reactivation', 'Riattivazione membri silenziosi', 'Chi non entra da member_days giorni riceve un messaggio gentile con 3 cose che lo aspettano; a leader_days giorni i leader del Pianeta ricevono un avviso con il pulsante "Scrivigli". Ogni giorno alle 10:00.', '{"member_days":"30","leader_days":"60"}'],
        ['my_contacts', 'I miei contatti', 'Rubrica personale: tutti i membri con cui hai avuto a che fare, con note private, etichette e promemoria "ricontattare il…". Anche contatti esterni conosciuti agli eventi.', null],
        ['share_success', 'Condividi su LinkedIn', 'Pulsante "Condividi su LinkedIn" con immagine col marchio Kommunity per referenze chiuse, Stella del Pianeta e partecipazione agli eventi.', null],
        ['calendar_feed', 'Calendario personale sincronizzato', 'Un link personale da aggiungere a Google Calendar, Outlook o iPhone con tutti i propri eventi e One-to-One, sempre aggiornati.', null],
    ];

    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->timestamp('reactivation_nudged_at')->nullable();
            $table->timestamp('leader_alerted_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('calendar_token', 64)->nullable()->unique();
        });

        Schema::create('member_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('contact_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('company', 150)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('met_at', 190)->nullable();
            $table->text('notes')->nullable();
            $table->json('tags')->nullable();
            $table->date('remind_at')->nullable();
            $table->string('remind_note', 190)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['owner_id', 'contact_user_id'], 'member_contacts_owner_contact_unique');
            $table->index(['remind_at', 'reminded_at'], 'member_contacts_remind_index');
        });

        if (Schema::hasTable('feature_flags')) {
            foreach (self::FLAGS as $i => [$key, $name, $description, $settings]) {
                if (! DB::table('feature_flags')->where('key', $key)->exists()) {
                    DB::table('feature_flags')->insert([
                        'key' => $key, 'name' => $name, 'group' => 'networking', 'description' => $description,
                        'is_enabled' => false, 'settings' => $settings, 'display_order' => 70 + $i,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_contacts');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['calendar_token']);
            $table->dropColumn('calendar_token');
        });
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn(['reactivation_nudged_at', 'leader_alerted_at']);
        });
        if (Schema::hasTable('feature_flags')) {
            DB::table('feature_flags')->whereIn('key', array_column(self::FLAGS, 0))->delete();
        }
    }
};
