<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = ['members.approve', 'members.manage', 'events.manage', 'announcements', 'limits.manage', 'planet.edit'];

    public function up(): void
    {
        // Storico delle decisioni prese nel Pianeta
        Schema::create('planet_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_name')->nullable(); // solo per chi non ha un account (candidature)
            $table->string('action', 40);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['chapter_id', 'created_at']);
        });

        // Promemoria al leader (reminded_at) e poi agli admin (escalated_at)
        foreach (['chapter_join_requests', 'membership_applications'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->timestamp('reminded_at')->nullable();
                $table->timestamp('escalated_at')->nullable();
            });
        }

        // Altro Pianeta proposto a chi è in attesa
        Schema::table('chapter_join_requests', function (Blueprint $table): void {
            $table->foreignId('proposed_chapter_id')->nullable()->constrained('chapters')->nullOnDelete();
        });

        // Comunicazioni programmate, destinatari e letture
        Schema::table('planet_announcements', function (Blueprint $table): void {
            $table->json('profession_ids')->nullable();
            $table->timestamp('send_at')->nullable();
            $table->timestamp('sent_at')->nullable()->index();
        });
        DB::table('planet_announcements')->update(['sent_at' => DB::raw('created_at')]);

        Schema::create('planet_announcement_reads', function (Blueprint $table): void {
            $table->foreignId('planet_announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->primary(['planet_announcement_id', 'user_id'], 'planet_announcement_reads_primary');
        });

        // Lo storico parte dalle decisioni già registrate
        DB::statement("INSERT INTO planet_logs (chapter_id, actor_id, subject_id, action, note, created_at)
            SELECT chapter_id, reviewed_by_user_id, user_id,
                CASE WHEN status = 'accepted' THEN 'accepted' WHEN rejection_reason = 'Tolto dal Pianeta.' THEN 'removed' ELSE 'rejected' END,
                CASE WHEN rejection_reason = 'Tolto dal Pianeta.' THEN NULL ELSE SUBSTR(rejection_reason, 1, 500) END, reviewed_at
            FROM chapter_join_requests WHERE status IN ('accepted', 'rejected') AND reviewed_at IS NOT NULL");
        DB::statement("INSERT INTO planet_logs (chapter_id, actor_id, subject_id, subject_name, action, note, created_at)
            SELECT chapter_id, reviewed_by_user_id, created_user_id, CASE WHEN status = 'approved' THEN NULL ELSE name END,
                CASE WHEN status = 'approved' THEN 'application_accepted' ELSE 'application_rejected' END, SUBSTR(rejection_reason, 1, 500), reviewed_at
            FROM membership_applications WHERE status IN ('approved', 'rejected') AND reviewed_at IS NOT NULL AND chapter_id IS NOT NULL");

        // Nuovo permesso "assegnare ruoli": lo riceve chi aveva già tutti gli altri
        foreach (['planet_roles', 'chapter_leaders'] as $name) {
            foreach (DB::table($name)->whereNotNull('permissions')->get(['id', 'permissions']) as $row) {
                $permissions = (array) json_decode($row->permissions, true);
                if (array_diff(self::OLD, $permissions) === [] && ! in_array('roles.assign', $permissions, true)) {
                    DB::table($name)->where('id', $row->id)->update(['permissions' => json_encode([...$permissions, 'roles.assign'])]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('planet_announcement_reads');
        Schema::table('planet_announcements', fn (Blueprint $table) => $table->dropColumn(['profession_ids', 'send_at', 'sent_at']));
        Schema::table('chapter_join_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('proposed_chapter_id'));
        foreach (['chapter_join_requests', 'membership_applications'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['reminded_at', 'escalated_at']));
        }
        Schema::dropIfExists('planet_logs');
    }
};
