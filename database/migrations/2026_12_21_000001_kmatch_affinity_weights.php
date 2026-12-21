<?php

use App\Services\Features;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pesi dell'affinità K-Match modificabili da Admin › Feature flags › ai_matching.
 * Aggiunge le chiavi con i valori di default (solo se mancano), così sono visibili
 * e modificabili nell'admin. Senza queste chiavi il codice usa comunque i default.
 */
return new class extends Migration
{
    private const DEFAULTS = [
        'peso_professione'  => '35',
        'peso_clienti'      => '20',
        'peso_territorio'   => '15',
        'peso_settore'      => '10',
        'peso_obiettivi'    => '10',
        'peso_affidabilita' => '10',
    ];

    public function up(): void
    {
        $row = DB::table('feature_flags')->where('key', 'ai_matching')->first();
        if (! $row) {
            return;
        }
        $settings = json_decode((string) $row->settings, true) ?: [];
        $settings += self::DEFAULTS;
        DB::table('feature_flags')->where('key', 'ai_matching')->update(['settings' => json_encode($settings)]);
        Features::forget('ai_matching');
    }

    public function down(): void
    {
        // nessun ripristino automatico
    }
};
