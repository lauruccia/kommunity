<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    <style>.kn-ask summary::-webkit-details-marker { display:none; }</style>

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        @include('kmatch._need_form')

        @if ($need !== '')
            <p class="km-section-title" role="status">{{ $results ? __('kmatch_network.' . ($mode === 'introduce' ? 'introduce_found' : 'need_found')) : __('kmatch_network.need_none') }}</p>
            @if ($results)
                <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,300px),1fr));align-items:start;">
                    @foreach ($results as $r)
                        @continue(! ($person = $people->get($r['user_id'])))
                        <article class="km-dark-card km-box">
                            @include('kmatch._network_person', ['person' => $person])
                            @if ($mode === 'introduce')
                                @php($target = $r['target_id'] ? $people->get($r['target_id']) : null)
                                @if ($target)
                                    <p style="margin:.8rem 0 0;">{{ __('kmatch_network.introduce_knows', ['name' => $target->name, 'profession' => $target->memberProfile?->professions->first()?->name ?? $target->memberProfile?->profession_other]) }}</p>
                                @endif
                                @if ($r['names'])
                                    <p style="margin:.8rem 0 0;">{{ __('kmatch_network.introduce_declares', ['names' => implode(', ', $r['names'])]) }}</p>
                                @endif
                                <div style="display:grid;gap:.5rem;justify-items:start;margin-top:.8rem;">
                                    @if ($target)
                                        @include('kmatch._ask_intro', ['target' => $target, 'via' => [$person->id => $person->name]])
                                    @elseif ($r['match_id'])
                                        <a href="{{ route('kmatch.show', $r['match_id']) }}" class="km-cta-primary">{{ __('person_card.open_match') }}</a>
                                    @else
                                        <a href="{{ route('one-to-ones.book', ['user' => $person->id, 'da' => 'kmatch']) }}" class="km-cta-primary">{{ __('person_card.book') }}</a>
                                    @endif
                                </div>
                                </article>
                                @continue
                            @endif
                            <p style="margin:.8rem 0;">{{ __('kmatch_network.need_reason_' . $r['reason']['key'], $r['reason']['params'] + ['name' => explode(' ', trim($person->name))[0]]) }}</p>
                            @if ($r['known'])
                                <p class="km-muted">{{ __('kmatch_network.need_known') }}</p>
                            @elseif ($r['via'])
                                <p class="km-muted">{{ __('kmatch_network.reach_via') }} <strong style="color:var(--km-text);">{{ implode(', ', $r['via']) }}</strong></p>
                            @endif
                            <div style="display:grid;gap:.5rem;justify-items:start;">
                                @if ($r['match_id'])
                                    <a href="{{ route('kmatch.show', $r['match_id']) }}" class="km-cta-primary">{{ __('person_card.open_match') }}</a>
                                @else
                                    <a href="{{ route('one-to-ones.book', ['user' => $person->id, 'da' => 'kmatch']) }}" class="km-cta-primary">{{ __('person_card.book') }}</a>
                                @endif
                                @if ($r['via'])
                                    @include('kmatch._ask_intro', ['target' => $person, 'via' => $r['via']])
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif

            @if ($reported)
                {{-- Chi cerca può invitare una persona adatta che conosce fuori da Kommunity --}}
                <section class="km-dark-card km-box" style="margin-top:1rem;">
                    <h2>{{ __('kmatch_network.missing_title') }}</h2>
                    <p style="margin:0 0 .8rem;">{{ __('kmatch_network.missing_text') }}</p>
                    <a href="{{ route('my.invites') }}" class="km-cta-primary">{{ __('kmatch_network.missing_cta') }}</a>
                    <p class="km-help" style="margin:.7rem 0 0;">{{ __('kmatch_network.missing_note') }}</p>
                </section>
            @endif

            @if ($helpRequest)
                <section class="km-dark-card km-box" style="margin-top:1.4rem;">
                    <p style="margin:0;">✓ {{ __('kmatch_help.already') }} <a href="{{ route('kmatch.help') }}" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_help.see') }}</a></p>
                </section>
            @elseif ($helpers)
                <section class="km-dark-card km-box" style="margin-top:1.4rem;">
                    <h2>{{ __('kmatch_help.ask_title') }}</h2>
                    <p style="margin:0 0 .8rem;">{{ trans_choice('kmatch_help.ask_text', $helpers, ['n' => $helpers]) }}</p>
                    <form method="POST" action="{{ route('kmatch.help.store') }}" style="display:grid;gap:.8rem;justify-items:start;">
                        @csrf
                        <label style="display:flex;gap:.6rem;align-items:flex-start;cursor:pointer;color:var(--km-text);"><input type="checkbox" name="consent" value="1" required style="margin-top:.25rem;accent-color:#8bc53f;">{{ __('kmatch_help.consent') }}</label>
                        @error('consent') <p class="km-help" style="color:#fca5a5;margin:0;">{{ $message }}</p> @enderror
                        <button type="submit" class="km-cta-primary">{{ __('kmatch_help.ask_submit') }}</button>
                    </form>
                </section>
            @endif

            @if ($board)
                <details class="km-dark-card km-box" style="margin-top:1.4rem;" @if (! $results) open @endif>
                    <summary style="cursor:pointer;font-weight:700;color:var(--km-text);">{{ $results ? __('kmatch_network.board_title') : __('kmatch_network.board_title_none') }}</summary>
                    <form method="POST" action="{{ route('board.store') }}" style="display:grid;gap:.6rem;margin-top:.8rem;">
                        @csrf
                        <input type="hidden" name="type" value="{{ \App\Models\OpportunityPost::SEEK }}">
                        <div class="km-form-row" style="margin:0;">
                            <label for="kn-title">{{ __('kmatch_network.board_field_title') }}</label>
                            <input id="kn-title" type="text" name="title" required minlength="5" maxlength="140" class="km-dark-input" value="{{ old('title', \Illuminate\Support\Str::limit($need, 137)) }}">
                            @error('title') <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                        </div>
                        <div class="km-form-row" style="margin:0;">
                            <label for="kn-body">{{ __('kmatch_network.board_field_body') }}</label>
                            <textarea id="kn-body" name="body" rows="3" required minlength="10" maxlength="2000" class="km-dark-input" placeholder="{{ __('kmatch_network.board_ph') }}">{{ old('body') }}</textarea>
                            @error('body') <p class="km-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
                        </div>
                        <button type="submit" class="km-cta-primary" style="justify-self:start;">{{ __('kmatch_network.board_submit') }}</button>
                    </form>
                </details>
            @elseif (! $results)
                <p class="km-muted">{{ __('kmatch_network.need_try') }}</p>
            @endif
        @endif
    </div>
</x-app-layout>
