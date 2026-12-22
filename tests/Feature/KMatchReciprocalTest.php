<?php

namespace Tests\Feature;

use App\Filament\Resources\MatchComparisons\Pages\ListMatchComparisons;
use App\Filament\Resources\MemberMatchSuggestions\Pages\ListMemberMatchSuggestions;
use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\User;
use App\Services\DirectorySearch;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** K-Match, fase 2: calcolo reciproco, abbinamento equo e confronto con quello attuale. */
class KMatchReciprocalTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $prof = [];
    private int $clients;
    private int $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        foreach (['Commercialista', 'Avvocato', 'Designer', 'Fotografo'] as $name) {
            $this->prof[$name] = $this->row('professions', $name);
        }
        $this->clients = $this->row('company_interest_types', 'PMI');
        $this->city = $this->row('cities', 'Catania', ['region_id' => $this->row('regions', 'Sicilia')]);
    }

    private function row(string $table, string $name, array $extra = []): int
    {
        return DB::table($table)->insertGetId($extra + ['name' => $name, 'slug' => Str::slug($name), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function mode(string $mode, array $extra = []): void
    {
        FeatureFlag::query()->firstOrNew(['key' => 'ai_matching'])->fill(['name' => 'K-Match', 'is_enabled' => true, 'settings' => $extra + [
            'min_score' => '50', 'approvazione_admin' => '1', 'calcolo_reciproco' => $mode,
        ]])->save();
        Cache::flush();
    }

    private function member(string $name, string $profession, array $seeks = [], array $extra = [], bool $sameContext = false): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $profile = $user->memberProfile;
        $profile->forceFill($extra + [
            'is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => 'active', 'profession_id' => $this->prof[$profession], 'city_id' => $sameContext ? $this->city : null,
        ])->saveQuietly();
        $profile->professions()->sync([$this->prof[$profession]]);
        $profile->professionsOfInterest()->sync(array_map(fn ($p) => $this->prof[$p], $seeks));
        $profile->companyInterestTypes()->sync($sameContext ? [$this->clients] : []);

        return $user->fresh();
    }

    private function reciprocal(User $a, User $b): array
    {
        $kmatch = app(KMatchService::class);
        $snaps = $kmatch->snapshots($kmatch->settings());

        return app(KMatchScorer::class)->reciprocal($snaps[$a->id], $snaps[$b->id]);
    }

    public function test_score_follows_the_weaker_side_and_needs_a_professional_reason(): void
    {
        $this->mode('0');
        $anna = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $bruno = $this->member('Bruno', 'Avvocato', ['Commercialista']);
        $dora = $this->member('Dora', 'Designer', ['Avvocato']);
        $context = $this->member('Carla', 'Designer', [], [], true);
        $other = $this->member('Dino', 'Fotografo', [], [], true);

        $mutual = $this->reciprocal($anna, $bruno);
        $this->assertSame([60, [60, 60], true], [$mutual['score'], $mutual['sides'], $mutual['professional']]);

        $oneWay = $this->reciprocal($dora, $bruno);
        $this->assertSame([50, 30], $oneWay['sides']);
        $this->assertSame(36, $oneWay['score']); // 70% del lato debole + 30% del forte
        $this->assertSame($oneWay['score'], $this->reciprocal($bruno, $dora)['score']);

        // Stessa città e stessi clienti, ma nessuno cerca l'altro.
        $this->assertFalse($this->reciprocal($context, $other)['professional']);
    }

    public function test_words_in_goals_give_a_reason_to_both(): void
    {
        $this->mode('0');
        $a = $this->member('Anna', 'Commercialista', [], ['networking_goals' => 'Cerco un esperto SEO e siti web']);
        $b = $this->member('Bruno', 'Designer', [], ['services' => 'SEO, sito web']);

        $r = $this->reciprocal($a, $b);

        $this->assertTrue($r['professional']);
        $this->assertSame('goals', $r['reasons_a'][0]['key']);
        $this->assertSame('seeks_offer', $r['reasons_b'][0]['key']);
        foreach (['it', 'en'] as $locale) {
            $this->assertStringContainsString('SEO', __('kmatch.reason_seeks_offer', ['name' => 'Anna'] + $r['reasons_b'][0]['params'], $locale));
        }
    }

    public function test_everyone_gets_a_match_when_it_is_possible(): void
    {
        // Bruno e Carla sono la coppia migliore, ma così Anna e Dino resterebbero soli.
        $this->mode('1');
        $anna = $this->member('Anna', 'Commercialista', ['Avvocato'], ['networking_goals' => '']);
        $bruno = $this->member('Bruno', 'Avvocato', ['Commercialista', 'Designer'], [], true);
        $carla = $this->member('Carla', 'Designer', ['Avvocato', 'Fotografo'], [], true);
        $dino = $this->member('Dino', 'Fotografo', ['Designer']);

        app(KMatchService::class)->run();

        $pairs = MemberMatchSuggestion::query()->pending()->pluck('pair_key')->sort()->values()->all();
        $expected = [MemberMatch::pairKey($anna->id, $bruno->id), MemberMatch::pairKey($carla->id, $dino->id)];
        sort($expected);
        $this->assertSame($expected, $pairs);
    }

    public function test_who_was_skipped_comes_first_the_week_after(): void
    {
        // Tutti cercano un commercialista e ce n'è uno solo: Carla ha l'affinità più bassa.
        $this->mode('1', ['approvazione_admin' => '0']);
        $hub = $this->member('Hub', 'Commercialista', ['Avvocato', 'Designer', 'Fotografo'], [], true);
        $strong = $this->member('Bruno', 'Avvocato', ['Commercialista'], [], true);
        $kmatch = app(KMatchService::class);
        $kmatch->run();
        $this->assertSame($strong->id, MemberMatch::query()->where('user_id', $hub->id)->sole()->matched_user_id);

        $this->travel(7)->days();
        $weak = $this->member('Carla', 'Designer', ['Commercialista']);
        $recent = $this->member('Dino', 'Fotografo', ['Commercialista'], [], true);
        // Dino ha già avuto un match (con Bruno) più di recente, Carla mai.
        $kmatch->createPair($recent->id, $strong->id, ['score' => 60, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []]);
        $this->travel(7)->days();
        $kmatch->run();

        $this->assertTrue(MemberMatch::query()->where('user_id', $weak->id)->where('matched_user_id', $hub->id)->exists());
        $this->assertFalse(MemberMatch::query()->where('user_id', $recent->id)->where('matched_user_id', $hub->id)->exists());
    }

    public function test_replacement_and_no_professional_reason_in_reciprocal_mode(): void
    {
        $this->mode('1', ['approvazione_admin' => '0', 'min_score' => '20']);
        $a = $this->member('Anna', 'Commercialista', ['Avvocato', 'Designer'], [], true);
        $this->member('Bruno', 'Avvocato', ['Commercialista'], [], true);
        $kmatch = app(KMatchService::class);
        $kmatch->run();
        $this->member('Dino', 'Fotografo', [], [], true); // stesso contesto, nessun motivo professionale
        $dora = $this->member('Dora', 'Designer', ['Commercialista']);

        $kmatch->run($a->id, respectFrequency: false);

        $this->assertSame([$dora->id], MemberMatch::query()->where('user_id', $a->id)->latest('id')->limit(1)->pluck('matched_user_id')->all());
        $this->assertSame(4, MemberMatch::query()->count());
    }

    public function test_comparison_runs_beside_the_current_engine_without_sending_anything(): void
    {
        // Il calcolo attuale si ferma a 42-45 punti, il reciproco li abbina.
        $a = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $b = $this->member('Bruno', 'Avvocato', ['Commercialista']);
        $c = $this->member('Carla', 'Designer', ['Fotografo'], [], true);
        $d = $this->member('Dino', 'Fotografo', ['Designer'], [], true);

        $this->mode('0');
        $kmatch = app(KMatchService::class);
        $before = app(KMatchScorer::class)->score(...array_values(array_intersect_key($kmatch->snapshots($kmatch->settings()), [$a->id => 1, $b->id => 1])));

        $this->mode('confronto');
        $this->app->forgetInstance(KMatchService::class);
        $kmatch = app(KMatchService::class);
        $run = $kmatch->run();

        // Le coppie da approvare sono solo quelle del calcolo attuale.
        $current = MemberMatchSuggestion::query()->pending()->sole();
        $this->assertSame(MemberMatch::pairKey($c->id, $d->id), $current->pair_key);
        $this->assertTrue($current->result['confronto']['selected']);
        $this->assertStringContainsString('calcolo attuale 2 persone abbinate, calcolo reciproco 4, coppie uguali 1', $run->notes);

        $trial = MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->sole();
        $this->assertSame(MemberMatch::pairKey($a->id, $b->id), $trial->pair_key);
        $this->assertNull($kmatch->approveSuggestion($trial, null)); // una prova non si può inviare
        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertNothingSent();

        // Le percentuali che vedono i membri restano quelle di prima.
        $snaps = $kmatch->snapshots($kmatch->settings());
        $this->assertSame($before['score'], app(KMatchScorer::class)->score($snaps[$a->id], $snaps[$b->id])['score']);

        // Un secondo giro nella stessa settimana non duplica le prove.
        $kmatch->run();
        $this->assertSame(1, MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->count());

        // Giudizi e statistiche in admin.
        \Spatie\Permission\Models\Role::findOrCreate('super-admin');
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('super-admin');
        Livewire::actingAs($admin)->test(ListMemberMatchSuggestions::class)->assertCanSeeTableRecords([$current])->assertCanNotSeeTableRecords([$trial]);
        $kmatch->approveSuggestion($current, $admin->id);
        Livewire::actingAs($admin)->test(ListMatchComparisons::class)
            ->assertCanSeeTableRecords([$trial])
            ->callTableAction('bad', $trial, ['reason' => 'not_relevant'])
            ->assertHasNoTableActionErrors()
            ->assertSee('calcolo attuale 100% (1 su 1)')->assertSee('calcolo reciproco 50% (1 su 2)');

        // La coppia bocciata non torna più.
        $this->travel(8)->days();
        $kmatch->run();
        $this->assertSame(0, MemberMatchSuggestion::query()->where('status', MemberMatchSuggestion::TRIAL)->count());
    }

    public function test_only_admins_see_the_comparison_page(): void
    {
        $this->mode('confronto');
        $this->assertNotContains($this->actingAs($this->member('Mario', 'Designer'))->get('/admin/match-comparisons')->status(), [200, 500]);
    }

    public function test_directory_uses_the_reciprocal_percentage_only_when_it_is_on(): void
    {
        $a = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $b = $this->member('Bruno', 'Avvocato', ['Commercialista']);
        $score = function (string $mode) use ($a, $b): int {
            $this->mode($mode);
            $this->app->forgetInstance(KMatchScorer::class);

            return DirectorySearch::affinity($a->id, [$b->memberProfile->id])[$b->memberProfile->id];
        };

        $this->assertSame($score('0'), $score('confronto'));
        $this->assertSame(60, $score('1'));
    }
}
