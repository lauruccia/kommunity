<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "K-Match in un minuto" e "La tua prossima mossa": data del "Più tardi" e i due interruttori, spenti. */
return new class extends Migration
{
    private const FLAGS = [
        'kmatch_quick_setup' => ['K-Match in un minuto', 71,
            'Tre domande rapide a chi non ha ancora risposto: chi vuole conoscere, chi sono i suoi clienti, quando è libero per un 1:1. Compaiono dopo il primo profilo, in dashboard e in K-Match. Con «Più tardi» tornano dopo 14 giorni.'],
        'dashboard_next_move' => ['Dashboard: la tua prossima mossa', 72,
            'In cima alla dashboard una sola cosa da fare per volta: prima le persone che aspettano una risposta, poi il resto. Tiene conto solo delle funzioni accese.'],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('member_profiles', 'quick_setup_snoozed_until')) {
            Schema::table('member_profiles', function (Blueprint $table): void {
                $table->timestamp('quick_setup_snoozed_until')->nullable();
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
        if (Schema::hasColumn('member_profiles', 'quick_setup_snoozed_until')) {
            Schema::table('member_profiles', fn (Blueprint $table) => $table->dropColumn('quick_setup_snoozed_until'));
        }
        DB::table('feature_flags')->whereIn('key', array_keys(self::FLAGS))->delete();
    }
};
