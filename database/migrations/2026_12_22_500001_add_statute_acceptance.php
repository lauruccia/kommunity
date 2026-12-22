<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accettazione dello Statuto in registrazione e candidatura.
 *
 * In produzione: eseguire accettazione_statuto.sql in phpMyAdmin.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Copia dei testi accettati: resta anche se la pagina viene modificata
        Schema::create('statute_versions', function (Blueprint $table): void {
            $table->id();
            $table->char('hash', 64)->unique();
            $table->string('title');
            $table->longText('content');
            $table->timestamps();
        });

        foreach (['users', 'membership_applications'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->timestamp('statute_accepted_at')->nullable();
                $table->foreignId('statute_version_id')->nullable()
                    ->constrained('statute_versions')->nullOnDelete();
            });
        }

        // Bozza vuota da compilare in Admin → Sito → Pagine CMS
        DB::table('pages')->insertOrIgnore([
            'title'          => 'Statuto',
            'slug'           => 'statuto',
            'content'        => null,
            'show_in_footer' => true,
            'footer_order'   => 4,
            'is_published'   => false,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    public function down(): void
    {
        foreach (['users', 'membership_applications'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('statute_version_id');
                $table->dropColumn('statute_accepted_at');
            });
        }

        Schema::dropIfExists('statute_versions');
    }
};
