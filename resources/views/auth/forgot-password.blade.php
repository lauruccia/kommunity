<x-guest-layout>
    <div class="mb-6">
        <p class="km-portal-eyebrow">Recupero accesso</p>
        <h1 class="km-portal-title mt-3 text-3xl sm:text-4xl">Reimposta la password</h1>
        <p class="km-portal-muted mt-3 text-sm leading-7">Inserisci il tuo indirizzo email. Ti invieremo un link per scegliere una nuova password.</p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div>
            <x-input-label for="email" :value="'Email'" />
            <x-text-input id="email" class="km-portal-input mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4 flex items-center justify-end">
            <x-primary-button>
                Invia link di reset
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
