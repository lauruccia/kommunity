<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ospiti agli eventi: interruttore sul singolo evento, elenco ospiti e flag, spento. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'guests_open')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->boolean('guests_open')->default(false);
            });
        }

        if (! Schema::hasTable('event_guests')) {
            Schema::create('event_guests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('inviter_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 100);
                $table->string('email');
                $table->string('profession', 150);
                $table->string('locale', 5)->default('it');
                $table->string('token', 40)->unique();
                $table->timestamp('attended_at')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamp('after_sent_at')->nullable();
                $table->foreignId('membership_application_id')->nullable()->constrained('membership_applications')->nullOnDelete();
                $table->timestamps();
                $table->unique(['event_id', 'email']);
            });
        }

        if (! DB::table('feature_flags')->where('key', 'event_guests')->exists()) {
            DB::table('feature_flags')->insert([
                'key' => 'event_guests', 'name' => 'Eventi: ospiti non iscritti', 'group' => 'engagement',
                'description' => 'Chi non è iscritto può partecipare a un evento lasciando nome, email e professione. Dopo riceve la candidatura già compilata. Chi gestisce l\'evento decide se aprirlo agli ospiti. massimo = ospiti per evento. L\'incontro online del mese nasce già aperto: per evitarlo aggiungi ospiti = 0 nel flag monthly_meeting.',
                'is_enabled' => false, 'settings' => json_encode(['massimo' => '30']), 'display_order' => 77,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_guests');
        if (Schema::hasColumn('events', 'guests_open')) {
            Schema::table('events', fn (Blueprint $table) => $table->dropColumn('guests_open'));
        }
        DB::table('feature_flags')->where('key', 'event_guests')->delete();
    }
};
