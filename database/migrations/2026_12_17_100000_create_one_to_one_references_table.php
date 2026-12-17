<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La tabella esiste già in produzione (creata a mano con one_to_one_references.sql):
 * questa migrazione serve solo per l'ambiente locale e i test.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('one_to_one_references')) {
            return;
        }

        Schema::create('one_to_one_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('one_to_one_request_id')->constrained('one_to_one_requests')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->text('content')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->json('tags')->nullable();
            $table->boolean('is_recommended')->nullable();
            $table->timestamps();

            $table->unique(['one_to_one_request_id', 'author_id'], 'oto_ref_request_author_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('one_to_one_references');
    }
};
