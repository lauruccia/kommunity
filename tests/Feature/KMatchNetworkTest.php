<?php

namespace Tests\Feature;

use App\Enums\MemberProfileStatus;
use App\Enums\OneToOneStatus;
use App\Models\FeatureFlag;
use App\Models\MemberIntroduction;
use App\Models\MemberMatch;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Notifications\KMatchIntroductionNotification;
use App\Services\KMatch\KMatchScorer;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MemberNetwork;
use App\Services\KMatch\NeedFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "Vi presento", "Chi posso presentare", "La tua rete" e "Di cosa hai bisogno?". */
class KMatchNetworkTest extends TestCase
{
    use RefreshDatabase;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->flag('ai_matching', ['min_score' => '10']);
    }

    private function flag(string $key, array $settings = [], bool $on = true): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => $key], ['name' => $key, 'is_enabled' => $on, 'settings' => $settings ?: null]);
        Cache::flush();
    }

    private function id(string $table, string $name): int
    {
        return $this->ids[$table . $name] ??= DB::table($table)->insertGetId(['name' => $name, 'slug' => Str::slug($name), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function member(string $name, string $profession = 'Designer', array $extra = []): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $id = $this->id('professions', $profession);
        $user->memberProfile->forceFill($extra + ['is_active' => true, 'onboarding_completed' => true, 'is_visible_in_directory' => true,
            'status' => MemberProfileStatus::Active, 'profession_id' => $id, 'phone' => '333 1234567'])->saveQuietly();
        $user->memberProfile->professions()->sync([$id]);

        return $user->fresh();
    }

    private function met(User $a, User $b, OneToOneStatus $status = OneToOneStatus::Completed): OneToOneRequest
    {
        return OneToOneRequest::query()->create(['requester_id' => $a->id, 'recipient_id' => $b->id, 'goal' => 'x', 'meeting_mode' => 'online',
            'status' => $status, 'requested_at' => now()->subDay(),
            'requester_completed_at' => now(), 'recipient_completed_at' => now(), 'completed_at' => now()]);
    }

    public function test_everything_is_hidden_while_the_flags_are_off(): void
    {
        $a = $this->member('Anna Conti');
        $this->actingAs($a);
        foreach (['kmatch.network', 'kmatch.can-introduce', 'kmatch.need'] as $route) {
            $this->get(route($route))->assertNotFound();
        }
        $this->post(route('kmatch.presentations.offer'), [])->assertNotFound();
        $this->post(route('kmatch.need.search'), ['need' => 'avvocato'])->assertNotFound();
        $this->get(route('kmatch.index'))->assertOk()->assertDontSee(__('kmatch_network.need_title'))->assertDontSee(__('kmatch_network.title'));
        $this->get(route('kmatch.introductions'))->assertOk()->assertDontSee(__('kmatch_intro.present_section'));
    }

    public function test_match_is_created_only_when_both_accept(): void
    {
        $this->flag('kmatch_present');
        [$me, $a, $b] = [$this->member('Marco Ponte'), $this->member('Anna Conti', 'Commercialista'), $this->member('Bruno Leggi', 'Avvocato')];
        $oto = $this->met($me, $a);
        $this->met($b, $me);
        $oto->references()->create(['author_id' => $me->id, 'recipient_id' => $a->id, 'rating' => 5]);

        $this->actingAs($me)->get(route('one-to-ones.show', $oto))->assertOk()->assertSee('id="presenta"', false)->assertSee('Bruno Leggi · Avvocato');
        $url = route('kmatch.presentations.offer');
        $this->post($url, ['first_id' => $a->id, 'second_id' => $b->id, 'note' => 'corta'])->assertSessionHasErrors('note');
        $this->post($url, ['first_id' => $a->id, 'second_id' => $b->id, 'note' => 'Lavorate con le stesse PMI.'])->assertSessionHasNoErrors();
        $intro = MemberIntroduction::query()->sole();
        foreach ([$a, $b] as $u) {
            Notification::assertSentTo($u, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'offer');
        }
        $this->assertSame(0, MemberMatch::query()->count());
        $this->post($url, ['first_id' => $b->id, 'second_id' => $a->id, 'note' => 'Lavorate con le stesse PMI.'])->assertSessionHasErrors('second_id');

        // Chi presenta non risponde per loro, e la proposta non compare tra quelle "chieste da me"
        $answer = route('kmatch.presentations.answer', $intro);
        $this->post($answer, ['action' => 'accept'])->assertForbidden();
        $this->post(route('kmatch.introductions.respond', $intro), ['action' => 'accept'])->assertStatus(422);

        $this->actingAs($a)->get(route('kmatch.introductions'))->assertOk()->assertSee('Lavorate con le stesse PMI.')->assertSee(__('kmatch_intro.sent_empty'));
        $this->post($answer, ['action' => 'accept'])->assertRedirect(route('kmatch.introductions'));
        $this->assertSame(0, MemberMatch::query()->count());
        $this->post($answer, ['action' => 'accept'])->assertSessionHas('error');

        $this->actingAs($b)->post($answer, ['action' => 'accept']);
        $match = MemberMatch::query()->where('user_id', $b->id)->sole();
        $this->assertSame(['intro', $a->id], [$match->source, (int) $match->matched_user_id]);
        $this->get(route('kmatch.show', $match))->assertOk()->assertSee('Marco Ponte vi ha presentati');
        Notification::assertSentTo($me, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'offer_made');
        $this->assertSame('accepted', $intro->fresh()->status);
    }

    public function test_a_no_is_never_attributed(): void
    {
        $this->flag('kmatch_present');
        [$me, $a, $b] = [$this->member('Marco Ponte'), $this->member('Anna Conti'), $this->member('Bruno Leggi')];
        $this->met($me, $a);
        $this->met($me, $b);
        $this->actingAs($me)->post(route('kmatch.presentations.offer'), ['first_id' => $a->id, 'second_id' => $b->id, 'note' => 'Vi conosco bene.']);
        $intro = MemberIntroduction::query()->sole();
        $answer = route('kmatch.presentations.answer', $intro);
        $this->actingAs($a)->post($answer, ['action' => 'accept']);
        $this->actingAs($b)->post($answer, ['action' => 'decline'])->assertSessionHas('success');

        $this->assertSame(0, MemberMatch::query()->count());
        Notification::assertSentTo($me, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'offer_closed');
        Notification::assertNotSentTo($a, KMatchIntroductionNotification::class, fn ($n) => $n->kind === 'offer_closed');

        foreach (['it', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['offer' => $a, 'offer_made' => $me, 'offer_closed' => $me] as $kind => $user) {
                $html = (string) (new KMatchIntroductionNotification($intro->fresh(), $kind))->toMail($user)->render();
                $this->assertStringNotContainsString('kmatch_intro.', $html);
                $this->assertStringContainsString('Bruno Leggi', $html);
            }
        }
    }

    public function test_only_people_you_met_can_be_presented_and_offers_expire(): void
    {
        $this->flag('kmatch_present');
        [$me, $a, $b, $c] = [$this->member('Marco Ponte'), $this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $this->met($me, $a);
        $this->met($me, $b);
        $url = route('kmatch.presentations.offer');
        $note = 'Dovreste conoscervi.';
        $this->actingAs($me);
        $this->post($url, ['first_id' => $a->id, 'second_id' => $c->id, 'note' => $note])->assertSessionHasErrors('second_id');
        $this->post($url, ['first_id' => $a->id, 'second_id' => $a->id, 'note' => $note])->assertSessionHasErrors('second_id');
        $b->memberProfile->forceFill(['match_enabled' => false])->saveQuietly();
        $this->post($url, ['first_id' => $a->id, 'second_id' => $b->id, 'note' => $note])->assertSessionHasErrors('second_id');
        $b->memberProfile->forceFill(['match_enabled' => true])->saveQuietly();
        $this->post($url, ['first_id' => $a->id, 'second_id' => $b->id, 'note' => $note])->assertSessionHasNoErrors();

        $intro = MemberIntroduction::query()->sole();
        DB::table('member_introductions')->update(['created_at' => now()->subDays(31)]);
        $this->actingAs($a)->post(route('kmatch.presentations.answer', $intro), ['action' => 'accept'])->assertSessionHas('error');
        $this->get(route('kmatch.introductions'))->assertDontSee($note);
    }

    public function test_network_has_three_circles_without_contacts(): void
    {
        $this->flag('kmatch_network');
        [$me, $a, $b, $c, $hidden] = [$this->member('Laura Io'), $this->member('Anna Conti'), $this->member('Bruno Leggi', 'Avvocato'),
            $this->member('Carla Neri'), $this->member('Nino Nascosto', extra: ['is_visible_in_directory' => false])];
        $this->met($me, $a);
        DB::table('users')->where('id', $b->id)->update(['invited_by_user_id' => $a->id]);
        $this->met($b, $c);
        $this->met($a, $hidden);

        $circles = app(MemberNetwork::class)->circles($me->id);
        $this->assertSame([$a->id => 'one_to_one'], $circles['first']);
        $this->assertSame([$b->id => [$a->id]], $circles['second']);
        $this->assertSame([$c->id => [$a->id, $b->id]], $circles['third']);

        $this->actingAs($me)->get(route('kmatch.network'))->assertOk()
            ->assertSee('Bruno Leggi')->assertDontSee('Nino Nascosto')->assertDontSee('333 1234567')->assertDontSee($b->email);
        // "A due passaggi" si apre solo su richiesta
        $this->get(route('kmatch.network', ['livello' => 3]))->assertOk()->assertSee('Carla Neri')->assertViewHas('rows', [$c->id => [$a->id, $b->id]]);
        // La presentazione si può chiedere anche se il legame è un invito, non un 1:1
        $this->post(route('kmatch.introductions.store'), ['target_id' => $b->id, 'introducer_id' => $a->id, 'message' => 'Ciao'])->assertRedirect();
        $this->get(route('kmatch.network'))->assertSee(__('kmatch_network.requested'));
        $this->actingAs($hidden)->get(route('kmatch.network'))->assertOk();
        $this->actingAs($this->member('Sola'))->get(route('kmatch.network'))->assertOk()->assertSee(__('kmatch_network.empty_title'));
    }

    public function test_messages_with_a_reply_and_presentations_count_as_contacts(): void
    {
        $this->flag('kmatch_network');
        [$me, $a, $b, $c, $d, $e] = array_map(fn (string $n) => $this->member($n), ['Laura Io', 'Anna Conti', 'Bruno Leggi', 'Carla Neri', 'Dario Blu', 'Elena Rosa']);
        $talk = function (array $people, array $writers): void {
            $conversation = \App\Models\Conversation::query()->create([]);
            $conversation->participants()->attach(array_map(fn (User $u) => $u->id, $people));
            foreach ($writers as $u) {
                $conversation->messages()->create(['user_id' => $u->id, 'body' => 'Testo riservato']);
            }
        };
        $talk([$me, $a], [$me, $a, $me]);
        $talk([$me, $c], [$c, $c]);          // senza risposta
        $talk([$me, $d, $e], [$me, $d]);     // conversazione a tre
        $talk([$a, $b], [$b, $a]);
        MemberIntroduction::query()->create(['requester_id' => $b->id, 'target_id' => $e->id, 'introducer_id' => $d->id, 'status' => MemberIntroduction::ACCEPTED]);

        $circles = app(MemberNetwork::class)->circles($me->id);
        $this->assertSame([$a->id => 'message'], $circles['first']);
        $this->assertSame([$b->id => [$a->id]], $circles['second']);
        $this->assertEqualsCanonicalizing([$d->id, $e->id], array_keys($circles['third']));
        $this->assertSame('intro', (new MemberNetwork())->known($e->id)[$b->id]);

        // Sulle persone di altri non si dice mai come si conoscono
        $this->actingAs($me);
        foreach ([1 => 1, 2 => 0, 3 => 0] as $level => $times) {
            $html = $this->get(route('kmatch.network', ['livello' => $level]))->assertOk()->assertDontSee('Testo riservato')->getContent();
            $this->assertSame($times, substr_count($html, __('kmatch_network.how_message')));
        }

        $this->flag('kmatch_network', ['conta_messaggi' => '0']);
        $this->assertSame([], (new MemberNetwork())->known($me->id));
    }

    public function test_who_i_can_introduce_is_saved_and_counts_in_the_score(): void
    {
        [$a, $b] = [$this->member('Anna Conti', 'Commercialista'), $this->member('Bruno Leggi', 'Avvocato')];
        $hotel = $this->id('company_interest_types', 'Hotel');
        $architect = $this->id('professions', 'Architetto');
        $b->memberProfile->companyInterestTypes()->sync([$hotel]);
        $b->memberProfile->professionsOfInterest()->sync([$architect]);
        $score = function (bool $reciprocal = false) use ($a, $b): array {
            $service = app(KMatchService::class);
            $s = $service->snapshots($service->settings());

            return $reciprocal ? app(KMatchScorer::class)->reciprocal($s[$a->id], $s[$b->id]) : app(KMatchScorer::class)->score($s[$a->id], $s[$b->id]);
        };
        $this->flag('kmatch_can_introduce');
        $this->actingAs($a)->get(route('kmatch.can-introduce'))->assertOk()->assertSee('Hotel')->assertSee('cercato da 1');
        $this->put(route('kmatch.can-introduce.update'), ['clients' => range(1, 16)])->assertSessionHasErrors('clients');
        $this->put(route('kmatch.can-introduce.update'), ['clients' => [$hotel], 'professions' => [$architect]])->assertRedirect(route('kmatch.index'));

        // Dopo la visita, che da sola muove l'affidabilità
        $this->flag('kmatch_can_introduce', on: false);
        [$before, $beforeRec] = [$score(), $score(true)];
        $this->flag('kmatch_can_introduce');
        $after = $score();
        $this->assertSame($before['score'] + 8, $after['score']);
        $this->assertSame(8, $after['breakdown']['introductions']);
        $this->assertContains(['key' => 'can_introduce', 'params' => ['names' => 'Hotel, Architetto']], $after['reasons_b']);
        $this->assertContains(['key' => 'you_introduce', 'params' => ['names' => 'Hotel, Architetto']], $after['reasons_a']);
        $rec = $score(true);
        $this->assertFalse($beforeRec['professional']);
        $this->assertTrue($rec['professional']);
        $this->assertSame($beforeRec['score'] + 8, $rec['score']);

        $this->flag('kmatch_can_introduce', on: false);
        $this->assertSame($before, $score());
        $this->flag('kmatch_can_introduce');

        // Dal profilo si arriva alla pagina
        $c = $this->member('Carla Neri');
        $c->memberProfile->professions()->sync([]);
        $this->actingAs($c)->get(route('profile.edit'))->assertOk()->assertSee(route('kmatch.can-introduce'));
        $c->memberProfile->forceFill(['is_active' => false])->saveQuietly();

        app(KMatchService::class)->run($a->id, respectFrequency: false);
        $match = MemberMatch::query()->where('user_id', $b->id)->sole();
        $this->actingAs($b)->get(route('kmatch.show', $match))->assertOk()->assertSee('può presentarti: Hotel, Architetto')->assertSee(__('kmatch_network.can_introduce_you', ['name' => 'Anna']));
    }

    public function test_need_finds_the_right_people_and_who_can_introduce_them(): void
    {
        $this->flag('kmatch_need');
        $this->flag('kmatch_network');
        $this->flag('kmatch_can_introduce');
        $me = $this->member('Laura Io', 'Commercialista');
        $friend = $this->member('Franco Amico', 'Fotografo');
        $privacy = $this->member('Paola Privacy', 'Consulente', ['services' => 'Consulenza GDPR e informative per siti e negozi']);
        $lawyer = $this->member('Lino Legale', 'Avvocato');
        $this->member('Altra Persona', 'Panettiere', ['services' => 'Pane e dolci']);
        $this->met($me, $friend);
        $this->met($friend, $lawyer);
        $friend->memberProfile->introProfessions()->sync([$this->id('professions', 'Architetto')]);
        $find = fn (string $need) => app(NeedFinder::class)->find($me->id, $need);

        $this->assertSame([$privacy->id], array_column($find("Mi serve qualcuno per rifare l'informativa privacy"), 'user_id'));
        $legal = $find('cerco un avvocato')[0];
        $this->assertSame([$lawyer->id, 'profession', [$friend->id => 'Franco Amico']], [$legal['user_id'], $legal['reason']['key'], $legal['via']]);
        $this->assertSame([$friend->id, 'introduces'], [($r = $find('un architetto per il negozio di casa')[0])['user_id'], $r['reason']['key']]);
        $this->assertSame([], $find('astronauta'));

        $this->actingAs($me)->get(route('kmatch.index'))->assertSee(__('kmatch_network.need_title'));
        $this->post(route('kmatch.need.search'), ['need' => 'ok'])->assertSessionHasErrors('need');
        $this->post(route('kmatch.need.search'), ['need' => 'cerco un avvocato'])->assertRedirect(route('kmatch.need'));
        $this->get(route('kmatch.need'))->assertOk()->assertSee('Lino Legale')->assertSee('Franco Amico')->assertDontSee('333 1234567');
        $this->get(route('one-to-ones.book', ['user' => $lawyer->id, 'da' => 'kmatch']))->assertOk();

        $this->flag('opportunity_board');
        $me->memberProfile->forceFill(['active_chapter_id' => \App\Models\Chapter::query()->create(['name' => 'Milano', 'slug' => 'mi', 'is_active' => true])->id])->saveQuietly();
        $this->actingAs($me->fresh())->post(route('kmatch.need.search'), ['need' => 'astronauta esperto']);
        $this->get(route('kmatch.need'))->assertOk()->assertSee(__('kmatch_network.board_title_none'))->assertSee('value="astronauta esperto"', false);
    }

    public function test_who_does_not_want_to_introduce_is_never_a_bridge(): void
    {
        $this->flag('kmatch_network');
        [$me, $a, $b, $c] = [$this->member('Laura Io'), $this->member('Anna Conti'), $this->member('Bruno Leggi'), $this->member('Carla Neri')];
        $this->met($me, $a);
        $this->met($a, $b);
        $this->met($b, $c);

        $form = ['match_frequency' => 'weekly', 'match_enabled' => 1];
        $this->actingAs($a)->get(route('profile.notifications.edit'))->assertOk()->assertSee('name="match_bridge"', false);
        $this->patch(route('profile.notifications.update'), $form + ['match_bridge' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($a->memberProfile->fresh()->match_bridge);
        $circles = app(MemberNetwork::class)->circles($me->id);
        $this->assertSame([[$a->id], [], []], [array_keys($circles['first']), $circles['second'], $circles['third']]);
        $this->assertCount(0, app(KMatchService::class)->mutualConnections($me->id, $b->id));
        $this->actingAs($me)->post(route('kmatch.introductions.store'), ['target_id' => $b->id, 'introducer_id' => $a->id])->assertStatus(422);
        $this->actingAs($a)->get(route('kmatch.network'))->assertOk()->assertSee(__('kmatch_network.bridge_off'))->assertSee('Bruno Leggi');

        // Salvare le preferenze senza la casella non cambia la scelta
        $this->patch(route('profile.notifications.update'), $form);
        $this->assertFalse($a->memberProfile->fresh()->match_bridge);
        $this->patch(route('profile.notifications.update'), $form + ['match_bridge' => 1]);
        $this->assertSame([$b->id => [$a->id]], app(MemberNetwork::class)->circles($me->id)['second']);
        $this->flag('kmatch_network', on: false);
        $this->get(route('profile.notifications.edit'))->assertDontSee('name="match_bridge"', false);
    }

    public function test_network_can_be_explored_by_profession_name_and_friend(): void
    {
        $this->flag('kmatch_network');
        $me = $this->member('Laura Io');
        [$a, $b] = [$this->member('Anna Conti'), $this->member('Bruno Leggi')];
        [$l1, $l2, $f] = [$this->member('Lino Legale', 'Avvocato'), $this->member('Livia Codici', 'Avvocato'), $this->member('Fabio Foto', 'Fotografo')];
        foreach ([[$me, $a], [$me, $b], [$a, $l1], [$a, $l2], [$b, $f]] as [$x, $y]) {
            $this->met($x, $y);
        }
        $this->actingAs($me);
        $rows = function (array $query): array {
            $page = $this->get(route('kmatch.network', $query))->assertOk();

            return [$page->viewData('level'), array_keys($page->viewData('rows'))];
        };
        $page = $this->get(route('kmatch.network'))->assertOk()->assertSee('id="kn-map"', false);
        $map = $page->viewData('map');
        // Ognuno sta dietro chi lo può presentare
        $this->assertCount(5, $map['nodes']);
        $this->assertSame([2, 1], [$map['nodes'][$a->id]['opens'], $map['nodes'][$b->id]['opens']]);
        $this->assertSame([$a->id, $a->id, $b->id], [$map['nodes'][$l1->id]['via'], $map['nodes'][$l2->id]['via'], $map['nodes'][$f->id]['via']]);
        $this->assertSame([['name' => 'Avvocato', 'n' => 2], ['name' => 'Fotografo', 'n' => 1]], $page->viewData('byProfession')->values()->all());
        $this->assertSame([$a->id => 2, $b->id => 1], $page->viewData('byFriend'));

        $this->assertSame(['second', [$f->id]], $rows(['professione' => $this->id('professions', 'Fotografo')]));
        $this->assertSame(['second', [$l2->id]], $rows(['nome' => 'livia avv']));
        // Il livello scelto resta aperto, ma se con i filtri è vuoto si passa a quello con qualcuno
        $this->assertSame(['first', [$a->id]], $rows(['nome' => 'anna', 'livello' => 2]));
        $this->assertSame(['second', [$f->id]], $rows(['tramite' => $b->id]));
        $this->assertSame(['first', [$b->id]], $rows(['tramite' => $b->id, 'livello' => 1]));
        $this->get(route('kmatch.network', ['nome' => 'zzz']))->assertOk()->assertSee(__('kmatch_network.filter_none'));
        $this->get(route('kmatch.network', ['livello' => 9]))->assertRedirect();
        $this->get(route('kmatch.network', ['zona' => 999, 'tramite' => 999]))->assertOk();
    }

    public function test_network_stays_readable_with_many_members(): void
    {
        $this->flag('kmatch_network');
        $me = $this->member('Laura Io');
        $lawyer = $this->id('professions', 'Avvocato');
        DB::table('member_profile_profession_interest')->insert(['member_profile_id' => $me->memberProfile->id, 'profession_id' => $lawyer]);
        $friends = array_map(fn (int $i) => $this->member("Amico {$i}"), range(1, 14));
        $new = array_map(fn (int $i) => $this->member("Nuovo {$i}", $i <= 7 ? 'Avvocato' : 'Fotografo'), range(1, 50));
        foreach ($friends as $friend) {
            $this->met($me, $friend);
        }
        foreach ($new as $person) {
            $this->met($friends[0], $person);
        }

        $page = $this->actingAs($me)->get(route('kmatch.network'))->assertOk()->assertSee(__('kmatch_network.suggested'));
        // 6 consigliati tra le professioni cercate, poi 20 righe alla volta senza ripeterli
        $suggested = array_keys($page->viewData('suggested'));
        $this->assertCount(6, $suggested);
        $this->assertEmpty(array_diff($suggested, array_map(fn (User $u) => $u->id, array_slice($new, 0, 7))));
        $this->assertCount(20, $page->viewData('rows'));
        $this->assertEmpty(array_intersect($suggested, array_keys($page->viewData('rows'))));
        $this->assertSame(24, $page->viewData('left'));
        $all = $this->get(route('kmatch.network', ['mostra' => 60]))->assertOk()->assertDontSee('id="kn-more"', false);
        $this->assertCount(44, $all->viewData('rows'));

        // Nel disegno 9 amici con la foto grande e "+5", e tutte le 50 persone: con la foto o come punto
        $map = $page->viewData('map');
        $byCircle = collect($map['nodes'])->groupBy('circle');
        $this->assertSame([9, 5, 50], [$byCircle['first']->count(), $map['more']['n'], $byCircle['second']->count()]);
        $this->assertSame([28], $byCircle['first']->pluck('r')->unique()->all());
        $this->assertSame(['foto', 'punto'], $byCircle['second']->map(fn ($n) => $n['r'] >= 20 ? 'foto' : 'punto')->unique()->values()->all());

        // Chi ha già una richiesta in corso non viene consigliato
        $this->post(route('kmatch.introductions.store'), ['target_id' => $suggested[0], 'introducer_id' => $friends[0]->id, 'message' => 'Ciao'])->assertRedirect();
        $this->assertNotContains($suggested[0], array_keys($this->get(route('kmatch.network'))->viewData('suggested')));
    }

    public function test_need_is_one_search_that_includes_introducers_and_stays_in_the_area(): void
    {
        $this->flag('kmatch_need');
        $this->flag('kmatch_can_introduce');
        $region = fn (string $n) => DB::table('regions')->insertGetId(['name' => $n, 'slug' => Str::slug($n), 'created_at' => now(), 'updated_at' => now()]);
        [$north, $south] = [$region('Nord prova'), $region('Sud prova')];
        $me = $this->member('Laura Io', extra: ['region_id' => $north]);
        $friend = $this->member('Franco Amico', 'Fotografo', ['region_id' => $north]);
        $lawyer = $this->member('Lino Legale', 'Avvocato', ['region_id' => $south]);
        $declares = $this->member('Dora Contatti', 'Panettiere', ['region_id' => $north]);
        $declares->memberProfile->introProfessions()->sync([$this->id('professions', 'Avvocato')]);
        $this->met($me, $friend);
        $this->met($friend, $lawyer);

        $finder = app(NeedFinder::class);
        $this->assertSame([$lawyer->id, $declares->id], array_column($finder->find($me->id, 'un avvocato'), 'user_id'));
        $this->assertSame([$declares->id], array_column($finder->find($me->id, 'un avvocato', 'region'), 'user_id'));
        $this->assertSame(['all', 'region'], $finder->zones($me->memberProfile));

        $this->actingAs($me)->get(route('kmatch.index'))->assertOk()->assertSee(__('kmatch_network.need_text'))->assertDontSee('name="mode"', false)->assertSee('value="region"', false)->assertDontSee('value="province"', false);
        $this->post(route('kmatch.need.search'), ['need' => 'un avvocato', 'mode' => 'introduce', 'zone' => 'all'])->assertSessionHasNoErrors();
        $this->get(route('kmatch.need'))->assertOk()->assertSee('Lino Legale')->assertSee('Franco Amico')->assertSee('Dora può presentarti: Avvocato.')->assertDontSee('333 1234567');
        $this->post(route('kmatch.introductions.store'), ['target_id' => $lawyer->id, 'introducer_id' => $friend->id])->assertRedirect();
    }

    public function test_with_equal_affinity_the_match_that_opens_more_doors_comes_first(): void
    {
        [$me, $a, $b, $c, $d] = array_map(fn (string $n) => $this->member($n, $n), ['Laura Io', 'Anna Conti', 'Bruno Leggi', 'Carla Neri', 'Dario Blu']);
        $this->met($b, $c);
        $this->met($b, $d);
        $kmatch = app(KMatchService::class);
        $pick = fn (int $x, int $y) => $kmatch->pick([
            ['b' => ['user_id' => 1], 'result' => ['score' => 70], 'doors' => $x], ['b' => ['user_id' => 2], 'result' => ['score' => 70], 'doors' => $y],
        ], 'top', ['categories' => [], 'professions' => []])[0]['b']['user_id'];
        $this->assertSame([2, 1], [$pick(0, 2), $pick(3, 2)]);

        $this->actingAs($me);
        $this->assertSame([], $kmatch->doorsFor($me->id, [$a->id, $b->id]));
        $this->flag('kmatch_doors');
        $this->assertSame([$b->id => 2], $kmatch->doorsFor($me->id, [$a->id, $b->id]));
        $match = $kmatch->createReasonedPair($me->id, $b->id, 'intro', ['key' => 'mutual', 'params' => []]);
        $this->get(route('kmatch.show', $match->user_id === $me->id ? $match : MemberMatch::query()->where('user_id', $me->id)->sole()))->assertOk()->assertSee('Incontrare Bruno ti avvicina a 2 persone nuove.');
        $this->get(route('kmatch.index'))->assertOk()->assertSee('+2 persone nuove');
        foreach (['classic' => '', 'reciprocal' => '1'] as $value) {
            $this->flag('ai_matching', ['min_score' => '0', 'calcolo_reciproco' => $value]);
            $this->assertNotNull(app(KMatchService::class)->run()->finished_at);
        }
    }

    public function test_pause_and_frequency_from_the_kmatch_page(): void
    {
        $me = $this->member('Laura Io');
        $url = route('kmatch.pause');
        $this->actingAs($me)->post($url, ['action' => 'resume'])->assertNotFound();
        $this->flag('kmatch_pause_box');
        $this->get(route('kmatch.index'))->assertOk()->assertSee(__('kmatch_network.pause_title'));
        $this->post($url, ['action' => 'pause'])->assertSessionHasErrors('weeks');
        $this->post($url, ['action' => 'pause', 'weeks' => 2])->assertSessionHasNoErrors();
        $this->assertSame(today()->addWeeks(2)->toDateString(), $me->memberProfile->fresh()->match_paused_until->toDateString());
        $this->actingAs($me->fresh())->get(route('kmatch.index'))->assertSee(__('kmatch_network.pause_resume'));
        $this->post($url, ['action' => 'resume'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'frequency', 'frequency' => 'monthly'])->assertSessionHasNoErrors();
        $profile = $me->memberProfile->fresh();
        $this->assertSame([null, 'monthly'], [$profile->match_paused_until, $profile->match_frequency]);
    }

    public function test_first_steps_page_groups_them_and_never_reveals_a_silent_answer(): void
    {
        [$me, $a] = [$this->member('Laura Io'), $this->member('Anna Conti')];
        $url = route('one-to-ones.commitments');
        $this->actingAs($me)->get($url)->assertNotFound();
        $this->flag('one_to_one_commitments');
        $this->get($url)->assertOk()->assertSee(__('oto.steps_page_empty'));

        $step = fn (User $from, User $to, int $days, ?string $outcome = null) => \App\Models\OneToOneCommitment::query()->create([
            'one_to_one_request_id' => $this->met($from, $to)->id, 'author_id' => $from->id, 'recipient_id' => $to->id,
            'text' => 'Passo ' . Str::random(6), 'due_on' => today()->addDays($days), 'outcome' => $outcome, 'answered_at' => $outcome ? now() : null,
        ]);
        [$todo, $open, $silent, $kept] = [$step($me, $a, 5), $step($me, $a, -3), $step($me, $a, -4, 'silent'), $step($me, $a, -5, 'done')];
        $theirs = $step($a, $me, -1);

        $page = $this->get($url)->assertOk()->assertSee('1 su 3')->assertDontSee(__('oto.steps_community'));
        $ids = $page->viewData('groups');
        $this->assertSame([[$todo->id], [$theirs->id], [$open->id, $silent->id], [$kept->id]], array_values(array_map(fn ($g) => $g->pluck('id')->values()->all(), $ids)));
        $this->assertSame(1, substr_count($page->getContent(), __('oto.step_outcome_silent'))); // solo il pulsante per rispondere ad Anna

        $this->get(route('one-to-ones.index'))->assertOk()->assertSee($url);
        $this->post(route('one-to-ones.commitment', [$theirs->one_to_one_request_id, $theirs]), ['outcome' => 'done', 'from_list' => 1])->assertRedirect($url);

        for ($i = 0; $i < 17; $i++) {
            $step($a, $me, -1, 'done');
        }
        $this->get($url)->assertSee('95%')->assertSee(__('oto.steps_community')); // 19 mantenuti su 20 risposte
    }
}
