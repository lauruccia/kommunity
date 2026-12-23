<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\User;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\ProfileTopics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** K-Match legge i testi del profilo a regole (ai_matching › leggi_profili = 1). */
class KMatchProfileReadingTest extends TestCase
{
    use RefreshDatabase;

    private function flag(array $settings): void
    {
        FeatureFlag::query()->firstOrNew(['key' => 'ai_matching'])->fill(['name' => 'K-Match', 'is_enabled' => true, 'settings' => $settings])->save();
        Cache::flush();
        app()->forgetInstance(KMatchScorer::class);
    }

    private function profession(string $name): int
    {
        return DB::table('professions')->where('name', $name)->value('id')
            ?? DB::table('professions')->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function member(string $name, string $profession, array $texts = [], array $seeks = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill($texts + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => 'active', 'profession_id' => $this->profession($profession)])->saveQuietly();
        $user->memberProfile->professions()->sync([$this->profession($profession)]);
        $user->memberProfile->professionsOfInterest()->sync(array_map(fn ($p) => $this->profession($p), $seeks));

        return $user;
    }

    /** @return array{0:array,1:array} calcolo attuale e reciproco */
    private function pair(User $a, User $b): array
    {
        $kmatch = app(KMatchService::class);
        $s = $kmatch->snapshots($kmatch->settings());
        $scorer = app()->make(KMatchScorer::class);

        return [$scorer->classic($s[$a->id], $s[$b->id]), $scorer->reciprocal($s[$a->id], $s[$b->id])];
    }

    public function test_bio_tells_apart_what_one_does_and_who_one_wants_to_meet(): void
    {
        $t = new ProfileTopics();
        [$offers, $wants] = $t->split('<p>Mi occupo di marketing per strutture turistiche. Collaboro con fotografi, tipografie e agenzie web.</p>');

        $this->assertSame(['marketing'], array_keys($t->in($offers)));
        $this->assertEqualsCanonicalizing(['turismo', 'foto_video', 'stampa', 'informatica'], array_keys($t->in($wants)));
        $this->assertSame([], $t->in('Costruzione di relazioni, legami e fiducia: non cerco altro'));
        $this->assertSame(['finanza'], array_keys($t->in('consulenti del credito')));
        $this->assertSame([], $t->in($t->split('Non cerco avvocati')[1]));
    }

    public function test_different_words_in_the_bio_make_a_match_only_when_it_is_on(): void
    {
        $a = $this->member('Anna', 'Ufficio stile', ['bio' => 'Seguo clienti privati. Cerco chi ristruttura appartamenti.']);
        $b = $this->member('Bruno', 'Impresa edile');

        $this->flag([]);
        [$classic, $reciprocal] = $this->pair($a, $b);
        $this->assertSame(0, $classic['breakdown']['goals']);
        $this->assertFalse($reciprocal['professional']);

        $this->flag(['leggi_profili' => '1']);
        [$classic, $reciprocal] = $this->pair($a, $b);
        $this->assertSame(7, $classic['breakdown']['goals']);
        $this->assertTrue($reciprocal['professional']);
        $this->assertSame(['key' => 'goals', 'params' => ['words' => 'ristruttura']], $reciprocal['reasons_a'][0]);
    }

    public function test_complementary_and_near_professions_count_less_than_the_one_sought(): void
    {
        $this->flag(['leggi_profili' => '1']);
        $sought = $this->member('Sara', 'Impresa edile');
        $near = $this->member('Nino', 'Ristrutturazioni');
        $seeker = $this->member('Aldo', 'Architetto', [], ['Impresa edile']);
        $architect = $this->member('Carla', 'Architetto');
        $baker = $this->member('Dino', 'Pasticcere');

        $scores = array_map(fn (array $p) => $this->pair(...$p)[1]['score'], [[$seeker, $sought], [$seeker, $near], [$architect, $sought]]);
        $this->assertGreaterThan($scores[1], $scores[0]);
        $this->assertGreaterThan($scores[2], $scores[1]);
        $this->assertGreaterThan(0, $scores[2]);

        [$classic, $reciprocal] = $this->pair($architect, $sought);
        $this->assertSame(12, $classic['breakdown']['profession']);
        $this->assertSame(['key' => 'complementary', 'params' => ['first' => 'Architetto', 'second' => 'Impresa edile']], $reciprocal['reasons_b'][0]);
        $this->assertSame('you_seek_near', $this->pair($seeker, $near)[1]['reasons_a'][0]['key']);
        $this->assertFalse($this->pair($architect, $baker)[1]['professional']);
        foreach (['you_seek_near', 'seeks_near', 'complementary'] as $key) {
            $this->assertNotSame(__('kmatch.reason_' . $key, [], 'it'), __('kmatch.reason_' . $key, [], 'en'));
        }
    }

    public function test_competitors_are_not_matched_by_similar_words(): void
    {
        $this->flag(['leggi_profili' => '1']);
        $texts = ['networking_goals' => 'Proprietari che vendono ville e appartamenti', 'services' => 'Vendita di ville e appartamenti di pregio'];
        $a = $this->member('Anna', 'Agente immobiliare', $texts);
        $b = $this->member('Bruno', 'Agente immobiliare', $texts);

        [$classic, $reciprocal] = $this->pair($a, $b);
        $this->assertSame(0, $classic['breakdown']['goals']);
        $this->assertFalse($reciprocal['professional']);

        // Se uno cerca proprio un collega, il match resta possibile.
        $a->memberProfile->professionsOfInterest()->sync([$this->profession('Agente immobiliare')]);
        $this->assertTrue($this->pair($a, $b)[1]['professional']);
    }
}
