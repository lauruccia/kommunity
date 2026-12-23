<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Primo passo" scritto dopo un 1:1 (cosa farò per te, entro quando) con la verifica
 * chiesta all'altra persona, più gli interruttori (spenti) del primo passo e della traccia.
 */
return new class extends Migration
{
    private const FLAGS = [
        'one_to_one_commitments' => ['Primo passo dopo il 1:1', 22,
            'Con 4 o 5 stelle il feedback chiede cosa farai per l\'altra persona ed entro quando. Alla data scelta arriva un promemoria, una settimana dopo si chiede all\'altro com\'è andata. I passi mantenuti alzano l\'affidabilità K-Match.'],
        'one_to_one_guide' => ['Traccia dell\'incontro', 23,
            'Nella pagina del 1:1, prima dell\'incontro: chi è l\'altra persona, perché vi siete trovati e tre domande da fare.'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('one_to_one_commitments')) {
            Schema::create('one_to_one_commitments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('one_to_one_request_id')->constrained('one_to_one_requests')->cascadeOnDelete();
                $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
                $table->string('text', 300);
                $table->date('due_on')->index();
                $table->timestamp('reminded_at')->nullable();
                $table->timestamp('asked_at')->nullable();
                $table->string('outcome', 20)->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamps();
                $table->unique(['one_to_one_request_id', 'author_id'], 'oto_commitments_request_author_unique');
            });
        }

        foreach (self::FLAGS as $key => [$name, $order, $description]) {
            if (Schema::hasTable('feature_flags') && ! DB::table('feature_flags')->where('key', $key)->exists()) {
                DB::table('feature_flags')->insert([
                    'key' => $key, 'name' => $name, 'group' => 'reminders', 'description' => $description,
                    'is_enabled' => false, 'settings' => null, 'display_order' => $order,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('one_to_one_commitments');
        DB::table('feature_flags')->whereIn('key', array_keys(self::FLAGS))->delete();
    }
};
