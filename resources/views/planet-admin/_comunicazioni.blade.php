<div class="kx-grid kx-grid-2">
    <section class="kx-card">
        <h2>{{ __('planet_admin.announcement_new') }}</h2>
        <p class="kx-muted kx-small">{{ __('planet_admin.announcement_help') }}</p>
        <form method="POST" action="{{ route('planet-admin.announcements.store', $chapter) }}" style="margin-top:.8rem;"
              onsubmit="return confirm(@js(__('planet_admin.announcement_confirm')))">
            @csrf
            <div class="kx-field">
                <label class="kx-label" for="kpa-title">{{ __('planet_admin.f_title') }}</label>
                <input id="kpa-title" name="title" class="kx-input" maxlength="150" required value="{{ old('title') }}">
            </div>
            <div class="kx-field">
                <label class="kx-label" for="kpa-body">{{ __('planet_admin.announcement_body') }}</label>
                <textarea id="kpa-body" name="body" class="kx-textarea" rows="7" maxlength="5000" required>{{ old('body') }}</textarea>
            </div>
            @if ($professions->isNotEmpty())
                <details class="kx-field" @if (old('profession_ids')) open @endif>
                    <summary class="kx-btn kx-btn-sm">{{ __('planet_admin.audience') }}</summary>
                    <p class="kx-muted kx-small" style="margin:.6rem 0;">{{ __('planet_admin.audience_help') }}</p>
                    <div style="display:grid;gap:.45rem;max-height:220px;overflow-y:auto;">
                        @foreach ($professions as $p)
                            <label class="kpa-check"><input type="checkbox" name="profession_ids[]" value="{{ $p->id }}" @checked(in_array($p->id, old('profession_ids', [])))> {{ $p->name }}</label>
                        @endforeach
                    </div>
                </details>
            @endif
            <div class="kx-field">
                <label class="kx-label" for="kpa-when">{{ __('planet_admin.send_at') }}</label>
                <input id="kpa-when" type="datetime-local" name="send_at" class="kx-input" style="color-scheme:dark;" min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('send_at') }}">
                <p class="kx-muted kx-small" style="margin:.35rem 0 0;">{{ __('planet_admin.send_at_help') }}</p>
            </div>
            <label class="kpa-check kx-field"><input type="checkbox" name="sent_by_email" value="1" @checked(old('_token') ? old('sent_by_email') : true)> {{ __('planet_admin.announcement_email') }}</label>
            <button type="submit" class="kx-btn kx-btn-primary">{{ __('planet_admin.announcement_send') }}</button>
        </form>
    </section>
    <section class="kx-card">
        @include('planet-admin._announcement_list', ['canDelete' => true])
    </section>
</div>
