<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match: ricerche senza risposta, seguito delle presentazioni, richieste di aiuto,
 * "ci siamo conosciuti" agli eventi e i cinque interruttori, spenti.
 */
return new class extends Migration
{
    private const FLAGS = [
        'kmatch_missing' => ['K-Match: chi manca in Kommunity', 66,
            'Quando «Di cosa hai bisogno?» non trova nessuno, la ricerca compare in Admin › Chi manca in Kommunity, senza il nome di chi cercava. Chi cerca può invitare una persona adatta. Serve acceso anche «Di cosa hai bisogno?».'],
        'kmatch_intro_outcome' => ['K-Match: che fine ha fatto la presentazione', 67,
            'Chi presenta due persone viene a sapere se si sono incontrate e se è nata una referenza, mai i dettagli. Ogni presentazione che porta a un incontro vale +5 di affidabilità, al massimo +15.'],
        'kmatch_network_growth' => ['K-Match: la tua rete è cresciuta', 68,
            'Dopo un 1:1 il membro vede chi gli può presentare la persona incontrata, con il pulsante per chiederlo. Compare anche nel riepilogo settimanale, se è acceso.'],
        'kmatch_help' => ['K-Match: puoi aiutare qualcuno?', 69,
            'Da «Di cosa hai bisogno?» il membro può mandare la richiesta, con il suo nome e solo se lo conferma, a un massimo di 5 persone adatte. Loro decidono se offrirsi. Serve acceso anche «Di cosa hai bisogno?».'],
        'kmatch_event_network' => ['K-Match: conosciuti a un evento', 70,
            'Nella pagina di un evento iniziato i partecipanti indicano chi hanno conosciuto, entro 30 giorni. Entra nella rete solo se confermano entrambi. Se è stato usato il check-in contano solo i presenti.'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('kmatch_missing_needs')) {
            Schema::create('kmatch_missing_needs', function (Blueprint $table): void {
                $table->id();
                $table->char('need_key', 40); // stessa frase, stesso tipo e stessa zona = una riga sola
                $table->string('need', 200);
                $table->string('mode', 10);
                $table->foreignId('region_id')->nullable()->constrained('regions')->nullOnDelete();
                $table->unsignedInteger('times')->default(1);
                $table->timestamp('last_searched_at')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
                $table->unique('need_key');
            });
        }

        if (! Schema::hasColumn('member_introductions', 'met_at')) {
            Schema::table('member_introductions', function (Blueprint $table): void {
                $table->timestamp('met_at')->nullable();
                $table->timestamp('referral_at')->nullable();
            });
        }

        if (! Schema::hasTable('kmatch_help_requests')) {
            Schema::create('kmatch_help_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('need', 200);
                $table->string('mode', 10);
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('kmatch_help_replies')) {
            Schema::create('kmatch_help_replies', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('kmatch_help_request_id')->constrained('kmatch_help_requests')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->boolean('offered')->nullable(); // null = non ha ancora risposto
                $table->string('note', 300)->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();
                $table->unique(['kmatch_help_request_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('event_acquaintances')) {
            Schema::create('event_acquaintances', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();   // chi risponde
                $table->foreignId('other_id')->constrained('users')->cascadeOnDelete();  // di chi parla
                $table->boolean('met');
                $table->timestamps();
                $table->unique(['event_id', 'user_id', 'other_id']);
            });
        }

        foreach (self::FLAGS as $key => [$name, $order, $description]) {
            if (! DB::table('feature_flags')->where('key', $key)->exists()) {
                DB::table('feature_flags')->insert([
                    'key' => $key, 'name' => $name, 'group' => 'engagement', 'description' => $description,
                    'is_enabled' => false, 'settings' => null, 'display_order' => $order,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (['event_acquaintances', 'kmatch_help_replies', 'kmatch_help_requests', 'kmatch_missing_needs'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasColumn('member_introductions', 'met_at')) {
            Schema::table('member_introductions', fn (Blueprint $table) => $table->dropColumn(['met_at', 'referral_at']));
        }
        DB::table('feature_flags')->whereIn('key', array_keys(self::FLAGS))->delete();
    }
};
