{{-- Azioni verso il membro: stessa larghezza e altezza, l'azione principale per prima.
     Usato nella testata (computer) e nel pannello Info (telefono). NESSUN invio automatico. --}}
<div class="km-profile-actions">
    {{-- Pannello unico "Prenota con …": calendario con date vere. --}}
    <a href="{{ route('one-to-ones.book', ['user' => $user->id, 'da' => 'profile']) }}" class="km-profile-action-main">
        {{ __('oto.cta_book') }}
    </a>

    {{-- Apre la pagina messaggi con il destinatario precompilato. --}}
    <a href="{{ route('conversations.index', ['to' => $user->id]) }}" class="km-button-secondary">
        Messaggio diretto
    </a>

    @if (\App\Services\Features::enabled('my_contacts'))
        <a href="{{ route('contacts.index', ['persona' => $user->id]) }}#u-{{ $user->id }}" class="km-button-secondary">
            {{ __('contacts.save_from_profile') }}
        </a>
    @endif
</div>
