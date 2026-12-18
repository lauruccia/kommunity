{{-- "Chi incontrare all'evento" (pagina evento, tema scuro). Variabile: $event --}}
@php
    $kmEm = app(\App\Services\KMatch\EventMatchmaking::class);
    $kmEmList = auth()->check() && \App\Services\KMatch\EventMatchmaking::enabled() ? $kmEm->suggestions($event, auth()->user()) : [];
@endphp
@if (! empty($kmEmList))
    @php $kmEmSlots = $kmEm->slots($event); @endphp
    <div class="km-portal-panel p-6">
        <p class="text-xs uppercase tracking-[0.24em] text-white/60">{{ __('kmatch_extra.event_title') }}</p>
        <p style="margin:.6rem 0 1rem;font-size:.9rem;color:rgba(255,255,255,.75);line-height:1.5;">{{ __('kmatch_extra.event_help') }}</p>
        <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,260px),1fr));">
            @php $kmEmCards = app(\App\Services\PersonCards::class)->build(auth()->user(), collect($kmEmList)->pluck('user'), false); @endphp
            @foreach ($kmEmList as $s)
                @php
                    $u = $s['user']; $first = explode(' ', trim($u->name))[0];
                    $why = collect($s['reasons'])->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => $first], (array) ($r['params'] ?? []))))
                        ->reject(fn ($t) => str_starts_with($t, 'kmatch.'))->take(1)->all();
                @endphp
                {{-- Scheda persona unica, con la prenotazione di un incontro durante l'evento --}}
                <x-person-card :user="$u" :card="$kmEmCards[$u->id] ?? []" :score="$s['score']" :min-score="0" :reasons="$why" source="event" :ref="$event->id">
                    <x-slot:badges>
                        @unless ($s['booked'])
                            <a href="{{ route('one-to-ones.book', ['user' => $u->id, 'da' => 'event', 'ref' => $event->id]) }}" class="pc-chip" style="text-decoration:none;">{{ __('oto.event_after') }} →</a>
                        @endunless
                    </x-slot:badges>
                    <x-slot:actions>
                        @if ($s['booked'])
                            <p style="margin:0;font-size:.85rem;color:#9ad84a;font-weight:700;">✓ {{ __('kmatch_extra.event_booked', ['name' => $first]) }}</p>
                        @else
                            <form method="POST" action="{{ route('kmatch.event-meet', [$event, $u]) }}" style="display:flex;gap:.45rem;margin:0;">
                                @csrf
                                <select name="at" required aria-label="{{ __('kmatch_extra.event_book') }}" style="flex:1;min-width:90px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:999px;padding:.45rem .7rem;font-size:.85rem;">
                                    @foreach ($kmEmSlots as $slot)
                                        <option value="{{ $slot->format('Y-m-d H:i') }}" style="color:#111;">{{ $slot->format('H:i') }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="pc-btn pc-btn-primary" style="width:auto;">{{ __('kmatch_extra.event_book') }}</button>
                            </form>
                        @endif
                    </x-slot:actions>
                </x-person-card>
            @endforeach
        </div>
    </div>
@endif
