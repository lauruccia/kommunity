<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Models\Chapter;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Link "Messaggio diretto" (/conversations?to=ID): il destinatario deve essere già scelto. */
class DirectMessageLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function planet(string $name): Chapter
    {
        return Chapter::query()->create(['name' => $name, 'slug' => strtolower($name), 'is_active' => true]);
    }

    private function member(string $name, Chapter $planet, bool $active = true): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->memberProfile->forceFill([
            'is_active' => $active, 'onboarding_completed' => true, 'status' => MemberProfileStatus::Active,
            'is_visible_in_directory' => true, 'active_chapter_id' => $planet->id,
        ])->saveQuietly();
        DB::table('chapter_members')->insert([
            'chapter_id' => $planet->id, 'user_id' => $user->id, 'status' => 'active',
            'joined_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user->fresh();
    }

    private function conversation(User ...$users): Conversation
    {
        $conversation = Conversation::query()->create(['subject' => 'Conversazione privata']);
        $conversation->participants()->sync(collect($users)->pluck('id'));

        return $conversation;
    }

    public function test_recipient_is_fixed_in_the_same_planet_and_in_another_one(): void
    {
        Notification::fake();
        $business = $this->planet('Business');
        $me = $this->member('Laura Prova', $business);
        $near = $this->member('Anna Vicina', $business);
        $far = $this->member('Federico Lontano', $this->planet('Kosmos'));

        foreach ([$near, $far] as $recipient) {
            $response = $this->actingAs($me)->get(route('conversations.index', ['to' => $recipient->id]))
                ->assertOk()
                ->assertSee('<input type="hidden" name="recipient_id" value="'.$recipient->id.'">', false);
            // L'elenco c'è solo per il pulsante "Nuovo messaggio": nascosto e non inviato.
            $this->assertMatchesRegularExpression('/<select name="recipient_id" class="[^"]*hidden[^"]*" required disabled>/', $response->getContent());
        }

        // Senza ?to= l'elenco resta quello del Pianeta attivo.
        $this->get(route('conversations.index'))->assertOk()
            ->assertSee('Anna Vicina')->assertDontSee('Federico Lontano');

        // E il messaggio parte davvero.
        $this->post(route('conversations.start'), ['recipient_id' => $far->id, 'message' => 'Ciao Federico'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['user_id' => $me->id, 'body' => 'Ciao Federico']);
    }

    public function test_existing_private_conversation_is_opened(): void
    {
        $business = $this->planet('Business');
        $me = $this->member('Laura Prova', $business);
        $far = $this->member('Federico Lontano', $this->planet('Kosmos'));
        $other = $this->member('Anna Vicina', $business);

        // Una chat a tre o tra altre persone non conta.
        $this->conversation($me, $far, $other);
        $this->conversation($far, $other);
        $this->actingAs($me)->get(route('conversations.index', ['to' => $far->id]))->assertOk();

        $private = $this->conversation($me, $far);
        $this->get(route('conversations.index', ['to' => $far->id]))
            ->assertRedirect(route('conversations.show', $private));
        $this->get(route('conversations.show', $private))->assertOk()
            ->assertSee('Federico Lontano')->assertSee('focus({ preventScroll', false);
    }

    public function test_list_has_only_active_and_visible_members_of_the_active_planet(): void
    {
        $kosmos = $this->planet('Kosmos');
        $me = $this->member('Laura Prova', $kosmos);
        $ok = $this->member('Anna Attiva', $kosmos);
        $this->member('Carlo Spento', $kosmos, active: false);
        $this->member('Bruno Altrove', $this->planet('Business'));
        $hidden = $this->member('Dario Nascosto', $kosmos);
        $hidden->memberProfile->forceFill(['is_visible_in_directory' => false])->saveQuietly();
        $left = $this->member('Elena Uscita', $kosmos);
        DB::table('chapter_members')->where('user_id', $left->id)->update(['status' => 'inactive']);

        $response = $this->actingAs($me)->get(route('conversations.index'))->assertOk();
        $this->assertSame([$ok->id], $response->viewData('members')->pluck('id')->all());
        $response->assertDontSee('data-fixed-recipient class', false);
    }

    public function test_disabled_member_or_myself_does_not_open_the_modal(): void
    {
        $business = $this->planet('Business');
        $me = $this->member('Laura Prova', $business);
        $off = $this->member('Carlo Spento', $business, active: false);

        foreach ([$off, $me] as $user) {
            $this->actingAs($me)->get(route('conversations.index', ['to' => $user->id]))
                ->assertOk()->assertViewHas('prefillRecipient', null);
        }
    }
}
