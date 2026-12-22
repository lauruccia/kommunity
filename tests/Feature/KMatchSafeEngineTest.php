<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\User;
use App\Notifications\KMatchProposedNotification;
use App\Services\Features;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * K-Match, fase 1 "motore sicuro" (dicembre 2026): storico senza la colonna sector_id,
 * ricontrollo all'approvazione, un match a testa per lunedì, calcolo migliorato,
 * prova riservata ad admin e volontari.
 */
class KMatchSafeEngineTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $prof = [];
    private int $clients;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->settings();
        foreach (['Commercialista', 'Avvocato', 'Designer', 'Fotografo', 'Coach'] as $name) {
            $this->prof[$name] = $this->row('professions', $name);
        }
        $this->clients = $this->row('company_interest_types', 'PMI');
    }

    private function row(string $table, string $name): int
    {
        return DB::table($table)->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function settings(array $extra = [], bool $on = true): void
    {
        $flag = FeatureFlag::query()->firstOrNew(['key' => 'ai_matching']);
        $flag->fill(['name' => 'K-Match', 'is_enabled' => $on, 'settings' => $extra + ['min_score' => '20', 'per_run' => '1', 'max_open' => '3']])->save();
        Cache::flush();
    }

    private function member(string $name, string $profession, array $seeks = [], array $extra = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $profile = $user->memberProfile;
        $profile->forceFill($extra + [
            'is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => 'active', 'profession_id' => $this->prof[$profession],
        ])->saveQuietly();
        $profile->professions()->sync([$this->prof[$profession]]);
        $profile->professionsOfInterest()->sync(array_map(fn ($p) => $this->prof[$p], $seeks));
        $profile->companyInterestTypes()->sync([$this->clients]);

        return $user->fresh();
    }

    private function matchCount(User $u): int
    {
        return MemberMatch::query()->where('user_id', $u->id)->count();
    }

    public function test_history_never_reads_the_dropped_sector_column(): void
    {
        Notification::fake();
        $a = $this->member('Anna', 'Commercialista', ['Avvocato', 'Designer']);
        $this->member('Bruno', 'Avvocato', ['Commercialista']);
        $kmatch = app(KMatchService::class);
        $kmatch->run();
        $this->member('Dora', 'Designer', ['Commercialista']);

        // SQLite accetta in silenzio una colonna inesistente, MySQL no: si guardano le query.
        DB::enableQueryLog();
        $kmatch->decline(MemberMatch::query()->where('user_id', $a->id)->sole(), 'other');
        $kmatch->run(respectFrequency: false);
        $sql = implode("\n", array_column(DB::getQueryLog(), 'query'));

        $this->assertStringNotContainsString('sector_id', $sql);
        $this->assertSame(2, $this->matchCount($a));
    }

    public function test_nobody_gets_more_matches_than_asked_on_the_same_monday(): void
    {
        Notification::fake();
        $hub = $this->member('Hub', 'Commercialista', ['Avvocato', 'Designer', 'Fotografo', 'Coach']);
        $others = collect(['Avvocato', 'Designer', 'Fotografo', 'Coach'])->map(fn ($p) => $this->member($p, $p, ['Commercialista']));

        app(KMatchService::class)->run();

        $this->assertSame(1, $this->matchCount($hub));
        $others->each(fn (User $u) => $this->assertLessThanOrEqual(1, $this->matchCount($u)));
    }

    public function test_monthly_member_is_not_picked_before_time(): void
    {
        Notification::fake();
        $monthly = $this->member('Mia', 'Commercialista', ['Avvocato', 'Designer'], ['match_frequency' => 'monthly']);
        $this->member('Bruno', 'Avvocato', ['Commercialista']);
        app(KMatchService::class)->run();
        $this->assertSame(1, $this->matchCount($monthly));

        $this->travel(7)->days();
        $dora = $this->member('Dora', 'Designer', ['Commercialista']);
        app(KMatchService::class)->run();
        $this->assertSame(1, $this->matchCount($monthly));

        $this->travel(21)->days();
        MemberMatch::query()->where('user_id', $dora->id)->delete();
        MemberMatch::query()->where('matched_user_id', $dora->id)->delete();
        app(KMatchService::class)->run();
        $this->assertSame(2, $this->matchCount($monthly));
    }

    public function test_approval_is_cancelled_when_someone_is_no_longer_available(): void
    {
        Notification::fake();
        $this->settings(['approvazione_admin' => '1']);
        $a = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $b = $this->member('Bruno', 'Avvocato', ['Commercialista']);
        $kmatch = app(KMatchService::class);
        $kmatch->run();
        $suggestion = MemberMatchSuggestion::query()->sole();
        $b->memberProfile->update(['match_enabled' => false]);

        $this->assertNull($kmatch->approveSuggestion($suggestion, null));

        $this->assertSame(MemberMatchSuggestion::CANCELLED, $suggestion->fresh()->status);
        $this->assertStringContainsString('Bruno ha disattivato K-Match', $suggestion->fresh()->admin_note);
        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertNothingSent();

        // Se torna disponibile la coppia può essere riproposta, e due approvazioni inviano una volta sola.
        $b->memberProfile->update(['match_enabled' => true]);
        $kmatch->run();
        $again = MemberMatchSuggestion::query()->pending()->sole();
        $copy = MemberMatchSuggestion::query()->find($again->id);
        $this->assertNotNull($kmatch->approveSuggestion($again, null));
        $this->assertNull($kmatch->approveSuggestion($copy, null));
        Notification::assertSentToTimes($a, KMatchProposedNotification::class, 1);
        $this->assertSame(MemberMatchSuggestion::APPROVED, $again->fresh()->status);
    }

    public function test_improved_words_know_acronyms_and_plurals(): void
    {
        $s = app(KMatchScorer::class)->withImproved(true);

        $this->assertSame(['SEO', 'siti'], $s->sharedWords('Cerco esperto SEO e siti', 'Mi occupo di seo e di un sito'));
        $this->assertSame(['fotografo'], $s->sharedWords('un fotografo', 'servizi per fotografi'));
        $this->assertSame(['turistiche'], $s->sharedWords('strutture turistiche', 'settore turistico'));
        $this->assertSame(['AI', 'HR'], $s->sharedWords('AI e HR', 'Consulenza HR e AI per aziende'));
        $this->assertSame([], $s->sharedWords('Soluzioni AI', 'Offro servizi ai clienti'));
        $this->assertSame([], $s->sharedWords('Soluzioni AI', 'SERVIZI AI CLIENTI'));
        $this->assertSame([], $s->sharedWords('Cerco nuove collaborazioni', 'Nuova collaborazione professionale'));
        // Calcolo di prima: invariato.
        $this->assertSame([], $s->withImproved(false)->sharedWords('SEO, un fotografo', 'seo, fotografi'));
    }

    public function test_mutual_search_passes_the_standard_threshold_only_with_the_improved_engine(): void
    {
        Notification::fake();
        $a = $this->member('Anna', 'Commercialista', ['Avvocato']);
        $b = $this->member('Bruno', 'Avvocato', ['Commercialista']);
        foreach ([$a, $b] as $u) {
            $u->memberProfile->companyInterestTypes()->sync([]);
        }

        $this->settings(['min_score' => '50']);
        app(KMatchService::class)->run();
        $this->assertSame(0, MemberMatch::query()->count());

        $this->settings(['min_score' => '50', 'calcolo_migliorato' => '1']);
        app(KMatchService::class)->run();
        $match = MemberMatch::query()->where('user_id', $a->id)->sole();
        $this->assertSame(KMatchScorer::MUTUAL_BONUS, $match->breakdown['mutual']);
        $this->assertGreaterThanOrEqual(50, $match->score);
    }

    public function test_shared_category_gives_full_sector_points_only_when_improved(): void
    {
        $category = $this->row('categories', 'Edilizia');
        $a = $this->member('Anna', 'Commercialista');
        $b = $this->member('Bruno', 'Avvocato');
        $a->memberProfile->categories()->sync([$category]);
        $b->memberProfile->categories()->sync([$category]);
        $kmatch = app(KMatchService::class);
        $snaps = $kmatch->snapshots($kmatch->settings());
        $scorer = app(KMatchScorer::class);

        $this->assertSame(5, $scorer->withImproved(false)->score($snaps[$a->id], $snaps[$b->id])['breakdown']['sector']);
        $new = $scorer->withImproved(true)->score($snaps[$a->id], $snaps[$b->id]);
        $this->assertSame(10, $new['breakdown']['sector']);
        $this->assertContains(['key' => 'same_sector', 'params' => ['sector' => 'Edilizia']], $new['reasons_a']);
    }

    public function test_feature_can_be_limited_to_admins_and_volunteers(): void
    {
        Notification::fake();
        $admin = $this->member('Ada', 'Commercialista', ['Avvocato', 'Designer']);
        \Spatie\Permission\Models\Role::findOrCreate('admin-community');
        $admin->assignRole('admin-community');
        $volunteer = $this->member('Vito', 'Avvocato', ['Commercialista']);
        $member = $this->member('Mario', 'Designer', ['Commercialista']);

        // Di default è per tutti.
        $this->assertTrue(Features::allows('ai_matching', $member));
        $this->assertNull(Features::audienceUserIds('ai_matching'));

        $this->settings(['pubblico' => 'volontari', 'volontari' => strtoupper($volunteer->email) . ', altro@example.test']);
        $this->assertEqualsCanonicalizing([$admin->id, $volunteer->id], Features::audienceUserIds('ai_matching'));
        $this->assertTrue(KMatchService::enabled($volunteer));
        $this->assertFalse(KMatchService::enabled($member));
        $this->assertFalse(Features::enabled('ai_matching')); // nessun utente collegato
        app(KMatchService::class)->run();
        $this->assertSame([1, 1, 0], [$this->matchCount($admin), $this->matchCount($volunteer), $this->matchCount($member)]);
        $this->actingAs($member)->get(route('kmatch.discover'))->assertNotFound();
        $this->actingAs($volunteer)->get(route('kmatch.discover'))->assertOk();

        // Valore scritto male: resta riservata agli admin.
        $this->settings(['pubblico' => 'volontri', 'volontari' => $volunteer->email]);
        $this->assertFalse(Features::allows('ai_matching', $volunteer));
        $this->assertTrue(Features::allows('ai_matching', $admin));
    }

    public function test_admin_page_tells_why_a_match_was_not_sent(): void
    {
        Notification::fake();
        $this->settings(['approvazione_admin' => '1']);
        \Spatie\Permission\Models\Role::findOrCreate('super-admin');
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('super-admin');
        $people = collect(['Anna' => 'Commercialista', 'Bruno' => 'Avvocato', 'Carla' => 'Designer', 'Dino' => 'Fotografo'])
            ->map(fn ($p, $name) => $this->member($name, $p))->values();
        $result = ['score' => 60, 'breakdown' => [], 'reasons_a' => [], 'reasons_b' => []];
        $kmatch = app(KMatchService::class);
        $first = $kmatch->createSuggestion($people[0]->id, $people[1]->id, $result);
        $second = $kmatch->createSuggestion($people[0]->id, $people[2]->id, $result);
        $third = $kmatch->createSuggestion($people[2]->id, $people[3]->id, $result);
        $people[0]->memberProfile->update(['match_enabled' => false]);

        $page = \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Resources\MemberMatchSuggestions\Pages\ListMemberMatchSuggestions::class);
        $page->callTableAction('approve', $first, ['note' => null])->assertNotified('Match annullato, nessuno ha ricevuto nulla.');
        $page->callTableBulkAction('approveSelected', [$second, $third])->assertNotified('Approvati e inviati: 1. Annullati: 1.');

        $this->assertSame(['cancelled', 'cancelled', 'approved'], MemberMatchSuggestion::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(2, MemberMatch::query()->count());
    }
}
