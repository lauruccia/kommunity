<?php

namespace Tests\Feature;

use App\Filament\Resources\Chapters\Pages\EditChapter;
use App\Filament\Resources\Chapters\RelationManagers\JoinRequestsRelationManager;
use App\Mail\InvitationAcceptedMail;
use App\Models\ChapterInvitation;
use App\Models\ChapterJoinRequest;
use App\Models\User;
use App\Notifications\PlanetJoinRequestNotification;
use App\Notifications\PlanetNewMemberNotification;
use App\Services\PlanetMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/** I leader ricevono l'avviso quando una persona entra nel loro Pianeta, una volta sola. */
class PlanetNewMemberTest extends PlanetAdminTestCase
{
    private function register(User $inviter): User
    {
        $inviter->forceFill(['referral_code' => 'codice'])->saveQuietly();
        $this->post('/register', [
            'name' => 'Nina Nuova', 'email' => 'nina@example.com', 'phone' => '+39 333 7654321',
            'invited_by_name' => 'Chi Invita', 'referral_code' => 'codice',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        return User::query()->where('email', 'nina@example.com')->firstOrFail();
    }

    private function invite(User $inviter, User $guest): void
    {
        $invitation = ChapterInvitation::query()->create([
            'chapter_id' => $this->planet->id, 'invited_by_user_id' => $inviter->id, 'email' => $guest->email, 'status' => 'pending',
        ]);
        $this->actingAs($guest)->post(route('chapter.invite.accept', $invitation->token))->assertRedirect(route('dashboard'));
    }

    public function test_registration_from_a_member_link_notifies_every_leader_of_that_planet_only(): void
    {
        $second = $this->member('Lia Leader', $this->planet);
        $this->planet->update(['leader_id' => $second->id]);
        $foreign = $this->member('Rino Roma', $this->other);
        $this->other->update(['leader_id' => $foreign->id]);
        $member = $this->member('Mario Membro', $this->planet);

        $nina = $this->register($member);

        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
        Notification::assertSentToTimes($second, PlanetNewMemberNotification::class, 1);
        Notification::assertNotSentTo([$foreign, $member, $nina], PlanetNewMemberNotification::class);
    }

    public function test_leader_is_notified_when_someone_uses_the_leader_own_link(): void
    {
        $this->register($this->leader);
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_full_planet_sends_only_the_waiting_notice_until_the_person_enters(): void
    {
        $this->planet->update(['max_members' => 1]);
        $nina = $this->register($this->leader);
        Notification::assertSentToTimes($this->leader, PlanetJoinRequestNotification::class, 1);
        Notification::assertNotSentTo($this->leader, PlanetNewMemberNotification::class);

        $request = ChapterJoinRequest::query()->where('user_id', $nina->id)->firstOrFail();
        app(PlanetMembership::class)->approveRequest($request, $this->admin);
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_email_invitation_does_not_write_twice_to_the_inviter(): void
    {
        $this->invite($this->leader, $this->member('Gino Ospite'));
        Mail::assertSent(InvitationAcceptedMail::class, 1);
        Notification::assertNotSentTo($this->leader, PlanetNewMemberNotification::class);

        $this->invite($this->member('Mario Membro', $this->planet), $this->member('Gina Ospite'));
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_application_notifies_leader_unless_the_leader_approved_it(): void
    {
        app(PlanetMembership::class)->approveApplication($this->application(), $this->planet->id, $this->admin);
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);

        User::query()->where('email', 'carla@example.com')->firstOrFail()->delete();
        app(PlanetMembership::class)->approveApplication($this->application(), $this->planet->id, $this->leader);
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_someone_already_in_the_planet_does_not_notify_again(): void
    {
        app(PlanetMembership::class)->join($this->member('Mario Membro', $this->planet), $this->planet);
        Notification::assertNotSentTo($this->leader, PlanetNewMemberNotification::class);
    }

    public function test_accepted_proposal_of_another_planet_notifies_its_leader(): void
    {
        $request = ChapterJoinRequest::query()->create([
            'chapter_id' => $this->other->id, 'user_id' => $this->member('Piero Proposta')->id, 'status' => 'waitlist', 'proposed_chapter_id' => $this->planet->id,
        ]);
        $this->assertTrue(app(PlanetMembership::class)->answerProposal($request, true));
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_approval_from_the_planet_page_in_admin_notifies_the_leader(): void
    {
        $request = ChapterJoinRequest::query()->create([
            'chapter_id' => $this->planet->id, 'user_id' => $this->member('Aldo Attesa')->id, 'status' => 'pending',
        ]);
        $this->actingAs($this->admin);
        Livewire::test(JoinRequestsRelationManager::class, ['ownerRecord' => $this->planet, 'pageClass' => EditChapter::class])
            ->callTableAction('approva', $request);
        $this->assertTrue($this->planet->hasActiveMember($request->user_id));
        Notification::assertSentToTimes($this->leader, PlanetNewMemberNotification::class, 1);
    }

    public function test_mail_has_the_contacts_and_a_link_the_leader_can_open_in_both_languages(): void
    {
        $member = $this->member('Mario Membro', $this->planet);
        $member->memberProfile->forceFill(['phone' => '+39 333 1112223', 'profession_other' => 'Fotografo'])->saveQuietly();
        $notice = new PlanetNewMemberNotification($this->planet, $member->fresh());

        foreach (['it' => 'è entrato a far parte di', 'en' => 'has joined'] as $locale => $text) {
            app()->setLocale($locale);
            $mail = $notice->toMail($this->leader);
            $this->assertStringContainsString($text, $mail->subject);
            $html = (string) $mail->render();
            foreach ([$member->email, '+39 333 1112223', 'Fotografo'] as $value) {
                $this->assertStringContainsString($value, $html);
            }
            $this->assertStringNotContainsString('planet_admin.', $html);
        }

        $this->actingAs($this->leader)->get($notice->toArray($this->leader)['url'])->assertOk();
        DB::table('chapter_leaders')->where('user_id', $this->leader->id)->update(['permissions' => '[]']);
        request()->attributes->remove('planet_access.' . $this->leader->id);
        $this->assertSame(route('directory.index'), $notice->toArray($this->leader)['url']);
    }
}
