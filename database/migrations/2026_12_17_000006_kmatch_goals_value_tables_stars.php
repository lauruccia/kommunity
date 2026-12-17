<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match, seconda ondata (ogni funzione ha il suo interruttore in Admin › Feature flags):
 * - obiettivo della settimana (member_profiles.match_goal*)
 * - valore generato: domande a 30/60/90 giorni (member_matches.value_asked_*)
 * - tavolo da 4 mensile (kmatch_tables, kmatch_table_members, member_profiles.match_tables)
 * - riconoscimento mensile per Pianeta (planet_stars)
 * - chi incontrare all'evento: nessuna tabella (usa i One-to-One)
 */
return new class extends Migration
{
    public const FLAGS = [
        ['kmatch_weekly_goal', 'K-Match: obiettivo della settimana', 'Ogni membro può scrivere chi cerca questa settimana: guida il match successivo. Si può saltare una settimana.', false],
        ['kmatch_value', 'K-Match: valore generato', 'A 30, 60 e 90 giorni dal match chiede se è nata una referenza; mostra il valore generato in dashboard e in admin.', false],
        ['event_matchmaking', 'Eventi: chi incontrare', 'Nella pagina evento suggerisce 3 iscritti complementari, con incontri di 15 minuti prenotabili.', false],
        ['kmatch_tables', 'K-Match: tavolo da 4', 'Una volta al mese una videocall di gruppo con 3-4 persone complementari.', false],
        ['planet_star', 'Stella del Pianeta', 'Ogni mese, per ogni Pianeta, riconosce il membro che ha creato più valore (referenze, One-to-One, presentazioni).', false],
        ['monthly_recap', 'Email "Il tuo mese"', 'Il primo del mese invia a ogni membro il riepilogo del mese passato.', true],
    ];

    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->string('match_goal', 200)->nullable()->after('match_per_week');
            $table->unsignedBigInteger('match_goal_profession_id')->nullable()->after('match_goal');
            $table->timestamp('match_goal_set_at')->nullable()->after('match_goal_profession_id');
            $table->boolean('match_tables')->default(true)->after('match_goal_set_at');
        });

        Schema::table('member_matches', function (Blueprint $table): void {
            $table->unsignedTinyInteger('value_asked_count')->default(0)->after('penalty_at');
            $table->timestamp('value_asked_at')->nullable()->after('value_asked_count');
        });

        Schema::create('kmatch_tables', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('meeting_link', 255)->nullable();
            $table->string('status', 16)->default('planned');
            $table->timestamps();
        });

        Schema::create('kmatch_table_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('kmatch_table_id')->constrained('kmatch_tables')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('invited');
            $table->timestamps();
            $table->unique(['kmatch_table_id', 'user_id'], 'kmatch_table_members_unique');
        });

        Schema::create('planet_stars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chapter_id')->constrained('chapters')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7);
            $table->unsignedInteger('points')->default(0);
            $table->json('breakdown')->nullable();
            $table->timestamps();
            $table->unique(['chapter_id', 'month'], 'planet_stars_chapter_month_unique');
        });

        if (Schema::hasTable('feature_flags')) {
            foreach (self::FLAGS as $i => [$key, $name, $description, $enabled]) {
                if (! DB::table('feature_flags')->where('key', $key)->exists()) {
                    DB::table('feature_flags')->insert([
                        'key' => $key, 'name' => $name, 'group' => 'engagement', 'description' => $description,
                        'is_enabled' => $enabled, 'settings' => null, 'display_order' => 51 + $i,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('planet_stars');
        Schema::dropIfExists('kmatch_table_members');
        Schema::dropIfExists('kmatch_tables');
        Schema::table('member_matches', function (Blueprint $table): void {
            $table->dropColumn(['value_asked_count', 'value_asked_at']);
        });
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn(['match_goal', 'match_goal_profession_id', 'match_goal_set_at', 'match_tables']);
        });
        if (Schema::hasTable('feature_flags')) {
            DB::table('feature_flags')->whereIn('key', array_column(self::FLAGS, 0))->delete();
        }
    }
};
