<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Numero massimo di membri del Pianeta. NULL = nessun limite.
        Schema::table('chapters', function (Blueprint $table): void {
            $table->unsignedInteger('max_members')->nullable()->after('cover_image');
        });

        // Permessi del singolo leader nel singolo Pianeta. NULL = tutti.
        Schema::table('chapter_leaders', function (Blueprint $table): void {
            $table->json('permissions')->nullable()->after('user_id');
        });

        Schema::create('planet_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->text('body');
            $table->boolean('sent_by_email')->default(false);
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();
        });

        // I permessi dei ruoli Pianeta finora non avevano effetto: il ruolo Leader parte con tutti.
        DB::table('planet_roles')
            ->where(fn ($q) => $q->where('slug', 'like', '%leader%')->orWhere('name', 'like', '%leader%'))
            ->update(['permissions' => json_encode([
                'forum.moderate', 'members.invite', 'content.pin',
                'members.approve', 'members.manage', 'events.manage', 'announcements', 'limits.manage', 'planet.edit',
            ])]);
    }

    public function down(): void
    {
        Schema::dropIfExists('planet_announcements');
        Schema::table('chapter_leaders', fn (Blueprint $table) => $table->dropColumn('permissions'));
        Schema::table('chapters', fn (Blueprint $table) => $table->dropColumn('max_members'));
    }
};
