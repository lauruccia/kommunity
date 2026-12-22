<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\ChapterJoinRequest;
use App\Models\PlanetAnnouncement;
use App\Models\PlanetLog;
use App\Models\Profession;
use App\Models\User;
use App\Notifications\PlanetAnnouncementNotification;
use App\Notifications\PlanetNoticeNotification;
use App\Services\PlanetMembership;
use App\Support\PlanetAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Gestione Pianeta: avvisi, posti liberi, promemoria, ruoli, storico, comunicazioni programmate, esportazione, proposte. */
class PlanetExtrasTest extends PlanetAdminTestCase
{
    private function waiting(string $name, ?Chapter $planet = null): ChapterJoinRequest
    {
        $user = $this->member($name);
        $this->assertFalse(app(PlanetMembership::class)->join($user, $planet ?? $this->planet));

        return ChapterJoinRequest::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function role(string $name, array $permissions): int
    {
        return DB::table('planet_roles')->insertGetId(['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'permissions' => json_encode($permissions)]);
    }

    private function assertNotice(User $user, string $kind, int $times = 1): void
    {
        $this->assertCount($times, Notification::sent($user, PlanetNoticeNotification::class, fn ($n) => $n->kind === $kind), $kind);
    }

    public function test_removed_member_is_told_why_and_first_in_line_is_reported(): void
    {
        $member = $this->member('Mario', $this->planet);
        $this->planet->update(['max_members' => 2]);
        $first = $this->waiting('Prima In Fila');
        $this->waiting('Seconda In Fila');

        $this->actingAs($this->leader)
            ->delete(route('planet-admin.members.remove', [$this->planet, $member]), ['reason' => 'Assente da mesi'])->assertSessionHas('success');

        Notification::assertSentTo($member, PlanetNoticeNotification::class, fn ($n) => $n->kind === 'removed'
            && str_contains($n->toArray($member)['body'], 'Assente da mesi'));
        Notification::assertSentTo($this->leader, PlanetNoticeNotification::class, fn ($n) => $n->kind === 'free_seat' && $n->params['name'] === 'Prima In Fila');

        // Una volta sola, e chi arriva ora si mette in fila dietro
        $this->artisan('kommunity:planet-requests')->assertSuccessful();
        $this->assertNotice($this->leader, 'free_seat');
        $third = $this->waiting('Ultima Arrivata');
        $this->assertGreaterThan($first->waitlist_position, $third->waitlist_position);

        // Il primo può essere accettato; tolto il limite entra chiunque
        $this->post(route('planet-admin.requests.decide', [$this->planet, $first, 'accetta']))->assertSessionHas('success');
        $this->planet->update(['max_members' => null]);
        $this->assertTrue(app(PlanetMembership::class)->join($this->member('Libera'), $this->planet));
    }

    public function test_forgotten_requests_remind_leader_then_admin_once(): void
    {
        $this->planet->update(['max_members' => 1]);
        $this->waiting('In Attesa');
        $this->application();

        $this->artisan('kommunity:planet-requests');
        $this->assertNotice($this->leader, 'reminder', 0);

        $this->travel(3)->days();
        $this->artisan('kommunity:planet-requests');
        $this->artisan('kommunity:planet-requests');
        $this->assertNotice($this->leader, 'reminder');
        $this->assertNotice($this->admin, 'reminder', 0);
        Notification::assertSentTo($this->leader, PlanetNoticeNotification::class, fn ($n) => $n->kind === 'reminder' && $n->params['n'] === 2);

        $this->travel(4)->days();
        $this->artisan('kommunity:planet-requests');
        $this->artisan('kommunity:planet-requests');
        $this->assertNotice($this->leader, 'reminder');
        $this->assertNotice($this->admin, 'reminder');
    }

    public function test_leader_assigns_roles_only_within_own_permissions(): void
    {
        $events = $this->role('Eventi', ['events.manage']);
        $limits = $this->role('Limiti', ['limits.manage']);
        $chief = $this->role('Vice leader', ['events.manage']);
        $member = $this->member('Mario', $this->planet);
        $url = route('planet-admin.members.role', [$this->planet, $member]);

        $this->permissions([PlanetAccess::EVENTS]);
        $this->actingAs($this->leader)->patch($url, ['role_id' => $events])->assertForbidden();

        $this->permissions([PlanetAccess::EVENTS, PlanetAccess::ROLES]);
        $this->get(route('planet-admin.show', [$this->planet, 'membri']))->assertOk()->assertSee('Eventi')->assertDontSee('Vice leader')
            ->assertDontSee('Scarica in Excel');
        $this->patch($url, ['role_id' => $limits])->assertSessionHasErrors('role_id');
        $this->patch($url, ['role_id' => $chief])->assertSessionHasErrors('role_id');
        $this->patch($url, ['role_id' => $events])->assertSessionHasNoErrors();
        $this->assertTrue(PlanetAccess::can($member, $this->planet->id, PlanetAccess::EVENTS));
        $this->assertNotice($member, 'role_given');

        // non a sé stesso, né a chi ha un ruolo superiore al suo
        $this->patch(route('planet-admin.members.role', [$this->planet, $this->leader]), ['role_id' => $events])->assertForbidden();
        DB::table('chapter_member_roles')->where('user_id', $member->id)->update(['role_id' => $limits]);
        $this->patch($url, ['role_id' => ''])->assertForbidden();
        DB::table('chapter_member_roles')->where('user_id', $member->id)->update(['role_id' => $events]);
        $this->patch($url, ['role_id' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('chapter_member_roles', ['user_id' => $member->id]);
        $this->assertNotice($member, 'role_removed');
    }

    public function test_history_lists_decisions(): void
    {
        $member = $this->member('Mario Rossi', $this->planet);
        $application = $this->application();
        $this->actingAs($this->leader);
        $this->post(route('planet-admin.applications.decide', [$this->planet, $application, 'rifiuta']), ['reason' => 'Zona lontana']);
        $this->delete(route('planet-admin.members.remove', [$this->planet, $member]));
        $this->patch(route('planet-admin.limits.update', $this->planet), ['max_members' => 9, 'max_members_per_profession' => 1]);

        $this->get(route('planet-admin.show', [$this->planet, 'storico']))->assertOk()
            ->assertSee('Leo Leader non ha accettato la candidatura di Carla Candidata')->assertSee('Zona lontana')
            ->assertSee('Leo Leader ha tolto Mario Rossi dal Pianeta')->assertSee('Membri: 9.');
        $this->assertSame(3, PlanetLog::query()->count());

        $this->permissions([PlanetAccess::EVENTS]);
        $this->get(route('planet-admin.show', [$this->planet, 'storico']))->assertForbidden();
    }

    public function test_announcement_for_one_profession_scheduled_and_counted(): void
    {
        $notary = Profession::query()->create(['name' => 'Notaio', 'slug' => 'notaio', 'is_active' => true]);
        $in = $this->member('Nora Notaia', $this->planet);
        $in->memberProfile->professions()->attach($notary->id);
        $out = $this->member('Mario Muratore', $this->planet);
        $store = route('planet-admin.announcements.store', $this->planet);
        $data = ['title' => 'Solo notai', 'body' => 'Testo', 'profession_ids' => [$notary->id]];

        $this->actingAs($this->leader)->post($store, ['send_at' => now()->subHour()->format('Y-m-d\TH:i')] + $data)->assertSessionHasErrors('send_at');
        $this->post($store, ['send_at' => now()->addHours(2)->format('Y-m-d\TH:i')] + $data)->assertSessionHasNoErrors();
        $this->get(route('planet-admin.show', [$this->planet, 'comunicazioni']))->assertOk()->assertSee('Programmata')->assertSee('solo per: Notaio');
        $this->artisan('kommunity:planet-announcements');
        Notification::assertNotSentTo($in, PlanetAnnouncementNotification::class);
        $this->actingAs($in->fresh())->get(route('planet.announcements', $this->planet))->assertDontSee('Solo notai');

        $this->travel(3)->hours();
        $this->artisan('kommunity:planet-announcements');
        $this->artisan('kommunity:planet-announcements');
        Notification::assertSentToTimes($in, PlanetAnnouncementNotification::class, 1);
        Notification::assertNotSentTo($out, PlanetAnnouncementNotification::class);
        $this->assertSame(1, PlanetAnnouncement::query()->value('recipients_count'));

        $this->actingAs($out->fresh())->get(route('planet.announcements', $this->planet))->assertOk()->assertDontSee('Solo notai');
        $this->actingAs($in->fresh())->get(route('planet.announcements', $this->planet))->assertOk()->assertSee('Solo notai');
        $this->get(route('planet.announcements', $this->planet));
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'comunicazioni']))->assertSee('letta da 1 su 1');
    }

    public function test_member_search_and_excel_export(): void
    {
        $shy = $this->member('=Anna Bianchi', $this->planet);
        $shy->memberProfile->forceFill(['profession_other' => 'Architetta', 'show_email' => false])->saveQuietly();
        $open = $this->member('Bruno Verdi', $this->planet);
        $open->memberProfile->forceFill(['show_email' => true])->saveQuietly();

        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'membri', 'q' => 'archit']))
            ->assertOk()->assertSee('Anna Bianchi')->assertDontSee('Bruno Verdi');

