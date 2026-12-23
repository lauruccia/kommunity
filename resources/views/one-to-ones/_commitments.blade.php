{{-- Primi passi: quello che farò io e quello che farà l'altra persona --}}
@php
    ['mine' => $mine, 'theirs' => $theirs] = $commitments;
@endphp
<section class="ko-card" id="primi-passi">
    <h2>{{ __('oto.steps_title') }}</h2>
    @if ($theirs)
        <div class="ko-review" style="border-color:rgba(45,212,191,.3);background:rgba(45,212,191,.06);">
            <h3>{{ __('oto.step_theirs', ['name' => $otherFirst]) }}</h3>
            <p class="ko-text">{{ $theirs->text }}</p>
            <p class="ko-help" style="margin-top:.3rem;">{{ __('oto.step_by', ['date' => $theirs->due_on->translatedFormat('j F Y')]) }}</p>
            @if ($theirs->outcome)
                <p class="ko-small" style="margin:.6rem 0 0;font-weight:700;color:#b5e27a;">{{ __('oto.step_your_answer', ['answer' => __('oto.step_outcome_' . $theirs->outcome)]) }}</p>
            @endif
            @unless ($theirs->isKept())
                <form method="POST" action="{{ route('one-to-ones.commitment', [$oto, $theirs]) }}" style="margin-top:.8rem;">
                    @csrf
                    <p class="ko-label" style="margin:0 0 .5rem;">{{ __('oto.step_question') }}</p>
                    <div class="ko-actions">
                        @foreach (array_diff($theirs->allowedOutcomes(), [$theirs->outcome]) as $outcome)
                            <button type="submit" name="outcome" value="{{ $outcome }}" class="ko-btn ko-btn-sm {{ $outcome === \App\Models\OneToOneCommitment::DONE ? 'ko-btn-primary' : '' }}">{{ __('oto.step_outcome_' . $outcome) }}</button>
                        @endforeach
                    </div>
                    @if (! $theirs->due_on->isFuture())
                        <p class="ko-help" style="margin-top:.5rem;">{{ __('oto.step_silent_help', ['name' => $otherFirst]) }}</p>
                    @endif
                </form>
            @endunless
        </div>
    @endif
    @if ($mine)
        <div class="ko-review" style="{{ $theirs ? 'margin-top:.8rem;' : '' }}border-color:rgba(139,197,63,.3);background:rgba(139,197,63,.06);">
            <h3>{{ __('oto.step_mine', ['name' => $otherFirst]) }}</h3>
            <p class="ko-text">{{ $mine->text }}</p>
            <p class="ko-help" style="margin-top:.3rem;">{{ __('oto.step_by', ['date' => $mine->due_on->translatedFormat('j F Y')]) }}</p>
            @if ($mine->isKept())
                <p class="ko-small" style="margin:.6rem 0 0;font-weight:700;color:#b5e27a;">{{ __('oto.step_kept_' . $mine->outcome, ['name' => $otherFirst]) }}</p>
                @if (! $journey['referral_done'])
                    <p class="ko-small" style="margin:.4rem 0 0;">{{ __('oto.step_referral_q') }} <a href="{{ $referralUrl }}" class="ko-link">{{ __('oto.next_referral_cta') }}</a></p>
                @endif
            @endif
        </div>
    @endif
</section>
