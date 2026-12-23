{{-- I miei primi passi: quelli che ho promesso e quelli promessi a me --}}
<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('one-to-ones._styles')

    <main class="km-shell-wide ko-page" style="padding-top:1.2rem;max-width:60rem;">
        <p style="margin:0 0 .8rem;"><a href="{{ route('one-to-ones.index') }}" class="ko-link">← {{ __('oto.agenda_title') }}</a></p>
        <h1 style="margin:0 0 .4rem;font-size:clamp(1.6rem,3.4vw,2.2rem);font-weight:900;color:#fff;">{{ __('oto.steps_page_title') }}</h1>
        <p class="ko-muted" style="margin:0 0 1.1rem;">{{ __('oto.steps_page_intro') }}</p>

        @if ($due || $community !== null)
            <div class="ko-card" style="display:flex;flex-wrap:wrap;gap:1rem 2.4rem;margin-bottom:1.1rem;">
                @if ($due)
                    <div><strong style="display:block;font-size:1.7rem;line-height:1.1;color:#b5e27a;">{{ __('oto.steps_kept_of', ['kept' => $kept, 'due' => $due]) }}</strong><span class="ko-small ko-muted">{{ __('oto.steps_kept_help') }}</span></div>
                @endif
                @if ($community !== null)
                    <div><strong style="display:block;font-size:1.7rem;line-height:1.1;color:#b5e27a;">{{ $community }}%</strong><span class="ko-small ko-muted">{{ __('oto.steps_community') }}</span></div>
                @endif
            </div>
        @endif

        @if (collect($groups)->every->isEmpty())
            <section class="ko-card"><p style="margin:0;">{{ __('oto.steps_page_empty') }}</p></section>
        @endif

        @foreach ($groups as $group => $steps)
            @continue($steps->isEmpty())
            <section class="ko-card" style="margin-bottom:1rem;">
                <h2>{{ __('oto.steps_group_' . $group) }}</h2>
                @foreach ($steps as $step)
                    @php
                        $isMine = (int) $step->author_id === $me;
                        $name = ($isMine ? $step->recipient : $step->author)?->name ?? __('oto.deleted_user');
                    @endphp
                    <div class="ko-review" style="{{ $loop->first ? '' : 'margin-top:.7rem;' }}">
                        <h3>{{ __($isMine ? 'oto.steps_for' : 'oto.steps_from', ['name' => $name]) }}</h3>
                        <p class="ko-text">{{ $step->text }}</p>
                        <p class="ko-help" style="margin-top:.3rem;">{{ __('oto.step_by', ['date' => $step->due_on->translatedFormat('j F Y')]) }} · <a href="{{ route('one-to-ones.show', $step->one_to_one_request_id) }}#primi-passi" class="ko-link">{{ __('oto.step_due_cta') }}</a></p>
                        @if ($group === 'answer')
                            <form method="POST" action="{{ route('one-to-ones.commitment', [$step->one_to_one_request_id, $step]) }}" style="margin-top:.7rem;">
                                @csrf
                                <input type="hidden" name="from_list" value="1">
                                <div class="ko-actions">
                                    @foreach ($step->allowedOutcomes() as $outcome)
                                        <button type="submit" name="outcome" value="{{ $outcome }}" class="ko-btn ko-btn-sm {{ $loop->first ? 'ko-btn-primary' : '' }}">{{ __('oto.step_outcome_' . $outcome) }}</button>
                                    @endforeach
                                </div>
                            </form>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
    </main>
</x-app-layout>
