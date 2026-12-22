<?php

namespace Tests\Feature;

use App\Enums\EventType;
use App\Enums\MemberProfileStatus;
use App\Models\Chapter;
use App\Models\ChapterInvitation;
use App\Models\ChapterJoinRequest;
use App\Models\Event;
use App\Models\MembershipApplication;
use App\Models\Profession;
use App\Models\User;
use App\Notifications\NewMembershipApplicationNotification;
use App\Notifications\PlanetAnnouncementNotification;
use App\Notifications\PlanetJoinDecisionNotification;
use App\Notifications\PlanetJoinRequestNotification;
use App\Services\PlanetMembership;
use App\Support\PlanetAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Limite di membri per Pianeta, permessi dei leader e pannello Gestione Pianeta. */
class PlanetAdminTest extends TestCase
{
    use RefreshDatabase;

    protected Chapter $planet;
    protected Chapter $other;
    protected User $leader;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->planet = Chapter::query()->create(['name' => 'Pianeta Milano', 'slug' => 'milano', 'is_active' => true]);
        $this->other = Chapter::query()->create(['name' => 'Pianeta Roma', 'slug' => 'roma', 'is_active' => true]);
        $this->leader = $this->member('Leo Leader', $this->planet);
        DB::table('chapter_leaders')->insert(['chapter_id' => $this->planet->id, 'user_id' => $this->leader->id]);
        $this->admin = $this->member('Ada Admin');
        $this->admin->assignRole(Role::findOrCreate('super-admin'));
        Notification::fake();
    }

    protected function member(string $name, ?Chapter $planet = null): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => true, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'active_chapter_id' => $planet?->id,
        ])->saveQuietly();
        if ($planet) {
            DB::table('chapter_members')->insert(['chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now()]);
        }

        return $user->fresh();
    }

    protected function permissions(array $permissions): void
    {
        DB::table('chapter_leaders')->where('user_id', $this->leader->id)->update(['permissions' => json_encode($permissions)]);
    }

    protected function application(?Chapter $planet = null): MembershipApplication
    {
        return MembershipApplication::query()->create([
            'source' => 'home', 'chapter_id' => ($planet ?? $this->planet)->id, 'name' => 'Carla Candidata',
            'email' => 'carla@example.com', 'phone' => '+39 333 1234567', 'applicant_type' => 'privato',
            'profession' => 'Architetta', 'locale' => 'it', 'status' => 'pending',
        ]);
    }

    // ── Limite di membri ─────────────────────────────────────────────────────

    public function test_registration_beyond_limit_creates_account_and_waits_for_a_decision(): void
    {
        $this->planet->update(['max_members' => 1]);
        $this->leader->forceFill(['referral_code' => 'leo'])->saveQuietly();

        $this->post('/register', [
            'name' => 'Nina Nuova', 'email' => 'nina@example.com', 'phone' => '+39 333 7654321',
            'invited_by_name' => 'Leo Leader', 'referral_code' => 'leo',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $nina = User::query()->where('email', 'nina@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($nina);
        $this->assertFalse($this->planet->hasActiveMember($nina->id));
        $this->assertNull($nina->memberProfile->active_chapter_id);
        $request = ChapterJoinRequest::query()->where('user_id', $nina->id)->firstOrFail();
        $this->assertSame('waitlist', $request->status);
        Notification::assertSentTo([$this->leader, $this->admin], PlanetJoinRequestNotification::class);

        // vede l'attesa in dashboard e non l'elenco dei membri
        $nina->forceFill(['email_verified_at' => now()])->save();
        $nina->memberProfile->forceFill(['onboarding_completed' => true])->saveQuietly();
        $this->actingAs($nina->fresh())->get(route('dashboard'))->assertOk()->assertSee('La tua richiesta per Pianeta Milano è in attesa');
        $this->get(route('directory.index'))->assertRedirect(route('dashboard'));
        $this->getJson(route('members.search'))->assertExactJson([]);

        // il leader accetta oltre il limite
        $this->actingAs($this->leader)->get(route('planet-admin.show', $this->planet))->assertOk()->assertSee('Nina Nuova');
        $this->post(route('planet-admin.requests.decide', [$this->planet, $request, 'accetta']))->assertSessionHas('success');
        $this->assertTrue($this->planet->hasActiveMember($nina->id));
        $this->assertSame($this->planet->id, $nina->memberProfile()->first()->active_chapter_id);
        Notification::assertSentTo($nina, PlanetJoinDecisionNotification::class, fn ($n) => $n->accepted);
    }

    public function test_member_invitation_waits_but_leader_invitation_enters_when_full(): void
    {
        $this->planet->update(['max_members' => 1]);
        $member = $this->member('Mario Membro', $this->planet);

        foreach ([[$member, false], [$this->leader, true]] as [$inviter, $enters]) {
            $guest = $this->member('Ospite ' . $inviter->id, $this->other);
            $invitation = ChapterInvitation::query()->create([
                'chapter_id' => $this->planet->id, 'invited_by_user_id' => $inviter->id, 'email' => $guest->email, 'status' => 'pending',
            ]);
            $this->actingAs($guest)->post(route('chapter.invite.accept', $invitation->token))->assertRedirect(route('dashboard'));

            $this->assertSame($enters, $this->planet->hasActiveMember($guest->id));
            // chi aspetta resta nel Pianeta in cui era
            $this->assertSame($enters ? $this->planet->id : $this->other->id, $guest->memberProfile()->first()->active_chapter_id);
        }
    }

    public function test_without_limit_everybody_enters(): void
    {
        $user = $this->member('Libero');
        $this->assertTrue(app(PlanetMembership::class)->join($user, $this->planet));
        $this->assertTrue($this->planet->hasActiveMember($user->id));
    }

    public function test_profession_over_limit_is_reviewed_and_can_be_removed(): void
    {
        $this->planet->update(['enforce_profession_limit' => true, 'max_members_per_profession' => 1]);
        $profession = Profession::query()->create(['name' => 'Notaio', 'slug' => 'notaio', 'is_active' => true]);
        $this->leader->memberProfile->forceFill(['profession_id' => $profession->id])->saveQuietly();
        $second = $this->member('Secondo Notaio', $this->planet);
        $second->memberProfile->forceFill(['profession_id' => $profession->id])->saveQuietly();

        app(PlanetMembership::class)->reviewProfession($second->memberProfile()->first());

        $request = ChapterJoinRequest::query()->where('user_id', $second->id)->firstOrFail();
        $this->assertSame('waitlist', $request->status);
        $this->assertTrue($this->planet->hasActiveMember($second->id));

        // senza "gestire membri" non può toglierlo
        $this->permissions([PlanetAccess::APPROVE]);
        $url = route('planet-admin.requests.decide', [$this->planet, $request, 'rifiuta']);
        $this->actingAs($this->leader)->post($url)->assertForbidden();
        $this->permissions([PlanetAccess::APPROVE, PlanetAccess::MEMBERS]);
        $this->post($url)->assertSessionHas('success');
        $this->assertFalse($this->planet->hasActiveMember($second->id));
    }

    // ── Candidature ──────────────────────────────────────────────────────────

    public function test_leader_decides_applications_of_own_planet_only(): void
    {
        $this->planet->update(['max_members' => 1]);
        $application = $this->application();
        $foreign = $this->application($this->other);

        $this->actingAs($this->leader)->get(route('planet-admin.show', $this->planet))->assertOk()->assertSee('Carla Candidata');
        $this->post(route('planet-admin.applications.decide', [$this->planet, $foreign, 'accetta']))->assertNotFound();
        $this->post(route('planet-admin.applications.decide', [$this->other, $foreign, 'accetta']))->assertForbidden();
        $this->post(route('planet-admin.applications.decide', [$this->planet, $application, 'accetta']))->assertSessionHas('success');

        $user = User::query()->where('email', 'carla@example.com')->firstOrFail();
        $this->assertTrue($this->planet->hasActiveMember($user->id));
        $this->assertSame('approved', $application->fresh()->status);
        $this->assertSame($this->leader->id, $application->fresh()->reviewed_by_user_id);
        Mail::assertSent(\App\Mail\MembershipApprovedMail::class);
    }

    public function test_application_notice_links_leader_and_admin_to_their_own_page(): void
    {
        $notice = new NewMembershipApplicationNotification($this->application());
        $this->assertStringContainsString('/gestione', $notice->toArray($this->leader)['url']);
        $this->assertStringContainsString('/admin/membership-applications', $notice->toArray($this->admin)['url']);
    }

    // ── Permessi ─────────────────────────────────────────────────────────────

    public function test_permissions_given_by_admin_are_enforced(): void
    {
        $this->permissions([PlanetAccess::EVENTS]);
        $this->actingAs($this->leader);

        $this->get(route('planet-admin.show', $this->planet))->assertOk()->assertSee('Crea un evento');
        foreach (['richieste', 'membri', 'comunicazioni', 'impostazioni'] as $section) {
            $this->get(route('planet-admin.show', [$this->planet, $section]))->assertForbidden();
        }
        $member = $this->member('Mario', $this->planet);
        $this->delete(route('planet-admin.members.remove', [$this->planet, $member]))->assertForbidden();
        $this->post(route('planet-admin.announcements.store', $this->planet), ['title' => 'a', 'body' => 'b'])->assertForbidden();
        $this->patch(route('planet-admin.limits.update', $this->planet), ['max_members' => 9, 'max_members_per_profession' => 1])->assertForbidden();
        $this->patch(route('planet-admin.details.update', $this->planet), ['description' => 'x'])->assertForbidden();

        $this->permissions([]);
        $this->get(route('planet-admin.index'))->assertForbidden();
    }

    public function test_members_and_other_leaders_have_no_access(): void
    {
        $this->actingAs($this->member('Mario', $this->planet))->get(route('planet-admin.index'))->assertForbidden();
        $this->actingAs($this->leader)->get(route('planet-admin.show', $this->other))->assertForbidden();
        $this->actingAs($this->admin)->get(route('planet-admin.show', $this->other))->assertOk();
    }

    public function test_planet_role_permissions_work_for_non_leaders(): void
    {
        $helper = $this->member('Sara Segretaria', $this->planet);
        $role = DB::table('planet_roles')->insertGetId(['name' => 'Segreteria', 'slug' => 'segreteria', 'permissions' => json_encode(['announcements'])]);
        DB::table('chapter_member_roles')->insert(['chapter_id' => $this->planet->id, 'user_id' => $helper->id, 'role_id' => $role]);

        $this->actingAs($helper)->get(route('planet-admin.show', $this->planet))->assertOk()->assertSee('Nuova comunicazione');
        $this->get(route('planet-admin.show', [$this->planet, 'membri']))->assertForbidden();
        $this->assertTrue($helper->hasPlanetPermission('announcements', $this->planet->id));
    }

    // ── Membri, comunicazioni, limiti ────────────────────────────────────────

    public function test_leader_removes_member_but_not_leaders(): void
    {
        $member = $this->member('Mario', $this->planet);
        $co = $this->member('Co Leader', $this->planet);
        DB::table('chapter_leaders')->insert(['chapter_id' => $this->planet->id, 'user_id' => $co->id]);

        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'membri']))->assertOk()->assertSee('Mario');
        $this->delete(route('planet-admin.members.remove', [$this->planet, $co]))->assertForbidden();
        $this->delete(route('planet-admin.members.remove', [$this->planet, $member]))->assertSessionHas('success');
        $this->assertFalse($this->planet->hasActiveMember($member->id));
        $this->assertModelExists($member);
    }

    public function test_announcement_reaches_members_and_is_readable_only_by_them(): void
    {
        $member = $this->member('Mario', $this->planet);
        $outsider = $this->member('Fuori', $this->other);

        $this->actingAs($this->leader)->post(route('planet-admin.announcements.store', $this->planet), [
            'title' => 'Cena di Natale', 'body' => "Ci vediamo\n<b>venerdì</b>", 'sent_by_email' => '1',
        ])->assertSessionHas('success');

        Notification::assertSentTo($member, PlanetAnnouncementNotification::class, fn ($n, $channels) => in_array('mail', $channels, true));
        Notification::assertNotSentTo([$outsider, $this->leader], PlanetAnnouncementNotification::class);

        $this->get(route('planet-admin.show', [$this->planet, 'comunicazioni']))->assertOk()->assertSee('Cena di Natale');
        $this->actingAs($member)->get(route('planet.announcements', $this->planet))->assertOk()
            ->assertSee('Cena di Natale')->assertDontSee('<b>venerdì</b>', false);
        $this->actingAs($outsider)->get(route('planet.announcements', $this->planet))->assertForbidden();
    }

    public function test_leader_changes_limits_and_can_clear_them(): void
    {
        $url = route('planet-admin.limits.update', $this->planet);
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'impostazioni']))->assertOk();
        $this->patch($url, ['max_members' => 30, 'max_members_per_profession' => 2, 'enforce_profession_limit' => '1'])->assertSessionHas('success');
        $this->assertSame(30, $this->planet->fresh()->max_members);
        $this->assertTrue($this->planet->fresh()->enforce_profession_limit);
        $this->patch($url, ['max_members' => '', 'max_members_per_profession' => 2]);
        $this->assertNull($this->planet->fresh()->max_members);
    }

    // ── Eventi ───────────────────────────────────────────────────────────────

    public function test_leader_creates_draft_then_edits_and_publishes(): void
    {
        $this->actingAs($this->leader)->get(route('events.index'))->assertOk();
        $data = ['title' => 'Aperitivo', 'type' => EventType::Networking->value, 'starts_at' => now()->addWeek()->format('Y-m-d H:i')];
        $this->post(route('events.store'), $data + ['chapter_id' => $this->planet->id]);
        $event = Event::query()->firstOrFail();
        $this->assertFalse($event->is_published);

        $this->get(route('events.edit', $event))->assertOk()->assertSee('Aperitivo');
        $this->patch(route('events.update', $event), ['title' => 'Aperitivo lungo', 'is_published' => '1'] + $data)->assertSessionHasNoErrors();
        $this->assertTrue($event->fresh()->is_published);
        $this->assertSame('Aperitivo lungo', $event->fresh()->title);
        $this->get(route('planet-admin.show', [$this->planet, 'eventi']))->assertOk()->assertSee('Aperitivo lungo');

        $this->post(route('events.store'), $data + ['chapter_id' => $this->other->id])->assertSessionHasErrors('chapter_id');
        $this->permissions([PlanetAccess::MEMBERS]);
        $this->patch(route('events.update', $event), $data)->assertForbidden();
        $this->patch(route('events.cancel', $event))->assertForbidden();
    }

    // ── Admin ────────────────────────────────────────────────────────────────

    public function test_admin_sets_permissions_and_removing_leader_clears_legacy_field(): void
    {
        $this->planet->update(['leader_id' => $this->leader->id]);
        $this->actingAs($this->admin);
        $table = \Livewire\Livewire::test(\App\Filament\Resources\Chapters\RelationManagers\ChapterLeadersRelationManager::class, [
            'ownerRecord' => $this->planet, 'pageClass' => \App\Filament\Resources\Chapters\Pages\EditChapter::class,
        ]);
        $table->callTableAction('permessi', $this->leader, ['permissions' => [PlanetAccess::EVENTS]])->assertHasNoTableActionErrors();
        $this->assertSame([PlanetAccess::EVENTS], json_decode(DB::table('chapter_leaders')->value('permissions'), true));
        $this->assertFalse(PlanetAccess::can($this->leader, $this->planet->id, PlanetAccess::MEMBERS));

        $table->callTableAction('rimuovi_leader', $this->leader);
        $this->assertSame([], PlanetAccess::chapterIds($this->leader));
    }

    public function test_admin_pages_show_and_decide_waiting_requests(): void
    {
        $this->planet->update(['max_members' => 1]);
        $user = $this->member('In Attesa');
        app(PlanetMembership::class)->join($user, $this->planet);
        $request = ChapterJoinRequest::query()->firstOrFail();
        $application = $this->application();

        $this->actingAs($this->admin);
        \Livewire\Livewire::test(\App\Filament\Resources\ChapterJoinRequests\Pages\ListChapterJoinRequests::class)
            ->assertCanSeeTableRecords([$request])
            ->callTableAction('approva', $request);
        $this->assertSame('accepted', $request->fresh()->status);

        \Livewire\Livewire::test(\App\Filament\Resources\MembershipApplications\Pages\ListMembershipApplications::class)
            ->callTableAction('approva', $application, ['chapter_id' => $this->other->id]);
        $this->assertSame('approved', $application->fresh()->status);
        $this->get('/admin/chapters')->assertOk();
        $this->get('/admin/chapters/' . $this->planet->id . '/edit')->assertOk();
    }
}
