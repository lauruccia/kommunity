<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match, regole dopo il match:
 * - contact_nudged_at: promemoria "scrivigli" inviato dopo 48 ore senza contatto
 * - postponed_weeks: settimane di proroga usate con "Posticipa" (max 4)
 * - no_response_at: quando l'utente ha segnalato "Non mi ha risposto"
 * - penalty_at: penalità di affidabilità applicata all'altra persona (dopo 7 giorni)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_matches', function (Blueprint $table): void {
            $table->timestamp('contact_nudged_at')->nullable()->after('reminder_count');
            $table->unsignedTinyInteger('postponed_weeks')->default(0)->after('expires_at');
            $table->timestamp('no_response_at')->nullable()->after('postponed_weeks');
            $table->timestamp('penalty_at')->nullable()->after('no_response_at');
        });
    }

    public function down(): void
    {
        Schema::table('member_matches', function (Blueprint $table): void {
            $table->dropColumn(['contact_nudged_at', 'postponed_weeks', 'no_response_at', 'penalty_at']);
        });
    }
};
