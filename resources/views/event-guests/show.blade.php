{{-- Pagina pubblica di un evento aperto agli ospiti. Il link dell'incontro NON si mostra qui: arriva per email. --}}
<x-guest-layout>
    @include('event-guests._style')
    <div class="eg">
        <span class="eg-eyebrow">{{ $inviter ? __('event_guests.invited_by', ['name' => $inviter->name]) : __('event_guests.eyebrow') }}</span>
        <h1>{{ $event->title }}</h1>
        @include('event-guests._facts')
        @if (filled($event->description))
            <div class="eg-text">{{ trim(html_entity_decode(strip_tags($event->description), ENT_QUOTES)) }}</div>
        @endif

        <div class="eg-box">
            @if (session('success'))
                <div class="eg-ok" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="eg-err" role="alert">{{ session('error') }}</div>
            @endif

            @if (session('guest_joined'))
                <div class="eg-ok" role="status">
                    <h2>{{ __('event_guests.joined_title') }}</h2>
                    <div style="margin-top:.4rem;">{{ __('event_guests.joined_text') }}</div>
                </div>
            @elseif (! $open)
                <h2>{{ __('event_guests.closed') }}</h2>
                <a href="{{ url('/') }}" class="eg-btn">{{ __('event_guests.discover') }}</a>
            @elseif ($full)
                <h2>{{ __('event_guests.full') }}</h2>
                <a href="{{ url('/') }}" class="eg-btn">{{ __('event_guests.discover') }}</a>
            @else
                <h2>{{ __('event_guests.form_title') }}</h2>
                <div class="eg-small" style="margin-top:.3rem;">{{ __('event_guests.form_intro') }}</div>
                @if ($errors->any())
                    <div class="eg-err" role="alert">
                        @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                    </div>
                @endif
                <form method="POST" action="{{ route('event-guests.store', $event->slug) }}">
                    @csrf
                    @if ($inviter)<input type="hidden" name="da" value="{{ $inviter->referral_code }}">@endif
                    <div class="eg-field">
                        <label for="eg-name">{{ __('application.form_name') }}</label>
                        <input type="text" id="eg-name" name="name" value="{{ old('name') }}" maxlength="100" required autocomplete="name">
                    </div>
                    <div class="eg-field">
                        <label for="eg-email">{{ __('application.form_email') }}</label>
                        <input type="email" id="eg-email" name="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email">
                    </div>
                    <div class="eg-field">
                        <label for="eg-profession">{{ __('application.form_profession') }}</label>
                        <input type="text" id="eg-profession" name="profession" value="{{ old('profession') }}" maxlength="150" required placeholder="{{ __('application.form_profession_ph') }}">
                    </div>
                    <x-spam-guard />
                    <button type="submit" class="eg-btn">{{ __('event_guests.form_submit') }}</button>
                    <div class="eg-small" style="margin-top:.9rem;">
                        {{ __('event_guests.form_privacy') }}
                        <a href="{{ route('page.show', ['slug' => 'privacy']) }}" style="text-decoration:underline;">Privacy Policy</a>
                    </div>
                </form>
                <div class="eg-small" style="margin-top:.6rem;">
                    {{ __('event_guests.already_member') }}
                    <a href="{{ route('events.show', $event) }}" style="text-decoration:underline;">{{ __('event_guests.already_member_cta') }}</a>
                </div>
            @endif
        </div>
    </div>
</x-guest-layout>
