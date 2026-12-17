<x-guest-layout>
    @php $label = __('email_prefs.cat_' . $category); @endphp
    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.24em] text-stone-500">Kommunity</p>
        <h1 class="mt-3 font-serif text-2xl font-semibold text-stone-950">{{ __('email_prefs.unsub_title') }}</h1>
    </div>

    @if ($done)
        <p class="text-sm leading-7 text-stone-700">{{ __('email_prefs.unsub_done', ['category' => $label]) }}</p>
    @else
        <p class="text-sm leading-7 text-stone-700">{{ __('email_prefs.unsub_question', ['category' => $label]) }}</p>
        <form method="POST" action="{{ $actionUrl }}" class="mt-6">
            @csrf
            <x-primary-button>{{ __('email_prefs.unsub_confirm') }}</x-primary-button>
        </form>
    @endif

    <p class="mt-6 text-sm">
        <a href="{{ route('profile.notifications.edit') }}" class="text-stone-600 underline">{{ __('email_prefs.unsub_manage') }}</a>
    </p>
</x-guest-layout>
