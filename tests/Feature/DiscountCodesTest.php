<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Filament\Pages\DiscountCodesPage;
use App\Filament\Resources\MemberSubscriptions\Pages\ListMemberSubscriptions;
use App\Models\MemberSubscription;
use App\Models\SubscriptionDiscountCode;
use App\Models\SubscriptionPlan;
use App\Services\DiscountCodes;
use App\Support\PlanetAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Codici sconto mensili per l'abbonamento annuale. */
class DiscountCodesTest extends PlanetAdminTestCase
{
    private function plan(array $data = []): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create($data + [
            'name' => 'Kommunity', 'slug' => 'kommunity', 'plan_type' => 'directory_and_page',
            'price_monthly' => 0, 'price_yearly' => 1200, 'is_active' => true,
        ]);
    }

    private function code(int $percent): SubscriptionDiscountCode
    {
        return app(DiscountCodes::class)->current($this->planet)->firstWhere('percent', $percent);
    }

    public function test_leader_finds_the_four_codes_of_the_month_ready(): void
    {
        $this->plan();
        $url = route('planet-admin.show', [$this->planet, 'codici']);

        $this->actingAs($this->leader)->get(route('dashboard'))->assertSee(route('discount-codes.index'));
        $this->get(route('discount-codes.index'))->assertRedirect($url);
        $page = $this->get($url)->assertOk()->assertSee('Paga 300 € invece di 1.200 €')->assertSee('Non paga nulla');

        $codes = SubscriptionDiscountCode::query()->orderBy('percent')->get();
        $this->assertSame([25, 50, 75, 100], $codes->pluck('percent')->all());
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^MILANO-' . $code->percent . '-[2-9A-Z]{5}$/', $code->code);
            $page->assertSee($code->code);
        }

        $this->get($url)->assertOk();
        $this->assertSame(4, SubscriptionDiscountCode::query()->count(), 'Riaprire la pagina non crea altri codici');
    }

    public function test_only_who_has_the_permission_sees_the_codes(): void
    {
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->other, 'codici']))->assertForbidden();
        $this->actingAs($this->member('Mia Membro', $this->planet))->get(route('discount-codes.index'))->assertForbidden();

        $this->permissions([PlanetAccess::APPROVE]);
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'codici']))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('discount-codes.index'));
        $this->post(route('planet-admin.discounts.replace', [$this->planet, $this->code(50)]))->assertForbidden();
    }

    public function test_discounts_are_applied_to_the_yearly_price(): void
    {
        $plan = $this->plan();
        foreach ([25 => '900.00', 50 => '600.00', 75 => '300.00', 100 => '0.00'] as $percent => $due) {
            $member = $this->member('Membro ' . $percent);
            // Minuscole, spazi e un prezzo inventato non cambiano nulla
            $this->actingAs($member)->post(route('subscriptions.request'), [
                'plan_id' => $plan->id, 'billing' => 'monthly', 'amount_due' => 1, 'payment_method' => $percent === 100 ? null : 'bank_transfer',
                'discount_code' => ' ' . strtolower($this->code($percent)->code) . ' ',
            ])->assertSessionHas('success');

            $sub = $member->pendingSubscription();
            $this->assertSame([$due, '1200.00', $percent, 'yearly'], [$sub->amount_due, $sub->list_price, $sub->discount_percent, $sub->billing]);
            $this->assertSame($percent === 100 ? PaymentMethod::Free : PaymentMethod::BankTransfer, $sub->payment_method);
            $this->get(route('subscriptions.index'))->assertOk()->assertSee($percent === 100 ? 'Non devi pagare nulla' : 'Da pagare');
        }
        $this->assertSame(1, $this->code(50)->uses_count);
    }

    public function test_wrong_expired_and_replaced_codes_are_refused(): void
    {
        $plan = $this->plan();
        $member = $this->member('Mia Membro');
        $old = $this->code(100);
        $this->actingAs($this->leader)->post(route('planet-admin.discounts.replace', [$this->planet, $old]))->assertSessionHas('success');
        $this->post(route('planet-admin.discounts.replace', [$this->planet, $old]))->assertNotFound();
        $this->assertSame(1, SubscriptionDiscountCode::query()->usable()->where('percent', 100)->count());
        $good = $this->code(100);
        $this->assertNotSame($old->code, $good->code);

        $ask = fn (string $code) => $this->actingAs($member)->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'payment_method' => 'paypal', 'discount_code' => $code]);
        $ask($old->code)->assertSessionHas('error');
        $ask('MILANO-100-XXXXX')->assertSessionHas('error');
        $this->travelTo(now()->addMonthNoOverflow());
        $ask($good->code)->assertSessionHas('error');
        $this->assertSame(0, MemberSubscription::query()->count());
        $this->assertNotSame($good->code, $this->code(100)->code, 'Il mese dopo il codice è nuovo');
    }

    public function test_code_is_valid_until_the_last_minute_of_the_month(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(23, 59));
        $code = $this->code(25);
        $this->assertSame('31/01/2027', $code->expiresAt()->format('d/m/Y'));
        $this->assertNotNull(app(DiscountCodes::class)->find($code->code));
        $this->travelTo(now()->addMinute());
        $this->assertNull(app(DiscountCodes::class)->find($code->code));
    }

    public function test_quote_shows_the_price_before_sending(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->member('Mia Membro'));
        $this->postJson(route('subscriptions.quote'), ['plan_id' => $plan->id, 'code' => $this->code(50)->code])
            ->assertJson(['ok' => true, 'free' => false, 'message' => 'Sconto del 50%: paghi 600 € invece di 1.200 € per un anno.']);
        $this->postJson(route('subscriptions.quote'), ['plan_id' => $plan->id, 'code' => $this->code(100)->code])->assertJson(['ok' => true, 'free' => true]);
        $this->postJson(route('subscriptions.quote'), ['plan_id' => $plan->id, 'code' => 'BOH'])->assertJson(['ok' => false]);

        $this->get(route('subscriptions.index', ['codice' => 'MILANO-50-AAAAA']))->assertOk()
            ->assertSee('MILANO-50-AAAAA')->assertSee('€1.200')->assertDontSee('Mensile');
    }

    public function test_without_code_the_full_price_is_due_and_free_cannot_be_chosen(): void
    {
        $plan = $this->plan();
        $this->actingAs($member = $this->member('Mia Membro'));
        $this->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'payment_method' => 'free'])->assertSessionHas('error');
        $this->post(route('subscriptions.request'), ['plan_id' => $plan->id])->assertSessionHas('error');
        $this->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'payment_method' => 'card'])->assertSessionHas('success');
        $this->assertSame('1200.00', $member->pendingSubscription()->amount_due);
    }

    public function test_admin_sees_every_code_and_can_replace_one(): void
    {
        $this->plan();
        $this->actingAs($this->admin);
        $page = Livewire::test(DiscountCodesPage::class)->assertOk()->assertSee('Pianeta Milano')->assertSee('Pianeta Roma');
        $this->assertSame(12, SubscriptionDiscountCode::query()->count()); // generali + 2 Pianeti
        $general = SubscriptionDiscountCode::query()->whereNull('chapter_id')->where('percent', 75)->first();
        $page->assertSee($general->code)->call('replaceCode', $general->id)->assertDontSee($general->code);
        $this->get(DiscountCodesPage::getUrl(panel: 'admin'))->assertOk()->assertSee('A cosa serve questa pagina');

        $this->actingAs($this->leader)->get(DiscountCodesPage::getUrl(panel: 'admin'))->assertForbidden();
    }

    public function test_admin_approves_for_one_year_knowing_the_amount(): void
    {
        $plan = $this->plan();
        $member = $this->member('Mia Membro');
        $this->actingAs($member)->post(route('subscriptions.request'), ['plan_id' => $plan->id, 'payment_method' => 'paypal', 'discount_code' => $this->code(75)->code]);
        $sub = $member->pendingSubscription();

        $this->actingAs($this->admin);
        $page = Livewire::test(ListMemberSubscriptions::class)->assertSee('300 €')->assertSee($this->code(75)->code)->mountTableAction('approve', $sub);
        $this->assertStringContainsString('ricevuto 300 €', $page->instance()->getMountedTableAction()->getModalDescription());
        $page->callMountedTableAction()->assertHasNoTableActionErrors();
        $sub->refresh();
        $this->assertSame(SubscriptionStatus::Active, $sub->status);
        $this->assertTrue($sub->ends_at->isSameDay(now()->addYear()));
    }

    public function test_migration_gives_the_permission_to_who_had_them_all(): void
    {
        $migration = require database_path('migrations/2026_12_29_200001_create_subscription_discount_codes.php');
        $migration->down();
        $this->permissions(array_values(array_diff(PlanetAccess::ALL, [PlanetAccess::DISCOUNTS])));
        $migration->up();
        $this->assertContains(PlanetAccess::DISCOUNTS, json_decode(DB::table('chapter_leaders')->where('user_id', $this->leader->id)->value('permissions'), true));
    }

    private function shared(SubscriptionDiscountCode $code, \App\Models\User $sender): string
    {
        return route('discount-codes.open', ['code' => $code->code, 'da' => $sender->ensureReferralCode()]);
    }

    public function test_shared_link_takes_a_new_person_from_registration_to_the_subscription(): void
    {
        $this->plan();
        $code = $this->code(50);
        $link = $this->shared($code, $this->leader);
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'codici']))->assertSee(rawurlencode($link));
        auth()->logout();

        $register = $this->get($link)->assertRedirect(route('register', ['ref' => $this->leader->referral_code, 'planet' => 'milano']))->headers->get('Location');
        $this->get($register)->assertOk()->assertSee($code->code)->assertSee('sconto del 50%');
        $this->post(route('register'), [
            'name' => 'Nina Nuova', 'email' => 'nina@example.com', 'phone' => '+39 333 1234567', 'invited_by_name' => 'Leo Leader',
            'referral_code' => $this->leader->referral_code, 'password' => 'Password-123!', 'password_confirmation' => 'Password-123!',
        ])->assertSessionHasNoErrors();
        $nina = \App\Models\User::query()->where('email', 'nina@example.com')->firstOrFail();
        $this->assertTrue($this->planet->hasActiveMember($nina->id));

        // L'email di conferma aperta in un altro browser: sessione nuova
        auth()->logout();
        $this->flushSession();
        $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $nina->id, 'hash' => sha1($nina->email)]))
            ->assertSessionHas('url.intended', route('subscriptions.index', ['codice' => $code->code]));
        $this->actingAs($nina->fresh())->get(route('subscriptions.index'))->assertOk()->assertSee($code->code);
    }

    public function test_shared_link_for_members_goes_to_the_subscription_also_after_login(): void
    {
        $this->plan();
        $link = $this->shared($code = $this->code(25), $this->leader);
        $target = route('subscriptions.index', ['codice' => $code->code]);
        $member = $this->member('Mia Membro');
        $this->get($link);
        $this->post(route('login'), ['email' => $member->email, 'password' => 'password'])->assertRedirect($target);
        $this->get($link)->assertRedirect($target);
    }

    public function test_link_sent_by_an_admin_leads_into_the_planet_of_the_code(): void
    {
        $code = $this->code(75);
        $this->get($this->shared($code, $this->admin))->assertRedirect(route('register', ['ref' => $this->leader->ensureReferralCode(), 'planet' => 'milano']));
        $general = app(DiscountCodes::class)->current(null)->first();
        $this->get($this->shared($general, $this->admin))->assertRedirect(route('register', ['ref' => $this->admin->ensureReferralCode()]));
    }

    public function test_link_with_an_expired_code_still_invites_but_without_discount(): void
    {
        $link = $this->shared($this->code(100), $this->leader);
        $this->travelTo(now()->addMonthNoOverflow());
        $register = $this->get($link)->assertRedirect()->headers->get('Location');
        $this->get($register)->assertOk()->assertSee('non è più valido');
        $this->get(route('discount-codes.open', ['code' => 'INVENTATO']))->assertRedirect(route('login'))->assertSessionHas('error');
    }
}
