<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <style>
        .kfv-pick { display:grid; gap:.5rem; grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr)); margin:.5rem 0 1rem; padding:0; border:0; min-width:0; }
        .kfv-person { display:flex; align-items:center; gap:.7rem; min-width:0; padding:.7rem .8rem; border:1px solid rgba(255,255,255,.16); border-radius:14px; cursor:pointer; }
        .kfv-person:has(input:checked) { border-color:#9ad84a; background:rgba(139,197,63,.14); }
        .kfv-person:focus-within { outline:2px solid #9ad84a; outline-offset:2px; }
        .kfv-person input { flex:none; width:1.1rem; height:1.1rem; accent-color:#8bc53f; }
        .kfv-person span.t { min-width:0; overflow-wrap:anywhere; line-height:1.35; }
        .kfv-fit { margin-left:auto; flex:none; color:#b5e27a; font-weight:700; font-size:.9rem; }
        .kfv-wants { margin:.9rem 0; padding:.7rem .9rem; border-radius:12px; background:rgba(255,255,255,.05); }
    </style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_favor.title') }}</h1>
            <p>{{ __('kmatch_favor.intro') }}</p>
        </div>

        @if ($favors->isEmpty())
            <div class="km-dark-card km-box">
                <p style="margin:0 0 .9rem;">{{ __('kmatch_favor.empty') }}</p>
                <a href="{{ route('kmatch.introductions') }}" class="km-cta-secondary">{{ __('kmatch_intro.title') }}</a>
            </div>
        @endif

        <div style="display:grid;gap:1.2rem;">
            @foreach ($favors as $favor)
                @php
                    $person = $favor['user'];
                    $first = explode(' ', trim($person->name))[0];
                    $bag = $errors->getBag('favor' . $person->id);
                    $mine = $bag->isNotEmpty(); // il modulo appena inviato con un errore
                    $wants = $person->memberProfile->professionsOfInterest->pluck('name')->merge($person->memberProfile->companyInterestTypes->pluck('name'));
                @endphp
                <article class="km-dark-card km-box" id="favore-{{ $person->id }}">
                    @include('kmatch._network_person', ['person' => $person])
                    <p style="margin:.9rem 0 0;">{{ __('kmatch_favor.why_' . $favor['kind'], ['name' => $first, 'about' => $favor['about'], 'date' => $favor['date']->translatedFormat('j F')]) }}</p>
                    @if ($wants->isNotEmpty())
                        <p class="kfv-wants" style="margin:.9rem 0;">{{ __('kmatch_favor.wants', ['name' => $first]) }} <strong>{{ $wants->take(6)->join(', ') }}@if ($wants->count() > 6)…@endif</strong></p>
                    @endif

                    @if ($favor['people']->isNotEmpty())
                        <form method="POST" action="{{ route('kmatch.favors.store', $person) }}" style="margin-top:.9rem;">
                            @csrf
                            <fieldset class="kfv-pick">
                                <legend style="padding:0;margin-bottom:.5rem;font-weight:700;color:var(--km-text);">{{ __('kmatch_favor.choose', ['name' => $first]) }}</legend>
                                @foreach ($favor['people'] as $candidate)
                                    <label class="kfv-person">
                                        <input type="radio" name="person_id" value="{{ $candidate->id }}" required @checked($mine && (int) old('person_id') === $candidate->id)>
                                        @include('kmatch._avatar', ['user' => $candidate])
                                        <span class="t"><strong style="color:var(--km-text);">{{ $candidate->name }}</strong><br>
                                            <span class="km-muted" style="font-size:.86rem;">{{ collect([$candidate->memberProfile?->professions->first()?->name, $candidate->memberProfile?->city?->name])->filter()->join(' · ') }}</span></span>
                                        @if ($candidate->fit > 0)<span class="kfv-fit" title="{{ __('kmatch_favor.fit') }}">{{ $candidate->fit }}%</span>@endif
                                    </label>
                                @endforeach
                            </fieldset>
                            @if ($bag->has('person_id')) <p class="km-help" role="alert" style="color:#fca5a5;">{{ $bag->first('person_id') }}</p> @endif
                            <div class="km-form-row">
                                <label for="kfv-note-{{ $person->id }}">{{ __('kmatch_intro.offer_note') }}</label>
                                <textarea id="kfv-note-{{ $person->id }}" name="note" rows="2" minlength="10" maxlength="300" required class="km-dark-input" style="font-size:16px;" placeholder="{{ __('kmatch_intro.note_placeholder') }}">{{ $mine ? old('note') : '' }}</textarea>
                                @if ($bag->has('note')) <p class="km-help" role="alert" style="color:#fca5a5;">{{ $bag->first('note') }}</p> @endif
                            </div>
                            <button type="submit" name="action" value="present" class="km-cta-primary">{{ __('kmatch_favor.present') }}</button>
                            <p class="km-help" style="margin:.6rem 0 0;">{{ __('kmatch_favor.present_help') }}</p>
                        </form>
                    @else
                        <p style="margin:.9rem 0;">{{ __('kmatch_favor.nobody', ['name' => $first]) }}</p>
                    @endif

                    <form method="POST" action="{{ route('kmatch.favors.store', $person) }}" style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(255,255,255,.1);">
                        @csrf
                        <div class="km-form-row">
                            <label for="kfv-team-{{ $person->id }}">{{ __('kmatch_favor.team_label') }}</label>
                            <input id="kfv-team-{{ $person->id }}" type="text" name="request" maxlength="300" class="km-dark-input" style="font-size:16px;" placeholder="{{ __('kmatch_favor.team_ph', ['name' => $first]) }}">
                        </div>
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            <button type="submit" name="action" value="team" class="{{ $favor['people']->isEmpty() ? 'km-cta-primary' : 'km-cta-secondary' }}">{{ __('kmatch_favor.team') }}</button>
                            <button type="submit" name="action" value="skip" class="km-cta-secondary">{{ __('kmatch_favor.skip') }}</button>
                        </div>
                    </form>
                </article>
            @endforeach
        </div>
    </div>
</x-app-layout>
