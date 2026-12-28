<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Regala un incontro" con email alla persona invitata e link personale a tempo. */
return new class extends Migration
{
    private const DESCRIPTION = 'Un membro invita per email una persona non iscritta a conoscere un suo contatto. L\'email parte solo dopo il sì del contatto. Con il link la persona fissa quella sola videochiamata e, se vuole, si iscrive. giorni: quanto vale il link (da 8 a 90).';

    public function up(): void
    {
        if (! Schema::hasColumn('gift_invites', 'email_hash')) {
            Schema::table('gift_invites', function (Blueprint $table): void {
                $table->string('guest_email')->nullable();
                $table->string('email_hash', 64)->nullable()->index();
                $table->string('locale', 5)->default('it');
                $table->timestamp('invited_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamp('opened_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->string('closed_by', 20)->nullable(); // inviter | member | guest
                $table->timestamp('meeting_at')->nullable()->index();
                $table->string('meeting_link', 500)->nullable();
                $table->string('note', 500)->nullable();
                $table->json('proposals')->nullable();
                $table->timestamp('meeting_reminder_at')->nullable();
                $table->timestamp('expiry_reminder_at')->nullable();
                $table->unsignedBigInteger('introduction_id')->nullable()->index();
                $table->unsignedBigInteger('one_to_one_request_id')->nullable();
            });
        }

        if (! Schema::hasTable('gift_email_blocks')) {
            Schema::create('gift_email_blocks', function (Blueprint $table): void {
                $table->id();
                $table->string('email_hash', 64)->unique();
                $table->timestamps();
            });
        }

        DB::table('feature_flags')->where('key', 'gift_meeting')->update(['description' => self::DESCRIPTION, 'updated_at' => now()]);
        DB::table('feature_flags')->where('key', 'gift_meeting')->whereNull('settings')->update(['settings' => json_encode(['giorni' => '30'])]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_email_blocks');
        Schema::table('gift_invites', function (Blueprint $table): void {
            foreach (['email_hash', 'expires_at', 'meeting_at', 'introduction_id'] as $indexed) {
                $table->dropIndex([$indexed]);
            }
            $table->dropColumn(['guest_email', 'email_hash', 'locale', 'invited_at', 'expires_at', 'opened_at', 'closed_at', 'closed_by', 'meeting_at',
                'meeting_link', 'note', 'proposals', 'meeting_reminder_at', 'expiry_reminder_at', 'introduction_id', 'one_to_one_request_id']);
        });
    }
};
