<x-app-layout>
    @push('body-class') km-bg-dark @endpush
    @include('partials.engagement-styles')

    <style>
        .kb-post { background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.1); border-radius: 20px; padding: 1.1rem 1.15rem; }
        .kb-post + .kb-post { margin-top: .85rem; }
        .kb-post.is-closed { opacity: .6; }
        .kb-post h3 { font-size: 1.05rem; font-weight: 700; margin: .55rem 0 .35rem; color: #fff; }
        .kb-body { color: rgba(248,250,252,.8); font-size: .92rem; line-height: 1.6; white-space: pre-line; margin: 0; }
        .kb-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; font-size: .8rem; color: rgba(248,250,252,.55); }
        .kb-reply summary { list-style: none; cursor: pointer; }
        .kb-reply summary::-webkit-details-marker { display: none; }
        .kb-type { display: flex; gap: .5rem; }
        .kb-type label { flex: 1; cursor: pointer; }
        .kb-type input { position: absolute; opacity: 0; pointer-events: none; }
        .kb-type span { display: block; text-align: center; padding: .6rem; border-radius: 12px; border: 1px solid rgba(255,255,255,.16); font-weight: 700; font-size: .9rem; color: rgba(248,250,252,.75); }
        .kb-type input:checked + span { background: rgba(139,197,63,.18); border-color: #8bc53f; color: #fff; }
        .kb-type input:focus-visible + span { box-shadow: 0 0 0 3px rgba(139,197,63,.35); }
        .kb-new-mobile { display: none; margin-bottom: 1rem; }
        @media (max-width: 899px) { .kb-new-mobile { display: inline-flex; } }
    </style>

    <div class="km-shell kx-page">
        <div class="kx-head">
            <p class="kx-eyebrow">{{ $chapter ? __('board.eyebrow', ['planet' => $chapter->name]) : __('board.eyebrow_none') }}</p>
            <h1>{{ __('board.title') }}</h1>
            <p>{{ __('board.intro') }}</p>
        </div>

        @if (! $chapter)
            <div class="kx-card kx-empty">
                <div class="kx-empty-icon">🪐</div>
                <h2>{{ __('board.no_planet_title') }}</h2>
                <p class="kx-muted">{{ __('board.no_planet_text') }}</p>
            </div>
        @else
            <div class="kx-grid kx-grid-side">
                <div>
                    <a href="#pubblica" class="kx-btn kx-btn-primary kb-new-mobile">＋ {{ __('board.new_title') }}</a>
                    <nav class="kx-tabs" aria-label="{{ __('board.filters') }}">
                        @foreach (['tutti', 'cerco', 'offro', 'miei'] as $f)
                            <a href="{{ route('board.index', $f === 'tutti' ? [] : ['tipo' => $f]) }}" class="kx-tab {{ $filter === $f ? 'is-active' : '' }}"
                               @if ($filter === $f) aria-current="page" @endif>
                                {{ __('board.filter_' . $f) }} <span class="kx-muted">({{ $counts[$f] }})</span>
                            </a>
                        @endforeach
                    </nav>

                    @forelse ($posts as $post)
                        @php
                            $author = $post->user;
                            $mine = $post->user_id === auth()->id();
                            $open = $post->isOpen();
                            $av = $author?->memberProfile?->displayImageUrl();
                            $prof = $author?->memberProfile?->professions?->first()?->name;
                        @endphp
                        <article class="kb-post {{ $open ? '' : 'is-closed' }}" id="annuncio-{{ $post->id }}">
                            <div class="kb-meta">
                                <span class="kx-pill {{ $post->type === 'seek' ? 'kx-pill-sky' : 'kx-pill-green' }}">{{ __('board.type_' . $post->type) }}</span>
                                <span>{{ $post->created_at->diffForHumans() }}</span>
                                @if (! $open)
                                    <span class="kx-pill">{{ $post->closed_at ? __('board.status_closed') : __('board.status_expired') }}</span>
                                @elseif ($post->expires_at)
                                    <span>· {{ __('board.expires', ['date' => $post->expires_at->translatedFormat('j M')]) }}</span>
                                @endif
                                @if ($post->replies_count > 0)
                                    <span>· {{ trans_choice('board.replies', $post->replies_count, ['n' => $post->replies_count]) }}</span>
                                @endif
                            </div>
                            <h3>{{ $post->title }}</h3>
                            <p class="kb-body">{{ $post->body }}</p>

                            <div class="kx-row" style="margin-top:.9rem;flex-wrap:wrap;">
                                @if ($av)
                                    <img src="{{ $av }}" alt="" class="kx-avatar" style="width:34px;height:34px;">
                                @else
                                    <span class="kx-avatar" style="width:34px;height:34px;">{{ mb_strtoupper(mb_substr($author?->name ?? '?', 0, 1)) }}</span>
                                @endif
                                <div style="flex:1;min-width:140px;">
                                    <div style="font-weight:600;font-size:.9rem;">{{ $author?->name }}</div>
                                    <div class="kx-muted kx-small">{{ collect([$prof, $author?->memberProfile?->company_name])->filter()->join(' · ') }}</div>
                                </div>
                                <div class="kx-actions">
                                    @if ($mine || $canModerate)
                                        @if ($open)
                                            <form method="POST" action="{{ route('board.close', $post) }}">@csrf
                                                <button type="submit" class="kx-btn kx-btn-sm">{{ __('board.close') }}</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('board.destroy', $post) }}" onsubmit="return confirm(@js(__('board.delete_confirm')))">@csrf @method('DELETE')
                                            <button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('board.delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            @if (! $mine && $open)
                                <details class="kb-reply" style="margin-top:.9rem;">
                                    <summary class="kx-btn kx-btn-primary kx-btn-sm">✉ {{ __('board.reply_cta', ['name' => explode(' ', trim($author?->name ?? ''))[0]]) }}</summary>
                                    <form method="POST" action="{{ route('board.reply', $post) }}" style="margin-top:.7rem;">
                                        @csrf
                                        <textarea name="message" rows="3" class="kx-textarea" required minlength="2" maxlength="2000"
                                                  placeholder="{{ __('board.reply_placeholder') }}" aria-label="{{ __('board.reply_cta', ['name' => $author?->name]) }}"></textarea>
                                        <div class="kx-row" style="justify-content:space-between;margin-top:.5rem;flex-wrap:wrap;">
                                            <span class="kx-muted kx-small">{{ __('board.reply_help') }}</span>
                                            <button type="submit" class="kx-btn kx-btn-primary kx-btn-sm">{{ __('board.reply_send') }}</button>
                                        </div>
                                    </form>
                                </details>
                                @if ($author)
                                    <a href="{{ route('one-to-ones.book', ['user' => $author->id, 'da' => 'board', 'ref' => $post->id]) }}" class="kx-btn kx-btn-sm" style="margin-top:.6rem;">📅 {{ __('oto.cta_book_name', ['name' => explode(' ', trim($author->name))[0]]) }}</a>
                                @endif
                            @endif
                        </article>
                    @empty
                        <div class="kx-card kx-empty">
                            <div class="kx-empty-icon">📌</div>
                            <h2>{{ __('board.empty_title') }}</h2>
                            <p class="kx-muted">{{ __('board.empty_text') }}</p>
                        </div>
                    @endforelse

                    @if ($posts && $posts->hasPages())
                        <div style="margin-top:1rem;">{{ $posts->links() }}</div>
                    @endif
                </div>

                <aside>
                    <div class="kx-card" id="pubblica">
                        <h2>{{ __('board.new_title') }}</h2>
                        <form method="POST" action="{{ route('board.store') }}">
                            @csrf
                            <div class="kx-field">
                                <div class="kb-type" role="radiogroup" aria-label="{{ __('board.type_label') }}">
                                    <label><input type="radio" name="type" value="seek" {{ old('type', 'seek') === 'seek' ? 'checked' : '' }}><span>🔎 {{ __('board.type_seek') }}</span></label>
                                    <label><input type="radio" name="type" value="offer" {{ old('type') === 'offer' ? 'checked' : '' }}><span>🎁 {{ __('board.type_offer') }}</span></label>
                                </div>
                                @error('type')<p class="kx-error">{{ $message }}</p>@enderror
                            </div>
                            <div class="kx-field">
                                <label class="kx-label" for="kb-title">{{ __('board.field_title') }}</label>
                                <input id="kb-title" name="title" class="kx-input" value="{{ old('title', mb_substr((string) request('titolo'), 0, 140)) }}" @if(request('titolo')) autofocus @endif required minlength="5" maxlength="140" placeholder="{{ __('board.field_title_ph') }}">
                                @error('title')<p class="kx-error">{{ $message }}</p>@enderror
                            </div>
                            <div class="kx-field">
                                <label class="kx-label" for="kb-body">{{ __('board.field_body') }}</label>
                                <textarea id="kb-body" name="body" rows="5" class="kx-textarea" required minlength="10" maxlength="2000" placeholder="{{ __('board.field_body_ph') }}">{{ old('body') }}</textarea>
                                @error('body')<p class="kx-error">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" class="kx-btn kx-btn-primary" style="width:100%;">{{ __('board.publish') }}</button>
                            <p class="kx-muted kx-small" style="margin:.7rem 0 0;line-height:1.5;">{{ __('board.publish_help', ['days' => $expireDays, 'planet' => $chapter->name]) }}</p>
                        </form>
                    </div>
                </aside>
            </div>
        @endif
    </div>
</x-app-layout>
