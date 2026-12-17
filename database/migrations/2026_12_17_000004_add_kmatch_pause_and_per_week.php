<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match: pausa (es. vacanze) e numero di match a settimana scelto dall'utente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->date('match_paused_until')->nullable()->after('match_scope');
            $table->unsignedTinyInteger('match_per_week')->default(1)->after('match_paused_until');
        });
    }

    public function down(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn(['match_paused_until', 'match_per_week']);
        });
    }
};
