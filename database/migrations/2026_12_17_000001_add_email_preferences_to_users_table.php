<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Preferenze email per categoria: {"matches": false, ...}.
            // NULL o categoria assente = email attiva.
            $table->json('email_preferences')->nullable()->after('card_label_flagged_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('email_preferences');
        });
    }
};
