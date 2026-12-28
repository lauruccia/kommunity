<?php

namespace App\Http\Controllers;

use App\Enums\EventAttendanceStatus;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCheckin;
use App\Services\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EventCheckinController extends Controller
{
    /** Pagina dell'organizzatore: QR che cambia + elenco presenze. */
    public function manage(Request $request, Event $event, QrCodeService $qr): View
    {
        $this->guard($request, $event);

        $registrations = $event->registrations()
            ->with('user:id,name', 'user.memberProfile:id,user_id,avatar,logo,company_name')
            ->where(fn ($q) => $q->whereIn('status', EventAttendanceStatus::attendingValues())->orWhereNotNull('checked_in_at'))
            ->get()
            ->sortBy(fn ($r) => [$r->checked_in_at ? 0 : 1, mb_strtolower($r->user?->name ?? '')])
            ->values();

        $isOpen = EventCheckin::isOpen($event);

        return view('events.checkin', [
            'event' => $event,
            'registrations' => $registrations,
            'isOpen' => $isOpen,
            'svg' => $isOpen ? $qr->svg($this->checkinUrl($event)) : null,
            'nextIn' => EventCheckin::secondsToNextCode(),
            'present' => $registrations->whereNotNull('checked_in_at')->count(),
        ]);
    }

    /** Aggiornamento del QR (ogni 2 minuti) e del contatore presenti. */
    public function qr(Request $request, Event $event, QrCodeService $qr): JsonResponse
    {
        $this->guard($request, $event);
        $isOpen = EventCheckin::isOpen($event);

        return response()->json([
            'open' => $isOpen,
            'svg' => $isOpen ? $qr->svg($this->checkinUrl($event)) : null,
            'next_in' => EventCheckin::secondsToNextCode(),
            'present' => $event->registrations()->whereNotNull('checked_in_at')->count(),
        ]);
    }

    /** Presenza segnata a mano dall'organizzatore (o tolta). */
    public function toggle(Request $request, Event $event, User $user): RedirectResponse
    {
        $this->guard($request, $event);

        $registration = $event->registrations()->where('user_id', $user->id)->first();
        if ($registration?->checked_in_at) {
            EventCheckin::undo($event, $user);
            $msg = __('checkin.manual_removed', ['name' => $user->name]);
        } else {
            EventCheckin::checkIn($event, $user, $request->user()->id);
            $msg = __('checkin.manual_added', ['name' => $user->name]);
        }

        return redirect()->route('events.checkin', $event)->with('success', $msg);
    }

    /** Il membro ha inquadrato il QR. */
    public function self(Request $request, Event $event, string $code): RedirectResponse
    {
        abort_unless(EventCheckin::enabled(), 404);
        abort_unless($event->is_published, 404);

        if (! EventCheckin::isValidCode($event, $code)) {
            return redirect()->route('events.show', $event)->with('error', __('checkin.code_expired'));
        }
        if (! EventCheckin::isOpen($event)) {
            return redirect()->route('events.show', $event)->with('error', __('checkin.closed'));
        }

        $new = EventCheckin::checkIn($event, $request->user());

        return redirect()->route('events.show', $event)
            ->with('success', $new ? __('checkin.done', ['event' => $event->title]) : __('checkin.already'));
    }

    private function guard(Request $request, Event $event): void
    {
        abort_unless(EventCheckin::enabled(), 404);
        abort_unless(EventCheckin::canManage($request->user(), $event), 403);
    }

    private function checkinUrl(Event $event): string
    {
        return route('events.checkin.self', [$event, EventCheckin::code($event)]);
    }
}
