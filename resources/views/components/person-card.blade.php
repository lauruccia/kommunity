{{--
    Scheda persona unica: la stessa in directory, K-Match, Scopri ed evento.
    Foto, nome, professione, luogo · motivo di affinità · affidabilità · prossimo orario libero ·
    stato della relazione · 2 bottoni (Prenota 1:1, Profilo). Stili inline (niente build CSS).

    Props:
      user      User (con memberProfile, memberOnepage)
      card      array da App\Services\PersonCards::build() per questo utente (facoltativo)
      theme     'dark' | 'light'
      source    provenienza per la prenotazione (directory, kmatch, event, …)
      ref       id di riferimento per la prenotazione (match, evento, …)
      score     affinità da mostrare (sovrascrive quella di $card)
      reasons   array di frasi già tradotte (sovrascrive il motivo di $card)
      contacts  mostra telefono, email e sito se il membro li rende pubblici
      href      link del nome (default: profilo)
      minScore  affinità minima da mostrare (sotto non si mostra, default 40)
    Slot: $badges (chip in più), $actions (sostituisce i 2 bottoni).
--}}
@props([
    'user',
    'card' => [],
    'theme' => 'dark',
    'source' => 'directory',
    'ref' => null,
    'score' => null,
    'reasons' => null,
    'contacts' => false,
    'href' => null,
    'minScore' => 40,
])
@php
    $p = $user->memberProfile;
    $avatar = $p?->displayImageUrl();
    $name = $user->name;
    $initial = mb_strtoupper(mb_substr(trim((string) $name), 0, 1));
    $profession = $p?->professions?->first()?->name ?? $p?->profession?->name ?? $p?->profession_other;
    $place = collect([$p?->city?->name, $p?->region?->name])->filter()->unique()->join(', ');
    $profileUrl = $user->memberOnepage?->slug ? route('members.show', $user->memberOnepage->slug) : null;
    $nameUrl = $href ?? $profileUrl;
    $isMe = auth()->id() === (int) $user->id;

    $score = $score ?? ($card['score'] ?? null);
    if ($reasons === null) {
        $r = $card['reason'] ?? null;
        $text = $r ? __('kmatch.reason_' . $r['key'], array_merge(['name' => explode(' ', trim($name))[0]], $r['params'])) : null;
        $reasons = $text && ! str_starts_with($text, 'kmatch.') ? [$text] : [];
    }
    $next = $card['next_free'] ?? null;
    $rel = $card['relation'] ?? null;
    $level = $card['level'] ?? null;

    $phone = ($p?->show_phone && $p?->phone) ? $p->phone : null;
    $email = $p?->show_email ? $user->email : null;
    $site = $p?->website ? (\Illuminate\Support\Str::startsWith($p->website, ['http://', 'https://']) ? $p->website : 'https://' . $p->website) : null;
@endphp

