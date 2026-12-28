{{-- Candidatura con i dati lasciati per l'evento: resta da aggiungere telefono e tipo. POST a membership.apply --}}
<x-guest-layout>
    @include('event-guests._style')
    <div class="eg">
        @if (session('membership_applied'))
            <div class="eg-ok" role="status">
                <h2>{{ __('application.success_title') }}</h2>
                <div style="margin-top:.4rem;">{{ __('application.success_text') }}</div>
            </div>
        @else
            <h1>{{ __('application.form_title') }}</h1>
            <div class="eg-text">{{ __('event_guests.apply_intro') }}</div>
            @if ($errors->any())
                <div class="eg-err" role="alert">
                    @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('membership.apply') }}">
                @csrf
                <input type="hidden" name="guest_token" value="{{ $guest->token }}">
                <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
                @if ($guest->inviter)<input type="hidden" name="referrer_name" value="{{ $guest->inviter->name }}">@endif
                <div class="eg-field">
                    <label for="ga-name">{{ __('application.form_name') }}</label>
                    <input type="text" id="ga-name" name="name" value="{{ old('name', $guest->name) }}" required autocomplete="name">
                </div>
                <div class="eg-field">
                    <label for="ga-email">{{ __('application.form_email') }}</label>
                    <input type="email" id="ga-email" name="email" value="{{ old('email', $guest->email) }}" required autocomplete="email">
                </div>
                <div class="eg-field">
                    <label for="ga-phone">{{ __('application.form_phone') }}</label>
                    <input type="tel" id="ga-phone" name="phone" value="{{ old('phone') }}" required autocomplete="tel">
                </div>
                <div class="eg-field">
                    <label for="ga-profession">{{ __('application.form_profession') }}</label>
                    <input type="text" id="ga-profession" name="profession" value="{{ old('profession', $guest->profession) }}" required>
                </div>
                <div class="eg-field">
                    <span class="eg-label">{{ __('application.form_type') }}</span>
                    <div style="display:flex;flex-wrap:wrap;gap:1.2rem;">
                        @foreach (['privato' => 'form_type_private', 'azienda' => 'form_type_company'] as $type => $label)
                            <label style="font-weight:600;display:flex;gap:.45rem;align-items:center;margin:0;">
                                <input type="radio" name="applicant_type" value="{{ $type }}" @checked(old('applicant_type', 'privato') === $type)>
                                {{ __('application.' . $label) }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="eg-field">
                    <label for="ga-vat">{{ __('application.form_vat') }}</label>
                    <input type="text" id="ga-vat" name="vat_number" value="{{ old('vat_number') }}" autocomplete="off">
                    <div class="eg-small" style="margin-top:.25rem;">{{ __('application.form_vat_hint') }}</div>
                </div>
                <x-statute-consent />
                <x-spam-guard />
                <button type="submit" class="eg-btn">{{ __('application.form_submit') }}</button>
                <div class="eg-small" style="margin-top:.9rem;">{{ __('application.form_privacy') }}</div>
            </form>
        @endif
    </div>
</x-guest-layout>
