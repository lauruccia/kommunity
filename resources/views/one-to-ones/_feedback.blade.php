{{-- Feedback unico dopo il 1:1: stelle con significato, motivo se basso, tag, frase pubblica, opportunità --}}
@php
    $ref = $journey['my_ref'];
    $oldRating = (int) old('rating', $ref?->rating);
    $oldTags = old('tags', $ref?->tags ?? []);
    $oldOpp = old('opportunity', $ref ? (int) (bool) $ref->opportunity : null);
    $minReason = \App\Models\MemberMatch::REPLACEMENT_MIN_REASON;
    $stepsOn = \App\Services\OneToOne\OneToOneCommitments::enabled() && $commitments['mine']?->outcome === null;
    $myStep = $commitments['mine'];
    $minStep = \App\Services\OneToOne\OneToOneCommitments::MIN_RATING;
    $maxLow = \App\Models\MemberMatch::REPLACEMENT_MAX_RATING;
@endphp
<form method="POST" action="{{ route('one-to-ones.feedback', $oto) }}" id="ko-feedback-form">
    @csrf
    @if ($oto->status === \App\Enums\OneToOneStatus::Accepted && ! $oto->completionConfirmedBy($me))
        <p class="ko-help" style="margin:-.4rem 0 1rem;">{{ __('oto.fb_confirm_note') }}</p>
    @endif

    <div class="ko-field">
        <span class="ko-label">{{ __('oto.fb_rating') }}</span>
        <div class="ko-stars" role="radiogroup" aria-label="{{ __('oto.fb_rating') }}">
            @for ($i = 5; $i >= 1; $i--)
                <input type="radio" id="ko-star-{{ $i }}" name="rating" value="{{ $i }}" required @checked($oldRating === $i)>
                <label for="ko-star-{{ $i }}" title="{{ __('oto.star_' . $i) }}">★</label>
            @endfor
        </div>
        <p class="ko-meaning" id="ko-star-meaning">{{ $oldRating ? __('oto.star_' . $oldRating) : '' }}</p>
        @error('rating') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
    </div>

    <div class="ko-field" id="ko-reason-row" style="{{ $oldRating && $oldRating <= $maxLow ? '' : 'display:none;' }}">
        <label for="ko-reason">{{ __('oto.fb_reason') }}</label>
        <textarea id="ko-reason" name="reason" rows="2" maxlength="1000" class="ko-input">{{ old('reason', $feedbackReason) }}</textarea>
        <p class="ko-help">{{ __('oto.fb_reason_help', ['min' => $minReason]) }}</p>
        @error('reason') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
        @if ($match)
            <label class="ko-tag" style="margin-top:.4rem;">
                <input type="checkbox" name="another" value="1" @checked(old('another'))>
                <span>{{ __('oto.fb_another') }}</span>
            </label>
        @endif
    </div>

    @if ($stepsOn)
        <div id="ko-step-row" style="{{ $oldRating >= $minStep ? '' : 'display:none;' }}border-radius:16px;border:1px solid rgba(139,197,63,.35);background:rgba(139,197,63,.07);padding:1rem;margin-bottom:1rem;">
            <div class="ko-field">
                <label for="ko-step-text">{{ __('oto.step_label', ['name' => $otherFirst]) }}</label>
                <textarea id="ko-step-text" name="step_text" rows="2" maxlength="300" class="ko-input" placeholder="{{ __('oto.step_ph') }}">{{ old('step_text', $myStep?->text) }}</textarea>
                <div class="ko-chips" style="margin-top:.2rem;">
                    @foreach (__('oto.step_examples') as $example)
                        <button type="button" class="ko-chip" data-ko-step="{{ $example }}" style="cursor:pointer;font-family:inherit;">{{ $example }}</button>
                    @endforeach
                </div>
                @error('step_text') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
            </div>
            <div class="ko-field" style="max-width:14rem;margin-bottom:.5rem;">
                <label for="ko-step-due">{{ __('oto.step_due') }}</label>
                <input id="ko-step-due" type="date" name="step_due" class="ko-input" style="color-scheme:dark;" value="{{ old('step_due', $myStep?->due_on->format('Y-m-d')) }}" min="{{ min(now()->toDateString(), $myStep?->due_on->format('Y-m-d') ?? now()->toDateString()) }}" max="{{ now()->addMonthsNoOverflow(\App\Models\OneToOneCommitment::MAX_MONTHS)->toDateString() }}">
                @error('step_due') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
            </div>
            <p class="ko-help">{{ __('oto.step_help', ['name' => $otherFirst]) }}</p>
        </div>
    @endif

    <div class="ko-field">
        <span class="ko-label">{{ __('oto.fb_opportunity') }}</span>
        <div class="ko-yesno">
            <label><input type="radio" name="opportunity" value="1" required @checked($oldOpp !== null && (int) $oldOpp === 1)><span>{{ __('oto.fb_yes') }}</span></label>
            <label><input type="radio" name="opportunity" value="0" @checked($oldOpp !== null && (int) $oldOpp === 0)><span>{{ __('oto.fb_no') }}</span></label>
        </div>
        @error('opportunity') <p class="ko-help" style="color:#fca5a5;">{{ $message }}</p> @enderror
    </div>

    <div class="ko-field">
        <span class="ko-label">{{ __('oto.fb_tags') }}</span>
        <div class="ko-tags">
            @foreach ($referenceTags as $tag)
                <label class="ko-tag">
                    <input type="checkbox" name="tags[]" value="{{ $tag }}" @checked(in_array($tag, (array) $oldTags, true))>
                    <span>{{ __('oto.tags.' . $tag) }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="ko-field">
        <label for="ko-content">{{ __('oto.fb_content') }}</label>
        <textarea id="ko-content" name="content" rows="2" maxlength="1000" class="ko-input" placeholder="{{ __('oto.fb_content_ph') }}">{{ old('content', $ref?->content) }}</textarea>
        <p class="ko-help">{{ __('oto.fb_content_help', ['name' => $otherFirst]) }}</p>
    </div>

    <button type="submit" class="ko-btn ko-btn-primary ko-btn-lg">{{ $ref ? __('oto.fb_update') : __('oto.fb_submit') }}</button>
</form>

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('ko-feedback-form');
        if (!form) return;
        var out = document.getElementById('ko-star-meaning');
        var reasonRow = document.getElementById('ko-reason-row');
        var meanings = @json(collect(range(1, 5))->mapWithKeys(fn ($i) => [$i => __('oto.star_' . $i)]));
        var maxLow = {{ $maxLow }};
        var stepRow = document.getElementById('ko-step-row');
        var stepText = document.getElementById('ko-step-text');
        form.querySelectorAll('[data-ko-step]').forEach(function (b) {
            b.addEventListener('click', function () { stepText.value = b.dataset.koStep + ' '; stepText.focus(); });
        });
        form.querySelectorAll('input[name="rating"]').forEach(function (r) {
            r.addEventListener('change', function () {
                if (out) out.textContent = meanings[r.value] || '';
                if (reasonRow) reasonRow.style.display = parseInt(r.value, 10) <= maxLow ? '' : 'none';
                if (stepRow) stepRow.style.display = parseInt(r.value, 10) >= {{ $minStep }} ? '' : 'none';
            });
        });
    })();
</script>
@endpush
