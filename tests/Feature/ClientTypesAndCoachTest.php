<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\CompanyInterestType;
use App\Models\Profession;
use App\Models\Province;
use App\Models\Region;
use App\Models\User;
use App\Services\KMatch\KMatchProfileCoach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * "Clienti tipo" modificabili dal profilo e consigli AI di K-Match più robusti.
 */
class ClientTypesAndCoachTest extends TestCase
{
    use RefreshDatabase;

    private function clientType(string $name): CompanyInterestType
    {
        return CompanyInterestType::query()->create(['name' => $name, 'slug' => str($name)->slug(), 'is_active' => true]);
    }

    public function test_profile_form_shows_client_types_field(): void
    {
        Cache::forget('company_interest_types_list');
        $this->clientType('PMI manifatturiere');
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('company_interest_type_ids', false)
            ->assertSee('PMI manifatturiere')
            ->assertSee(__('profile.client_types_label'));
    }

    public function test_profile_save_keeps_selected_client_types(): void
    {
        $a = $this->clientType('Studi professionali');
        $b = $this->clientType('Hotel');
        $user = User::factory()->create();

        $region = Region::query()->create(['name' => 'Lombardia', 'slug' => 'lombardia', 'code' => 'LOM']);
        $province = Province::query()->create(['name' => 'Milano', 'slug' => 'milano', 'code' => 'MI', 'region_id' => $region->id]);
        $city = City::query()->create(['name' => 'Milano', 'slug' => 'milano', 'region_id' => $region->id, 'province' => 'MI', 'province_id' => $province->id]);
        $profession = Profession::query()->create(['name' => 'Consulente', 'slug' => 'consulente', 'is_active' => true]);

        $this->actingAs($user)->patch('/profile', [
            'first_name' => 'Test', 'last_name' => 'User', 'email' => $user->email, 'phone' => '3331234567',
            'profession_ids' => [$profession->id], 'city_id' => $city->id, 'region_id' => $region->id,
            'province_id' => $province->id, 'preferred_contact_method' => 'email', 'intro_video_duration_minutes' => 2,
            'company_interest_type_ids' => [$a->id, $b->id],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $user->memberProfile()->first()->companyInterestTypes->pluck('id')->all());
    }

    public function test_coach_reads_json_split_in_parts_or_wrapped_in_text(): void
    {
        config(['services.openai.api_key' => 'test-key', 'services.openai.model' => 'gemini-2.5-flash']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'ragiono...', 'thought' => true],
            ['text' => "Ecco i consigli:\n```json\n{\"tips\": [\"Scrivi chi è il tuo cliente ideale\","],
            ['text' => " \"Aggiungi i servizi\"], \"intro\": \"Aiuto le PMI\"}\n```"],
        ]]]]])]);

        $user = User::factory()->create();
        $review = app(KMatchProfileCoach::class)->aiReview($user->memberProfile()->first());

        $this->assertSame(['Scrivi chi è il tuo cliente ideale', 'Aggiungi i servizi'], $review['tips']);
        $this->assertSame('Aiuto le PMI', $review['intro']);
    }

    public function test_coach_logs_error_body_when_ai_fails(): void
    {
        config(['services.openai.api_key' => 'test-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);
        Log::spy();

        $user = User::factory()->create();
        $this->assertNull(app(KMatchProfileCoach::class)->aiReview($user->memberProfile()->first()));

        Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx) => str_contains($msg, 'K-Match coach')
            && $ctx['status'] === 400 && str_contains($ctx['body'], 'API key not valid'));
    }

    public function test_discover_explains_why_kmatch_is_not_active(): void
    {
        \App\Models\FeatureFlag::query()->updateOrCreate(['key' => 'ai_matching'], ['is_enabled' => true]);
        \Illuminate\Support\Facades\Cache::flush();
        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->memberProfile()->update(['onboarding_completed' => true, 'is_active' => true, 'status' => 'active', 'is_visible_in_directory' => false, 'match_enabled' => true]);

        $issues = app(\App\Services\KMatch\KMatchService::class)->eligibilityIssues($user->fresh());
        $this->assertContains('hidden', $issues);
        $this->assertNotContains('subscription', $issues); // K-Match aperto a tutti, non solo agli abbonati
        $this->assertNotContains('disabled', $issues);

        if (\App\Services\KMatch\KMatchService::enabled()) {
            $this->actingAs($user)->get(route('kmatch.discover'))->assertOk()
                ->assertSee(__('kmatch_discover.issue_hidden'))->assertDontSee(__('kmatch_discover.issue_subscription'));
        }
    }

    public function test_apply_tips_preview_save_and_restore(): void
    {
        config(['services.openai.api_key' => 'test-key']);
        $hotel = $this->clientType('Hotel');
        $consulente = Profession::query()->create(['name' => 'Consulente marketing', 'slug' => 'consulente-marketing', 'is_active' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $profile = $user->memberProfile()->first();
        $profile->forceFill(['short_bio' => 'Vecchia bio', 'services' => 'Vecchi servizi', 'onboarding_completed' => true, 'is_active' => true, 'status' => 'active'])->save();

        $coach = app(KMatchProfileCoach::class);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"tips":["Chiarisci il cliente ideale"],"intro":"Ciao"}']]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
                'short_bio' => 'Nuova bio chiara', 'bio' => '', 'services' => 'Vecchi servizi',
                'seeking' => ['Consulente marketing', 'Inventata'], 'clients' => ['hotel'],
            ])]]]]]])]);
        $this->assertNotNull($coach->aiReview($profile->fresh()));

        $this->actingAs($user)->post(route('kmatch.apply'))->assertRedirect(route('kmatch.apply.preview'));
        $this->actingAs($user)->get(route('kmatch.apply.preview'))->assertOk()
            ->assertSee('Nuova bio chiara')->assertSee('Vecchia bio')->assertSee('Consulente marketing')
            ->assertDontSee('Inventata');

        // solo la bio breve e il cliente tipo, non la professione
        $this->actingAs($user)->post(route('kmatch.apply.save'), ['texts' => ['short_bio', 'services'], 'clients' => [$hotel->id]])
            ->assertSessionHas('success');
        $profile = $profile->fresh();
        $this->assertSame('Nuova bio chiara', $profile->short_bio);
        $this->assertSame('Vecchi servizi', $profile->services);
        $this->assertSame([$hotel->id], $profile->companyInterestTypes->pluck('id')->all());
        $this->assertTrue($profile->professionsOfInterest->isEmpty());

        $this->actingAs($user)->post(route('kmatch.apply.restore'))->assertSessionHas('success');
        $profile = $profile->fresh();
        $this->assertSame('Vecchia bio', $profile->short_bio);
        $this->assertTrue($profile->companyInterestTypes->isEmpty());
    }
}
