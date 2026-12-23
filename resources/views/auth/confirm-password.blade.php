<x-guest-layout>
    <div class="mb-6">
        <p class="km-portal-eyebrow">Conferma sicurezza</p>
        <h1 class="km-portal-title mt-3 text-3xl sm:text-4xl">Conferma la tua password</h1>
        <p class="km-portal-muted mt-3 text-sm leading-7">Per continuare in questa area riservata devi confermare la password del tuo account.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <div>
            <x-input-label for="password" :value="'Password'" />
            <x-text-input id="password" class="km-portal-input mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4 flex justify-end">
            <x-primary-button>
                Conferma
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
