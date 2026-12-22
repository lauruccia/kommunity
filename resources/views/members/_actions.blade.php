{{-- Azioni verso il membro, in stile discreto. Usato sotto i contatti (barra laterale e pannello Info)
     e, solo su tablet, sotto il nome. NESSUN invio automatico. --}}
<div class="km-profile-actions">
    {{-- Pannello unico "Prenota con …": calendario con date vere. --}}
    <a href="{{ route('one-to-ones.book', ['user' => $user->id, 'da' => 'profile']) }}" class="km-profile-action km-profile-action-main">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>
        <span>{{ __('oto.cta_book') }}</span>
    </a>

    {{-- Apre la pagina messaggi con il destinatario precompilato. --}}
    <a href="{{ route('conversations.index', ['to' => $user->id]) }}" class="km-profile-action">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 20.5 12z"/></svg>
        <span>Messaggio diretto</span>
    </a>

    @if (\App\Services\Features::enabled('my_contacts'))
        <a href="{{ route('contacts.index', ['persona' => $user->id]) }}#u-{{ $user->id }}" class="km-profile-action">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.5h9l4 4V19a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 19V5a1.5 1.5 0 0 1 1-1.5zM8.5 11h7M8.5 15h5"/></svg>
            <span>{{ __('contacts.save_from_profile') }}</span>
        </a>
    @endif
</div>
