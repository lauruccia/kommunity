<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Filament\Pages\DiscountCodesPage;
use App\Filament\Pages\SiteSettingsPage;
use App\Filament\Resources\MemberSubscriptions\Pages\ListMemberSubscriptions;
use App\Models\MemberSubscription;
use App\Models\SiteSetting;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Activation;
use App\Services\DiscountCodes;
use App\Services\PlanetMembership;
use App\Support\PlanetAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/** Codici sconto mensili e attivazione dell'account con l'abbonamento. */
class DiscountCodesTest extends PlanetAdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Obbligo spento: ogni test lo accende da quando serve
        SiteSetting::set(Activation::SINCE, null);
    }

    private function plan(array $data = []): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create($data + [
            'name' => 'Kommunity', 'slug' => 'kommunity', 'plan_type' => 'directory_and_page',
            'price_monthly' => 0, 'price_yearly' => 1200, 'is_active' => true,
        ]);
    }

    private function code(int $percent): SubscriptionDiscountCode
    {
        return app(DiscountCodes::class)->current()->firstWhere('percent', $percent);
    }

    /** Da adesso l'abbonamento serve ai nuovi: leader, admin e membri già creati sono "di prima". */
    private function requireFromNow(): void
    {
        $this->plan();
        $this->travel(1)->hours();
        SiteSetting::set(Activation::SINCE, now()->toDateTimeString());
        $this->travel(1)->minutes();
    }

    private function register(?string $code, string $email = 'nina@example.com'): TestResponse
    {
        return $this->post(route('register'), [
            'name' => 'Nina Nuova', 'email' => $email, 'phone' => '+39 333 1234567', 'invited_by_name' => 'Leo Leader', 'discount_code' => $code,
            'referral_code' => $this->leader->ensureReferralCode(), 'password' => 'Password-123!', 'password_confirmation' => 'Password-123!',
        ]);
    }

    private function confirmEmail(User $user): TestResponse
    {
        auth()->logout();
        $this->flushSession(); // spesso si apre in un altro browser

        return $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    }

    private function visible(User $user): bool
    {
        return (bool) $user->memberProfile()->value('is_active');
    }

    // ── Codici ───────────────────────────────────────────────────────────────

    public function test_admin_and_leaders_see_the_same_four_codes(): void
    {
        $this->plan();
        $url = route('planet-admin.show', [$this->planet, 'codici']);
        $this->actingAs($this->leader)->get(route('dashboard'))->assertSee(route('discount-codes.index'));
        $this->get(route('discount-codes.index'))->assertRedirect($url);
        $page = $this->get($url)->assertOk()->assertSee('Paga 300 € invece di 1.200 €');

        $admin = Livewire::actingAs($this->admin)->test(DiscountCodesPage::class)->assertOk();
        $codes = SubscriptionDiscountCode::query()->orderBy('percent')->get();
        $this->assertSame([25, 50, 75, 100], $codes->pluck('percent')->all());
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^K' . $code->percent . '-[2-9A-Z]{5}$/', $code->code);
            $page->assertSee($code->code);
            $admin->assertSee($code->code);
        }

        // Solo l'admin può cambiarne uno
        $admin->call('replaceCode', $codes[3]->id)->assertDontSee($codes[3]->code);
        $this->assertNull(app(DiscountCodes::class)->find($codes[3]->code));
        $this->assertNotNull(app(DiscountCodes::class)->find($this->code(100)->code));
        $this->actingAs($this->admin)->get(DiscountCodesPage::getUrl(panel: 'admin'))->assertOk()->assertSee('A cosa serve questa pagina')->assertSee('Mancano le istruzioni per pagare');
        $this->actingAs($this->leader)->get(DiscountCodesPage::getUrl(panel: 'admin'))->assertForbidden();
    }

    public function test_only_who_has_the_permission_sees_the_codes(): void
    {
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->other, 'codici']))->assertForbidden();
        $this->actingAs($this->member('Mia Membro', $this->planet))->get(route('discount-codes.index'))->assertForbidden();
        $this->permissions([PlanetAccess::APPROVE]);
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'codici']))->assertForbidden();
    }

    public function test_codes_last_until_the_end_of_the_month(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(23, 59));
        $code = $this->code(25);
        $this->assertSame('31/01/2027', $code->expiresAt()->format('d/m/Y'));
        $this->assertNotNull(app(DiscountCodes::class)->find(' ' . strtolower($code->code) . ' '));
        $this->travelTo(now()->addMinute());
        $this->assertNull(app(DiscountCodes::class)->find($code->code));
        $this->assertNotSame($code->code, $this->code(25)->code);
    }

    public function test_planet_codes_already_sent_still_work(): void
    {
        $this->plan();
        $old = SubscriptionDiscountCode::query()->create(['chapter_id' => $this->planet->id, 'percent' => 50, 'period' => now()->format('Y-m'), 'code' => 'MILANO-50-AAAAA', 'slot' => $this->planet->id . '|50|' . now()->format('Y-m')]);
        $this->assertNotSame($old->id, $this->code(50)->id);
        $member = $this->member('Mia Membro');
        $this->actingAs($member)->post(route('subscriptions.code'), ['discount_code' => $old->code])->assertSessionHas('success');
        $this->assertSame('600.00', $member->pendingSubscription()->amount_due);
    }

    // ── Invito ───────────────────────────────────────────────────────────────

    public function test_invited_person_with_the_free_code_is_active_without_other_steps(): void
    {
        $this->requireFromNow();
        $this->register($this->code(100)->code)->assertSessionHasNoErrors();
        $nina = User::query()->where('email', 'nina@example.com')->firstOrFail();
        $this->assertTrue($nina->hasActiveSubscription());
        $this->assertTrue($nina->activeSubscription()->ends_at->isSameDay(now()->addYear()));

        $this->confirmEmail($nina)->assertRedirect(route('profile.essentials'));
        $this->assertTrue($this->visible($nina));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_invited_person_with_a_discount_pays_the_rest_and_the_admin_activates(): void
    {
        $this->requireFromNow();
        SiteSetting::set(Activation::PAYMENT_INFO, 'IBAN IT00X');
        $this->register($this->code(75)->code)->assertSessionHasNoErrors();
        $nina = User::query()->where('email', 'nina@example.com')->firstOrFail();
        $this->confirmEmail($nina)->assertRedirect(route('subscriptions.index'));
        $this->assertFalse($this->visible($nina), 'Finché non è attivo non compare tra i membri');

        $this->get(route('dashboard'))->assertRedirect(route('subscriptions.index'));
        $this->get(route('directory.index'))->assertRedirect(route('subscriptions.index'));
        $this->getJson(route('planet.chat.redirect'))->assertForbidden();
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('Ultimo passo')->assertSee('Paga 300 €')->assertSee('IBAN IT00X')
            ->assertDontSee(route('directory.index'));

        // Il mese finisce prima del pagamento: lo sconto resta
        $this->travelTo(now()->addMonthNoOverflow());
        $plan = SubscriptionPlan::query()->first();
        $this->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'billing' => 'yearly', 'payment_method' => 'bank_transfer', 'payment_reference' => 'CRO1', 'amount_due' => 1])->assertSessionHas('success');
        $sub = $nina->pendingSubscription();
        $this->assertSame(['300.00', 75], [$sub->amount_due, $sub->discount_percent]);
        $this->get(route('subscriptions.index'))->assertSee('Stiamo verificando il pagamento');

        $this->actingAs($this->admin);
        $page = Livewire::test(ListMemberSubscriptions::class)->set('activeTab', 'pending')->assertSee('300 €')->mountTableAction('approve', $sub);
        $this->assertStringContainsString('ricevuto 300 €', $page->instance()->getMountedTableAction()->getModalDescription());
        $page->callMountedTableAction()->assertHasNoTableActionErrors();
        $sub->refresh();
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertTrue($sub->ends_at->isSameDay(now()->addYear()));
        $this->assertTrue($this->visible($nina));
        $this->actingAs($nina->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_invited_person_without_code_can_enter_it_later(): void
    {
        $this->requireFromNow();
        $this->register(null)->assertSessionHasNoErrors();
        $nina = User::query()->where('email', 'nina@example.com')->firstOrFail();
        $this->confirmEmail($nina)->assertRedirect(route('subscriptions.index'));
        $this->assertSame(0, MemberSubscription::query()->count());

        $this->post(route('subscriptions.code'), ['discount_code' => 'SBAGLIATO'])->assertSessionHas('error');
        $this->post(route('subscriptions.code'), ['discount_code' => $this->code(25)->code])->assertSessionHas('success');
        $this->assertSame('900.00', $nina->pendingSubscription()->amount_due);
        $this->post(route('subscriptions.code'), ['discount_code' => $this->code(100)->code])->assertRedirect(route('profile.essentials'));
        $this->assertSame(1, MemberSubscription::query()->count());
        $this->assertSame(PaymentMethod::Free, $nina->activeSubscription()->payment_method);
        $this->assertTrue($this->visible($nina));
    }

    public function test_wrong_code_is_reported_in_the_registration_form(): void
    {
        $this->requireFromNow();
        $this->get(route('register', ['ref' => $this->leader->ensureReferralCode()]))->assertOk()->assertSee('name="discount_code"', false);
        $this->register('K100-XXXXX')->assertSessionHasErrors('discount_code');
        $this->assertDatabaseMissing('users', ['email' => 'nina@example.com']);
    }

    public function test_registration_does_not_ask_the_code_without_a_yearly_plan(): void
    {
        $this->get(route('register', ['ref' => $this->leader->ensureReferralCode()]))->assertOk()->assertDontSee('name="discount_code"', false);
    }

    // ── Link con il codice ───────────────────────────────────────────────────

    public function test_link_with_code_fills_in_the_registration(): void
    {
        $this->plan();
        $code = $this->code(50);
        $link = route('discount-codes.open', ['code' => $code->code, 'da' => $this->leader->ensureReferralCode(), 'pianeta' => 'milano']);
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'codici']))->assertSee(rawurlencode($link));
        auth()->logout();

        $register = $this->get($link)->assertRedirect(route('register', ['ref' => $this->leader->referral_code, 'planet' => 'milano']))->headers->get('Location');
        $this->get($register)->assertOk()->assertSee('value="' . $code->code . '"', false)->assertSee('Sconto del 50%');

        $member = $this->member('Mia Membro');
        $this->post(route('login'), ['email' => $member->email, 'password' => 'password'])->assertRedirect(route('subscriptions.index', ['codice' => $code->code]));
        $this->get($link)->assertRedirect(route('subscriptions.index', ['codice' => $code->code]));
    }

    public function test_link_sent_by_an_admin_or_with_an_expired_code(): void
    {
        $ref = $this->admin->ensureReferralCode();
        $this->get(route('discount-codes.open', ['code' => $this->code(75)->code, 'da' => $ref, 'pianeta' => 'milano']))
            ->assertRedirect(route('register', ['ref' => $this->leader->ensureReferralCode(), 'planet' => 'milano']));
        $this->get(route('discount-codes.open', ['code' => 'SCADUTO', 'da' => $ref]))->assertRedirect(route('register', ['ref' => $ref]))->assertSessionHas('error');
        $this->get(route('discount-codes.open', ['code' => 'INVENTATO']))->assertRedirect(route('login'))->assertSessionHas('error');
    }

    // ── Candidatura ──────────────────────────────────────────────────────────

    public function test_candidate_pays_or_enters_the_code_only_after_being_accepted(): void
    {
        $this->requireFromNow();
        $application = $this->application();
        $this->assertSame('approved', app(PlanetMembership::class)->approveApplication($application, $this->planet->id, $this->leader));
        $carla = User::query()->where('email', 'carla@example.com')->firstOrFail();
        $this->assertFalse($this->visible($carla));
        $mail = new \App\Mail\MembershipApprovedMail($application->fresh('chapter'), $carla, 'https://example.com');
        $mail->assertSeeInHtml('1.200 €');

        $this->actingAs($carla)->get(route('dashboard'))->assertRedirect(route('subscriptions.index'));
        $this->post(route('subscriptions.code'), ['discount_code' => $this->code(100)->code])->assertRedirect(route('profile.essentials'));
        $this->assertTrue($this->visible($carla));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_accepted_candidate_is_active_right_away_when_the_subscription_is_not_required(): void
    {
        $this->plan();
        app(PlanetMembership::class)->approveApplication($application = $this->application(), $this->planet->id, $this->leader);
        $carla = User::query()->where('email', 'carla@example.com')->firstOrFail();
        $this->assertTrue($this->visible($carla));
        (new \App\Mail\MembershipApprovedMail($application->fresh('chapter'), $carla, 'https://example.com'))->assertDontSeeInHtml('1.200 €');
    }

    // ── Chi era già iscritto ─────────────────────────────────────────────────

    public function test_existing_members_stay_active_until_the_chosen_date(): void
    {
        $member = $this->member('Mia Membro', $this->planet);
        $this->requireFromNow();
        $this->actingAs($member)->get(route('directory.index'))->assertOk();
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('non è obbligatorio');

        SiteSetting::set(Activation::OLD_UNTIL, now()->toDateString());
        $this->get(route('dashboard'))->assertOk();
        $this->travel(1)->days();
        $this->get(route('dashboard'))->assertRedirect(route('subscriptions.index'));
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();
    }

    public function test_existing_members_get_a_free_year_in_silence(): void
    {
        $this->plan();
        $member = $this->member('Mia Membro', $this->planet);
        $paying = $this->member('Pia Pagante', $this->planet);
        $paid = $paying->subscriptions()->create(['plan_id' => SubscriptionPlan::query()->value('id'), 'status' => 'active', 'ends_at' => now()->addMonths(3)]);
        $lapsed = $this->member('Ida Scaduta', $this->planet);
        $lapsed->subscriptions()->create(['plan_id' => $paid->plan_id, 'status' => 'active', 'ends_at' => now()->subMonth()]);
        $this->travel(1)->minutes();
        SiteSetting::query()->where('key', Activation::SINCE)->delete();
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Notification::fake();
        \Illuminate\Support\Facades\Mail::fake();

        $migration = require database_path('migrations/2026_12_29_300001_require_subscription_for_new_members.php');
        $migration->up();
        $migration->up(); // lanciarlo due volte non raddoppia nulla
        \Illuminate\Support\Facades\Cache::flush();

        foreach ([$member, $lapsed, $this->leader] as $user) {
            $sub = $user->activeSubscription();
            $this->assertTrue($sub->isAccessible());
            $this->assertTrue($sub->ends_at->isSameDay(now()->addYear()));
            $this->assertSame([PaymentMethod::Free, '0.00'], [$sub->payment_method, $sub->amount_due]);
        }
        $this->assertSame(1, $member->subscriptions()->count());
        $this->assertSame([$paid->id], $paying->subscriptions()->pluck('id')->all());
        \Illuminate\Support\Facades\Notification::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingOutgoing();

        $link = 'href="' . route('subscriptions.index') . '"';
        $this->actingAs($member)->get(route('dashboard'))->assertOk()->assertSee($link, false)->assertSee('Il mio abbonamento');
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('Il tuo abbonamento è attivo')->assertSee('Gratuito')->assertSee('Valido fino al ' . now()->addYear()->format('d/m/Y'))->assertDontSee('Ho pagato');
        // Finito l'anno non cambia nulla, finché un admin non decide
        $this->travel(370)->days();
        $this->get(route('dashboard'))->assertOk()->assertDontSee($link, false);

        $new = $this->member('Nina Nuova', $this->planet);
        $this->actingAs($new)->get(route('dashboard'))->assertRedirect(route('subscriptions.index'));
    }

    public function test_active_subscription_is_always_in_sight_in_the_sidebar(): void
    {
        $plan = $this->plan();
        $member = $this->member('Mia Membro', $this->planet);
        $sub = $member->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'payment_method' => 'free', 'billing' => 'yearly', 'amount_due' => 0, 'starts_at' => now(), 'ends_at' => now()->addYear()]);
        // Ricordo vecchio "nessun piano attivo": non deve nascondere la voce
        \Illuminate\Support\Facades\Cache::put('subscription_plans_exist', false, 1800);
        $html = $this->actingAs($member)->get(route('dashboard'))->assertOk()->getContent();
        $link = strpos($html, 'title="Il mio abbonamento"');
        $this->assertNotFalse($link);
        $this->assertLessThan(strpos($html, 'data-km-group="'), $link, 'Fuori dalle sezioni che si chiudono');

        $roi = fn () => app(\App\Services\MemberAnalyticsService::class)->calculate($member->fresh());
        $this->assertSame(0.0, $roi()['subscription']['yearly_cost']);
        $this->assertNull($roi()['roi']);
        $sub->update(['payment_method' => 'bank_transfer', 'amount_due' => 600]);
        \Illuminate\Support\Facades\Cache::flush(); // i numeri sono ricordati per 10 minuti
        $this->assertSame(600.0, $roi()['subscription']['yearly_cost']);
        $this->assertSame('0,0x', $roi()['roi']['formatted']);
    }

    public function test_after_a_year_the_subscription_is_asked_again(): void
    {
        $this->requireFromNow();
        $nina = $this->member('Nina Nuova', $this->planet);
        app(Activation::class)->applyCode($nina, $this->code(100));
        $this->actingAs($nina)->get(route('dashboard'))->assertOk();
        $this->travel(367)->days();
        $this->get(route('dashboard'))->assertRedirect(route('subscriptions.index'));
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('Hai un codice sconto?');
        $this->post(route('subscriptions.code'), ['discount_code' => $this->code(100)->code]);
        $this->get(route('dashboard'))->assertOk();
    }

    // ── Pagamento e impostazioni ─────────────────────────────────────────────

    public function test_payment_needs_a_real_method_and_is_declared_once(): void
    {
        $plan = $this->plan(['price_monthly' => 110]);
        $this->actingAs($member = $this->member('Mia Membro'));
        $this->get(route('subscriptions.index'))->assertSee('110 € al mese');
        $pay = fn (?string $method) => $this->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'billing' => 'monthly', 'payment_method' => $method]);
        $pay('free')->assertSessionHasErrors('payment_method');
        $pay(null)->assertSessionHasErrors('payment_method');
        $pay('card')->assertSessionHas('success');
        $pay('card')->assertSessionHas('error');
        $this->assertSame(['110.00', 'monthly'], [$member->pendingSubscription()->amount_due, $member->pendingSubscription()->billing]);
        $this->delete(route('subscriptions.cancel', $member->pendingSubscription()))->assertSessionHas('success');
        $this->assertNull($member->pendingSubscription());
    }

    public function test_admin_sets_the_rules_in_site_settings(): void
    {
        Livewire::actingAs($this->admin)->test(SiteSettingsPage::class)
            ->fillForm([Activation::SINCE => '2027-01-01 00:00', Activation::PAYMENT_INFO => "IBAN IT00X\nKommunity"])
            ->call('save')->assertHasNoFormErrors();
        $this->assertStringStartsWith('2027-01-01', SiteSetting::get(Activation::SINCE));
        $this->assertSame("IBAN IT00X\nKommunity", SiteSetting::get(Activation::PAYMENT_INFO));
    }

    public function test_migrations(): void
    {
        $migration = require database_path('migrations/2026_12_29_200001_create_subscription_discount_codes.php');
        $migration->down();
        $this->permissions(array_values(array_diff(PlanetAccess::ALL, [PlanetAccess::DISCOUNTS])));
        $migration->up();
        $this->assertContains(PlanetAccess::DISCOUNTS, json_decode(DB::table('chapter_leaders')->where('user_id', $this->leader->id)->value('permissions'), true));
    }
}
