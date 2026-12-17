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
        <div style="display:grid;gap:1rem;">
            @foreach ($kmEmList as $s)
                @php $u = $s['user']; $first = explode(' ', trim($u->name))[0]; @endphp
                <div style="border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:.9rem;background:rgba(255,255,255,.04);">
                    <div style="display:flex;align-items:center;gap:.7rem;">
                        @include('kmatch._avatar', ['user' => $u])
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:700;color:#fff;">{{ $u->name }}</div>
                            <div style="font-size:.8rem;color:rgba(255,255,255,.6);">{{ $u->memberProfile?->professions->pluck('name')->take(2)->join(', ') }}</div>
                        </div>
                        <span style="font-weight:800;color:#9ad84a;">{{ $s['score'] }}%</span>
                    </div>
                    @php
                        $why = collect($s['reasons'])->map(fn ($r) => __('kmatch.reason_' . ($r['key'] ?? ''), array_merge(['name' => $u->name], (array) ($r['params'] ?? []))))
                            ->reject(fn ($t) => str_starts_with($t, 'kmatch.'))->first();
                    @endphp
                    @if ($why)
                        <p style="margin:.5rem 0 0;font-size:.85rem;color:rgba(255,255,255,.75);">{{ $why }}</p>
                    @endif
                    @if ($s['booked'])
                        <p style="margin:.6rem 0 0;font-size:.85rem;color:#9ad84a;">✓ {{ __('kmatch_extra.event_booked', ['name' => $first]) }}</p>
                    @else
                        <form method="POST" action="{{ route('kmatch.event-meet', [$event, $u]) }}" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.7rem;">
                            @csrf
                            <select name="at" required style="flex:1;min-width:120px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:12px;padding:.45rem .6rem;font-size:.85rem;">
                                @foreach ($kmEmSlots as $slot)
                                    <option value="{{ $slot->format('Y-m-d H:i') }}" style="color:#111;">{{ $slot->format('H:i') }}</option>
                                @endforeach
                            </select>
                            <button type="submit" style="background:#8bc53f;color:#04210f;border:0;border-radius:999px;padding:.45rem 1rem;font-weight:700;font-size:.85rem;cursor:pointer;">{{ __('kmatch_extra.event_book') }}</button>
                        </form>
                        <a href="{{ route('one-to-ones.book', ['user' => $u->id, 'da' => 'event', 'ref' => $event->id]) }}" style="display:inline-block;margin-top:.5rem;font-size:.82rem;color:#9ad84a;font-weight:700;">{{ __('oto.event_after') }} →</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
