<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cinque funzioni "engagement", ognuna col suo interruttore in Admin › Feature flags (tutte spente):
 * - pwa_app: app sul telefono (manifest, service worker, invito a installare)
 * - qr_business_card: biglietto da visita QR (/il-mio-qr e QR sulla card pubblica)
 * - event_checkin: check-in agli eventi con QR (event_registrations.checked_in_at/by)
 * - opportunity_board: bacheca opportunità cerco/offro del Pianeta (opportunity_posts)
 * - leader_stats: statistiche per i leader di Pianeta (nessuna tabella)
 */
return new class extends Migration
{
    public const FLAGS = [
        ['pwa_app', 'App sul telefono (PWA)', 'Icona sulla schermata Home, apertura a tutto schermo, pagina offline e invito a installare l\'app.', null],
        ['qr_business_card', 'Biglietto da visita QR', 'Pagina "Il mio QR" con il QR del biglietto da visita, da mostrare o stampare agli eventi; QR anche sulla card pubblica.', null],
        ['event_checkin', 'Check-in eventi con QR', 'L\'organizzatore mostra un QR che cambia ogni 2 minuti; chi lo inquadra risulta presente. Le presenze contano per l\'affidabilità K-Match.', '{"points":"5","max_points":"15","no_show_penalty":"5"}'],
        ['opportunity_board', 'Bacheca opportunità', 'Annunci "cerco / offro" visibili a tutto il Pianeta, con risposta diretta nei messaggi privati.', '{"expire_days":"30","max_open_per_user":"5"}'],
        ['leader_stats', 'Statistiche leader di Pianeta', 'Per i leader: attività dei membri del proprio Pianeta, chi è fermo e chi va ricontattato.', '{"quiet_days":"30","stopped_days":"60"}'],
    ];

    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table): void {
            $table->timestamp('checked_in_at')->nullable()->after('reminder_sent_at');
            $table->unsignedBigInteger('checked_in_by')->nullable()->after('checked_in_at');
        });

        Schema::create('opportunity_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chapter_id')->constrained('chapters')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 8);
            $table->string('title', 140);
            $table->text('body');
            $table->unsignedInteger('replies_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['chapter_id', 'created_at'], 'opportunity_posts_chapter_created_index');
        });

        if (Schema::hasTable('feature_flags')) {
            foreach (self::FLAGS as $i => [$key, $name, $description, $settings]) {
                if (! DB::table('feature_flags')->where('key', $key)->exists()) {
                    DB::table('feature_flags')->insert([
                        'key' => $key, 'name' => $name, 'group' => 'engagement', 'description' => $description,
                        'is_enabled' => false, 'settings' => $settings, 'display_order' => 60 + $i,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_posts');
        Schema::table('event_registrations', function (Blueprint $table): void {
            $table->dropColumn(['checked_in_at', 'checked_in_by']);
        });
        if (Schema::hasTable('feature_flags')) {
            DB::table('feature_flags')->whereIn('key', array_column(self::FLAGS, 0))->delete();
        }
    }
};
