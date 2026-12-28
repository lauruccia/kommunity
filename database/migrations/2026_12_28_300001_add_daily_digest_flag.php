<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Riepilogo del giorno: interruttore, acceso. */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('feature_flags')->where('key', 'daily_digest')->exists()) {
            DB::table('feature_flags')->insert([
                'key' => 'daily_digest', 'name' => 'Email: riepilogo del giorno', 'group' => 'engagement',
                'description' => 'Ogni giorno alle 18:30 un\'email a chi non ha ancora visto le novità del suo Pianeta: chat, forum, bacheca, nuovi eventi, nuovi membri e iscrizioni ai propri eventi. Al massimo una al giorno, niente email se non c\'è nulla di nuovo.',
                'is_enabled' => true, 'settings' => null, 'display_order' => 78,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('feature_flags')->where('key', 'daily_digest')->delete();
    }
};
