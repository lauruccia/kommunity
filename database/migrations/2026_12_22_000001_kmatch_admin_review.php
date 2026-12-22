<?php

use App\Services\Features;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match con approvazione admin: il calcolo prepara dei suggerimenti
 * (member_match_suggestions) che arrivano ai membri solo dopo l'ok di un admin.
 * Accende l'approvazione nel flag ai_matching (approvazione_admin = 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_match_suggestions')) {
            Schema::create('member_match_suggestions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_a_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('user_b_id')->constrained('users')->cascadeOnDelete();
                $table->string('pair_key', 40);
                $table->unsignedTinyInteger('score')->default(0);
                $table->json('result')->nullable();
                $table->string('source', 20)->default('auto'); // auto | replacement
                $table->string('status', 20)->default('pending'); // pending | approved | rejected
                $table->string('reject_reason', 30)->nullable();
                $table->text('admin_note')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->unsignedBigInteger('member_match_id')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'mms_status_idx');
                $table->index('pair_key', 'mms_pair_idx');
            });
        }

        $row = DB::table('feature_flags')->where('key', 'ai_matching')->first();
        if ($row) {
            $settings = json_decode((string) $row->settings, true) ?: [];
            $settings['approvazione_admin'] = '1';
            DB::table('feature_flags')->where('key', 'ai_matching')->update(['settings' => json_encode($settings)]);
            Features::forget('ai_matching');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_match_suggestions');
    }
};