        $file = $this->get(route('planet-admin.members.export', $this->planet))->assertOk()->baseResponse->getFile()->getPathname();
        $reader = new \OpenSpout\Reader\XLSX\Reader;
        $reader->open($file);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[$row->toArray()[0]] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertCount(4, $rows);
        $this->assertSame('Architetta', $rows['=Anna Bianchi'][1]);
        $this->assertNotContains($shy->email, $rows['=Anna Bianchi']);
        $this->assertContains($open->email, $rows['Bruno Verdi']);

        $this->permissions([PlanetAccess::ROLES]);
        $this->get(route('planet-admin.members.export', $this->planet))->assertForbidden();
    }

    public function test_waiting_person_can_accept_another_planet(): void
    {
        $this->planet->update(['max_members' => 1]);
        $request = $this->waiting('Nina');
        $nina = $request->user;
        $url = route('planet-admin.requests.propose', [$this->planet, $request]);
        $full = Chapter::query()->create(['name' => 'Pieno', 'slug' => 'pieno', 'is_active' => true, 'max_members' => 1]);
        $this->member('Unico', $full);

        $this->actingAs($this->leader)->get(route('planet-admin.show', $this->planet))->assertSee('Pianeta Roma')->assertDontSee('Pieno');
        $this->post($url, ['chapter_id' => $full->id])->assertSessionHasErrors('chapter_id');
        $this->post($url, ['chapter_id' => $this->other->id])->assertSessionHasNoErrors();
        $this->assertNotice($nina, 'proposal');

        $answer = route('planet.proposal.answer', [$request, 'accetta']);
        $this->post($answer)->assertForbidden();
        $this->actingAs($nina->fresh())->get(route('dashboard'))->assertOk()->assertSee('Entra in Pianeta Roma');
        $this->post($answer)->assertSessionHas('success');
        $this->assertTrue($this->other->hasActiveMember($nina->id));
        $this->assertSame('moved', $request->fresh()->status);
        $this->post($answer)->assertNotFound();
    }

    public function test_proposal_expired_keeps_the_place_in_line(): void
    {
        $this->planet->update(['max_members' => 1]);
        $request = $this->waiting('Nina');
        $request->update(['proposed_chapter_id' => $this->other->id]);
        $this->member('Occupa', $this->other);
        $this->other->update(['max_members' => 1]);

        $this->actingAs($request->user->fresh())->post(route('planet.proposal.answer', [$request, 'accetta']))->assertSessionHas('error');
        $this->assertSame('waitlist', $request->fresh()->status);
        $this->assertNull($request->fresh()->proposed_chapter_id);
    }

    public function test_buttons_open_on_the_managed_planet(): void
    {
        DB::table('chapter_leaders')->insert(['chapter_id' => $this->other->id, 'user_id' => $this->leader->id]);
        $this->actingAs($this->leader)->get(route('events.index', ['crea' => $this->other->id]))->assertOk()
            ->assertSee('createOpen: true', false)->assertSee('value="' . $this->other->id . '" selected', false);
        $this->get(route('events.index'))->assertSee('createOpen: false', false);

        // Il leader invita anche in un Pianeta che guida senza esserne membro
        $this->get(route('my.invites', ['pianeta' => $this->other->id]))->assertOk()->assertSee('Pianeta Roma');
        $this->post(route('my.invites.invite'), ['email' => 'x@example.com', 'chapter_id' => $this->other->id])->assertSessionHasNoErrors();
    }

    public function test_permissions_are_read_once_per_page(): void
    {
        DB::enableQueryLog();
        $this->actingAs($this->leader)->get(route('planet-admin.show', [$this->planet, 'membri']))->assertOk();
        $reads = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with($q['query'], 'select * from "chapter_leaders" where "user_id"'));
        $this->assertCount(1, $reads);
    }

    public function test_admin_removal_from_filament_notifies_and_is_logged(): void
    {
        $a = $this->member('Mario', $this->planet);
        $b = $this->member('Carla', $this->planet);
        DB::table('chapter_members')->insert(['chapter_id' => $this->other->id, 'user_id' => $b->id, 'status' => 'active', 'joined_at' => now()]);
        $this->actingAs($this->admin);

        \Livewire\Livewire::test(\App\Filament\Resources\Chapters\RelationManagers\MemberProfilesRelationManager::class, [
            'ownerRecord' => $this->planet, 'pageClass' => \App\Filament\Resources\Chapters\Pages\EditChapter::class,
        ])->callTableAction('rimuovi', $a->memberProfile, ['reason' => 'Doppione'])->assertHasNoTableActionErrors();
        \Livewire\Livewire::test(\App\Filament\Resources\Users\RelationManagers\UserPlanetsRelationManager::class, [
            'ownerRecord' => $b, 'pageClass' => \App\Filament\Resources\Users\Pages\EditUser::class,
        ])->callTableAction('rimuovi', $this->planet);

        foreach ([$a, $b] as $user) {
            $this->assertFalse($this->planet->hasActiveMember($user->id));
            $this->assertNotice($user, 'removed');
        }
        $this->assertSame($this->other->id, $b->memberProfile()->first()->active_chapter_id);
        $this->assertSame('Doppione', PlanetLog::query()->where('subject_id', $a->id)->value('note'));
    }
}
