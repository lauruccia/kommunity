<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')

    <style>
        .kc-row { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 18px; padding: .9rem 1rem; scroll-margin-top: 90px; }
        .kc-row + .kc-row { margin-top: .7rem; }
        .kc-row.is-focus { border-color: #8bc53f; box-shadow: 0 0 0 3px rgba(139,197,63,.18); }
        .kc-name { font-weight: 700; color: #fff; text-decoration: none; }
        a.kc-name:hover { text-decoration: underline; }
        .kc-sub { font-size: .82rem; color: rgba(248,250,252,.6); }
        .kc-notes { margin: .55rem 0 0; font-size: .86rem; color: rgba(248,250,252,.8); white-space: pre-line; line-height: 1.5; }
        .kc-tags { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .5rem; }
        .kc-edit summary { list-style: none; cursor: pointer; }
        .kc-edit summary::-webkit-details-marker { display: none; }
        .kc-form { margin-top: .8rem; padding-top: .8rem; border-top: 1px solid rgba(255,255,255,.08); }
        .kc-form-grid { display: grid; gap: .6rem; }
        @media (min-width: 700px) { .kc-form-grid { grid-template-columns: 1fr 1fr; } .kc-span { grid-column: 1 / -1; } }
        .kc-filters { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: 1rem; }
        .kc-filters .kx-input, .kc-filters .kx-select { width: auto; flex: 1 1 180px; }
        .kc-due { color: #fcd34d; }
    </style>

    <div class="km-shell kx-page">
        <div class="kx-head">
            <p class="kx-eyebrow">{{ __('contacts.eyebrow') }}</p>
            <h1>{{ __('contacts.title') }}</h1>
            <p>{{ __('contacts.intro') }}</p>
        </div>

        @if ($dueCount > 0)
            <div class="kx-card" style="border-color:rgba(251,191,36,.45);margin-bottom:1rem;">
                ⏰ {{ trans_choice('contacts.due_banner', $dueCount, ['n' => $dueCount]) }}
                <a href="{{ route('contacts.index', ['solo' => 'promemoria']) }}" class="kx-btn kx-btn-sm" style="margin-left:.5rem;">{{ __('contacts.due_show') }}</a>
            </div>
        @endif

        <div class="kx-grid kx-grid-side">
            <div>
                <form method="GET" class="kc-filters" role="search">
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="kx-input" placeholder="{{ __('contacts.search_ph') }}" aria-label="{{ __('contacts.search_ph') }}">
                    <select name="etichetta" class="kx-select" aria-label="{{ __('contacts.filter_tag') }}">
                        <option value="">{{ __('contacts.filter_all_tags') }}</option>
                        @foreach ($allTags as $t)
                            <option value="{{ $t }}" @selected($filters['etichetta'] === $t)>{{ $t }}</option>
                        @endforeach
                    </select>
                    <select name="solo" class="kx-select" aria-label="{{ __('contacts.filter_show') }}">
                        <option value="">{{ __('contacts.filter_everyone') }}</option>
                        <option value="promemoria" @selected($filters['solo'] === 'promemoria')>{{ __('contacts.filter_reminders') }}</option>
                        <option value="esterni" @selected($filters['solo'] === 'esterni')>{{ __('contacts.filter_external') }}</option>
                    </select>
                    <button class="kx-btn kx-btn-sm" type="submit">{{ __('contacts.filter_apply') }}</button>
                </form>

                <datalist id="kc-tag-list">
                    @foreach (collect($suggestedTags)->merge($allTags)->unique() as $t)
                        <option value="{{ $t }}">
                    @endforeach
                </datalist>
                <datalist id="kc-events">
                    @foreach ($recentEvents as $ev)
                        <option value="{{ $ev }}">
                    @endforeach
                </datalist>

                @forelse ($rows as $row)
                    @php
                        $isFocus = $focusId && $row->user_id === $focusId;
                        $action = $row->id
                            ? route('contacts.update', $row->id)
                            : route('contacts.member.save', $row->user_id);
                        $due = $row->remind_at && $row->remind_at->lte(today());
                    @endphp
                    <article class="kc-row {{ $isFocus ? 'is-focus' : '' }}" id="{{ $row->anchor }}">
                        @if ($row->id && $row->user_id)<span id="c-{{ $row->id }}" style="display:block;scroll-margin-top:90px;"></span>@endif
                        <div class="kx-row" style="align-items:flex-start;">
                            @if ($row->avatar)
                                <img src="{{ $row->avatar }}" alt="" class="kx-avatar">
                            @else
                                <span class="kx-avatar">{{ mb_strtoupper(mb_substr($row->name, 0, 1)) }}</span>
                            @endif
                            <div style="min-width:0;flex:1;">
                                <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;">
                                    @if ($row->profile_url)
                                        <a href="{{ $row->profile_url }}" class="kc-name">{{ $row->name }}</a>
                                    @else
                                        <span class="kc-name">{{ $row->name }}</span>
                                    @endif
                                    @if ($row->external)
                                        <span class="kx-pill">{{ __('contacts.external') }}</span>
                                    @endif
                                    @foreach ($row->kinds as $kind)
                                        <span class="kx-pill kx-pill-sky">{{ __('contacts.kind_' . $kind) }}</span>
                                    @endforeach
                                </div>
                                <div class="kc-sub">
                                    {{ collect([$row->profession, $row->company])->filter()->join(' · ') }}
                                    @if ($row->met_at) · {{ __('contacts.met_at_short', ['where' => $row->met_at]) }} @endif
                                    @if ($row->last_at) · {{ __('contacts.last_at', ['when' => $row->last_at->diffForHumans()]) }} @endif
                                </div>
                                @if ($row->email || $row->phone)
                                    <div class="kc-sub">
                                        @if ($row->email) <a href="mailto:{{ $row->email }}" class="kx-muted">{{ $row->email }}</a> @endif
                                        @if ($row->phone) · <a href="tel:{{ preg_replace('/\s+/', '', $row->phone) }}" class="kx-muted">{{ $row->phone }}</a> @endif
                                    </div>
                                @endif
                                @if ($row->remind_at)
                                    <div class="kc-sub {{ $due ? 'kc-due' : '' }}" style="margin-top:.3rem;">
                                        ⏰ {{ __('contacts.remind_on', ['date' => $row->remind_at->translatedFormat('j F Y')]) }}@if ($row->remind_note): {{ $row->remind_note }}@endif
                                    </div>
                                @endif
                                @if ($row->tags)
                                    <div class="kc-tags">
                                        @foreach ($row->tags as $t)
                                            <a href="{{ route('contacts.index', ['etichetta' => $t]) }}" class="kx-pill kx-pill-green" style="text-decoration:none;">{{ $t }}</a>
                                        @endforeach
                                    </div>
                                @endif
                                @if ($row->notes)
                                    <p class="kc-notes">{{ $row->notes }}</p>
                                @endif
                            </div>
                            <div class="kx-actions" style="flex-shrink:0;">
                                @if ($row->user_id)
                                    <a href="{{ route('conversations.index', ['to' => $row->user_id]) }}" class="kx-btn kx-btn-sm" title="{{ __('contacts.write') }}">💬</a>
                                    @if ($row->user_id !== auth()->id())
                                        <a href="{{ route('one-to-ones.book', ['user' => $row->user_id, 'da' => 'contacts']) }}" class="kx-btn kx-btn-sm" title="{{ __('oto.cta_book') }}" aria-label="{{ __('oto.cta_book') }}">📅</a>
                                    @endif
                                @endif
                            </div>
                        </div>

                        <details class="kc-edit" @if ($isFocus) open @endif>
                            <summary class="kx-btn kx-btn-sm" style="margin-top:.7rem;">✏️ {{ $row->id ? __('contacts.edit') : __('contacts.add_notes') }}</summary>
                            <form method="POST" action="{{ $action }}" class="kc-form">
                                @csrf
                                @if ($row->id) @method('PATCH') @endif
                                <div class="kc-form-grid">
                                    @if ($row->external)
                                        <div><label class="kx-label">{{ __('contacts.f_name') }}</label><input name="name" class="kx-input" value="{{ $row->name }}" required maxlength="120"></div>
                                        <div><label class="kx-label">{{ __('contacts.f_company') }}</label><input name="company" class="kx-input" value="{{ $row->company }}" maxlength="150"></div>
                                        <div><label class="kx-label">{{ __('contacts.f_email') }}</label><input type="email" name="email" class="kx-input" value="{{ $row->email }}" maxlength="190"></div>
                                        <div><label class="kx-label">{{ __('contacts.f_phone') }}</label><input name="phone" class="kx-input" value="{{ $row->phone }}" maxlength="40"></div>
                                    @endif
                                    <div class="kc-span"><label class="kx-label">{{ __('contacts.f_notes') }}</label><textarea name="notes" rows="3" class="kx-textarea" maxlength="5000" placeholder="{{ __('contacts.f_notes_ph') }}">{{ $row->notes }}</textarea></div>
                                    <div><label class="kx-label">{{ __('contacts.f_tags') }}</label><input name="tags" class="kx-input" list="kc-tag-list" value="{{ implode(', ', $row->tags) }}" placeholder="{{ __('contacts.f_tags_ph') }}" maxlength="300"></div>
                                    <div><label class="kx-label">{{ __('contacts.f_met_at') }}</label><input name="met_at" class="kx-input" list="kc-events" value="{{ $row->met_at }}" maxlength="190" placeholder="{{ __('contacts.f_met_at_ph') }}"></div>
                                    <div><label class="kx-label">{{ __('contacts.f_remind_at') }}</label><input type="date" name="remind_at" class="kx-input" value="{{ $row->remind_at?->toDateString() }}"></div>
                                    <div><label class="kx-label">{{ __('contacts.f_remind_note') }}</label><input name="remind_note" class="kx-input" value="{{ $row->remind_note }}" maxlength="190" placeholder="{{ __('contacts.f_remind_note_ph') }}"></div>
                                </div>
                                <div class="kx-actions" style="margin-top:.7rem;">
                                    <button type="submit" class="kx-btn kx-btn-primary kx-btn-sm">{{ __('contacts.save') }}</button>
                                </div>
                            </form>
                            @if ($row->id)
                                <form method="POST" action="{{ route('contacts.destroy', $row->id) }}" style="margin-top:.5rem;" onsubmit="return confirm(@js(__('contacts.delete_confirm')));">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="kx-btn kx-btn-danger kx-btn-sm">{{ $row->external ? __('contacts.delete') : __('contacts.clear') }}</button>
                                </form>
                            @endif
                        </details>
                    </article>
                @empty
                    <div class="kx-card kx-empty">
                        <div class="kx-empty-icon">📇</div>
                        <h2>{{ __('contacts.empty_title') }}</h2>
                        <p class="kx-muted">{{ __('contacts.empty_text') }}</p>
                    </div>
                @endforelse
            </div>

            <aside>
                <div class="kx-card" id="nuovo">
                    <h2>{{ __('contacts.new_title') }}</h2>
                    <p class="kx-muted kx-small" style="margin-top:0;">{{ __('contacts.new_intro') }}</p>
                    <form method="POST" action="{{ route('contacts.store') }}">
                        @csrf
                        <div class="kx-field"><label class="kx-label" for="kc-n">{{ __('contacts.f_name') }}</label><input id="kc-n" name="name" class="kx-input" value="{{ old('name') }}" required maxlength="120"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-c">{{ __('contacts.f_company') }}</label><input id="kc-c" name="company" class="kx-input" value="{{ old('company') }}" maxlength="150"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-e">{{ __('contacts.f_email') }}</label><input id="kc-e" type="email" name="email" class="kx-input" value="{{ old('email') }}" maxlength="190"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-p">{{ __('contacts.f_phone') }}</label><input id="kc-p" name="phone" class="kx-input" value="{{ old('phone') }}" maxlength="40"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-m">{{ __('contacts.f_met_at') }}</label><input id="kc-m" name="met_at" class="kx-input" list="kc-events" value="{{ old('met_at') }}" maxlength="190" placeholder="{{ __('contacts.f_met_at_ph') }}"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-t">{{ __('contacts.f_tags') }}</label><input id="kc-t" name="tags" class="kx-input" list="kc-tag-list" value="{{ old('tags') }}" maxlength="300" placeholder="{{ __('contacts.f_tags_ph') }}"></div>
                        <div class="kx-field"><label class="kx-label" for="kc-no">{{ __('contacts.f_notes') }}</label><textarea id="kc-no" name="notes" rows="3" class="kx-textarea" maxlength="5000">{{ old('notes') }}</textarea></div>
                        <div class="kx-field"><label class="kx-label" for="kc-r">{{ __('contacts.f_remind_at') }}</label><input id="kc-r" type="date" name="remind_at" class="kx-input" value="{{ old('remind_at') }}"></div>
                        @if ($errors->any())<p class="kx-error">{{ $errors->first() }}</p>@endif
                        <button type="submit" class="kx-btn kx-btn-primary" style="width:100%;">{{ __('contacts.new_save') }}</button>
                    </form>
                    <p class="kx-muted kx-small" style="margin:.8rem 0 0;line-height:1.5;">🔒 {{ __('contacts.privacy') }}</p>
                </div>
            </aside>
        </div>
    </div>
</x-app-layout>
