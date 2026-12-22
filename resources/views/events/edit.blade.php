<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')
    <div class="km-shell kx-page" style="max-width:820px;">
        <div class="kx-head">
            @if ($event->chapter_id)
                <a href="{{ route('planet-admin.show', [$event->chapter_id, 'eventi']) }}" class="kx-back">← {{ __('planet_admin.back') }}</a>
            @endif
            <h1>{{ __('planet_admin.event_edit_title') }}</h1>
        </div>
        @if ($errors->any())
            <div class="kx-alert kx-alert-warn" role="alert">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('events.update', $event) }}" enctype="multipart/form-data" class="kx-card">
            @csrf
            @method('PATCH')
            <div class="kx-field">
                <label class="kx-label" for="ev-title">{{ __('planet_admin.f_title') }}</label>
                <input id="ev-title" name="title" class="kx-input" required maxlength="255" value="{{ old('title', $event->title) }}">
            </div>
            <div class="kx-field">
                <label class="kx-label" for="ev-desc">{{ __('planet_admin.f_description') }}</label>
                <textarea id="ev-desc" name="description" rows="6" class="kx-textarea">{{ old('description', $event->description) }}</textarea>
            </div>
            <div class="kx-grid kx-grid-2">
                <div>
                    <label class="kx-label" for="ev-start">{{ __('planet_admin.f_starts') }}</label>
                    <input id="ev-start" type="datetime-local" name="starts_at" class="kx-input" required value="{{ old('starts_at', $event->starts_at?->format('Y-m-d\TH:i')) }}">
                </div>
                <div>
                    <label class="kx-label" for="ev-end">{{ __('planet_admin.f_ends') }}</label>
                    <input id="ev-end" type="datetime-local" name="ends_at" class="kx-input" value="{{ old('ends_at', $event->ends_at?->format('Y-m-d\TH:i')) }}">
                </div>
                <div>
                    <label class="kx-label" for="ev-type">{{ __('planet_admin.f_type') }}</label>
                    <select id="ev-type" name="type" class="kx-select">
                        @foreach ($eventTypes as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', $event->type->value) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="kx-label" for="ev-cap">{{ __('planet_admin.f_capacity') }}</label>
                    <input id="ev-cap" type="number" min="1" name="capacity" class="kx-input" value="{{ old('capacity', $event->capacity) }}">
                </div>
                <div>
                    <label class="kx-label" for="ev-loc">{{ __('planet_admin.f_location') }}</label>
                    <input id="ev-loc" name="location" class="kx-input" maxlength="255" value="{{ old('location', $event->location) }}">
                </div>
                <div>
                    <label class="kx-label" for="ev-url">{{ __('planet_admin.f_url') }}</label>
                    <input id="ev-url" type="url" name="meeting_url" class="kx-input" maxlength="255" value="{{ old('meeting_url', $event->meeting_url) }}">
                </div>
            </div>
            <div class="kx-field" style="margin-top:.85rem;">
                <label class="kx-label" for="ev-cover">{{ __('planet_admin.f_cover') }}</label>
                <input id="ev-cover" type="file" name="cover_image" accept="image/*" class="kx-input">
            </div>
            <label class="kx-field" style="display:flex;gap:.55rem;align-items:center;">
                <input type="checkbox" name="is_published" value="1" @checked(old('_token') ? old('is_published') : $event->is_published)> {{ __('planet_admin.f_published') }}
            </label>
            <button type="submit" class="kx-btn kx-btn-primary">{{ __('planet_admin.save') }}</button>
        </form>
    </div>
</x-app-layout>
