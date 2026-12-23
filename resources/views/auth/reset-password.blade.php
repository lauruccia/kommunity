<x-guest-layout>
    <div class="mb-6">
        <p class="km-portal-eyebrow">Nuova password</p>
        <h1 class="km-portal-title mt-3 text-3xl sm:text-4xl">Imposta una nuova password</h1>
        <p class="km-portal-muted mt-3 text-sm leading-7">Aggiorna le credenziali del tuo account e torna nella dashboard.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label for="email" :value="'Email'" />
            <x-text-input id="email" class="km-portal-input mt-1 block w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password" :value="'Nuova password'" />
            <x-text-input id="password" class="km-portal-input mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="'Conferma password'" />
            <x-text-input id="password_confirmation" class="km-portal-input mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="mt-4 flex items-center justify-end">
            <x-primary-button>
                Salva nuova password
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
