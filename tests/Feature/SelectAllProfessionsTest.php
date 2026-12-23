<?php

namespace Tests\Feature;

use App\Models\Profession;
use App\Models\User;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SelectAllProfessionsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int,int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Profession::query()->update(['is_active' => false]);
        $this->ids = collect(range(1, 20))->map(fn ($i) => DB::table('professions')->insertGetId([
            'name' => "Mestiere $i", 'slug' => "mestiere-$i", 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]))->all();
        Cache::flush();
    }

    private function member(int $profession, array $interests): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->memberProfile->professions()->sync([$profession]);
        $user->memberProfile->professionsOfInterest()->sync($interests);

        return $user;
    }

    private function professionPoints(User $a, User $b): int
    {
        $snaps = app(KMatchService::class)->snapshots(app(KMatchService::class)->settings(), [$a->id, $b->id], ignoreEligibility: true);

        return app(KMatchScorer::class)->classic($snaps[$a->id], $snaps[$b->id])['breakdown']['profession'];
    }

    public function test_choosing_all_or_almost_all_professions_gives_no_profession_points(): void
    {
        $other = $this->member($this->ids[1], []);

        $this->assertSame(0, $this->professionPoints($this->member($this->ids[0], $this->ids), $other));
        $this->assertSame(0, $this->professionPoints($this->member($this->ids[0], array_slice($this->ids, 0, 16)), $other));
        $this->assertSame(25, $this->professionPoints($this->member($this->ids[0], array_slice($this->ids, 0, 15)), $other));
    }

    public function test_who_is_looking_for_that_member_still_counts(): void
    {
        $openToAll = $this->member($this->ids[0], $this->ids);
        $other = $this->member($this->ids[1], [$this->ids[0]]);

        $this->assertSame(25, $this->professionPoints($openToAll, $other));
    }

    public function test_ai_texts_receive_one_entry_instead_of_the_full_list(): void
    {
        $this->assertSame(['tutte le professioni'], Profession::soughtNames(Profession::query()->active()->get()));
        $this->assertSame(['Mestiere 1'], Profession::soughtNames(Profession::query()->whereKey($this->ids[0])->get()));
    }

    public function test_select_all_is_offered_only_for_professions_to_meet(): void
    {
        // Senza professioni proprie: la colonna professions.parent_id non esiste nel database dei test.
        $user = User::factory()->create(['email_verified_at' => now()]);
        $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'toggleAll()"'));
    }
}
