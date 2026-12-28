<?php

namespace App\Http\Controllers;

use App\Models\GiftInvite;
use App\Models\User;
use App\Services\KMatch\GiftGuests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** "Regala un incontro": la pagina personale di chi è stato invitato, raggiunta dal link nell'email. */
class GiftGuestController extends Controller
{
    private const NO_LINKS = 'not_regex:/(https?:|www\.|<[a-z\/!]|\]\()/i';

    public function __construct(private readonly GiftGuests $guests) {}

    public function show(GiftInvite $gift): Response
    {
        $this->useLocale($gift);
        // Si è iscritta per un'altra strada: l'incontro passa nella sua agenda
        if (GiftGuests::usable($gift) && $already = User::query()->where('email', $gift->guest_email)->first()) {
            $this->guests->joined($gift, $already);
        }
        if ($gift->joined_at) {
            return $this->page('gift-guest.closed', ['joined' => true]);
        }
        if (! GiftGuests::usable($gift)) {
            return $this->page('gift-guest.closed', ['joined' => false]);
        }
        if (! $gift->opened_at) {
            $gift->forceFill(['opened_at' => now()])->saveQuietly();
        }
        $gift->load(['user', 'member.memberProfile.professions', 'member.memberProfile.city']);
        $canSchedule = GiftGuests::canSchedule($gift);

        return $this->page('gift-guest.show', [
            'gift'        => $gift,
            'canSchedule' => $canSchedule,
            'slots'       => $canSchedule ? $this->guests->slots($gift) : collect(),
            'proposals'   => GiftGuests::proposals($gift),
        ]);
    }

    public function book(Request $request, GiftInvite $gift): RedirectResponse
    {
        $this->useLocale($gift);
        if (! GiftGuests::canSchedule($gift)) {
            return $this->back($gift);
        }
        $data = $request->validate(['slot_pick' => ['required', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:500', self::NO_LINKS]],
            ['slot_pick.*' => __('gift_guest.error_slot'), 'note.*' => __('gift_guest.error_note')]);

        return $this->guests->book($gift, $data['slot_pick'], $data['note'] ?? null)
            ? $this->back($gift, 'success', 'booked_done')
            : $this->back($gift, 'error', 'taken');
    }

    /** Fino a tre orari, quando tra quelli liberi non ce n'è uno adatto. */
    public function propose(Request $request, GiftInvite $gift): RedirectResponse
    {
        $this->useLocale($gift);
        if (! GiftGuests::canSchedule($gift) || $gift->meeting_at) {
            return $this->back($gift);
        }
        $request->merge(['times' => array_values(array_filter((array) $request->input('times'), fn ($t) => is_string($t) && $t !== ''))]);
        $data = $request->validate([
            'times'   => ['required', 'array', 'max:3'],
            'times.*' => ['required', 'date_format:Y-m-d\TH:i', 'after:' . now()->addHours(2)->toDateTimeString(), 'before_or_equal:' . $gift->expires_at->toDateTimeString()],
            'note'    => ['nullable', 'string', 'max:500', self::NO_LINKS],
        ], ['note.*' => __('gift_guest.error_note'), 'times.*' => __('gift_guest.error_times', ['until' => $gift->expires_at->translatedFormat('j F')])]);
        $times = collect($data['times'])->map(fn (string $t) => Carbon::parse($t)->format('Y-m-d H:i'))->unique()->sort()->values()->all();
        $this->guests->propose($gift, $times, $data['note'] ?? null);

        return $this->back($gift, 'success', 'proposed_done');
    }

    public function cancel(GiftInvite $gift): RedirectResponse
    {
        $this->useLocale($gift);
        if (! GiftGuests::usable($gift) || ! $gift->hasUpcomingMeeting()) {
            return $this->back($gift);
        }
        $this->guests->cancelByGuest($gift);

        return $this->back($gift, 'success', 'cancelled_done');
    }

    public function decline(GiftInvite $gift): RedirectResponse
    {
        $this->useLocale($gift);
        if (GiftGuests::usable($gift)) {
            $this->guests->decline($gift);
        }

        return $this->back($gift, 'success', 'declined_done');
    }

    /** Funziona anche a link scaduto: chi non vuole email deve poterlo dire sempre. */
    public function stopForm(GiftInvite $gift): Response
    {
        $this->useLocale($gift);

        return $this->page('gift-guest.stop', ['gift' => $gift]);
    }

    public function stop(GiftInvite $gift): RedirectResponse
    {
        $this->useLocale($gift);
        $this->guests->stop($gift);

        return redirect()->route('gift-guest.stop', $gift->token)->with('gift_stopped', true);
    }

    /** Il link è personale: non va indicizzato né passato ad altri siti. */
    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->withHeaders(['Referrer-Policy' => 'same-origin', 'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private']);
    }

    private function back(GiftInvite $gift, ?string $type = null, ?string $message = null): RedirectResponse
    {
        $to = redirect()->route('gift-guest.show', $gift->token);

        return $type ? $to->with($type, __('gift_guest.' . $message)) : $to;
    }

    /** La lingua dell'invito, se la persona non ne ha scelta un'altra sul sito. */
    private function useLocale(GiftInvite $gift): void
    {
        if (! auth()->check() && ! session()->has('locale') && in_array($gift->locale, ['it', 'en'], true)) {
            app()->setLocale($gift->locale);
        }
    }
}
