<?php

namespace Tests\Unit;

use App\Services\KMatch\KMatchScorer;
use Tests\TestCase;

/**
 * Ricalibrazione dell'affinità (dicembre 2026): le percentuali erano gonfiate da
 * punti dati a tutti (territorio), da una sola tipologia di cliente in comune che
 * valeva come tutte, e da parole generiche dei profili ("nuovi", "progetti"...).
 */
class KMatchScorerCalibrationTest extends TestCase
{
    private function snap(array $o = []): array
    {
        return array_merge([
            'interest_ids' => [], 'profession_ids' => [], 'profession_names' => [],
            'client_type_ids' => [], 'client_type_names' => [],
            'city_id' => null, 'city_name' => null, 'region_id' => null, 'region_name' => null,
            'sector_id' => null, 'sector_name' => null, 'category_ids' => [],
            'goals' => '', 'offer' => '', 'completeness' => 0.0, 'active_recently' => false,
            'completed_one_to_ones' => 0, 'avg_rating' => null, 'no_response_penalties' => 0,
        ], $o);
    }

    public function test_nothing_in_common_scores_zero(): void
    {
        $r = app(KMatchScorer::class)->score($this->snap(['region_id' => 1]), $this->snap(['region_id' => 2]));

        $this->assertSame(0, $r['breakdown']['territory']);
        $this->assertSame(0, $r['score']);
    }

    public function test_one_shared_client_type_out_of_many_is_not_full_marks(): void
    {
        $scorer = app(KMatchScorer::class);

        $one = $scorer->score($this->snap(['client_type_ids' => [1, 2, 3]]), $this->snap(['client_type_ids' => [1, 4, 5]]));
        $all = $scorer->score($this->snap(['client_type_ids' => [1, 2]]), $this->snap(['client_type_ids' => [1, 2]]));

        $this->assertSame(4, $one['breakdown']['clients']);
        $this->assertSame(20, $all['breakdown']['clients']);
    }

    public function test_generic_profile_words_do_not_count_as_shared_goals(): void
    {
        $scorer = app(KMatchScorer::class);
        $a = $this->snap(['goals' => 'Cerco nuovi contatti e collaborazioni con professionisti per progetti di sviluppo business']);
        $b = $this->snap(['offer' => 'Nuovi progetti di sviluppo business per professionisti e imprese, collaborazioni e contatti']);

        $this->assertSame(0, $scorer->score($a, $b)['breakdown']['goals']);

        $b['offer'] .= ' Campagne di marketing e fotografia';
        $a['goals'] .= ' nel marketing';
        $this->assertSame(3, $scorer->score($a, $b)['breakdown']['goals']);
    }

    public function test_admin_weights_change_the_balance_and_total_stays_out_of_100(): void
    {
        $a = $this->snap(['interest_ids' => [7], 'city_id' => 1, 'city_name' => 'Roma']);
        $b = $this->snap(['profession_ids' => [7], 'profession_names' => [7 => 'Avvocato'], 'city_id' => 1, 'city_name' => 'Roma']);
        $scorer = app(KMatchScorer::class);

        // Default: professione a senso unico 25 + stessa città 15.
        $this->assertSame(40, $scorer->withWeights([])->score($a, $b)['score']);

        // Territorio ignorato: resta solo la professione, sul nuovo totale (85).
        $noArea = $scorer->withWeights(['territory' => 0])->score($a, $b);
        $this->assertSame(0, $noArea['breakdown']['territory']);
        $this->assertSame(29, $noArea['score']); // 25/35 × 35/85
        $this->assertNotContains('same_city', array_column($noArea['reasons_a'], 'key'));

        // Territorio pesato il doppio (30 invece di 15, totale 115).
        $this->assertSame(48, $scorer->withWeights(['territory' => 30])->score($a, $b)['score']); // 22 + 26
    }

    public function test_territory_counts_town_province_region_and_area(): void
    {
        $scorer = app(KMatchScorer::class)->withWeights([]);
        $roma = $this->snap(['city_id' => 1, 'city_name' => 'Roma', 'province_id' => 10, 'province_name' => 'Roma', 'region_id' => 100, 'region_name' => 'Lazio', 'area' => 'centro']);
        $pomezia = $this->snap(['city_id' => 2, 'province_id' => 10, 'region_id' => 100, 'area' => 'centro']);
        $latina = $this->snap(['city_id' => 3, 'province_id' => 11, 'region_id' => 100, 'area' => 'centro']);
        $perugia = $this->snap(['city_id' => 4, 'province_id' => 12, 'region_id' => 101, 'area' => 'centro']);
        $milano = $this->snap(['city_id' => 5, 'province_id' => 13, 'region_id' => 102, 'area' => 'nord']);

        $this->assertSame(15, $scorer->score($roma, $roma)['breakdown']['territory']);
        $this->assertSame(12, $scorer->score($roma, $pomezia)['breakdown']['territory']);
        $this->assertContains('same_province', array_column($scorer->score($roma, $pomezia)['reasons_a'], 'key'));
        $this->assertSame(9, $scorer->score($roma, $latina)['breakdown']['territory']);
        $this->assertSame(4, $scorer->score($roma, $perugia)['breakdown']['territory']);
        $this->assertSame(0, $scorer->score($roma, $milano)['breakdown']['territory']);
    }

    public function test_area_of_region(): void
    {
        $this->assertSame('nord', KMatchScorer::areaOf('valle-daosta'));
        $this->assertSame('nord', KMatchScorer::areaOf('trentino-alto-adige'));
        $this->assertSame('centro', KMatchScorer::areaOf('lazio'));
        $this->assertSame('sud', KMatchScorer::areaOf('sardegna'));
        $this->assertNull(KMatchScorer::areaOf(null));
    }
}