@once
<style>
    .pc { position: relative; display: flex; flex-direction: column; gap: .7rem; padding: 1rem; border-radius: 20px; height: 100%;
          transition: transform .15s, border-color .15s, box-shadow .15s; }
    .pc:hover { transform: translateY(-2px); }
    .pc-dark { background: rgba(255,255,255,.045); border: 1px solid rgba(255,255,255,.1); color: #f8fafc; }
    .pc-dark:hover { border-color: rgba(139,197,63,.4); }
    .pc-light { background: #fff; border: 1px solid rgba(70,93,112,.12); color: #0f172a; box-shadow: 0 10px 30px rgba(39,54,67,.07); }
    .pc-light:hover { border-color: rgba(139,197,63,.55); box-shadow: 0 18px 40px rgba(39,54,67,.12); }
    .pc-head { display: flex; align-items: center; gap: .75rem; min-width: 0; }
    .pc-avatar { width: 56px; height: 56px; flex-shrink: 0; border-radius: 999px; object-fit: cover; display: inline-flex; align-items: center; justify-content: center;
                 font-weight: 900; font-size: 1.2rem; border: 2px solid rgba(139,197,63,.55); }
    .pc-dark .pc-avatar { background: rgba(139,197,63,.12); color: #b5e27a; }
    .pc-light .pc-avatar { background: #eef6e4; color: #4d7c1f; }
    .pc-name { display: block; font-weight: 800; font-size: 1rem; line-height: 1.25; text-decoration: none; color: inherit;
               white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pc-name:hover { text-decoration: underline; text-underline-offset: 3px; }
    .pc-sub { font-size: .8rem; line-height: 1.35; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pc-dark .pc-sub { color: rgba(248,250,252,.6); }
    .pc-light .pc-sub { color: #64748b; }
    .pc-score { margin-left: auto; flex-shrink: 0; padding: .2rem .55rem; border-radius: 999px; font-size: .78rem; font-weight: 900; }
    .pc-dark .pc-score { background: rgba(139,197,63,.15); color: #b5e27a; }
    .pc-light .pc-score { background: #eef6e4; color: #3f6a14; }
    .pc-why { margin: 0; padding: .55rem .7rem; border-radius: 12px; font-size: .82rem; line-height: 1.4; }
    .pc-dark .pc-why { background: rgba(139,197,63,.08); color: rgba(248,250,252,.85); }
    .pc-light .pc-why { background: #f4f9ee; color: #334155; }
    .pc-why + .pc-why { margin-top: -.35rem; }
    .pc-chips { display: flex; flex-wrap: wrap; gap: .35rem; }
    .pc-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .2rem .6rem; border-radius: 999px; font-size: .74rem; font-weight: 700; border: 1px solid; white-space: nowrap; }
    .pc-dark .pc-chip { border-color: rgba(255,255,255,.16); color: rgba(248,250,252,.8); }
    .pc-light .pc-chip { border-color: #e2e8f0; color: #475569; background: #f8fafc; }
    .pc-chip-free { border-color: rgba(139,197,63,.5) !important; color: #8bc53f !important; }
    .pc-light .pc-chip-free { color: #3f6a14 !important; background: #f4f9ee !important; }
    .pc-chip-met { border-color: rgba(96,165,250,.45) !important; color: #93c5fd !important; }
    .pc-light .pc-chip-met { color: #1d4ed8 !important; background: #eff6ff !important; }
    .pc-chip-open { border-color: rgba(245,158,11,.45) !important; color: #fcd34d !important; }
    .pc-light .pc-chip-open { color: #92400e !important; background: #fffbeb !important; }
    .pc-contacts { display: flex; gap: .35rem; }
    .pc-contacts a { width: 2rem; height: 2rem; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid; }
    .pc-dark .pc-contacts a { border-color: rgba(255,255,255,.14); color: rgba(248,250,252,.75); }
    .pc-light .pc-contacts a { border-color: #e2e8f0; color: #475569; }
    .pc-contacts a:hover { border-color: #8bc53f; color: #8bc53f; }
    .pc-actions { display: flex; gap: .45rem; margin-top: auto; padding-top: .2rem; }
    .pc-actions > * { flex: 1; }
    .pc-btn { display: inline-flex; align-items: center; justify-content: center; gap: .35rem; padding: .55rem .8rem; border-radius: 999px; font-weight: 800;
              font-size: .84rem; text-decoration: none; border: 1px solid; cursor: pointer; font-family: inherit; white-space: nowrap; width: 100%; }
    .pc-btn-primary { background: #8bc53f; border-color: #8bc53f; color: #04150a; }
    .pc-btn-primary:hover { background: #9ad84a; }
    .pc-dark .pc-btn-ghost { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.16); color: #f8fafc; }
    .pc-light .pc-btn-ghost { background: #fff; border-color: #cbd5e1; color: #0f172a; }
    .pc-btn-ghost:hover { border-color: #8bc53f; }
</style>
@endonce

<article {{ $attributes->merge(['class' => 'pc pc-' . ($theme === 'light' ? 'light' : 'dark')]) }}>
    <div class="pc-head">
        @if ($avatar)
            <img src="{{ $avatar }}" alt="" class="pc-avatar" loading="lazy">
        @else
            <span class="pc-avatar" aria-hidden="true">{{ $initial }}</span>
        @endif
        <div style="min-width:0;flex:1;">
            @if ($nameUrl)
                <a href="{{ $nameUrl }}" class="pc-name">{{ $name }}</a>
            @else
                <span class="pc-name">{{ $name }}</span>
            @endif
            @if ($profession)<div class="pc-sub">{{ $profession }}</div>@endif
            @if ($place)<div class="pc-sub">{{ $place }}</div>@endif
        </div>
        @if ($score !== null && $score >= $minScore)
            <span class="pc-score" title="{{ __('person_card.affinity_help') }}">{{ __('person_card.affinity', ['n' => (int) $score]) }}</span>
        @endif
    </div>

    @foreach ($reasons as $reason)
        <p class="pc-why">💡 {{ $reason }}</p>
    @endforeach

    @php $hasBadges = isset($badges) && trim((string) $badges) !== ''; @endphp
    @if ($level || $next || $rel || $hasBadges)
        <div class="pc-chips">
            @if ($level)
                @include('kmatch._badge', ['level' => $level])
            @endif
            @if ($next)
                <span class="pc-chip pc-chip-free">🗓 {{ __('person_card.free_at', ['when' => $next->translatedFormat('D j M, H:i')]) }}</span>
            @endif
            @if ($rel)
                @if ($rel['state'] === 'open')
                    <a href="{{ route('one-to-ones.show', $rel['id']) }}" class="pc-chip pc-chip-open" style="text-decoration:none;">
                        {{ $rel['at'] ? __('person_card.open_on', ['date' => $rel['at']->translatedFormat('j M')]) : __('person_card.open') }}</a>
                @else
                    <span class="pc-chip pc-chip-met">✓ {{ $rel['at'] ? __('person_card.met_on', ['date' => $rel['at']->translatedFormat('j F')]) : __('person_card.met') }}</span>
                @endif
            @endif
            {{ $badges ?? '' }}
        </div>
    @endif

    @if ($contacts && ($phone || $email || $site))
        <div class="pc-contacts">
            @if ($phone)
                <a href="tel:{{ preg_replace('/\s+/', '', $phone) }}" title="{{ __('person_card.phone') }}: {{ $phone }}" aria-label="{{ __('person_card.phone') }}">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M2 3.5A1.5 1.5 0 013.5 2h2.17a1.5 1.5 0 011.45 1.12l.65 2.6a1.5 1.5 0 01-.4 1.43l-1.2 1.2a11.04 11.04 0 005.31 5.31l1.2-1.2a1.5 1.5 0 011.43-.4l2.6.65A1.5 1.5 0 0118 14.33v2.17A1.5 1.5 0 0116.5 18h-1C8.596 18 2 11.404 2 3.5z"/></svg>
                </a>
            @endif
            @if ($email)
                <a href="mailto:{{ $email }}" title="{{ __('person_card.email') }}: {{ $email }}" aria-label="{{ __('person_card.email') }}">
                    <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M2.94 6.34A2 2 0 014.6 5.5h10.8a2 2 0 011.66.84L10 10.94 2.94 6.34z"/><path d="M2 7.56V13.5a2 2 0 002 2h12a2 2 0 002-2V7.56l-7.45 4.85a1 1 0 01-1.1 0L2 7.56z"/></svg>
                </a>
            @endif
            @if ($site)
                <a href="{{ $site }}" target="_blank" rel="noopener" title="{{ __('person_card.website') }}" aria-label="{{ __('person_card.website') }}">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/></svg>
                </a>
            @endif
        </div>
    @endif

    <div class="pc-actions">
        @if (isset($actions) && trim((string) $actions) !== '')
            {{ $actions }}
        @elseif (! $isMe)
            <a href="{{ route('one-to-ones.book', array_filter(['user' => $user->id, 'da' => $source, 'ref' => $ref])) }}" class="pc-btn pc-btn-primary">{{ __('person_card.book') }}</a>
            @if ($profileUrl)
                <a href="{{ $profileUrl }}" class="pc-btn pc-btn-ghost">{{ __('person_card.profile') }}</a>
            @endif
        @elseif ($profileUrl)
            <a href="{{ $profileUrl }}" class="pc-btn pc-btn-ghost">{{ __('person_card.profile') }}</a>
        @endif
    </div>
</article>
