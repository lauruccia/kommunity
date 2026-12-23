{{-- Chiedi la presentazione a $target. $via: id => nome di chi può presentarti --}}
<details class="kn-ask">
    <summary class="km-cta-secondary" style="cursor:pointer;list-style:none;display:inline-flex;">{{ __('kmatch_intro.box_submit') }}</summary>
    <form method="POST" action="{{ route('kmatch.introductions.store') }}" style="display:grid;gap:.6rem;margin-top:.7rem;">
        @csrf
        <input type="hidden" name="target_id" value="{{ $target->id }}">
        @if (count($via) === 1)
            <input type="hidden" name="introducer_id" value="{{ array_key_first($via) }}">
        @else
            <div class="km-form-row" style="margin:0;">
                <label for="kn-who-{{ $target->id }}">{{ __('kmatch_intro.box_who') }}</label>
                <select id="kn-who-{{ $target->id }}" name="introducer_id" class="km-dark-input">
                    @foreach ($via as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
        @endif
        <div class="km-form-row" style="margin:0;">
            <label for="kn-msg-{{ $target->id }}">{{ count($via) === 1 ? __('kmatch_network.message_for', ['name' => reset($via)]) : __('kmatch_intro.box_message') }}</label>
            <textarea id="kn-msg-{{ $target->id }}" name="message" rows="3" maxlength="1000" class="km-dark-input">{{ __('kmatch_intro.box_default', ['name' => $target->name]) }}</textarea>
        </div>
        @if (\App\Services\KMatch\IntroductionOutcomes::enabled())<p class="km-help" style="margin:0;">{{ __('kmatch_intro.outcome_disclosure') }}</p>@endif
        <button type="submit" class="km-cta-primary" style="justify-self:start;">{{ __('kmatch_network.send') }}</button>
    </form>
</details>
