<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventGuest;
use App\Models\User;
use App\Services\EventGuests;
use App\Services\Features;
use App\Services\FormSpamGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Ospiti agli eventi: pagine pubbliche per chi non è iscritto e gestione per chi organizza. */
class EventGuestController extends Controller
{
    private const NO_LINKS = 'not_regex:/(https?:|www\.|<[a-z\/!]|\[\/?url)/i';

    // ── Pagine pubbliche ─────────────────────────────────────────────────────

    public function show(Request $request, Event $event): View
    {
        abort_unless($this->isPublicPage($event), 404);

        return view('event-guests.show', [
            'event'   => $event,
            'open'    => EventGuests::isOpen($event),
            'full'    => EventGuests::isFull($event),
            'inviter' => $this->inviter($request->query('da')),
        ]);
    }

    public function store(Request $request, Event $event, EventGuests $guests, FormSpamGuard $spam): RedirectResponse
    {
        abort_unless($this->isPublicPage($event), 404);
        $inviter = $this->inviter($request->input('da'));
        $page = redirect()->to(EventGuests::link($event, $inviter));

        // Al bot si risponde come se fosse andata bene, così non riprova
        $check = $spam->check($request, 'ospite evento');
        if ($check === 'bot') {
            return $page->with('guest_joined', true);
        }
        if ($check === 'turnstile') {
            return $page->withInput()->withErrors(['captcha' => __('application.v_captcha_failed')]);
        }
        $data = $request->validate([
            'name'       => ['required', 'string', 'max:100', 'regex:/^[\pL\pM\'’.-]+(\s+[\pL\pM\'’.-]+)+$/u', self::NO_LINKS],
            'email'      => ['required', 'string', 'lowercase', 'email:rfc', 'max:255'],
            'profession' => ['required', 'string', 'min:2', 'max:150', self::NO_LINKS],
        ], [
            'name.required' => __('application.v_name_required'), 'name.*' => __('application.v_name_valid'),
            'email.required' => __('application.v_email_required'), 'email.*' => __('application.v_email_valid'),
            'profession.required' => __('application.v_profession_required'), 'profession.not_regex' => __('application.v_no_links'),
            'profession.*' => __('application.v_text_too_long'),
        ]);
        if (! EventGuests::isOpen($event)) {
            return $page->with('error', __('event_guests.closed'));
        }
        if (! $guests->join($event, $data, $inviter, app()->getLocale())) {
            return $page->with('error', __('event_guests.full'));
        }

        return $page->with('guest_joined', true);
    }

    /** La pagina dell'ospite, dal collegamento nell'email. */
    public function mine(EventGuest $guest, EventGuests $guests): View
    {
        return view('event-guests.mine', ['guest' => $guest, 'event' => $guest->event, 'canApply' => $guests->canApply($guest)]);
    }

    public function leave(EventGuest $guest): RedirectResponse
    {
        abort_unless($guest->event->starts_at->isFuture(), 422);
        $event = $guest->event;
        $guest->delete();

        return redirect()->route('event-guests.show', $event->slug)->with('success', __('event_guests.left'));
    }

    public function apply(EventGuest $guest, EventGuests $guests): View|RedirectResponse
    {
        if (! session('membership_applied') && ! $guests->canApply($guest)) {
            return redirect()->route('event-guests.mine', $guest->token);
        }

        return view('event-guests.apply', ['guest' => $guest]);
    }

    // ── Chi organizza ────────────────────────────────────────────────────────

    public function toggle(Request $request, Event $event): RedirectResponse
    {
        $this->authorizeManager($event);
        $event->update(['guests_open' => $request->boolean('open')]);

        return $this->back($event, $event->guests_open ? 'opened' : 'closed_done');
    }

    public function attended(Request $request, Event $event, EventGuest $guest): RedirectResponse
    {
        $this->authorizeManager($event, $guest);
        $guest->update(['attended_at' => $guest->attended_at ? null : now()]);

        return $this->back($event);
    }

    public function destroy(Event $event, EventGuest $guest): RedirectResponse
    {
        $this->authorizeManager($event, $guest);
        $guest->delete();

        return $this->back($event, 'removed');
    }

    private function authorizeManager(Event $event, ?EventGuest $guest = null): void
    {
        abort_unless(EventGuests::enabled(), 404);
        Gate::authorize('manage', $event);
        abort_if($guest && (int) $guest->event_id !== (int) $event->id, 404);
    }

    private function back(Event $event, ?string $message = null): RedirectResponse
    {
        $to = redirect()->to(route('events.show', $event) . '#ospiti');

        return $message ? $to->with('success', __('event_guests.' . $message)) : $to;
    }

    /** Un evento chiuso agli ospiti non si vede: potrebbe essere riservato. */
    private function isPublicPage(Event $event): bool
    {
        return Features::isOn(EventGuests::FLAG) && $event->is_published && $event->guests_open;
    }

    private function inviter(mixed $code): ?User
    {
        return is_string($code) && $code !== '' ? User::query()->where('referral_code', $code)->first() : null;
    }
}
