<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Filament\Pages\FeatureUsagePage;
use App\Models\Event;
use App\Models\EventGuest;
use App\Models\FeatureFlag;
use App\Models\GiftInvite;
use App\Models\MemberMatch;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Notifications\EventGuestNotification;
use App\Services\EventGuests;
use App\Services\FeatureUsage;
use App\Services\FormSpamGuard;
use App\Services\MonthlyMeeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Ospiti agli eventi (flag event_guests) e pagina admin "Cosa funziona". */
class EventGuestsAndFeatureUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        $this->flag('event_guests');
    }

    private function flag(string $key, bool $on = true, ?array $settings = null): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on] + ($settings === null ? [] : ['settings' => $settings]));
        Cache::flush();
    }

    private function member(string $name, array $profile = []): User
    {
        $user = User::factory()->create(['name' => $name, 'last_seen_at' => now()]);
        $user->memberProfile->forceFill($profile + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'match_enabled' => true, 'status' => MemberProfileStatus::Active, 'phone' => '333 1234567'])->saveQuietly();

        return $user->fresh();
    }

    private function event(array $data = []): Event
    {
        return Event::query()->create($data + ['title' => 'Aperitivo di rete', 'slug' => 'aperitivo-' . Str::random(6), 'type' => 'online',
            'organizer_id' => User::factory()->create()->id, 'starts_at' => now()->addDays(5), 'meeting_url' => 'https://meet.example.test/stanza',
            'status' => 'scheduled', 'is_published' => true, 'audience_type' => 'all', 'guests_open' => true]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['name' => 'Carla Neri', 'email' => 'carla@example.test', 'profession' => 'Fotografa',
            FormSpamGuard::TIMESTAMP_FIELD => Crypt::encryptString((string) (time() - 60))];
    }

    private function guest(Event $event, array $data = []): EventGuest
    {
        return EventGuest::query()->create($data + ['event_id' => $event->id, 'name' => 'Carla Neri', 'email' => Str::random(8) . '@example.test',
            'profession' => 'Fotografa', 'locale' => 'it', 'token' => Str::random(32)]);
    }

    private function mails(string $kind): int
    {
        return Notification::sent(new AnonymousNotifiable, EventGuestNotification::class, fn ($n) => $n->kind === $kind)->count();
    }

    public function test_guest_joins_with_the_member_invitation_and_gets_the_link_by_email_only(): void
    {
        $anna = $this->member('Anna Rossi');
        $event = $this->event();
        $url = EventGuests::link($event, $anna);

        $this->get($url)->assertOk()->assertSee('Anna Rossi ti invita')->assertDontSee('meet.example.test');
        $this->post(route('event-guests.store', $event->slug), $this->form(['da' => $anna->fresh()->referral_code]))->assertRedirect($url);
        $this->get($url)->assertSee('controlla la tua email');

        $guest = EventGuest::query()->sole();
        $this->assertSame($anna->id, $guest->inviter_id);
        $this->assertSame(1, $this->mails('confirmed'));
        $mail = (new EventGuestNotification($guest, $event, 'confirmed'))->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString('meet.example.test', implode(' ', $mail->introLines));
        $this->get(route('event-guests.mine', $guest->token))->assertOk()->assertSee('meet.example.test');

        // Seconda iscrizione con la stessa email: nessun doppione
        $this->post(route('event-guests.store', $event->slug), $this->form());
        $this->assertSame(1, EventGuest::query()->count());

        $this->delete(route('event-guests.leave', $guest->token))->assertRedirect();
        $this->assertSame(0, EventGuest::query()->count());
    }

    public function test_public_page_is_hidden_when_it_should_be(): void
    {
        $this->get(route('event-guests.show', $this->event(['guests_open' => false])->slug))->assertNotFound();
        $this->get(route('event-guests.show', $this->event(['is_published' => false])->slug))->assertNotFound();
        $past = $this->event(['starts_at' => now()->subDay()]);
        $this->get(route('event-guests.show', $past->slug))->assertOk()->assertSee('sono chiuse')->assertDontSee('eg-name');
        $this->post(route('event-guests.store', $past->slug), $this->form());
        $this->assertSame(0, EventGuest::query()->count());

        $event = $this->event();
        $this->flag('event_guests', false);
        $this->get(route('event-guests.show', $event->slug))->assertNotFound();
        $this->actingAs($this->member('Anna Rossi'))->get(route('events.show', $event))->assertOk()->assertDontSee('Porta un ospite');
    }

    public function test_a_member_email_is_not_revealed(): void
    {
        $this->member('Bruno Verdi')->forceFill(['email' => 'bruno@example.test'])->save();
        $event = $this->event();
        $this->post(route('event-guests.store', $event->slug), $this->form(['email' => 'bruno@example.test']))->assertSessionHas('guest_joined');
        $this->assertSame(0, EventGuest::query()->count());
        $this->assertSame(1, $this->mails('member'));
        $this->assertSame(0, $this->mails('confirmed'));
    }

    public function test_bots_and_links_are_stopped(): void
    {
        $event = $this->event();
        $this->post(route('event-guests.store', $event->slug), $this->form([FormSpamGuard::HONEYPOT_FIELD => 'x']))->assertSessionHas('guest_joined');
        $this->post(route('event-guests.store', $event->slug), $this->form(['profession' => 'www.spam.example']))->assertSessionHasErrors('profession');
        $this->assertSame(0, EventGuest::query()->count());
    }

    public function test_guests_take_places_and_the_limit_holds(): void
    {
        $event = $this->event(['capacity' => 1]);
        $this->guest($event);
        $this->post(route('event-guests.store', $event->slug), $this->form())->assertSessionHas('error');
        $this->actingAs($this->member('Anna Rossi'))->post(route('events.register', $event), ['status' => 'attending'])->assertSessionHas('status', 'event-full');

        $this->flag('event_guests', true, ['massimo' => '1']);
        $open = $this->event();
        $this->guest($open);
        $this->get(route('event-guests.show', $open->slug))->assertSee('sono finiti');
    }

    public function test_event_page_shows_the_invitation_to_members_and_the_list_to_managers_only(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $member = $this->member('Anna Rossi');
        $this->actingAs($member)->get(route('events.show', $event))->assertOk()->assertSee('Porta un ospite')
            ->assertSee('da=' . $member->fresh()->referral_code)->assertDontSee($guest->email);
        $this->actingAs($member)->patch(route('events.guests.toggle', $event), ['open' => 0])->assertForbidden();
        $this->actingAs($member)->delete(route('events.guests.destroy', [$event, $guest]))->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('events.show', $event))->assertSee($guest->email);
        $this->actingAs($admin)->post(route('events.guests.attended', [$this->event(), $guest]))->assertNotFound();
        $this->actingAs($admin)->post(route('events.guests.attended', [$event, $guest]))->assertRedirect();
        $this->assertNotNull($guest->fresh()->attended_at);
        $this->actingAs($admin)->patch(route('events.guests.toggle', $event), ['open' => 0]);
        $this->assertFalse($event->fresh()->guests_open);
        $this->actingAs($admin)->delete(route('events.guests.destroy', [$event, $guest]));
        $this->assertSame(0, EventGuest::query()->count());
    }

    public function test_reminder_and_cancellation(): void
    {
        $event = $this->event(['starts_at' => now()->addHours(20)]);
        $this->guest($event, ['created_at' => now()->subDays(2)]);
        $this->guest($event); // iscrizione appena fatta: ha già la conferma
        EventGuest::query()->oldest('id')->first()->forceFill(['created_at' => now()->subDays(2)])->save();
        $this->artisan('kommunity:event-guests');
        $this->artisan('kommunity:event-guests');
        $this->assertSame(1, $this->mails('reminder'));

        $this->actingAs($this->admin())->patch(route('events.cancel', $event));
        $this->assertSame(2, $this->mails('cancelled'));
    }

    public function test_after_the_event_the_application_is_ready_to_send(): void
    {
        $anna = $this->member('Anna Rossi');
        $event = $this->event(['starts_at' => now()->subHours(15)]);
        $came = $this->guest($event, ['attended_at' => now(), 'inviter_id' => $anna->id, 'email' => 'carla@example.test']);
        $this->guest($event); // non si è presentata
        $this->artisan('kommunity:event-guests');
        $this->artisan('kommunity:event-guests');
        $this->assertSame(1, $this->mails('after'));

        $this->get(route('event-guests.apply', $came->token))->assertOk()->assertSee('value="carla@example.test"', false)->assertSee('value="Fotografa"', false);
        $this->post(route('membership.apply'), $this->form(['guest_token' => $came->token, 'phone' => '333 1234567', 'applicant_type' => 'privato']))
            ->assertSessionHasNoErrors()->assertSessionHas('membership_applied');
        $application = MembershipApplication::query()->sole();
        $this->assertSame([MembershipApplication::SOURCE_EVENT, $anna->id], [$application->source, $application->presenter_user_id]);
        $this->assertSame($application->id, $came->fresh()->membership_application_id);
        session()->flush();
        $this->get(route('event-guests.apply', $came->token))->assertRedirect(route('event-guests.mine', $came->token));
    }

    public function test_without_attendance_everyone_is_written_and_old_data_is_deleted(): void
    {
        $event = $this->event(['starts_at' => now()->subHours(15)]);
        $this->guest($event);
        $this->guest($event);
        $this->guest($this->event(['starts_at' => now()->subDays(91)]));
        $this->artisan('kommunity:event-guests');
        $this->assertSame(2, $this->mails('after'));
        $this->assertSame(2, EventGuest::query()->count());
    }

    public function test_monthly_meeting_is_open_to_guests_unless_told_otherwise(): void
    {
        $this->flag('monthly_meeting', true, ['ospiti' => '0']);
        $this->travelTo(now()->setDate(2027, 1, 5)->setTime(10, 0));
        $this->admin();
        app(MonthlyMeeting::class)->ensure();
        $this->assertFalse(Event::query()->where('slug', 'like', 'incontro-del-mese-%')->sole()->guests_open);
        Event::query()->delete();
        $this->flag('monthly_meeting', true, []);
        app(MonthlyMeeting::class)->ensure();
        $this->assertTrue(Event::query()->where('slug', 'like', 'incontro-del-mese-%')->sole()->guests_open);
    }

    public function test_usage_counts_people_and_gives_a_verdict(): void
    {
        $members = collect(range(1, 12))->map(fn ($i) => $this->member("Persona $i"));
        foreach (['gift_meeting', 'opportunity_board', 'my_contacts', 'event_guests', 'kmatch_network_growth'] as $key) {
            $this->flag($key);
        }
        FeatureFlag::query()->where('key', '!=', 'event_guests')->update(['created_at' => now()->subDays(60)]);
        $this->flag('kmatch_favors', false);
        $gift = fn (User $u, $when) => GiftInvite::query()->forceCreate(['user_id' => $u->id, 'member_id' => $members[11]->id, 'guest_name' => 'Ospite', 'guest_job' => 'Grafica',
            'reason' => 'Lavora bene', 'token' => Str::random(32), 'status' => 'pending', 'created_at' => $when, 'updated_at' => $when]);
        $gift($members[0], now()->subDays(3));
        $gift($members[0], now()->subDays(2));
        $gift($members[1], now()->subDays(4));
        $gift($members[2], now()->subDays(45));

        $rows = app(FeatureUsage::class)->features()->keyBy('name');
        $this->assertSame([2, 1, 'used'], [$rows['gift_meeting']['now'], $rows['gift_meeting']['before'], $rows['gift_meeting']['verdict']]);
        $this->assertSame('never', $rows['opportunity_board']['verdict']);
        $this->assertSame('early', $rows['event_guests']['verdict']);
        $this->assertSame('unknown', $rows['kmatch_network_growth']['verdict']);
        $this->assertSame('off', $rows['kmatch_favors']['verdict']);
    }

    public function test_journey_puts_each_person_at_the_first_missing_step(): void
    {
        $this->member('Senza Match');
        $away = $this->member('Lontana Persona');
        $away->forceFill(['last_seen_at' => now()->subDays(50)])->save();
        $this->member('Profilo Vuoto', ['onboarding_completed' => false]);
        $matched = $this->member('Con Match');
        MemberMatch::query()->create(['user_id' => $matched->id, 'matched_user_id' => $away->id, 'pair_key' => $matched->id . '-' . $away->id, 'score' => 70, 'status' => 'pending']);

        $rows = app(FeatureUsage::class)->journey()->keyBy('name');
        $names = fn (string $step): array => $rows[$step]['people']->pluck('name')->all();
        $this->assertSame(['Profilo Vuoto'], $names('Profilo completo'));
        $this->assertSame(['Lontana Persona'], $names('Visti negli ultimi 30 giorni'));
        $this->assertSame(['Senza Match'], $names('Hanno ricevuto un K-Meet'));
        $this->assertSame(['Con Match'], $names('Hanno un 1:1 in corso o fatto'));
        $this->assertSame(4, $rows->sum('stuck'));
    }

    public function test_usage_page_is_for_admins_only(): void
    {
        $this->actingAs($this->admin())->get(FeatureUsagePage::getUrl(panel: 'admin'))->assertOk()->assertSee('Il percorso di chi si iscrive')->assertSee('ferma qui');
        Role::findOrCreate('leader-capitolo', 'web');
        $leader = $this->member('Leader Pianeta');
        $leader->assignRole('leader-capitolo');
        $this->actingAs($leader)->get(FeatureUsagePage::getUrl(panel: 'admin'))->assertForbidden();
    }

    private function admin(): User
    {
        Role::findOrCreate('super-admin', 'web');
        $admin = $this->member('Team Kommunity');
        $admin->assignRole('super-admin');

        return $admin;
    }
}
