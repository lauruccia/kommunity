{{-- Campi anti-spam per form pubblici: vedi App\Services\FormSpamGuard.
     Uso: <x-spam-guard /> dentro il <form>, oppure <x-spam-guard :locale="$locale" /> --}}
@props(['locale' => app()->getLocale()])

{{-- Honeypot: invisibile agli umani, i bot lo compilano --}}
<input type="text" name="{{ \App\Services\FormSpamGuard::HONEYPOT_FIELD }}" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">

{{-- Momento in cui la pagina è stata aperta (cifrato) --}}
<input type="hidden" name="{{ \App\Services\FormSpamGuard::TIMESTAMP_FIELD }}" value="{{ \App\Services\FormSpamGuard::timestampToken() }}">

{{-- Cloudflare Turnstile: solo se le chiavi sono nel .env --}}
@if(\App\Services\FormSpamGuard::turnstileEnabled())
    <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-language="{{ $locale }}" data-theme="dark" data-size="flexible" style="margin-top:1rem"></div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
@endif
