<?php

namespace Tests\Feature;

use App\Enums\OneToOneStatus;
use App\Models\MemberMatch;
use App\Models\OneToOneCommitment;
use App\Models\OneToOneRequest;
use App\Notifications\OneToOneCommitmentNotification;
use App\Services\KMatch\KMatchFunnel;
use App\Services\KMatch\KMatchReliability;
use Illuminate\Support\Facades\Notification;

/** Primo passo dopo il 1:1, verifica, traccia dell'incontro e numeri del percorso. */
class FirstStepsTest extends OneToOneJourneyTestCase
{
    private function feedback(array $extra = []): array
    {
        return array_merge(['rating' => 5, 'opportunity' => 0, 'step_text' => 'Ti presento Marco', 'step_due' => now()->addDays(10)->toDateString()], $extra);
    }

    private function step(OneToOneRequest $oto, array $attrs = []): OneToOneCommitment
    {
        return OneToOneCommitment::query()->create(array_merge([
            'one_to_one_request_id' => $oto->id, 'author_id' => $oto->requester_id, 'recipient_id' => $oto->recipient_id,
            'text' => 'Ti presento Marco', 'due_on' => now()->toDateString(),
        ], $attrs));
    }

    public function test_nothing_changes_while_the_flags_are_off(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);
        $step = $this->step($oto);

        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertOk()
            ->assertDontSee('name="step_text"', false)->assertDontSee('id="traccia"', false)->assertDontSee('id="primi-passi"', false);
        $this->actingAs($b)->post(route('one-to-ones.commitment', [$oto, $step]), ['outcome' => 'done'])->assertNotFound();
        $step->delete();

        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), ['rating' => 5, 'opportunity' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, OneToOneCommitment::query()->count());

        Notification::fake();
        $this->artisan('kommunity:commitment-reminders')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_five_stars_need_a_first_step_with_a_date(): void
    {
        $this->flag('one_to_one_commitments');
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);
        $url = route('one-to-ones.feedback', $oto);

        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertOk()->assertSee('name="step_text"', false);
        $this->actingAs($a)->post($url, $this->feedback(['step_text' => '', 'step_due' => '']))->assertSessionHasErrors('step_text');
        $this->actingAs($a)->post($url, $this->feedback(['step_due' => '']))->assertSessionHasErrors('step_due');
        $this->actingAs($a)->post($url, $this->feedback(['step_due' => now()->subDay()->toDateString()]))->assertSessionHasErrors('step_due');
        $this->actingAs($a)->post($url, $this->feedback(['step_due' => now()->addYear()->toDateString()]))->assertSessionHasErrors('step_due');
        $this->assertSame(0, OneToOneCommitment::query()->count());

        Notification::fake();
        $this->actingAs($a)->post($url, $this->feedback())->assertSessionHasNoErrors();
        $step = OneToOneCommitment::query()->sole();
        $this->assertSame([$a->id, $b->id, 'Ti presento Marco'], [$step->author_id, $step->recipient_id, $step->text]);
        Notification::assertSentTo($b, OneToOneCommitmentNotification::class, fn ($n) => $n->stage === 'created' && ! in_array('mail', $n->via($b), true));

        // Con 4 stelle è facoltativo, con 3 non si chiede
        $this->actingAs($b)->post($url, $this->feedback(['rating' => 4, 'step_text' => '', 'step_due' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1, OneToOneCommitment::query()->count());
    }

    public function test_step_can_be_edited_until_it_is_answered(): void
    {
        $this->flag('one_to_one_commitments');
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);
        $url = route('one-to-ones.feedback', $oto);
        $this->actingAs($a)->post($url, $this->feedback());
        $step = OneToOneCommitment::query()->sole();

        // Data già passata: si può correggere il testo tenendola, e una data nuova riapre i promemoria
        $step->update(['due_on' => now()->subDay()->toDateString(), 'reminded_at' => now()]);
        $this->actingAs($a)->post($url, $this->feedback(['step_text' => 'Ti presento Marco e Lia', 'step_due' => now()->subDay()->toDateString()]))->assertSessionHasNoErrors();
        $this->assertSame('Ti presento Marco e Lia', $step->fresh()->text);
        $this->assertNotNull($step->fresh()->reminded_at);
        $this->actingAs($a)->post($url, $this->feedback())->assertSessionHasNoErrors();
        $this->assertNull($step->fresh()->reminded_at);

        $step->fresh()->update(['outcome' => 'done', 'answered_at' => now()]);
        $this->actingAs($a)->post($url, $this->feedback(['rating' => 3, 'reason' => str_repeat('motivo ', 6)]))->assertSessionHasNoErrors();
        $this->assertSame('done', $step->fresh()->outcome);
    }

    public function test_old_feedback_can_be_edited_without_a_step(): void
    {
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $oto = $this->oto($a, $b);
        $url = route('one-to-ones.feedback', $oto);
        $this->actingAs($a)->post($url, ['rating' => 5, 'opportunity' => 0])->assertSessionHasNoErrors();
        $this->flag('one_to_one_commitments');
        $this->actingAs($a)->post($url, ['rating' => 5, 'opportunity' => 0, 'content' => 'Ottimo', 'step_text' => '', 'step_due' => ''])->assertSessionHasNoErrors();
    }

    public function test_only_the_recipient_answers_and_silence_stays_private(): void
    {
        $this->flag('one_to_one_commitments');
        Notification::fake();
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        $oto = $this->oto($a, $b);
        $step = $this->step($oto, ['due_on' => now()->addDays(5)->toDateString()]);
        $url = route('one-to-ones.commitment', [$oto, $step]);

        $this->actingAs($a)->post($url, ['outcome' => 'done'])->assertForbidden();
        $this->actingAs($c)->post($url, ['outcome' => 'done'])->assertForbidden();
        $this->actingAs($b)->post(route('one-to-ones.commitment', [$this->oto($b, $c), $step]), ['outcome' => 'done'])->assertNotFound();
        $this->actingAs($b)->post($url, ['outcome' => 'silent'])->assertSessionHasErrors('outcome'); // troppo presto

        $step->update(['due_on' => now()->subDays(8)->toDateString()]);
        $this->actingAs($b)->post($url, ['outcome' => 'silent'])->assertSessionHasNoErrors();
        Notification::assertNothingSentTo($a);
        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertSee('Ti presento Marco')->assertDontSee(__('oto.step_outcome_silent'));
        $before = (new KMatchReliability())->forUser($a->id)['score'];

        $this->actingAs($b)->post($url, ['outcome' => 'done'])->assertSessionHasNoErrors();
        Notification::assertSentTo($a, OneToOneCommitmentNotification::class, fn ($n) => $n->stage === 'kept');
        $this->assertSame($before + 5, (new KMatchReliability())->forUser($a->id)['score']);
        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertSee(__('oto.step_referral_q'));
    }

    public function test_reminders_go_once_to_the_right_person(): void
    {
        $this->flag('one_to_one_commitments');
        Notification::fake();
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $today = $this->step($this->oto($a, $b));
        $asked = $this->step($this->oto($a, $b), ['due_on' => now()->subDays(7)->toDateString()]);
        $this->step($this->oto($a, $b), ['due_on' => now()->addDay()->toDateString()]);
        $this->step($this->oto($a, $b), ['due_on' => now()->subDays(60)->toDateString()]);
        $this->step($this->oto($a, $b, ['status' => OneToOneStatus::Cancelled]));

        $this->artisan('kommunity:commitment-reminders')->assertSuccessful();
        $this->artisan('kommunity:commitment-reminders')->assertSuccessful();

        Notification::assertSentToTimes($a, OneToOneCommitmentNotification::class, 1);
        Notification::assertSentToTimes($b, OneToOneCommitmentNotification::class, 1);
        Notification::assertSentTo($a, OneToOneCommitmentNotification::class, fn ($n) => $n->stage === 'due' && $n->commitment->is($today));
        Notification::assertSentTo($b, OneToOneCommitmentNotification::class, fn ($n) => $n->stage === 'ask' && $n->commitment->is($asked));

        foreach (['it', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['due' => $a, 'ask' => $b] as $stage => $user) {
                $html = (string) (new OneToOneCommitmentNotification($today, $stage))->toMail($user)->render();
                $this->assertStringContainsString('Ti presento Marco', $html);
                $this->assertStringNotContainsString('oto.step_', $html);
            }
        }
    }

    public function test_meeting_guide_shows_until_the_feedback(): void
    {
        $this->flag('one_to_one_guide');
        [$a, $b] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi')];
        $b->memberProfile->forceFill(['services' => '<p>Fotografie per hotel</p>'])->saveQuietly();
        $oto = $this->oto($a, $b, ['requested_at' => now()->addDay()]);

        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertOk()
            ->assertSee(__('oto.guide_title'))->assertSee('Fotografie per hotel')->assertSee(__('oto.guide_q3'));
        $oto->update(['requested_at' => now()->subHours(3)]);
        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), ['rating' => 4, 'opportunity' => 0])->assertSessionHasNoErrors();
        $this->actingAs($a)->get(route('one-to-ones.show', $oto))->assertDontSee('id="traccia"', false);
        $this->actingAs($b)->get(route('one-to-ones.show', $oto))->assertSee('id="traccia"', false);
    }

    public function test_funnel_counts_each_pair_once(): void
    {
        [$a, $b, $c] = [$this->member('Anna Rossi'), $this->member('Bruno Verdi'), $this->member('Carla Neri')];
        foreach ([[$a, $b], [$a, $c]] as [$x, $y]) {
            foreach ([[$x, $y], [$y, $x]] as [$u, $m]) {
                MemberMatch::query()->create(['user_id' => $u->id, 'matched_user_id' => $m->id, 'pair_key' => MemberMatch::pairKey($u->id, $m->id),
                    'score' => 60, 'status' => 'proposed', 'source' => 'auto', 'expires_at' => now()->addDays(21)]);
            }
        }
        $this->assertSame(['sent' => 2, 'met' => 0, 'good' => 0, 'steps' => null, 'kept' => null], app(KMatchFunnel::class)->count());

        $this->flag('one_to_one_commitments');
        $oto = $this->oto($b, $a);
        $this->actingAs($a)->post(route('one-to-ones.feedback', $oto), $this->feedback());
        $this->actingAs($b)->post(route('one-to-ones.feedback', $oto), $this->feedback());
        OneToOneCommitment::query()->where('author_id', $a->id)->update(['outcome' => 'tried', 'answered_at' => now()]);

        $this->assertSame(['sent' => 2, 'met' => 1, 'good' => 1, 'steps' => 1, 'kept' => 1], app(KMatchFunnel::class)->count(now()->subDays(90)));
    }
}
