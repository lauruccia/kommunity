<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\OneToOneRequest;
use App\Models\User;
use App\Services\Calendar\IcsCalendar;
use App\Services\Calendar\PersonalCalendarFeed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CalendarController extends Controller
{
    public function oneToOne(Request $request, OneToOneRequest $oneToOneRequest): Response
    {
        $userId = $request->user()->id;
        abort_unless(in_array($userId, [$oneToOneRequest->requester_id, $oneToOneRequest->recipient_id], true), 403);

        $item = IcsCalendar::forOneToOne($oneToOneRequest, $userId);
        abort_if($item === null, 404);

        return $this->download(IcsCalendar::ics($item), 'one-to-one-' . $oneToOneRequest->id . '.ics');
    }

    public function event(Request $request, Event $event): Response
    {
        $user = $request->user();
        abort_unless($event->is_published, 404);
        abort_unless($user->hasAnyRole(['super-admin', 'admin-community']) || $event->isVisibleTo(
            $user,
            $user->memberProfile?->active_chapter_id,
            $user->memberProfile?->professions()->pluck('professions.id')->all() ?? [],
            $user->roles()->pluck('roles.id')->all()
        ), 404);

        return $this->download(IcsCalendar::ics(IcsCalendar::forEvent($event)), 'evento-' . $event->id . '.ics');
    }

    /** Calendario personale sincronizzato: link segreto, senza login (lo leggono Google, Outlook, iPhone). */
    public function feed(string $token): Response
    {
        abort_unless(PersonalCalendarFeed::enabled() && strlen($token) >= 32, 404);

        $user = User::query()->where('calendar_token', $token)->first();
        abort_if($user === null, 404);

        return response(app(PersonalCalendarFeed::class)->build($user), 200, [
            'Content-Type'  => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="kommunity.ics"',
            'Cache-Control' => 'private, max-age=900',
            'X-Robots-Tag'  => 'noindex',
        ]);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        abort_unless(PersonalCalendarFeed::enabled(), 404);
        PersonalCalendarFeed::token($request->user(), true);

        return redirect()->to(route('profile.notifications.edit') . '#calendario')->with('success', __('calendar.feed_regenerated'));
    }

    private function download(string $ics, string $filename): Response
    {
        return response($ics, 200, [
            'Content-Type'        => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
