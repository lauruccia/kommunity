<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    <div class="km-shell km-page">
        <p class="km-page-head km-page-links" style="margin:0 0 .8rem;"><a href="{{ route('kmatch.index') }}">← {{ __('kmatch.index_title') }}</a></p>
        <div class="km-page-head">
            <p class="km-eyebrow">{{ __('kmatch.eyebrow') }}</p>
            <h1>{{ __('kmatch_help.title') }}</h1>
            <p>{{ __('kmatch_help.intro') }}</p>
        </div>

        @if ($asked->isEmpty())
            <p class="km-muted">{{ __('kmatch_help.asked_empty') }}</p>
        @else
            <div style="display:grid;gap:1rem;">
                @foreach ($asked as $reply)
                    @continue(! ($person = $reply->request->user))
                    <article class="km-dark-card km-box">
                        @include('kmatch._network_person', ['person' => $person])
                        <p style="margin:.9rem 0 .2rem;">{{ __('kmatch_help.asked_line' . ($reply->request->mode === 'introduce' ? '_introduce' : ''), ['name' => explode(' ', trim($person->name))[0]]) }}</p>
                        <p style="margin:0 0 .9rem;font-size:1.1rem;font-weight:700;color:var(--km-text);overflow-wrap:anywhere;">“{{ $reply->request->need }}”</p>
                        <form method="POST" action="{{ route('kmatch.help.answer', $reply) }}">
                            @csrf
                            <div class="km-form-row">
                                <label for="kh-note-{{ $reply->id }}">{{ __('kmatch_help.note_label') }}</label>
                                <textarea id="kh-note-{{ $reply->id }}" name="note" rows="2" maxlength="300" class="km-dark-input" placeholder="{{ __('kmatch_help.note_ph') }}"></textarea>
                            </div>
                            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                                <button type="submit" name="action" value="offer" class="km-cta-primary">{{ __('kmatch_help.offer') }}</button>
                                <button type="submit" name="action" value="pass" class="km-cta-secondary">{{ __('kmatch_help.pass') }}</button>
                            </div>
                        </form>
                        <p class="km-help" style="margin:.6rem 0 0;">{{ __('kmatch_help.private') }}</p>
                    </article>
                @endforeach
            </div>
        @endif

        <p class="km-section-title" style="margin-top:1.8rem;">{{ __('kmatch_help.mine_section') }}</p>
        @if ($mine->isEmpty())
            <p class="km-muted">{{ __('kmatch_help.mine_empty') }} <a href="{{ route('kmatch.need') }}" style="color:#b5e27a;text-decoration:underline;">{{ __('kmatch_network.need_title') }}</a></p>
        @else
            <div style="display:grid;gap:1rem;">
                @foreach ($mine as $helpRequest)
                    <article class="km-dark-card km-box">
                        <div style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;justify-content:space-between;">
                            <strong style="color:var(--km-text);overflow-wrap:anywhere;">“{{ $helpRequest->need }}”</strong>
                            <span class="km-badge">{{ __('kmatch_help.' . ($helpRequest->isOpen() ? 'open' : 'closed')) }}</span>
                        </div>
                        <p class="km-muted" style="margin:.4rem 0 .8rem;">{{ trans_choice('kmatch_help.sent_on', $helpRequest->replies_count, ['n' => $helpRequest->replies_count, 'date' => $helpRequest->created_at->translatedFormat('j F')]) }}</p>
                        @forelse ($helpRequest->replies as $reply)
                            @continue(! ($person = $reply->user))
                            <div style="display:grid;gap:.6rem;padding:.9rem 0;border-top:1px solid rgba(255,255,255,.1);justify-items:start;">
                                @include('kmatch._network_person', ['person' => $person])
                                @if ($reply->note)<p style="margin:0;font-style:italic;">“{{ $reply->note }}”</p>@endif
                                @if ($matches->has($person->id))
                                    <a href="{{ route('kmatch.show', $matches[$person->id]) }}" class="km-cta-primary">{{ __('person_card.open_match') }}</a>
                                @else
                                    <a href="{{ route('one-to-ones.book', ['user' => $person->id, 'da' => 'kmatch']) }}" class="km-cta-primary">{{ __('person_card.book') }}</a>
                                @endif
                            </div>
                        @empty
                            <p style="margin:0 0 .8rem;">{{ __('kmatch_help.' . ($helpRequest->isOpen() ? 'no_offers' : 'no_offers_closed')) }}</p>
                        @endforelse
                        @if ($helpRequest->isOpen())
                            <form method="POST" action="{{ route('kmatch.help.close', $helpRequest) }}" style="margin:.4rem 0 0;">
                                @csrf
                                <button type="submit" class="km-cta-secondary">{{ __('kmatch_help.close') }}</button>
                            </form>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
