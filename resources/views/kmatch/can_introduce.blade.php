<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_network.intro_title') }}</h1>
            <p>{{ __('kmatch_network.intro_help') }}</p>
        </div>

        <form method="POST" action="{{ route('kmatch.can-introduce.update') }}">
            @csrf @method('PUT')
            @foreach ($lists as $field => $list)
                @continue($list['options']->isEmpty())
                @include('kmatch._picker', [
                    'options'     => $list['options'],
                    'selected'    => array_map('intval', old('_token') ? old($field, []) : $list['selected']),
                    'title'       => __('kmatch_network.intro_' . $field),
                    'help'        => __('kmatch_network.intro_pick', ['max' => $max]),
                    'placeholder' => __('kmatch_network.intro_search_' . $field),
                ])
            @endforeach
            <button type="submit" class="km-cta-primary">{{ __('kmatch_network.intro_save') }}</button>
        </form>
    </div>

    @include('kmatch._picker_assets')
</x-app-layout>
