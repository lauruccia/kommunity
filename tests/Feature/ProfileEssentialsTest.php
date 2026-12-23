<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\FeatureFlag;
use App\Models\Profession;
use App\Models\Province;
use App\Models\Region;
use App\Models\User;
use App\Notifications\ProfileIncompleteNotification;
use App\Notifications\ReactivationNudgeNotification;
use App\Services\KMatch\KMatchService;
use App\Services\PlanetMembership;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/** Pagina breve del profilo, attivazione dei candidati approvati e promemoria a chi non ha finito. */
class ProfileEssentialsTest extends PlanetAdminTestCase
{
    private City $city;
    private Profession $profession;

    protected function setUp(): void
    {
        parent::setUp();
        $region = Region::query()->create(['name' => 'Lazio', 'slug' => 'lazio']);
        $province = Province::query()->create(['name' => 'Roma', 'slug' => 'roma', 'code' => 'RM', 'region_id' => $region->id]);
        foreach (['Romano d\'Ezzelino', 'Castel Romano', 'Roma'] as $i => $name) {
            $this->city = City::query()->forceCreate(['name' => $name, 'slug' => 'c' . $i, 'region_id' => $region->id, 'province_id' => $province->id]);
        }
        $this->profession = Profession::query()->create(['name' => 'Architetto', 'slug' => 'architetto', 'is_active' => true]);
    }

    /** Iscritto da invito, email verificata, solo il telefono nel profilo. */
    private function incomplete(string $name = 'Ivo Invito', int $daysAgo = 0): User
    {
        $user = $this->member($name, $this->planet);
        $user->memberProfile->forceFill(['onboarding_completed' => false, 'phone' => '+39 333 1234567'])->saveQuietly();
        $user->forceFill(['created_at' => now()->subDays($daysAgo), 'last_seen_at' => null])->saveQuietly();

        return $user->fresh();
    }

