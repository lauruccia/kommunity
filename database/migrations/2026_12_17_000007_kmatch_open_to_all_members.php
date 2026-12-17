<?php

use Illuminate\Database\Migrations\Migration;
use App\Services\Features;
use Illuminate\Support\Facades\DB;

/**
 * K-Match aperto a tutti i membri: require_subscription = 0
 * nelle impostazioni del flag ai_matching.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('feature_flags')->where('key', 'ai_matching')->first();
        if (! $row) {
            return;
        }
        $settings = json_decode((string) $row->settings, true) ?: [];
        $settings['require_subscription'] = '0';
        DB::table('feature_flags')->where('key', 'ai_matching')->update(['settings' => json_encode($settings)]);
        Features::forget('ai_matching');
    }

    public function down(): void
    {
        // nessun ripristino automatico
    }
};
