<?php

namespace Tests\Feature;

use App\Filament\Resources\SubscriptionPlans\Pages\CreateSubscriptionPlan;
use App\Filament\Resources\SubscriptionPlans\Pages\EditSubscriptionPlan;
use App\Models\SiteSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Activation;
use App\Support\MemberNavigation;
use App\Support\PlanAbilities;
use Livewire\Livewire;

/** Funzioni incluse in ogni piano: interruttori in admin, blocco delle sezioni, elenco per il membro. */
class PlanAbilitiesTest extends PlanetAdminTestCase
{
    private SubscriptionPlan $plan;

    private User $mia;

    protected function setUp(): void
    {
        parent::setUp();
        // Obbligo spento: qui si provano solo le funzioni dei piani
        SiteSetting::set(Activation::SINCE, null);
        $this->plan = SubscriptionPlan::query()->create([
            'name' => 'Kommunity', 'slug' => 'kommunity', 'plan_type' => 'directory_and_page', 'price_yearly' => 1200, 'is_active' => true,
            'features' => [['item' => 'Assistenza dedicata'], ['item' => 'eventi']],
        ]);
        $this->mia = $this->member('Mia Membro', $this->planet);
        $this->subscribe($this->mia);
    }

    private function subscribe(User $user): void
    {
        $user->subscriptions()->create(['plan_id' => $this->plan->id, 'status' => 'active', 'ends_at' => now()->addYear()]);
    }

    private function block(string ...$abilities): void
    {
        $this->plan->update(['blocked_abilities' => $abilities]);
        $this->mia = $this->mia->fresh();
        $this->leader = $this->leader->fresh();
        $this->admin = $this->admin->fresh();
    }

    public function test_everything_is_included_by_default_and_listed(): void
    {
        $this->assertSame([], PlanAbilities::blocked($this->mia));
        $this->assertSame('', PlanAbilities::css($this->mia));
        $features = PlanAbilities::featuresOf($this->plan);
        $this->assertContains('Messaggi privati', $features);
        $this->assertContains('Assistenza dedicata', $features);
        $this->assertCount(1, array_filter($features, fn ($f) => mb_strtolower($f) === 'eventi'), 'Niente doppioni con le voci scritte a mano');

        $this->actingAs($this->mia)->get(route('subscriptions.index'))->assertOk()->assertSee('Il tuo abbonamento è attivo')->assertSee('Messaggi privati')->assertSee('Assistenza dedicata');
        foreach (['directory.index', 'one-to-ones.index', 'events.index', 'referrals.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_a_feature_off_disappears_and_cannot_be_opened(): void
    {
        $this->block('messages', 'referrals', 'planet_chat', 'one_to_one', 'events');
        $this->actingAs($this->mia);

        foreach ([route('conversations.index'), route('referrals.index'), route('one-to-ones.index'), route('events.index'), route('planet.chat.show', $this->planet)] as $url) {
            $this->get($url)->assertRedirect(route('dashboard'))->assertSessionHas('error');
        }
        $this->post(route('conversations.start'), ['recipient_id' => $this->leader->id])->assertRedirect(route('dashboard'));
        $this->getJson(route('planet.chat.poll', $this->planet))->assertForbidden();
        $this->get(route('directory.index'))->assertOk()->assertSee('a[href="' . route('conversations.index') . '"]', false);

        $keys = array_keys(MemberNavigation::visibleItems());
        $this->assertContains('directory', $keys);
        $this->assertSame([], array_intersect(['messages', 'referrals', 'planet_chat', 'one_to_one', 'events'], $keys));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('class="km-chat-fab"', false);
        $this->get(route('subscriptions.index'))->assertDontSee('Messaggi privati')->assertSee('K-Members: l&#039;elenco dei membri', false);
    }

    public function test_others_cannot_write_or_book_someone_without_the_feature(): void
    {
        $this->block('messages', 'one_to_one');
        $pia = $this->member('Pia Piena', $this->planet);
        $this->actingAs($pia)->post(route('conversations.start'), ['recipient_id' => $this->mia->id, 'message' => 'Ciao'])->assertSessionHas('error');
        $this->assertDatabaseCount('conversations', 0);
        $this->get(route('one-to-ones.book', $this->mia))->assertRedirect()->assertSessionHas('error');
        $this->post(route('one-to-ones.store'), ['recipient_id' => $this->mia->id, 'meeting_mode' => 'online', 'goal' => 'Conoscerci'])->assertSessionHas('error');
        $this->assertDatabaseCount('one_to_one_requests', 0);
    }

    public function test_leaders_admins_and_other_plans_have_no_limits(): void
    {
        $this->subscribe($this->leader);
        $this->subscribe($this->admin);
        $this->block('events', 'kmatch');
        $this->assertSame([], PlanAbilities::blocked($this->leader));
        $this->assertSame([], PlanAbilities::blocked($this->admin));
        $this->assertSame([], PlanAbilities::blocked($this->member('Pia Senza')));
        $this->assertSame([$this->mia->id], PlanAbilities::blockedUserIds('kmatch'));
        $this->assertSame([], PlanAbilities::blockedUserIds('messages'));
    }

    public function test_a_blocked_feature_flag_is_off_only_for_that_member(): void
    {
        $this->block('kmatch');
        $this->assertFalse(\App\Services\Features::allows('ai_matching', $this->mia));
        $this->assertTrue(\App\Services\Features::allows('ai_matching', $this->leader));
        $this->assertTrue(\App\Services\Features::allows('ai_matching', null));
        $this->assertSame('kmatch', PlanAbilities::blockedByPath($this->mia, route('gift-meetings.index')));
        $this->assertNull(PlanAbilities::blockedByPath($this->mia, route('directory.index') . '?q=k-meet'));
    }

    public function test_admin_switches_features_on_and_off(): void
    {
        $all = array_keys(PlanAbilities::ALL);
        $this->actingAs($this->admin);
        Livewire::test(EditSubscriptionPlan::class, ['record' => $this->plan->id])
            ->assertFormSet(['blocked_abilities' => $all])
            ->fillForm(['blocked_abilities' => array_values(array_diff($all, ['board', 'messages']))])
            ->call('save')->assertHasNoFormErrors();
        $this->assertEqualsCanonicalizing(['board', 'messages'], $this->plan->fresh()->blocked_abilities);

        Livewire::test(EditSubscriptionPlan::class, ['record' => $this->plan->id])
            ->assertFormSet(fn (array $state) => ! array_intersect(['board', 'messages'], $state['blocked_abilities']) && count($state['blocked_abilities']) === count($all) - 2 ? [] : ['blocked_abilities' => 'sbagliato'])
            ->fillForm(['blocked_abilities' => $all])->call('save')->assertHasNoFormErrors();
        $this->assertNull($this->plan->fresh()->blocked_abilities);

        Livewire::test(CreateSubscriptionPlan::class)->assertFormSet(['blocked_abilities' => $all])
            ->fillForm(['name' => 'Base', 'slug' => 'base', 'plan_type' => 'directory_only'])->call('create')->assertHasNoFormErrors();
        $this->assertNull(SubscriptionPlan::query()->where('slug', 'base')->first()->blocked_abilities);
    }
}
