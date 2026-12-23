<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Enums\ReferralStatus;
use App\Models\Chapter;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\KMatchReminderNotification;
use App\Notifications\ReferralClientConfirmedNotification;
use App\Notifications\ReferralConfirmedNotification;
use App\Notifications\ReferralValueDeclaredNotification;
use App\Services\KMatch\KMatchValue;
use App\Services\ReferralContacts;
use App\Services\ReferralScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReferralFlowTest extends TestCase
{
    use RefreshDatabase;

    private Chapter $marte;

    private Chapter $venere;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->marte = Chapter::query()->create(['name' => 'Marte', 'slug' => 'marte', 'is_active' => true]);
        $this->venere = Chapter::query()->create(['name' => 'Venere', 'slug' => 'venere', 'is_active' => true]);
    }

    private function member(string $name, ?Chapter $planet): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'is_visible_in_directory' => true, 'active_chapter_id' => $planet?->id,
        ])->saveQuietly();
        if ($planet) {
            DB::table('chapter_members')->insert([
                'chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active',
                'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user->fresh();
    }

    private function admin(): User
    {
        Role::findOrCreate('super-admin', 'web');
        $admin = $this->member('Ada Admin', null);
        $admin->assignRole('super-admin');

        return $admin;
    }

    private function match(User $a, User $b, string $status = MemberMatch::STATUS_CONTACTED): MemberMatch
    {
        return MemberMatch::query()->create([
            'user_id' => $a->id, 'matched_user_id' => $b->id, 'pair_key' => MemberMatch::pairKey($a->id, $b->id),
            'score' => 60, 'status' => $status, 'source' => 'auto',
        ]);
    }

    private function referral(User $sender, User $pro, User $client, array $extra = []): Referral
    {
        return Referral::query()->create($extra + [
            'sender_id' => $sender->id, 'recipient_id' => $pro->id, 'client_user_id' => $client->id,
            'title' => 'Segnalazione', 'priority' => '3', 'status' => ReferralStatus::InProgress, 'is_public' => true,
        ]);
    }

    // ── 1. Tra Pianeti diversi ─────────────────────────────────────────────

    public function test_people_met_through_kmatch_in_another_planet_can_be_referred(): void
    {
        $sara = $this->member('Sara Segnala', $this->marte);
        $carla = $this->member('Carla Cliente', $this->marte);
        $paolo = $this->member('Paolo Pro', $this->venere);
        $payload = ['recipient_id' => $paolo->id, 'client_user_id' => $carla->id, 'description' => 'Le serve un sito'];

        $this->actingAs($sara)->post(route('referrals.store'), $payload)->assertForbidden();

        // Un match solo proposto non basta: non si sono ancora parlati
        $match = $this->match($sara, $paolo, MemberMatch::STATUS_PROPOSED);
        $this->actingAs($sara)->post(route('referrals.store'), $payload)->assertForbidden();

        $match->update(['status' => MemberMatch::STATUS_CONTACTED]);
        $this->actingAs($sara)->post(route('referrals.store'), $payload)->assertRedirect();
        $this->assertSame(1, Referral::query()->count());
        // vale anche al contrario, per chi è stato contattato
        $this->assertTrue(app(ReferralContacts::class)->idsFor($paolo)->contains($sara->id));
    }

    public function test_one_to_one_opens_referrals_only_after_the_meeting(): void
    {
        $sara = $this->member('Sara Segnala', $this->marte);
        $paolo = $this->member('Paolo Pro', $this->venere);
        $oto = OneToOneRequest::query()->create([
            'requester_id' => $sara->id, 'recipient_id' => $paolo->id, 'requested_at' => now()->addDay(),
            'meeting_mode' => 'online', 'goal' => 'Conoscerci', 'status' => OneToOneStatus::Accepted,
        ]);
        $contacts = app(ReferralContacts::class);

        $this->assertFalse($contacts->idsFor($sara)->contains($paolo->id));

        $oto->update(['requested_at' => now()->subDay()]);
        $this->assertTrue($contacts->idsFor($sara)->contains($paolo->id));
        $this->assertFalse($contacts->idsFor($sara)->contains($sara->id));

        $this->actingAs($sara)->get(route('referrals.index', ['da_1to1' => $oto->id]))->assertOk()
            ->assertSee(__('oto.ref_prefill_banner', ['name' => 'Paolo Pro']));
    }

    public function test_member_without_planet_can_refer_people_met_and_kmatch_reminder_prefills_the_form(): void
    {
        $sara = $this->member('Sara Segnala', null);
        $paolo = $this->member('Paolo Pro', $this->venere);
        $this->actingAs($sara)->get(route('referrals.index'))->assertOk()->assertSee(__('referrals.form.empty_title'));

        $match = $this->match($sara, $paolo, MemberMatch::STATUS_BOOKED);
        $url = (new KMatchReminderNotification($match, 'value'))->toArray($sara)['url'];
        $this->actingAs($sara)->get($url)->assertOk()
            ->assertSee(__('referrals.form.prefill_banner', ['name' => 'Paolo Pro']));
    }

    public function test_kmatch_value_counts_the_match_as_professional_or_as_client(): void
    {
        $sara = $this->member('Sara', $this->marte);
        $paolo = $this->member('Paolo', $this->venere);
        $terzo = $this->member('Terzo', $this->marte);
        $this->match($sara, $paolo);
        $this->referral($sara, $paolo, $terzo, ['declared_value' => 100]);
        $this->referral($sara, $terzo, $paolo, ['declared_value' => 50]);
        $this->referral($terzo, $sara, $paolo, ['declared_value' => 999]); // segnalata da altri: non viene dal match

        $value = app(KMatchValue::class)->forUser($sara->id);
        $this->assertSame(150.0, $value['value']);
        $this->assertSame(2, $value['count']);
    }

    // ── 2. Meno passaggi ───────────────────────────────────────────────────

    public function test_client_confirmation_closes_the_referral_and_gives_points_without_admin(): void
    {
        $admin = $this->admin();
        [$sara, $paolo, $carla] = [$this->member('Sara', $this->marte), $this->member('Paolo', $this->marte), $this->member('Carla', $this->marte)];
        $ref = $this->referral($sara, $paolo, $carla);

        // L'importo è facoltativo
        $this->actingAs($paolo)->patch(route('referrals.declare', $ref), [])->assertSessionHasNoErrors();
        $this->assertSame(ReferralStatus::Completed, $ref->fresh()->status);
        Notification::assertSentTo($carla, ReferralValueDeclaredNotification::class, fn ($n) => $n->toArray($carla)['body'] === __('push.referral_declared_body_client', ['pro' => 'Paolo'])
            && str_contains($n->toArray($carla)['url'], 'tab=segnalato'));
        $this->assertSame(0, app(ReferralScoreService::class)->summaryFor($sara->id)['points']);
        $this->actingAs($carla)->get(route('referrals.index', ['tab' => 'segnalato']))->assertOk()->assertSee(__('referrals.actions.client_confirm'));

        // Solo il cliente può confermare
        $this->actingAs($sara)->patch(route('referrals.client-confirm', $ref))->assertForbidden();
        $this->actingAs($carla)->patch(route('referrals.client-confirm', $ref))->assertRedirect();

        $this->assertSame(ReferralStatus::Confirmed, $ref->fresh()->status);
        $this->assertSame(50, app(ReferralScoreService::class)->summaryFor($sara->id)['points']);
        Notification::assertSentTo($sara, ReferralConfirmedNotification::class);
        Notification::assertSentTo($admin, ReferralClientConfirmedNotification::class);

        // L'admin può annullarla: i punti spariscono
        $this->actingAs($admin)->get(route('referrals.index', ['tab' => 'moderazione']))->assertOk()->assertSee(__('referrals.actions.reject'));
        $this->actingAs($admin)->patch(route('referrals.validate', $ref), ['decision' => 'reject'])->assertRedirect();
        $this->assertSame(0, app(ReferralScoreService::class)->summaryFor($sara->id)['points']);
    }

    public function test_admin_can_confirm_when_the_client_does_not_answer(): void
    {
        [$sara, $paolo, $carla] = [$this->member('Sara', $this->marte), $this->member('Paolo', $this->marte), $this->member('Carla', $this->marte)];
        $ref = $this->referral($sara, $paolo, $carla, ['status' => ReferralStatus::Completed]);

        $this->actingAs($this->admin())->patch(route('referrals.validate', $ref), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(50, app(ReferralScoreService::class)->summaryFor($sara->id)['points']);
    }

    public function test_closed_referral_cannot_be_reopened_by_participants(): void
    {
        [$sara, $paolo, $carla] = [$this->member('Sara', $this->marte), $this->member('Paolo', $this->marte), $this->member('Carla', $this->marte)];
        $ref = $this->referral($sara, $paolo, $carla, ['status' => ReferralStatus::Rejected]);

        $this->actingAs($paolo)->patch(route('referrals.declare', $ref), ['declared_value' => 10])->assertStatus(422);
        $this->actingAs($sara)->patch(route('referrals.status', $ref), ['status' => 'in_progress'])->assertStatus(422);
        $this->assertSame(ReferralStatus::Rejected, $ref->fresh()->status);
    }

    // ── 3. Classifica ──────────────────────────────────────────────────────

    public function test_leaderboard_counts_referrals_not_euros(): void
    {
        [$ricca, $attiva, $prima] = [$this->member('Ricca', $this->marte), $this->member('Attiva', $this->marte), $this->member('Prima', $this->marte)];
        $x = $this->member('X', $this->marte);
        $this->referral($ricca, $attiva, $x, ['status' => ReferralStatus::Confirmed, 'approved_value' => 20000, 'approved_at' => now()]);
        $this->referral($prima, $attiva, $x, ['status' => ReferralStatus::Confirmed, 'approved_at' => now()->subWeek()]);
        $this->referral($attiva, $ricca, $x, ['status' => ReferralStatus::Confirmed, 'approved_at' => now()]);
        // Confermata dal cliente con il vecchio percorso, mai validata da un admin: ora conta
        $this->referral($attiva, $ricca, $x, ['status' => ReferralStatus::ClientConfirmed, 'client_confirmed_at' => now()]);

        $board = app(ReferralScoreService::class)->leaderboard();
        $this->assertSame(['Attiva', 'Prima', 'Ricca'], $board->map(fn ($r) => $r['user']->name)->all());
        $this->assertSame([100, 50, 50], $board->pluck('points')->all());

        // Gli importi degli altri non si vedono in classifica
        $this->actingAs($x)->get(route('referrals.index', ['tab' => 'classifica']))->assertOk()
            ->assertSee(__('referrals.leaderboard.how_body'))->assertDontSee('20.000,00');
    }
}
