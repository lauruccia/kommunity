<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K-Match:
 * - member_match_interests: "Mi interessa / Salta" sui profili suggeriti (doppio consenso).
 * - member_introductions: presentazione calda chiesta a un contatto in comune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_match_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('decision', 10); // like | skip
            $table->timestamps();

            $table->unique(['user_id', 'target_user_id'], 'member_match_interests_unique');
            $table->index(['target_user_id', 'decision'], 'member_match_interests_target_idx');
        });

        Schema::create('member_introductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('introducer_id')->constrained('users')->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->text('introducer_note')->nullable();
            $table->string('status', 16)->default('pending'); // pending | accepted | declined
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['introducer_id', 'status'], 'member_introductions_introducer_idx');
            $table->index(['requester_id', 'target_id'], 'member_introductions_pair_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_introductions');
        Schema::dropIfExists('member_match_interests');
    }
};
