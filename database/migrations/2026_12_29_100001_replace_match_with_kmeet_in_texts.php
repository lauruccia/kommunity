<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Anche la parola "match" da sola diventa K-Meet nei testi salvati: interruttori, notifiche, incontro del mese. */
return new class extends Migration
{
    public function up(): void
    {
        $flags = [
            'K-Matches' => 'K-Meets',
            'K-Match' => 'K-Meet',
            'K-Meet: il tuo prossimo match' => 'K-Meet: quando arriva il prossimo',
            '(match automatici)' => '(proposte automatiche)',
            'Match K-Meet' => 'K-Meet',
            ' match K-Meet' => ' K-Meet',
            ' match' => ' K-Meet',
        ];
        DB::table('feature_flags')->where(fn ($q) => $q->where('key', 'ai_matching')->orWhere('key', 'like', 'kmatch%'))
            ->update(['name' => $this->replace('name', $flags), 'description' => $this->replace('description', $flags)]);

        DB::table('notifications')
            ->where(fn ($q) => $q
                // Le richieste di aiuto contengono testo scritto dai membri: non si toccano
                ->where(fn ($k) => $k->where('type', 'like', '%KMatch%')->where('type', 'not like', '%KMatchHelp%'))
                ->orWhere(fn ($a) => $a->where('type', 'like', '%ActivityNotification')
                    ->where(fn ($t) => $t->where('data', 'like', '%Match da approvare%')->orWhere('data', 'like', '%Matches to approve%'))))
            ->update(['data' => $this->replace('data', [
            'K-Matches' => 'K-Meets',
            'K-Match' => 'K-Meet',
            'Match K-Meet' => 'K-Meet',
            ' match K-Meet' => ' K-Meet',
            'K-Meet matches' => 'K-Meets',
            'Match da approvare' => 'K-Meet da approvare',
            'Matches to approve' => 'K-Meets to approve',
            ' matched ' => ' introduced ',
            ' matches' => ' K-Meets',
            ' match' => ' K-Meet',
        ])]);

        DB::table('events')->where('description', 'like', '%allenarci sui match%')
            ->update(['description' => $this->replace('description', [
            'allenarci sui match' => 'allenarci a presentare le persone giuste',
            'practise finding matches' => 'practise introducing the right people',
        ])]);
    }

    public function down(): void
    {
        // Solo testi: non serve tornare indietro.
    }

    /** @param array<string,string> $words */
    private function replace(string $column, array $words): \Illuminate\Contracts\Database\Query\Expression
    {
        $sql = $column;
        foreach ($words as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }

        return DB::raw($sql);
    }
};
