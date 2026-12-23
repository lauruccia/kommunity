{{-- "Chi hai conosciuto?": dopo l'inizio dell'evento, tra chi c'era. Variabile: $event --}}
@php
    $emRows = auth()->check() && \App\Services\KMatch\EventAcquaintances::enabled()
        ? app(\App\Services\KMatch\EventAcquaintances::class)->list($event, (int) auth()->id()) : collect();
@endphp
@if ($emRows->isNotEmpty())
    <div class="km-portal-panel p-6" id="conosciuti" style="scroll-margin-top:90px;">
        <p class="text-xs uppercase tracking-[0.24em] text-white/60">{{ __('kmatch_events.title') }}</p>
        <p style="margin:.6rem 0 1rem;font-size:.9rem;color:rgba(255,255,255,.75);line-height:1.5;">{{ __('kmatch_events.help') }}</p>
        <div style="display:grid;gap:.9rem;max-height:560px;overflow-y:auto;padding-bottom:.3rem;">
            @foreach ($emRows as $row)
                <div style="display:grid;gap:.55rem;padding-bottom:.9rem;border-bottom:1px solid rgba(255,255,255,.1);">
                    @include('kmatch._network_person', ['person' => $row['user']])
                    @if ($row['state'] === 'confirmed')
                        <p style="margin:0;font-size:.88rem;font-weight:700;color:#b5e27a;">✓ {{ __('kmatch_events.confirmed') }}</p>
                    @else
                        @if ($row['state'] === 'asked')
                            <p style="margin:0;font-size:.88rem;color:#fcd34d;">{{ __('kmatch_events.asked', ['name' => explode(' ', trim($row['user']->name))[0]]) }}</p>
                        @elseif ($row['state'] === 'waiting')
                            <p style="margin:0;font-size:.88rem;color:rgba(255,255,255,.75);">{{ __('kmatch_events.waiting', ['name' => explode(' ', trim($row['user']->name))[0]]) }}</p>
                        @endif
                        <form method="POST" action="{{ route('kmatch.event-met', $event) }}" style="display:flex;flex-wrap:wrap;gap:.5rem;margin:0;">
                            @csrf
                            <input type="hidden" name="other_id" value="{{ $row['user']->id }}">
                            @if ($row['state'] === 'waiting')
                                <button type="submit" name="met" value="0" class="km-cta-secondary">{{ __('kmatch_events.undo') }}</button>
                            @else
                                <button type="submit" name="met" value="1" class="{{ $row['state'] === 'asked' ? 'km-cta-primary' : 'km-cta-secondary' }}">{{ __('kmatch_events.' . ($row['state'] === 'asked' ? 'confirm' : 'met')) }}</button>
                                @if ($row['state'] === 'asked')
                                    <button type="submit" name="met" value="0" class="km-cta-secondary">{{ __('kmatch_events.no') }}</button>
                                @endif
                            @endif
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
