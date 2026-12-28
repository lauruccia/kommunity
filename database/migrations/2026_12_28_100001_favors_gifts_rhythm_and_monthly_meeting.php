<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Ricambia il favore", "Regala un incontro", "Il tuo prossimo match" e incontro online del mese: i quattro interruttori sono spenti. */
return new class extends Migration
{
    private const FLAGS = [
        'kmatch_favors' => ['K-Match: ricambia il favore', 73,
            'A chi ha ricevuto una referenza confermata o una presentazione andata bene propone chi presentare in cambio, tra i suoi contatti. Se non trova nessuno può chiedere al team (Admin › Favori da ricambiare). Richiede «Vi presento» acceso.', null],
        'gift_meeting' => ['Regala un incontro', 74,
            'Un membro invita una persona non iscritta con un messaggio pronto. Il nome del membro che potrebbe conoscere compare solo se quel membro ha detto sì. Il messaggio lo manda chi invita, non il sito.', null],
        'kmatch_next_date' => ['K-Match: il tuo prossimo match', 75,
            'Dopo un match, un\'email dice da quando può arrivarne un altro e permette di chiederne di più o fare una pausa. giorni_tra_email: distanza minima tra due email alla stessa persona.',
            ['giorni_tra_email' => '28']],
        'monthly_meeting' => ['Incontro online del mese', 76,
            'Crea da solo un evento online al mese per tutta Kommunity. settimana: 1-4 oppure ultima. giorno: 1 = lunedì, 7 = domenica. durata in minuti. link: la stanza Zoom o Meet, vuoto = stanza Jitsi nuova ogni mese. giorni_prima: quanto prima creare l\'evento. Per saltare un mese annulla l\'evento, non eliminarlo.',
            ['settimana' => '2', 'giorno' => '3', 'ora' => '18:30', 'durata' => '60', 'link' => '', 'giorni_prima' => '14']],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('kmatch_favors')) {
            Schema::create('kmatch_favors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();  // chi ricambia
                $table->foreignId('other_id')->constrained('users')->cascadeOnDelete(); // a chi
                $table->string('outcome', 20);                                          // presented | team | skipped
                $table->string('note', 300)->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'other_id']);
                $table->index(['outcome', 'handled_at']);
            });
        }

        if (! Schema::hasTable('gift_invites')) {
            Schema::create('gift_invites', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();   // chi invita
                $table->foreignId('member_id')->constrained('users')->cascadeOnDelete(); // chi si potrebbe conoscere
                $table->string('guest_name', 40);
                $table->string('guest_job', 100);
                $table->string('reason', 300);
                $table->string('token', 40)->unique();
                $table->string('status', 20)->default('pending');
                $table->timestamp('answered_at')->nullable();
                $table->foreignId('guest_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();
                $table->index(['member_id', 'status']);
            });
        }

        if (! Schema::hasColumn('member_profiles', 'match_next_mail_at')) {
            Schema::table('member_profiles', function (Blueprint $table): void {
                $table->timestamp('match_next_mail_at')->nullable();
            });
        }

        foreach (self::FLAGS as $key => [$name, $order, $description, $settings]) {
            if (! DB::table('feature_flags')->where('key', $key)->exists()) {
                DB::table('feature_flags')->insert([
                    'key' => $key, 'name' => $name, 'group' => 'engagement', 'description' => $description,
                    'is_enabled' => false, 'settings' => $settings ? json_encode($settings) : null, 'display_order' => $order,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_invites');
        Schema::dropIfExists('kmatch_favors');
        if (Schema::hasColumn('member_profiles', 'match_next_mail_at')) {
            Schema::table('member_profiles', fn (Blueprint $table) => $table->dropColumn('match_next_mail_at'));
        }
        DB::table('feature_flags')->whereIn('key', array_keys(self::FLAGS))->delete();
    }
};
