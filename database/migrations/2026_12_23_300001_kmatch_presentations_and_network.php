<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match: "Vi presento" (tre colonne in member_introductions), "Chi posso presentare"
 * (due tabelle di scelte) e gli interruttori, spenti, delle quattro funzioni.
 */
return new class extends Migration
{
    private const FLAGS = [
        'kmatch_present' => ['K-Match: «Vi presento»', 60,
            'Dopo un 1:1, o dalla pagina Presentazioni, un membro può presentare due persone che conosce. Il match nasce solo se accettano entrambe.'],
        'kmatch_can_introduce' => ['K-Match: chi posso presentare', 61,
            'Ogni membro indica a chi può presentare gli altri (professioni e tipi di cliente). Conta nel calcolo: da 8 a 12 punti se è quello che l\'altra persona cerca.'],
        'kmatch_network' => ['K-Match: la tua rete', 62,
            'Pagina con tre gruppi: chi conosci, chi ti possono presentare, chi è a due passaggi. Come conoscenze contano 1:1, messaggi con risposta, presentazioni, referenze, inviti e «Ci conosciamo già». Con conta_messaggi = 0 i messaggi non contano.'],
        'kmatch_need' => ['K-Match: di cosa hai bisogno?', 63,
            'Una casella in K-Match: il membro scrive cosa gli serve, sceglie la zona e vede subito chi può aiutarlo o chi può presentargli la persona giusta. Se non c\'è nessuno può pubblicarlo in Bacheca.'],
        'kmatch_doors' => ['K-Match: chi ti apre più porte', 64,
            'A parità di affinità viene prima il match che avvicina più persone nuove, e nella scheda c\'è scritto quante.'],
        'kmatch_pause_box' => ['K-Match: pausa in evidenza', 65,
            'Riquadro «In ferie o troppi match?» in cima ai K-Match: pausa e frequenza in un clic.'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('member_introductions', 'origin')) {
            Schema::table('member_introductions', function (Blueprint $table): void {
                $table->string('origin', 10)->default('request'); // request = chiesta da uno dei due | offer = proposta da chi li conosce
                $table->timestamp('requester_ok_at')->nullable();
                $table->timestamp('target_ok_at')->nullable();
            });
        }

        // "Possono chiedermi di presentare le persone che conosco": acceso per tutti, si toglie dalle preferenze
        if (! Schema::hasColumn('member_profiles', 'match_bridge')) {
            Schema::table('member_profiles', function (Blueprint $table): void {
                $table->boolean('match_bridge')->default(true);
            });
        }

        if (! Schema::hasTable('member_profile_intro_profession')) {
            Schema::create('member_profile_intro_profession', function (Blueprint $table): void {
                $table->foreignId('member_profile_id')->constrained('member_profiles')->cascadeOnDelete();
                $table->foreignId('profession_id')->constrained('professions')->cascadeOnDelete();
                $table->primary(['member_profile_id', 'profession_id']);
            });
        }

        if (! Schema::hasTable('member_profile_intro_client_type')) {
            Schema::create('member_profile_intro_client_type', function (Blueprint $table): void {
                $table->unsignedBigInteger('member_profile_id');
                $table->unsignedBigInteger('company_interest_type_id');
                $table->primary(['member_profile_id', 'company_interest_type_id']);
                $table->foreign('member_profile_id', 'intro_client_profile_fk')->references('id')->on('member_profiles')->cascadeOnDelete();
                $table->foreign('company_interest_type_id', 'intro_client_type_fk')->references('id')->on('company_interest_types')->cascadeOnDelete();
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
        Schema::dropIfExists('member_profile_intro_client_type');
        Schema::dropIfExists('member_profile_intro_profession');
        if (Schema::hasColumn('member_introductions', 'origin')) {
            Schema::table('member_introductions', fn (Blueprint $table) => $table->dropColumn(['origin', 'requester_ok_at', 'target_ok_at']));
        }
        if (Schema::hasColumn('member_profiles', 'match_bridge')) {
            Schema::table('member_profiles', fn (Blueprint $table) => $table->dropColumn('match_bridge'));
        }
        DB::table('feature_flags')->whereIn('key', array_keys(self::FLAGS))->delete();
    }
};
