<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Promemoria a chi non ha completato il profilo: contatore, data dell'ultimo e interruttore (spento). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->unsignedTinyInteger('profile_reminders_sent')->default(0);
            $table->timestamp('profile_reminded_at')->nullable();
        });

        if (Schema::hasTable('feature_flags') && ! DB::table('feature_flags')->where('key', 'profile_reminders')->exists()) {
            DB::table('feature_flags')->insert([
                'key' => 'profile_reminders',
                'name' => 'Promemoria profilo da completare',
                'group' => 'networking',
                'description' => 'Chi non ha ancora indicato professione, città o telefono riceve al massimo 3 messaggi (email, campanella e push): 2 giorni dopo l\'iscrizione, dopo altri 5 e dopo altri 14. Si fermano appena il profilo è completo. Ogni giorno alle 10:30.',
                'is_enabled' => false, 'display_order' => 76,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn(['profile_reminders_sent', 'profile_reminded_at']);
        });
        DB::table('feature_flags')->where('key', 'profile_reminders')->delete();
    }
};
