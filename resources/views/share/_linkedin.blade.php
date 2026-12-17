{{--
    Pulsante "Condividi su LinkedIn" (flag share_success).
    Parametri: $shareType ('referral'|'star'|'event'), $shareId, opzionale $shareClass.
--}}
@if (\App\Services\ShareSuccess::enabled() && auth()->check() && ($kmShareUrl = \App\Services\ShareSuccess::linkedinUrl($shareType, (int) $shareId, auth()->id())))
    <span class="km-share {{ $shareClass ?? '' }}" style="display:inline-flex;flex-wrap:wrap;gap:.4rem;align-items:center;">
        <a href="{{ $kmShareUrl }}" target="_blank" rel="noopener"
           style="display:inline-flex;align-items:center;gap:.4rem;border-radius:999px;padding:.4rem .85rem;font-size:.8rem;font-weight:700;background:#0a66c2;color:#fff;text-decoration:none;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.45 20.45h-3.55v-5.57c0-1.33-.03-3.04-1.85-3.04-1.86 0-2.14 1.45-2.14 2.94v5.67H9.36V9h3.41v1.56h.05c.48-.9 1.64-1.85 3.37-1.85 3.6 0 4.27 2.37 4.27 5.46v6.28zM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12zM7.12 20.45H3.56V9h3.56v11.45zM22.22 0H1.77C.79 0 0 .77 0 1.73v20.54C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.73V1.73C24 .77 23.2 0 22.22 0z"/></svg>
            {{ __('share.button') }}
        </a>
        <a href="{{ \App\Services\ShareSuccess::imageUrl($shareType, (int) $shareId, auth()->id()) }}" download="kommunity.png" target="_blank" rel="noopener"
           style="font-size:.75rem;color:inherit;opacity:.75;text-decoration:underline;">{{ __('share.download_image') }}</a>
    </span>
@endif
