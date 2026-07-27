<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Flag manuale "Card (etichetta)": l'admin lo spunta quando avviene
            // un evento offline con l'utente (es. consegna della card fisica).
            $table->boolean('card_label_flag')->default(false)->after('show_read_receipts');
            $table->timestamp('card_label_flagged_at')->nullable()->after('card_label_flag');
            $table->index('card_label_flag', 'users_card_label_flag_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_card_label_flag_idx');
            $table->dropColumn(['card_label_flag', 'card_label_flagged_at']);
        });
    }
};
