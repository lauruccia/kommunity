<x-app-layout>
    @php
        $activeFilter = $filters['filter'] ?? 'all';
        $currentUserId = auth()->id();

        $formatMessageTime = fn ($date) => ! $date
            ? ''
            : ($date->isToday() ? $date->format('H:i') : ($date->isYesterday() ? 'Ieri' : $date->format('d/m')));

        $messageReceipt = function ($message, $conversation) use ($currentUserId) {
            if (! $message || (int) $message->user_id !== (int) $currentUserId) {
                return null;
            }

            $other = $conversation->participants->firstWhere('id', '!=', $currentUserId);
            $lastReadAt = optional($other?->pivot)->last_read_at;
            $readReceiptsAllowed = (bool) ($other?->show_read_receipts ?? true);

            if ($readReceiptsAllowed && $lastReadAt && $message->created_at && $message->created_at->lte(\Illuminate\Support\Carbon::parse($lastReadAt))) {
                return ['label' => 'Letto', 'icon' => '✓✓', 'class' => 'km-chat-check-read'];
            }

            return ['label' => 'Consegnato', 'icon' => '✓', 'class' => 'km-chat-check-delivered'];
        };
    @endphp

    @push('body-class') km-bg-dark @endpush

    @push('styles')
        <style>
            .km-chat-layout{
                display:grid;
                grid-template-columns:minmax(19rem,23rem) minmax(0,1fr) minmax(18rem,22rem);
                gap:1rem;
                /* In basso resta lo spazio del pulsante della chat del Pianeta */
                height:calc(100vh - 10.25rem);
                height:calc(100dvh - 10.25rem);
                min-height:24rem;
            }
            .km-chat-layout *{scrollbar-width:thin;scrollbar-color:rgba(153,194,202,.32) transparent;}
            .km-chat-layout button[aria-label]{padding:0;}
            .km-chat-layout .km-chat-detail{overflow-y:auto;scrollbar-width:thin;scrollbar-color:rgba(153,194,202,.32) transparent;}
            .km-chat-panel{
                border:1px solid var(--km-line-dark);
                background:linear-gradient(145deg,rgba(4,35,46,.88),rgba(2,25,34,.78));
                box-shadow:inset 0 1px 0 rgba(255,255,255,.025),0 24px 80px rgba(0,0,0,.20);
                backdrop-filter:blur(16px);
                border-radius:var(--km-radius-lg);
                color:var(--km-text);
                overflow:hidden;
            }
            .km-chat-avatar{
                width:3rem;
                height:3rem;
                border-radius:999px;
                border:1px solid rgba(255,255,255,.24);
                object-fit:cover;
                background:linear-gradient(145deg,#173a47,#071a22);
                flex-shrink:0;
            }
            .km-chat-avatar-fallback{
                display:flex;
                align-items:center;
                justify-content:center;
                color:var(--km-green-2);
                font-weight:900;
            }
            .km-chat-thread{
                border-bottom:1px solid rgba(153,194,202,.10);
                transition:background .16s ease,border-color .16s ease;
            }
            .km-chat-thread:hover,
            .km-chat-thread-active{
                background:linear-gradient(90deg,rgba(139,197,63,.18),rgba(45,212,191,.08));
            }
            .km-chat-empty-orbit{
                background:
                    radial-gradient(circle at 50% 50%,rgba(139,197,63,.22),transparent 9%),
                    repeating-radial-gradient(circle at 50% 50%,transparent 0 22px,rgba(139,197,63,.10) 24px 25px,transparent 27px 52px);
            }
            .km-chat-check-delivered{color:rgba(255,255,255,.42);}
            .km-chat-check-read{color:var(--km-green-2);font-weight:900;text-shadow:0 0 10px rgba(154,216,74,.45);}
            @media (max-width:1280px){
                .km-chat-layout{grid-template-columns:minmax(18rem,22rem) minmax(0,1fr);}
                .km-chat-detail{display:none;}
            }
            @media (max-width:860px){
                .km-chat-layout{display:block;height:auto;min-height:0;}
                .km-chat-main,.km-chat-detail{display:none;}
                /* L'ultima riga dell'elenco non finisce sotto il pulsante della chat */
                .km-chat-layout{padding-bottom:4.75rem;}
            }
        </style>
    @endpush

    <main class="km-shell-wide py-3">
        <section class="km-chat-layout">
            <aside class="km-chat-panel flex min-h-0 flex-col">
                <div class="border-b border-white/[.08] p-4">
                    <button type="button" data-open-message-modal class="km-cta-primary flex w-full justify-center text-sm">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
                        Nuovo messaggio
                    </button>

                    <form method="GET" action="{{ route('conversations.index') }}" class="mt-4 flex gap-2">
                        <label class="relative min-w-0 flex-1">
                            <input name="search" value="{{ $filters['search'] ?? '' }}" class="km-dark-input h-11 rounded-xl pr-10" placeholder="Cerca un messaggio...">
                            <svg class="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-white/50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                        </label>
                        <button type="submit" class="km-cta-secondary h-11 w-11 justify-center p-0" aria-label="Cerca">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                        </button>
                    </form>

                    <div class="mt-4 flex items-center gap-2 text-xs font-black">
                        <a href="{{ route('conversations.index') }}" class="{{ $activeFilter === 'all' ? 'km-cta-primary' : 'km-cta-secondary' }} px-3 py-2">Tutti</a>
                        <a href="{{ route('conversations.index', ['filter' => 'unread']) }}" class="{{ $activeFilter === 'unread' ? 'km-cta-primary' : 'km-cta-secondary' }} px-3 py-2">Non letti</a>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto">
                    @forelse ($conversations as $conversation)
                        @php
                            $participant = $conversation->getAttribute('other_participant');
                            $lastMessage = $conversation->getAttribute('last_message');
                            $hasUnread = $conversation->getAttribute('has_unread');
                            $unreadMessages = (int) $conversation->getAttribute('unread_count');
                            $avatar = $participant?->memberProfile?->displayImageUrl();
                            $receipt = $messageReceipt($lastMessage, $conversation);
                            $isOnline = (bool) ($participant?->show_online_status ?? true)
                                && $participant?->last_seen_at
                                && $participant->last_seen_at->gt(now()->subMinutes(5));
                        @endphp
                        <a href="{{ route('conversations.show', $conversation) }}" class="km-chat-thread flex gap-3 px-4 py-3 text-white">
                            <div class="relative">
                                @if ($avatar)
                                    <img src="{{ $avatar }}" alt="{{ $participant?->name }}" class="km-chat-avatar">
                                @else
                                    <div class="km-chat-avatar km-chat-avatar-fallback text-lg">{{ \Illuminate\Support\Str::of($participant?->name ?? 'K')->substr(0, 1)->upper() }}</div>
                                @endif
                                @if ($isOnline)
                                    <span class="absolute -right-0.5 bottom-0 h-3 w-3 rounded-full border-2 border-[#052532] bg-[color:var(--km-green-2)]"></span>
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="truncate text-sm font-black">{{ $participant?->name ?? $conversation->subject }}</h3>
                                    <span class="shrink-0 text-[11px] text-white/45">{{ $formatMessageTime($lastMessage?->created_at) }}</span>
                                </div>
                                <div class="mt-1 flex items-center gap-1.5">
                                    @if ($receipt)
                                        <span class="{{ $receipt['class'] }} text-xs" title="{{ $receipt['label'] }}">{{ $receipt['icon'] }}</span>
                                    @endif
                                    <p class="truncate text-xs text-white/55">{{ $lastMessage?->body ?: 'Nessun messaggio ancora.' }}</p>
                                </div>
                            </div>
                            @if ($hasUnread)
                                <span class="mt-5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[color:var(--km-green)] px-1.5 text-[10px] font-black text-[#061018]">{{ max(1, $unreadMessages) }}</span>
                            @endif
                        </a>
                    @empty
                        <div class="p-5 text-sm text-white/55">Nessun messaggio.</div>
                    @endforelse
                </div>
            </aside>

            <section class="km-chat-panel km-chat-main flex min-h-0 flex-col items-center justify-center p-8 text-center">
                <div class="km-chat-empty-orbit mx-auto flex h-24 w-24 items-center justify-center rounded-3xl border border-white/[.10] text-3xl font-black text-[color:var(--km-green-2)]">msg</div>
                <h1 class="mt-5 text-2xl font-black tracking-tight text-white">Seleziona un messaggio</h1>
                <p class="mt-2 max-w-md text-sm leading-6 text-white/55">Apri un messaggio dalla lista o inizia una nuova chat.</p>
                <button type="button" data-open-message-modal class="km-cta-primary mt-6 text-sm">Nuovo messaggio</button>
            </section>

            <aside class="km-chat-panel km-chat-detail p-5">
                <p class="km-eyebrow">Dettagli</p>
                <h2 class="mt-1 text-lg font-black text-white">Messaggi</h2>
                <div class="mt-5 rounded-2xl border border-white/[.08] bg-white/[.035] p-4 text-sm text-white/60">
                    <div class="flex items-center justify-between"><span>Messaggi</span><strong class="text-white">{{ $conversations->count() }}</strong></div>
                    <div class="mt-3 flex items-center justify-between"><span>Non letti</span><strong class="text-white">{{ $unreadCount }}</strong></div>
                </div>
                <p class="mt-4 text-sm leading-6 text-white/50">Seleziona un messaggio per visualizzare profilo, contatti, media e opzioni.</p>
            </aside>
        </section>
    </main>

    <div id="message-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 p-4 backdrop-blur-sm">
        <div class="km-chat-panel w-full max-w-2xl">
            <div class="flex items-center justify-between border-b border-white/[.10] px-5 py-4">
                <div>
                    <p class="km-eyebrow">Nuovo messaggio</p>
                    <h2 class="mt-1 text-xl font-black text-white">Nuovo messaggio</h2>
                </div>
                <button type="button" data-close-message-modal class="km-cta-secondary">Chiudi</button>
            </div>
            <form method="POST" action="{{ route('conversations.start') }}" class="space-y-4 px-5 py-5">
                @csrf
                @if ($prefillRecipient)
                    @php $prefillAvatar = $prefillRecipient->memberProfile?->displayImageUrl(); @endphp
                    <div data-fixed-recipient class="flex items-center gap-3">
                        <input type="hidden" name="recipient_id" value="{{ $prefillRecipient->id }}">
                        @if ($prefillAvatar)
                            <img src="{{ $prefillAvatar }}" alt="" class="km-chat-avatar">
                        @else
                            <div class="km-chat-avatar km-chat-avatar-fallback text-lg">{{ \Illuminate\Support\Str::of($prefillRecipient->name)->substr(0, 1)->upper() }}</div>
                        @endif
                        <strong class="min-w-0 truncate text-lg text-white">{{ $prefillRecipient->name }}</strong>
                    </div>
                @endif
                <select name="recipient_id" class="km-dark-input h-12 w-full {{ $prefillRecipient ? 'hidden' : '' }}" required @disabled($prefillRecipient)>
                    <option value="">Seleziona utente</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
                <textarea name="message" rows="5" class="km-dark-input w-full" placeholder="Scrivi il primo messaggio" required minlength="2"></textarea>
                <button type="submit" class="km-button-primary w-full">Invia messaggio</button>
            </form>
        </div>
    </div>

    <script>
        (() => {
            const modal = document.getElementById('message-modal');
            const open = () => { modal?.classList.remove('hidden'); modal?.classList.add('flex'); };
            const close = () => { modal?.classList.add('hidden'); modal?.classList.remove('flex'); };
            // Il pulsante "Nuovo messaggio" fa sempre scegliere la persona dall'elenco,
            // anche dopo aver chiuso il messaggio diretto a un destinatario fisso.
            const chooseRecipient = () => {
                const select = modal?.querySelector('select[name="recipient_id"]');
                modal?.querySelector('[data-fixed-recipient]')?.remove();
                select?.classList.remove('hidden');
                select?.removeAttribute('disabled');
                open();
            };
            document.querySelectorAll('[data-open-message-modal]').forEach((button) => button.addEventListener('click', chooseRecipient));
            document.querySelectorAll('[data-close-message-modal]').forEach((button) => button.addEventListener('click', close));
            modal?.addEventListener('click', (event) => { if (event.target === modal) close(); });
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });

            @if ($prefillRecipient)
                open();
                setTimeout(() => document.querySelector('#message-modal textarea[name="message"]')?.focus(), 50);
            @endif
        })();
    </script>
</x-app-layout>
