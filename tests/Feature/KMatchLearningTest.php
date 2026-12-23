<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\User;
use App\Services\KMatch\KMatchLearning;
use App\Services\KMatch\KMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** K-Match impara da voti, rifiuti e scarti (ai_matching › impara_dai_voti). */
class KMatchLearningTest extends TestCase
{
    use RefreshDatabase;

    private array $prof = [];

    private int $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        foreach (['Commercialista', 'Avvocato', 'Studio legale', 'Fotografo'] as $name) {
            $this->prof[$name] = DB::table('professions')->insertGetId(['name' => $name, 'slug' => str($name)->slug(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $region = DB::table('regions')->insertGetId(['name' => 'Lombardia', 'slug' => 'lombardia', 'created_at' => now(), 'updated_at' => now()]);
        $this->city = DB::table('cities')->insertGetId(['name' => 'Milano', 'slug' => 'milano', 'region_id' => $region, 'created_at' => now(), 'updated_at' => now()]);
        $this->settings();
    }

    private function settings(array $extra = [], bool $learn = true): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => 'ai_matching'], ['name' => 'K-Match', 'is_enabled' => true,
            'settings' => array_merge(['min_score' => '10'], $learn ? ['impara_dai_voti' => '1'] : [], $extra)]);
        Cache::flush();
    }

    private function member(string $name, string $profession, array $seeks = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill(['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => 'active', 'profession_id' => $this->prof[$profession], 'city_id' => $this->city])->saveQuietly();
        $user->memberProfile->professions()->sync([$this->prof[$profession]]);
        $user->memberProfile->professionsOfInterest()->sync(array_map(fn ($p) => $this->prof[$p], $seeks));

        return $user->fresh();
    }

    /** $user ha già avuto un match con $other, finito così. */
    private function past(User $user, User $other, array $attrs): void
    {
        MemberMatch::query()->create(array_merge(['user_id' => $user->id, 'matched_user_id' => $other->id,
            'pair_key' => MemberMatch::pairKey($user->id, $other->id), 'score' => 50, 'status' => 'completed', 'source' => 'auto'], $attrs));
    }

    private function snaps(): array
    {
        $service = app(KMatchService::class);

        return $service->snapshots($service->settings(), ignoreEligibility: true);
    }

    private function delta(User $a, User $b): int
    {
        $s = $this->snaps();

        return KMatchLearning::load()->adjust($s[$a->id], $s[$b->id], ['score' => 50, 'breakdown' => []])['score'] - 50;
    }

    public function test_competitor_answer_stops_that_profession_only_when_on(): void
    {
        $anna = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $old = $this->member('Vecchio', 'Avvocato');
        $new = $this->member('Nuovo', 'Avvocato');
        $old->memberProfile->forceFill(['match_enabled' => false])->saveQuietly();
        $this->past($anna, $old, ['status' => 'declined', 'decline_reason' => 'competitor']);

        $this->assertSame(0, app(KMatchService::class)->run($anna->id, respectFrequency: false)->pairs_created);
        $this->assertSame([], app(KMatchService::class)->discover($anna->id));

        $this->settings(learn: false);
        $this->assertSame(1, app(KMatchService::class)->run($anna->id, respectFrequency: false)->pairs_created);
        $this->assertDatabaseHas('member_matches', ['user_id' => $anna->id, 'matched_user_id' => $new->id]);
    }

    public function test_reciprocal_engine_respects_the_block(): void
    {
        $this->settings(['calcolo_reciproco' => '1']);
        $anna = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $old = $this->member('Vecchio', 'Avvocato');
        $this->member('Nuovo', 'Avvocato', ['Commercialista']);
        $old->memberProfile->forceFill(['match_enabled' => false])->saveQuietly();
        $this->past($anna, $old, ['status' => 'declined', 'decline_reason' => 'competitor']);
        $this->assertSame(0, app(KMatchService::class)->run()->pairs_created);
    }

    public function test_votes_move_points_for_the_profession_and_its_field(): void
    {
        $anna = $this->member('Anna', 'Commercialista');
        [$l1, $l2, $l3, $firm, $photo] = [$this->member('L1', 'Avvocato'), $this->member('L2', 'Avvocato'), $this->member('L3', 'Avvocato'),
            $this->member('Studio', 'Studio legale'), $this->member('Foto', 'Fotografo')];

        $this->past($anna, $l1, ['feedback_rating' => 5]);
        $this->assertSame(5, $this->delta($anna, $l2));
        $this->assertSame(5, $this->delta($l2, $anna));
        $this->assertSame(2, $this->delta($anna, $firm));
        $this->assertSame(0, $this->delta($anna, $photo));

        $this->past($anna, $l2, ['feedback_rating' => 2]);
        $this->past($anna, $l3, ['status' => 'declined', 'decline_reason' => 'not_relevant']);
        $this->assertSame(-11, $this->delta($anna, $l1));

        // Rifiuti che non parlano della professione, e segnali di oltre un anno fa, non contano
        MemberMatch::query()->delete();
        $this->past($anna, $l1, ['status' => 'declined', 'decline_reason' => 'no_time']);
        $this->past($anna, $l2, ['feedback_rating' => 1]);
        DB::table('member_matches')->where('matched_user_id', $l2->id)->update(['updated_at' => now()->subDays(400)]);
        $this->assertSame(0, $this->delta($anna, $l3));
    }

    public function test_three_members_make_a_general_rule_two_do_not(): void
    {
        $lawyer = $this->member('Avv', 'Avvocato');
        $people = [$this->member('C1', 'Commercialista'), $this->member('C2', 'Commercialista'), $this->member('C3', 'Commercialista')];
        $fresh = $this->member('C4', 'Commercialista');
        $blocked = function () use ($fresh, $lawyer): bool {
            $s = $this->snaps();

            return KMatchLearning::load()->blocks($s[$fresh->id], $s[$lawyer->id]);
        };

        foreach (array_slice($people, 0, 2) as $p) {
            $this->past($p, $lawyer, ['status' => 'declined', 'decline_reason' => 'competitor']);
        }
        $this->assertFalse($blocked());
        $this->past($people[2], $lawyer, ['status' => 'declined', 'decline_reason' => 'competitor']);
        $this->assertTrue($blocked());
    }

    public function test_team_rejection_blocks_the_professions_until_readmitted(): void
    {
        [$a, $b] = [$this->member('A', 'Commercialista'), $this->member('B', 'Avvocato')];
        [$c, $d] = [$this->member('C', 'Commercialista'), $this->member('D', 'Avvocato')];
        MemberMatchSuggestion::query()->create(['user_a_id' => $a->id, 'user_b_id' => $b->id, 'pair_key' => MemberMatch::pairKey($a->id, $b->id),
            'score' => 50, 'result' => [], 'source' => 'auto', 'status' => 'rejected', 'reject_reason' => 'competitors']);

        $s = $this->snaps();
        $this->assertTrue(KMatchLearning::load()->blocks($s[$c->id], $s[$d->id]));
        $labels = KMatchLearning::load()->blockedLabels();
        $this->assertStringContainsString('Avvocato', reset($labels));

        KMatchLearning::readmit(array_keys($labels));
        $this->assertFalse(KMatchLearning::load()->blocks($s[$c->id], $s[$d->id]));
        $this->assertSame([], KMatchLearning::load()->blockedLabels());
        $this->assertSame('10', FeatureFlag::query()->where('key', 'ai_matching')->first()->settings['min_score']);
    }
}
