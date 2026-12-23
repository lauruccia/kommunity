<x-guest-layout>
    <div class="mb-6">
        <p class="km-portal-eyebrow">Verifica email</p>
        <h1 class="km-portal-title mt-3 text-3xl sm:text-4xl">Attiva il tuo account</h1>
        <p class="km-portal-muted mt-3 text-sm leading-7">Clicca sul link ricevuto per email per verificare il tuo indirizzo e attivare l'account. Potrai quindi accedere alla tua area riservata.</p>
    </div>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 text-sm font-medium text-[color:var(--km-accent-strong)]">
            Ti abbiamo inviato un nuovo link di verifica all'indirizzo indicato in registrazione.
        </div>
    @endif

    @if (session('warning'))
        <div class="mb-4 rounded-2xl border border-amber-300/30 bg-amber-300/10 px-4 py-3 text-sm leading-6 text-amber-100">
            {{ session('warning') }}
        </div>
    @endif

    <div class="mt-4 flex items-center justify-between">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button>
                    Invia di nuovo il link
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="km-link rounded-md text-sm underline focus:outline-none focus:ring-2 focus:ring-[rgba(85,121,79,0.18)] focus:ring-offset-2">
                Esci
            </button>
        </form>
    </div>
</x-guest-layout>
