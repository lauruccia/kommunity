<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Percorso 1:1 (17/12/2026):
 * - one_to_one_references.opportunity: "È nata un'opportunità?" nel feedback unico
 * - one_to_one_requests.followup_sent_at: promemoria dopo l'incontro (+2 ore e +3 giorni)
 * - flag one_to_one_followup (gruppo reminders, acceso): interruttore dei promemoria dopo l'incontro
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('one_to_one_references') && ! Schema::hasColumn('one_to_one_references', 'opportunity')) {
            Schema::table('one_to_one_references', function (Blueprint $table): void {
                $table->boolean('opportunity')->nullable()->after('is_recommended');
            });
        }

        if (! Schema::hasColumn('one_to_one_requests', 'followup_sent_at')) {
            Schema::table('one_to_one_requests', function (Blueprint $table): void {
                $table->timestamp('followup_sent_at')->nullable();
            });
        }

        if (Schema::hasTable('feature_flags') && ! DB::table('feature_flags')->where('key', 'one_to_one_followup')->exists()) {
            DB::table('feature_flags')->insert([
                'key' => 'one_to_one_followup',
                'name' => 'Promemoria dopo il 1:1',
                'group' => 'reminders',
                'description' => 'Due ore dopo un 1:1 confermato (e di nuovo dopo 3 giorni, una sola volta) email e notifica a chi non ha ancora confermato l\'incontro o lasciato il feedback.',
                'is_enabled' => true,
                'settings' => null,
                'display_order' => 21,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('one_to_one_requests', 'followup_sent_at')) {
            Schema::table('one_to_one_requests', fn (Blueprint $table) => $table->dropColumn('followup_sent_at'));
        }
        if (Schema::hasTable('one_to_one_references') && Schema::hasColumn('one_to_one_references', 'opportunity')) {
            Schema::table('one_to_one_references', fn (Blueprint $table) => $table->dropColumn('opportunity'));
        }
        if (Schema::hasTable('feature_flags')) {
            DB::table('feature_flags')->where('key', 'one_to_one_followup')->delete();
        }
    }
};