    private function flag(string $key, array $settings = []): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'group' => 'networking', 'is_enabled' => true, 'settings' => $settings ?: null]);
        Cache::flush();
    }

    public function test_reserved_section_leads_to_the_short_page_and_back(): void
    {
        $user = $this->incomplete();

        $this->actingAs($user)->get('/directory')->assertRedirect(route('profile.essentials'))
            ->assertSessionHas('warning', 'Per aprire questa sezione indica la tua professione e la tua città.');
        $this->get(route('profile.essentials'))->assertOk()
            ->assertSee('Che lavoro fai?')->assertSee('In quale città lavori?')->assertDontSee('name="phone"', false);

        $this->patch(route('profile.essentials.update'), ['profession_id' => $this->profession->id, 'city_id' => $this->city->id])
            ->assertSessionHasNoErrors()->assertRedirect(url('/directory'));

        $profile = $user->memberProfile()->first();
        $this->assertTrue($profile->onboarding_completed);
        $this->assertSame('active', $profile->status->value);
        $this->assertSame('+39 333 1234567', $profile->phone);
        $this->assertSame($this->city->region_id, $profile->region_id);
        $this->assertSame([$this->profession->id], $profile->professions->pluck('id')->all());
        $this->assertSame([], app(KMatchService::class)->eligibilityIssues($user->fresh()));

        $this->get('/directory')->assertOk();
        $this->get(route('profile.essentials'))->assertRedirect(route('profile.edit'));
    }

    public function test_short_page_validates_choices_and_asks_the_phone_only_when_missing(): void
    {
        $user = $this->incomplete();
        $user->memberProfile->forceFill(['phone' => null])->saveQuietly();

        $this->actingAs($user)->get(route('profile.essentials'))->assertSee('name="phone"', false);
        $this->patch(route('profile.essentials.update'), ['profession_id' => 9999, 'city_id' => '', 'phone' => 'abc'])
            ->assertSessionHasErrors(['profession_id' => 'Scegli la professione dall\'elenco.', 'city_id' => 'Scegli la città dall\'elenco.', 'phone']);
        $this->assertFalse($user->memberProfile()->first()->onboarding_completed);
    }

    public function test_profession_not_in_the_list_becomes_a_suggestion(): void
    {
        $user = $this->incomplete();
        $this->actingAs($user)->patch(route('profile.essentials.update'), [
            'profession_id' => $this->profession->id, 'profession_other' => 'Bioarchitetto', 'city_id' => $this->city->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame('Bioarchitetto', $user->memberProfile()->first()->profession_other);
        $this->assertDatabaseHas('profile_suggestions', ['user_id' => $user->id, 'type' => 'profession', 'value' => 'Bioarchitetto', 'status' => 'pending']);
    }

    public function test_city_search_puts_the_exact_name_first(): void
    {
        $this->actingAs($this->incomplete());
        $this->getJson(route('profile.essentials.cities', ['q' => 'roma']))->assertOk()->assertJsonCount(3)->assertJsonPath('0.label', 'Roma (RM)');
        $this->getJson(route('profile.essentials.cities', ['q' => '%%']))->assertOk()->assertJsonCount(0);
    }

    public function test_approved_applicant_is_active_and_ready_after_the_short_page(): void
    {
        app(PlanetMembership::class)->approveApplication($this->application(), $this->planet->id, $this->admin);
        $user = User::query()->where('email', 'carla@example.com')->firstOrFail();
        $this->assertTrue($user->memberProfile->is_active);
        $this->assertSame('active', $user->memberProfile->status->value);

        $this->actingAs($user)->get(route('profile.essentials'))->assertOk()->assertSee('Architetta');
        $this->patch(route('profile.essentials.update'), ['profession_id' => $this->profession->id, 'city_id' => $this->city->id])->assertSessionHasNoErrors();
        $this->assertSame([], app(KMatchService::class)->eligibilityIssues($user->fresh()));
    }

    public function test_suspended_member_stays_suspended(): void
    {
        $user = $this->incomplete();
        $user->memberProfile->forceFill(['status' => 'suspended', 'is_active' => false])->saveQuietly();
        $this->actingAs($user)->patch(route('profile.essentials.update'), ['profession_id' => $this->profession->id, 'city_id' => $this->city->id]);
        $this->assertSame('suspended', $user->memberProfile()->first()->status->value);
        $this->assertFalse($user->memberProfile()->first()->is_active);
    }

    public function test_reminders_are_off_by_default(): void
    {
        $user = $this->incomplete(daysAgo: 30);
        $this->artisan('kommunity:profile-reminders')->assertSuccessful();
        Notification::assertNotSentTo($user, ProfileIncompleteNotification::class);
    }

    public function test_reminders_stop_after_three_or_when_the_profile_is_complete(): void
    {
        $this->flag('profile_reminders');
        $user = $this->incomplete(daysAgo: 60);
        $new = $this->incomplete('Nina Nuova', 1);
        $unverified = $this->incomplete('Ugo Nonverificato', 60);
        $unverified->forceFill(['email_verified_at' => null])->saveQuietly();
        $days = [];

        for ($day = 0; $day < 40; $day++) {
            $before = Notification::sent($user, ProfileIncompleteNotification::class)->count();
            $this->artisan('kommunity:profile-reminders');
            if (Notification::sent($user, ProfileIncompleteNotification::class)->count() > $before) {
                $days[] = $day;
            }
            if ($day === 3) {
                $new->memberProfile()->update(['onboarding_completed' => true]);
            }
            $this->travel(1)->days();
        }

        $this->assertSame([0, 5, 19], $days);
        Notification::assertSentToTimes($new, ProfileIncompleteNotification::class, 1);
        Notification::assertNotSentTo($unverified, ProfileIncompleteNotification::class);
        Notification::assertNotSentTo($this->leader, ProfileIncompleteNotification::class);
    }

    public function test_reminder_says_what_is_missing_in_both_languages(): void
    {
        $user = $this->incomplete();
        $n = new ProfileIncompleteNotification(['profession', 'city'], 1);
        $this->assertStringContainsString('la tua professione e la tua città', implode(' ', $n->toMail($user)->introLines));
        $this->assertSame(route('profile.essentials'), $n->toMail($user)->actionUrl);

        app()->setLocale('en');
        $this->assertStringContainsString('your profession and your city', $n->toArray($user)['body']);
        $this->assertSame(array_keys(require lang_path('it/profile_essentials.php')), array_keys(require lang_path('en/profile_essentials.php')));
    }

    public function test_generic_nudge_is_skipped_when_dedicated_reminders_are_on(): void
    {
        $this->flag('member_reactivation');
        $user = $this->incomplete(daysAgo: 40);

        $this->flag('profile_reminders');
        $this->artisan('kommunity:member-reactivation');
        Notification::assertNotSentTo($user, ReactivationNudgeNotification::class);

        FeatureFlag::query()->where('key', 'profile_reminders')->update(['is_enabled' => false]);
        Cache::flush();
        $this->artisan('kommunity:member-reactivation');
        Notification::assertSentTo($user, ReactivationNudgeNotification::class);
    }
}
