<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->boolean('match_enabled')->default(true)->after('is_visible_in_directory');
            $table->string('match_frequency', 16)->default('weekly')->after('match_enabled');
            $table->string('match_scope', 16)->default('italy')->after('match_frequency');
        });

        // Una riga per DESTINATARIO: ogni coppia ha due righe (A→B e B→A)
        // legate dallo stesso pair_key, così ognuno ha il suo stato e feedback.
        Schema::create('member_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('matched_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('pair_key', 32)->index();
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('breakdown')->nullable();
            $table->json('reasons')->nullable();
            $table->string('source', 16)->default('auto');
            $table->string('status', 20)->default('proposed');
            $table->string('decline_reason', 40)->nullable();
            $table->unsignedTinyInteger('feedback_rating')->nullable();
            $table->boolean('feedback_opportunity')->nullable();
            $table->text('feedback_note')->nullable();
            $table->foreignId('one_to_one_request_id')->nullable()->constrained('one_to_one_requests')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedTinyInteger('reminder_count')->default(0);
            $table->timestamp('feedback_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'matched_user_id'], 'member_matches_user_matched_unique');
            $table->index(['status', 'expires_at'], 'member_matches_status_expires_idx');
        });

        Schema::create('member_match_runs', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('users_considered')->default(0);
            $table->unsignedInteger('pairs_created')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Feature flag (spento: l'admin lo accende da /admin quando è pronto).
        if (Schema::hasTable('feature_flags')) {
            $exists = DB::table('feature_flags')->where('key', 'ai_matching')->exists();
            $settings = json_encode([
                'min_score'            => '50',
                'per_run'              => '1',
                'max_open'             => '3',
                'expire_days'          => '21',
                'reminder_days'        => '7,14',
                'require_subscription' => '1',
                'exclude_recent_days'  => '180',
            ]);
            if ($exists) {
                DB::table('feature_flags')->where('key', 'ai_matching')->update([
                    'name' => 'K-Match (match automatici)', 'group' => 'engagement',
                    'description' => 'Proposte settimanali di persone da conoscere, con affinità, email e feedback.',
                    'settings' => $settings, 'updated_at' => now(),
                ]);
            } else {
                DB::table('feature_flags')->insert([
                    'key' => 'ai_matching', 'name' => 'K-Match (match automatici)', 'group' => 'engagement',
                    'description' => 'Proposte settimanali di persone da conoscere, con affinità, email e feedback.',
                    'is_enabled' => false, 'settings' => $settings, 'display_order' => 50,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_match_runs');
        Schema::dropIfExists('member_matches');
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn(['match_enabled', 'match_frequency', 'match_scope']);
        });
    }
};
