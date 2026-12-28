<?php

namespace Tests\Feature;

use App\Filament\Resources\MatchComparisons\Pages\ListMatchComparisons;
use App\Filament\Resources\MemberMatchSuggestions\Pages\ListMemberMatchSuggestions;
use App\Models\AvailabilitySlot;
use App\Models\MemberMatch;
use App\Models\MemberMatchSuggestion;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Le pagine del pannello admin si aprono senza errori. */
class AdminPagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('super-admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super-admin');
        $this->actingAs($this->admin);
    }

    public function test_every_list_and_create_page_opens(): void
    {
        $errors = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            foreach (array_intersect(['index', 'create'], array_keys($resource::getPages())) as $page) {
                $response = $this->get($resource::getUrl($page, panel: 'admin'));
                if ($response->getStatusCode() >= 500) {
                    $errors[] = class_basename($resource).' '.$page.': '.$response->exception?->getMessage();
                }
            }
        }
        $this->assertSame([], $errors);
    }

    public function test_every_list_page_explains_what_it_is_for(): void
    {
        $missing = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            if (! str_contains((string) $this->get($resource::getUrl('index', panel: 'admin'))->getContent(), 'A cosa serve questa pagina')) {
                $missing[] = class_basename($resource);
            }
        }
        $this->assertSame([], $missing, 'Aggiungi il testo in App\\Filament\\Support\\AdminHelp');
        $this->get('/admin')->assertOk()->assertSee('A cosa serve questa pagina');
        $this->get(\App\Filament\Pages\SiteSettingsPage::getUrl(panel: 'admin'))->assertOk()->assertSee('A cosa serve questa pagina');
        $this->get(\App\Filament\Pages\FeatureUsagePage::getUrl(panel: 'admin'))->assertOk()->assertSee('A cosa serve questa pagina');
    }

    public function test_match_tables_show_short_reasons_and_the_full_detail(): void
    {
        [$anna, $bruno] = [User::factory()->create(['name' => 'Anna Conti']), User::factory()->create(['name' => 'Bruno Leggi'])];
        $result = [
            'score' => 72, 'sides' => [72, 60], 'breakdown' => ['profession' => 60, 'territory' => 12],
            'reasons_a' => [
                ['key' => 'you_seek', 'params' => ['profession' => 'Avvocato']],
                ['key' => 'seeks_you', 'params' => ['profession' => 'Commercialista']],
                ['key' => 'same_region', 'params' => ['region' => 'Lazio']],
            ],
            'reasons_b' => [['key' => 'you_seek', 'params' => ['profession' => 'Commercialista']]],
        ];
        foreach ([[MemberMatchSuggestion::TRIAL, ListMatchComparisons::class], [MemberMatchSuggestion::PENDING, ListMemberMatchSuggestions::class]] as [$status, $page]) {
            $row = MemberMatchSuggestion::query()->create([
                'user_a_id' => $anna->id, 'user_b_id' => $bruno->id, 'pair_key' => MemberMatch::pairKey($anna->id, $bruno->id),
                'score' => 72, 'result' => $result, 'status' => $status, 'source' => 'auto',
            ]);
            Livewire::test($page)
                ->assertCanSeeTableRecords([$row])
                ->assertSee('Anna cerca Avvocato · Bruno cerca Commercialista · stessa regione: Lazio')
                ->mountTableAction('details', $row)
                ->assertMountedActionModalSee(['Quanto serve a Anna: 72%', 'Cerchi Commercialista, e Anna lo è.', 'Professioni 60']);
        }
    }

    public function test_match_funnel_and_blocked_professions(): void
    {
        [$anna, $bruno] = [User::factory()->create(['name' => 'Anna Conti']), User::factory()->create(['name' => 'Bruno Leggi'])];
        foreach ([[$anna, 'Commercialista'], [$bruno, 'Avvocato']] as [$user, $name]) {
            $profession = \App\Models\Profession::query()->create(['name' => $name, 'slug' => strtolower($name)]);
            $user->memberProfile->forceFill(['profession_id' => $profession->id])->saveQuietly();
        }
        MemberMatchSuggestion::query()->create([
            'user_a_id' => $anna->id, 'user_b_id' => $bruno->id, 'pair_key' => MemberMatch::pairKey($anna->id, $bruno->id),
            'score' => 72, 'result' => [], 'status' => MemberMatchSuggestion::REJECTED, 'reject_reason' => 'competitors', 'source' => 'auto',
        ]);
        MemberMatch::query()->create(['user_id' => $anna->id, 'matched_user_id' => $bruno->id, 'pair_key' => MemberMatch::pairKey($anna->id, $bruno->id),
            'score' => 72, 'status' => 'completed', 'source' => 'auto', 'feedback_rating' => 5]);

        Livewire::test(\App\Filament\Resources\MemberMatches\Widgets\MatchFunnelWidget::class)
            ->assertSee('Incontri fatti')->assertSee('100%')->assertSee('I primi passi si contano quando accendi');

        Livewire::test(ListMemberMatchSuggestions::class)->assertActionHidden('blockedProfessions');
        $flag = \App\Models\FeatureFlag::query()->updateOrCreate(['key' => 'ai_matching'], ['name' => 'K-Match', 'is_enabled' => true, 'settings' => ['impara_dai_voti' => '1']]);
        \App\Services\Features::forget('ai_matching');
        $key = array_key_first(\App\Services\KMatch\KMatchLearning::load()->blockedLabels());
        Livewire::test(ListMemberMatchSuggestions::class)
            ->mountAction('blockedProfessions')->assertMountedActionModalSee('(scelta del team)')
            ->setActionData(['pairs' => [$key]])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame($key, $flag->fresh()->settings['abbinamenti_riammessi']);
    }

    public function test_availability_pages_open_with_every_kind_of_slot(): void
    {
        foreach ([1, 7] as $day) {
            foreach (['online', 'in_person'] as $mode) {
                $slot = AvailabilitySlot::query()->create([
                    'user_id' => $this->admin->id, 'weekday' => $day, 'starts_at' => '09:00', 'ends_at' => '12:00',
                    'timezone' => 'Europe/Rome', 'meeting_mode' => $mode, 'is_active' => true,
                ]);
            }
        }

        $this->get('/admin/availability-slots')->assertOk()->assertSee('Domenica');
        $this->get('/admin/availability-slots/'.$slot->id.'/edit')->assertOk();
    }

    public function test_slots_stay_protected_outside_the_admin_roles(): void
    {
        $slot = AvailabilitySlot::query()->create([
            'user_id' => $this->admin->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '12:00', 'meeting_mode' => 'online',
        ]);
        Role::findOrCreate('leader-capitolo', 'web');
        $leader = User::factory()->create();
        $leader->assignRole('leader-capitolo');
        $this->actingAs($leader);

        $this->get('/admin/availability-slots')->assertForbidden();
        $this->get('/admin/availability-slots/'.$slot->id.'/edit')->assertForbidden();
        $this->assertFalse($leader->can('deleteSlot', $slot));
        $this->assertTrue($this->admin->can('deleteSlot', $slot));
    }
}
