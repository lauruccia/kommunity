<div class="kx-grid kx-grid-2" style="align-items:start;">
    @if ($canLimits)
        <section class="kx-card">
            <h2>{{ __('planet_admin.limits_title') }}</h2>
            <form method="POST" action="{{ route('planet-admin.limits.update', $chapter) }}">
                @csrf
                @method('PATCH')
                <div class="kx-field">
                    <label class="kx-label" for="kpa-max">{{ __('planet_admin.max_members') }}</label>
                    <input id="kpa-max" type="number" name="max_members" min="1" max="100000" class="kx-input" value="{{ old('max_members', $chapter->max_members) }}" placeholder="{{ __('planet_admin.no_limit') }}">
                    <p class="kx-muted kx-small" style="margin:.35rem 0 0;">{{ __('planet_admin.max_members_help') }}</p>
                </div>
                <label class="kpa-check kx-field"><input type="checkbox" name="enforce_profession_limit" value="1" @checked($chapter->enforce_profession_limit)> {{ __('planet_admin.enforce_profession') }}</label>
                <div class="kx-field">
                    <label class="kx-label" for="kpa-prof">{{ __('planet_admin.max_profession') }}</label>
                    <select id="kpa-prof" name="max_members_per_profession" class="kx-select">
                        @foreach (range(1, 5) as $n)
                            <option value="{{ $n }}" @selected((int) old('max_members_per_profession', $chapter->max_members_per_profession) === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                    <p class="kx-muted kx-small" style="margin:.35rem 0 0;">{{ __('planet_admin.max_profession_help') }}</p>
                </div>
                <button type="submit" class="kx-btn kx-btn-primary">{{ __('planet_admin.save') }}</button>
            </form>
        </section>
        <section class="kx-card">
            <h2>{{ __('planet_admin.professions_title') }}</h2>
            <div class="kx-actions">
                @forelse ($professions as $p)
                    @php $over = $chapter->enforce_profession_limit && $p->total >= $chapter->max_members_per_profession; @endphp
                    <span class="kx-pill {{ $over ? 'kx-pill-amber' : '' }}">{{ $p->name }}: {{ $p->total }}{{ $chapter->enforce_profession_limit ? ' / ' . $chapter->max_members_per_profession : '' }}</span>
                @empty
                    <p class="kx-muted">{{ __('planet_admin.professions_empty') }}</p>
                @endforelse
            </div>
        </section>
    @endif
    @if ($canEdit)
        <section class="kx-card">
            <h2>{{ __('planet_admin.details_title') }}</h2>
            <form method="POST" action="{{ route('planet-admin.details.update', $chapter) }}" enctype="multipart/form-data">
                @csrf
                @method('PATCH')
                <div class="kx-field">
                    <label class="kx-label" for="kpa-desc">{{ __('planet_admin.f_description') }}</label>
                    <textarea id="kpa-desc" name="description" rows="5" maxlength="3000" class="kx-textarea">{{ old('description', $chapter->description) }}</textarea>
                </div>
                <div class="kx-field">
                    <label class="kx-label" for="kpa-cover">{{ __('planet_admin.f_cover') }}</label>
                    <input id="kpa-cover" type="file" name="cover_image" accept="image/*" class="kx-input">
                </div>
                <button type="submit" class="kx-btn kx-btn-primary">{{ __('planet_admin.save') }}</button>
            </form>
        </section>
    @endif
</div>
