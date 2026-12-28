<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Il servizio K-Match si chiama K-Meet: aggiorna i testi salvati (interruttori e notifiche già ricevute). */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename(['K-Matches' => 'K-Meets', 'K-Match' => 'K-Meet']);
    }

    public function down(): void
    {
        $this->rename(['K-Meets' => 'K-Matches', 'K-Meet' => 'K-Match']);
    }

    /** @param array<string,string> $names */
    private function rename(array $names): void
    {
        foreach ([['feature_flags', 'name'], ['feature_flags', 'description'], ['notifications', 'data']] as [$table, $column]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($names as $from => $to) {
                DB::table($table)->where($column, 'like', "%{$from}%")
                    ->update([$column => DB::raw("REPLACE({$column}, '{$from}', '{$to}')")]);
            }
        }
    }
};
