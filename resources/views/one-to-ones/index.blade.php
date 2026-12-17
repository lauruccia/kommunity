<x-app-layout>
    @push('body-class') km-bg-dark @endpush

    @push('styles')
        <style>
            .km-oto-hero::before{
                content:"1:1";
                position:absolute;
                right:clamp(1rem,4vw,4rem);
                top:-3.4rem;
                color:rgba(255,255,255,.035);
                font-size:clamp(5.5rem,13vw,12rem);
                font-weight:900;
                letter-spacing:-.08em;
                pointer-events:none;
            }
            .km-oto-layout{
                display:grid;
                grid-template-columns:minmax(0,1fr) 23rem;
                gap:1rem;
                align-items:start;
            }
            .km-oto-status{
                display:inline-flex;
                align-items:center;
                gap:.35rem;
                border-radius:999px;
                border:1px solid var(--status-border);
                background:var(--status-bg);
                color:var(--status-color);
                padding:.28rem .68rem;
                font-size:.66rem;
                font-weight:900;
                letter-spacing:.12em;
                line-height:1;
                text-transform:uppercase;
                white-space:nowrap;
            }
            .km-oto-status::before{
                content:"";
                width:.38rem;
                height:.38rem;
                border-radius:999px;
                background:currentColor;
                box-shadow:0 0 12px currentColor;
            }
            .km-oto-table{
                width:100%;
                table-layout:fixed;
                border-collapse:separate;
                border-spacing:0 .55rem;
            }
            .km-oto-table th{
                padding:.2rem 1rem .45rem;
                color:rgba(255,255,255,.45);
                font-size:.64rem;
                font-weight:900;
                letter-spacing:.18em;
                text-align:left;
                text-transform:uppercase;
            }
            .km-oto-table td{
                padding:.9rem .8rem;
                background:rgba(255,255,255,.035);
                border-top:1px solid rgba(255,255,255,.07);
                border-bottom:1px solid rgba(255,255,255,.07);
                color:var(--km-text);
                vertical-align:middle;
            }
            .km-oto-table td:first-child{
                border-left:1px solid rgba(255,255,255,.07);
                border-radius:1.05rem 0 0 1.05rem;
            }
            .km-oto-table td:last-child{
                border-right:1px solid rgba(255,255,255,.07);
                border-radius:0 1.05rem 1.05rem 0;
            }
            .km-oto-table tr:hover td{
                background:rgba(255,255,255,.06);
                border-color:rgba(139,197,63,.22);
            }
            .km-oto-goal{
                display:-webkit-box;
                -webkit-line-clamp:2;
                -webkit-box-orient:vertical;
                overflow:hidden;
                white-space:normal;
                word-break:break-word;
                line-height:1.45;
            }
            .km-oto-avatar{
                width:2.25rem;
                height:2.25rem;
                flex-shrink:0;
                overflow:hidden;
                border-radius:999px;
                border:1px solid rgba(255,255,255,.18);
                background:linear-gradient(145deg, rgba(139,197,63,.18), rgba(45,212,191,.10));
                box-shadow:0 0 22px rgba(139,197,63,.10);
            }
            .km-oto-avatar img{
                width:100%;
                height:100%;
                object-fit:cover;
            }
            .km-oto-avatar-fallback{
                display:flex;
                width:100%;
                height:100%;
                align-items:center;
                justify-content:center;
                color:var(--km-green-2);
                font-size:.82rem;
                font-weight:900;
            }
            .km-oto-filter-menu{
                position:absolute;
                right:0;
                top:calc(100% + .65rem);
                z-index:30;
                width:min(58rem, calc(100vw - 2rem));
                background:#061923;
                border:1px solid rgba(139,197,63,.22);
                box-shadow:0 28px 90px rgba(0,0,0,.72), 0 0 0 1px rgba(255,255,255,.04) inset;
            }
            .km-oto-filter-summary::-webkit-details-marker{display:none;}
            .km-oto-filter-menu .km-dark-input{
                background:#102832;
                border-color:rgba(255,255,255,.16);
            }
            .km-oto-filter-menu .km-dark-input:focus{
                border-color:rgba(139,197,63,.55);
                box-shadow:0 0 0 3px rgba(139,197,63,.10);
            }
            .km-oto-filter-menu .km-dark-input option{
                background:#102832;
                color:var(--km-text);
            }
            .km-oto-filter-form{
                display:grid;
                grid-template-columns:repeat(6,minmax(0,1fr));
                gap:.85rem;
                align-items:end;
            }
            .km-oto-mobile-list{display:none;}
            .km-dark-modal{
                background:linear-gradient(135deg,#031822,#052532);
                border:1px solid rgba(255,255,255,.12);
                box-shadow:0 30px 80px rgba(0,0,0,.65);
            }
            .km-oto-detail-modal{
                position:fixed;
                inset:1rem;
                z-index:50;
                margin:auto;
                width:min(980px, calc(100% - 2rem));
                max-height:calc(100vh - 2rem);
                overflow:hidden;
                border-radius:1.5rem;
                display:flex;
                flex-direction:column;
            }
            .km-oto-detail-body{
                padding:1rem;
                overflow-y:auto;
                display:flex;
                flex-direction:column;
                gap:.8rem;
            }
            .km-oto-detail-grid{
                display:grid;
                gap:.7rem;
                grid-template-columns:repeat(auto-fit,minmax(210px,1fr));
            }
            .km-oto-detail-form{
                padding:1rem!important;
                gap:.65rem!important;
            }
            @media (max-width:1180px){
                .km-oto-layout{grid-template-columns:1fr;}
                .km-oto-availability{position:static!important;}
            }
            @media (max-width:767px){
                .km-oto-table-wrap{display:none;}
                .km-oto-mobile-list{display:grid;gap:.75rem;}
                .km-oto-hero::before{top:-1.8rem;right:.75rem;}
                .km-oto-filter-menu{position:static;width:100%;margin-top:.75rem;}
                .km-oto-filter-form{grid-template-columns:1fr;}
            }
            @media (max-width:640px){
                .km-oto-modal-grid{grid-template-columns:1fr!important;}
                .km-oto-modal-sidebar{border-right:0!important;border-bottom:1px solid var(--km-line-dark);}
            }
        </style>
    @endpush

    {{-- $memberSearchItems rimosso: la ricerca avviene via AJAX /members/search --}}

    <main class="km-shell-wide space-y-4 py-5 sm:py-6">
        <section class="km-dark-panel km-oto-hero px-5 py-4 sm:px-6">
            <div class="relative z-[1] flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                <div class="min-w-0">
                    <p class="km-eyebrow">One-to-one · {{ auth()->user()->memberProfile?->chapter?->name ?? 'Kommunity' }}</p>
                    <h1 class="km-display mt-1 text-2xl text-white sm:text-3xl">Agenda relazionale</h1>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end">
                    <div class="grid grid-cols-3 gap-2 sm:min-w-[23rem]">
                        <div class="rounded-2xl border border-white/[.08] bg-white/[.045] px-3 py-2">
                            <p class="text-[9px] font-black uppercase tracking-[.16em] text-white/45">Totale</p>
                            <p class="mt-0.5 text-xl font-black text-white">{{ $summary['total'] }}</p>
                        </div>
                        <div class="rounded-2xl border border-[rgba(139,197,63,.18)] bg-[rgba(139,197,63,.07)] px-3 py-2">
                            <p class="text-[9px] font-black uppercase tracking-[.16em] text-white/45">Ricevuti</p>
                            <p class="mt-0.5 text-xl font-black text-[color:var(--km-green-2)]">{{ $summary['received'] }}</p>
                        </div>
                        <div class="rounded-2xl border border-[rgba(45,212,191,.18)] bg-[rgba(45,212,191,.07)] px-3 py-2">
                            <p class="text-[9px] font-black uppercase tracking-[.16em] text-white/45">Inviati</p>
                            <p class="mt-0.5 text-xl font-black text-[#5EEAD4]">{{ $summary['sent'] }}</p>
                        </div>
                    </div>
                    <button type="button" id="open-one-to-one-create-modal" class="km-cta-primary justify-center text-sm">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
                        {{ __('oto.agenda_new_cta') }}
                    </button>
                </div>
            </div>
        </section>

        <div class="km-oto-layout">
            <section class="min-w-0 space-y-4">
                @if ($selectedMember)
                    <div class="km-glass-box flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-white/80">Vista filtrata tra te e <strong class="text-white">{{ $selectedMember->name }}</strong>.</span>
                        <a href="{{ route('one-to-ones.index') }}" class="text-xs font-black uppercase tracking-[.14em] text-[color:var(--km-green-2)] hover:underline">Rimuovi filtro</a>
                    </div>
                @endif

                <section class="km-dark-card p-4 sm:p-5">
                    <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="km-eyebrow">Richieste one-to-one</p>
                            <h2 class="mt-1 text-xl font-black tracking-tight text-white">Ricevute e inviate</h2>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                            <p class="text-xs text-white/45">Mostra {{ $requests->firstItem() ?? 0 }}-{{ $requests->lastItem() ?? 0 }} di {{ $requests->total() }}</p>
                            <a href="{{ route('one-to-ones.index') }}" class="rounded-full border border-white/[.10] bg-white/[.04] px-3 py-2 text-xs font-bold text-white/70 transition hover:border-[rgba(139,197,63,.35)]">Reset</a>
                            <details class="relative">
                                <summary class="km-oto-filter-summary inline-flex cursor-pointer list-none items-center gap-2 rounded-full border border-[rgba(139,197,63,.28)] bg-[rgba(139,197,63,.09)] px-3 py-2 text-xs font-black text-[color:var(--km-green-2)] transition hover:border-[rgba(139,197,63,.46)]">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                                    Filtri
                                </summary>
                                <div class="km-oto-filter-menu rounded-2xl p-4">
                                    <form method="GET" class="km-oto-filter-form">
                                        <label class="col-span-6 md:col-span-3">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Cerca</span>
                                            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" class="km-dark-input" placeholder="Utente o obiettivo">
                                        </label>
                                        <label class="col-span-6 md:col-span-3">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Utente</span>
                                            <select name="member" class="km-dark-input">
                                                <option value="">Tutti</option>
                                                @foreach ($members as $member)
                                                    <option value="{{ $member->id }}" @selected((string)($filters['member'] ?? '') === (string)$member->id)>{{ $member->name }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="col-span-6 md:col-span-2">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Tipo</span>
                                            <select name="type" class="km-dark-input">
                                                <option value="">Tutti</option>
                                                @foreach ($typeOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($filters['type'] ?? null) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="col-span-6 md:col-span-2">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Stato</span>
                                            <select name="status" class="km-dark-input">
                                                <option value="">Tutti</option>
                                                @foreach ($statusOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="col-span-6 md:col-span-2">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Modalita'</span>
                                            <select name="meeting_mode" class="km-dark-input">
                                                <option value="">Tutte</option>
                                                @foreach ($modeOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($filters['meeting_mode'] ?? null) === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                        <label class="col-span-6 md:col-span-2">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">Da</span>
                                            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="km-dark-input">
                                        </label>
                                        <label class="col-span-6 md:col-span-2">
                                            <span class="mb-1.5 block text-[10px] font-black uppercase tracking-[.16em] text-white/45">A</span>
                                            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="km-dark-input">
                                        </label>
                                        <div class="col-span-6 flex items-end gap-2 md:col-span-2">
                                            <button type="submit" class="km-button-primary flex-1">Applica filtri</button>
                                            <a href="{{ route('one-to-ones.index') }}" class="km-button-secondary">Reset</a>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        </div>
                    </div>

                    <div class="km-oto-table-wrap">
                        <table class="km-oto-table">
                            <colgroup>
                                <col style="width:8%">
                                <col style="width:21%">
                                <col style="width:22%">
                                <col style="width:11%">
                                <col style="width:9%">
                                <col style="width:13%">
                                <col style="width:16%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Utente</th>
                                    <th>Obiettivo</th>
                                    <th>Data</th>
                                    <th>Modalita'</th>
                                    <th>Stato</th>
                                    <th class="text-right">Azioni</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($requests as $requestItem)
                                    @php
                                        $sv = $requestItem->status->value;
                                        $statusVars = match($sv) {
                                            'pending', 'rescheduled' => '--status-bg:rgba(245,158,11,.14);--status-color:#FCD34D;--status-border:rgba(245,158,11,.32);',
                                            'accepted' => '--status-bg:rgba(139,197,63,.14);--status-color:#9AD84A;--status-border:rgba(139,197,63,.32);',
                                            'declined' => '--status-bg:rgba(244,63,94,.14);--status-color:#FDA4AF;--status-border:rgba(244,63,94,.32);',
                                            'cancelled', 'expired' => '--status-bg:rgba(148,163,184,.10);--status-color:#94A3B8;--status-border:rgba(148,163,184,.22);',
                                            'completed' => '--status-bg:rgba(45,212,191,.14);--status-color:#5EEAD4;--status-border:rgba(45,212,191,.30);',
                                            default => '--status-bg:rgba(96,165,250,.14);--status-color:#93C5FD;--status-border:rgba(96,165,250,.30);',
                                        };
                                        $isOpen = (int)($filters['request'] ?? 0) === $requestItem->id;
                                        $isReceived = $requestItem->recipient_id === auth()->id();
                                        $isPending  = in_array($requestItem->status->value, ['pending','rescheduled'], true);
                                        $counterpartUser = $requestItem->requester_id === auth()->id()
                                            ? $requestItem->recipient
                                            : $requestItem->requester;
                                        $counterpartName = $counterpartUser?->name ?? 'Utente eliminato';
                                        $counterpartAvatar = $counterpartUser?->memberProfile?->avatarUrl();
                                        $counterpartInitial = \Illuminate\Support\Str::of($counterpartName)->substr(0, 1)->upper();
                                        $detailUrl = route('one-to-ones.show', $requestItem);
                                    @endphp
                                    <tr>
                                        <td><span class="text-[10px] font-black uppercase tracking-[.16em] {{ $isReceived ? 'text-[color:var(--km-green-2)]' : 'text-[#5EEAD4]' }}">{{ $isReceived ? 'Ricevuta' : 'Inviata' }}</span></td>
                                        <td>
                                            <div class="flex items-center gap-3">
                                                <div class="km-oto-avatar">
                                                    @if ($counterpartAvatar)
                                                        <img src="{{ $counterpartAvatar }}" alt="{{ $counterpartName }}">
                                                    @else
                                                        <span class="km-oto-avatar-fallback">{{ $counterpartInitial }}</span>
                                                    @endif
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-sm font-black leading-tight text-white" style="overflow-wrap:anywhere;">{{ $counterpartName }}</p>
                                                    <p class="mt-0.5 text-xs text-white/45">
                                                        @php
                                                            $subtitleLabel = match($requestItem->status->value) {
                                                                'pending'     => $isReceived ? 'Da gestire'       : 'In attesa di risposta',
                                                                'rescheduled' => $isReceived ? 'Nuova proposta'   : 'Riprogrammazione inviata',
                                                                'accepted'    => 'Incontro confermato',
                                                                'declined'    => $isReceived ? 'Hai rifiutato'    : 'Richiesta rifiutata',
                                                                'cancelled'   => $isReceived ? 'Annullata dall\'altro' : 'Annullata da te',
                                                                'completed'   => 'Completato',
                                                                'expired'     => 'Scaduta senza risposta',
                                                                default       => $isReceived ? 'Ricevuta'         : 'Inviata',
                                                            };
                                                        @endphp
                                                        {{ $subtitleLabel }}
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td><p class="km-oto-goal text-sm text-white/75">{{ $requestItem->goal ?: 'Obiettivo non indicato' }}</p></td>
                                        <td><p class="text-sm text-white/65">{{ optional($requestItem->requested_at)->format('d/m/Y') ?: 'Da confermare' }}</p><p class="text-xs text-white/40">{{ optional($requestItem->requested_at)->format('H:i') }}</p></td>
                                        <td><span class="rounded-full border border-white/[.10] bg-white/[.04] px-2.5 py-1 text-xs font-bold text-white/70">{{ $requestItem->meeting_mode === 'online' ? 'Online' : 'In presenza' }}</span></td>
                                        <td><span class="km-oto-status" style="{{ $statusVars }}">{{ $requestItem->status->label() }}</span></td>
                                        <td>
                                            <div class="flex flex-wrap justify-end gap-1.5">
                                                @if ($requestItem->canRespondTo(auth()->id()) && ! $requestItem->requested_at)
                                        <a href="{{ route('one-to-ones.show', $requestItem) }}" class="rounded-full border border-[rgba(139,197,63,.42)] bg-[rgba(139,197,63,.12)] px-2.5 py-1.5 text-xs font-black text-[color:var(--km-green-2)]">{{ __('oto.choose_day') }}</a>
                                    @elseif ($requestItem->canRespondTo(auth()->id()))
                                                    <form method="POST" action="{{ route('one-to-ones.status', $requestItem) }}" class="m-0">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="accepted">
                                                        <button type="submit" class="rounded-full border border-[rgba(139,197,63,.42)] bg-[rgba(139,197,63,.12)] px-2.5 py-1.5 text-xs font-black text-[color:var(--km-green-2)]">Accetta</button>
                                                    </form>
                                                @endif
                                                <a href="{{ $detailUrl }}" class="rounded-full border px-2.5 py-1.5 text-xs font-black transition {{ $isOpen ? 'border-[rgba(139,197,63,.5)] bg-[rgba(139,197,63,.10)] text-[color:var(--km-green-2)]' : 'border-white/[.12] bg-white/[.04] text-white/80 hover:border-[rgba(139,197,63,.35)]' }}">
                                                    {{ $isOpen ? 'Chiudi' : 'Dettagli' }}
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="rounded-2xl border border-dashed border-white/[.10] bg-white/[.02] px-4 py-10 text-center text-sm text-white/55">
                                            Nessuna richiesta trovata. Crea un nuovo one-to-one o rimuovi i filtri.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="km-oto-mobile-list">
                        @forelse ($requests as $requestItem)
                            @php
                                $sv = $requestItem->status->value;
                                $statusVars = match($sv) {
                                    'pending', 'rescheduled' => '--status-bg:rgba(245,158,11,.14);--status-color:#FCD34D;--status-border:rgba(245,158,11,.32);',
                                    'accepted' => '--status-bg:rgba(139,197,63,.14);--status-color:#9AD84A;--status-border:rgba(139,197,63,.32);',
                                    'declined' => '--status-bg:rgba(244,63,94,.14);--status-color:#FDA4AF;--status-border:rgba(244,63,94,.32);',
                                    'cancelled', 'expired' => '--status-bg:rgba(148,163,184,.10);--status-color:#94A3B8;--status-border:rgba(148,163,184,.22);',
                                    'completed' => '--status-bg:rgba(45,212,191,.14);--status-color:#5EEAD4;--status-border:rgba(45,212,191,.30);',
                                    default => '--status-bg:rgba(96,165,250,.14);--status-color:#93C5FD;--status-border:rgba(96,165,250,.30);',
                                };
                                $isOpen = (int)($filters['request'] ?? 0) === $requestItem->id;
                                $isReceived = $requestItem->recipient_id === auth()->id();
                                $isPending  = in_array($requestItem->status->value, ['pending','rescheduled'], true);
                                $counterpartUser = $requestItem->requester_id === auth()->id()
                                    ? $requestItem->recipient
                                    : $requestItem->requester;
                                $counterpartName = $counterpartUser?->name ?? 'Utente eliminato';
                                $counterpartAvatar = $counterpartUser?->memberProfile?->avatarUrl();
                                $counterpartInitial = \Illuminate\Support\Str::of($counterpartName)->substr(0, 1)->upper();
                                $detailUrl = route('one-to-ones.show', $requestItem);
                            @endphp
                            <article class="rounded-2xl border border-white/[.08] bg-white/[.04] p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <div class="km-oto-avatar">
                                            @if ($counterpartAvatar)
                                                <img src="{{ $counterpartAvatar }}" alt="{{ $counterpartName }}">
                                            @else
                                                <span class="km-oto-avatar-fallback">{{ $counterpartInitial }}</span>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-black uppercase tracking-[.16em] {{ $isReceived ? 'text-[color:var(--km-green-2)]' : 'text-[#5EEAD4]' }}">{{ $isReceived ? 'Ricevuta' : 'Inviata' }}</p>
                                            <h3 class="mt-1 truncate text-base font-black text-white">{{ $counterpartName }}</h3>
                                        </div>
                                    </div>
                                    <span class="km-oto-status" style="{{ $statusVars }}">{{ $requestItem->status->label() }}</span>
                                </div>
                                <p class="mt-3 text-sm leading-6 text-white/70">{{ $requestItem->goal ?: 'Obiettivo non indicato' }}</p>
                                <div class="mt-3 grid grid-cols-2 gap-2 text-xs text-white/50">
                                    <span>{{ optional($requestItem->requested_at)->format('d/m/Y H:i') ?: 'Da confermare' }}</span>
                                    <span class="text-right">{{ $requestItem->meeting_mode === 'online' ? 'Online' : 'In presenza' }}</span>
                                </div>
                                <div class="mt-4 flex flex-wrap justify-end gap-2">
                                    @if ($requestItem->canRespondTo(auth()->id()) && ! $requestItem->requested_at)
                                        <a href="{{ route('one-to-ones.show', $requestItem) }}" class="rounded-full border border-[rgba(139,197,63,.42)] bg-[rgba(139,197,63,.12)] px-2.5 py-1.5 text-xs font-black text-[color:var(--km-green-2)]">{{ __('oto.choose_day') }}</a>
                                    @elseif ($requestItem->canRespondTo(auth()->id()))
                                        <form method="POST" action="{{ route('one-to-ones.status', $requestItem) }}" class="m-0">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="accepted">
                                            <button type="submit" class="rounded-full border border-[rgba(139,197,63,.42)] bg-[rgba(139,197,63,.12)] px-3 py-1.5 text-xs font-black text-[color:var(--km-green-2)]">Accetta</button>
                                        </form>
                                    @endif
                                    <a href="{{ $detailUrl }}" class="rounded-full border px-3 py-1.5 text-xs font-black transition {{ $isOpen ? 'border-[rgba(139,197,63,.5)] bg-[rgba(139,197,63,.10)] text-[color:var(--km-green-2)]' : 'border-white/[.12] bg-white/[.04] text-white/80 hover:border-[rgba(139,197,63,.35)]' }}">
                                        {{ $isOpen ? 'Chiudi' : 'Dettagli' }}
                                    </a>
                                </div>
                            </article>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/[.10] bg-white/[.02] px-4 py-8 text-center text-sm text-white/55">
                                Nessuna richiesta trovata.
                            </div>
                        @endforelse
                    </div>

                    @if ($requests->hasPages())
                        <div class="mt-4 rounded-2xl border border-white/[.06] bg-white/[.025] px-4 py-3">
                            {{ $requests->links() }}
                        </div>
                    @endif
                </section>
            </section>

            <aside class="km-oto-availability sticky top-5 space-y-4">
                <section class="km-dark-card p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="km-eyebrow">Le mie disponibilita'</p>
                            <h2 class="mt-1 text-lg font-black tracking-tight text-white">Slot prenotabili</h2>
                        </div>
                        <span class="rounded-full border border-[rgba(139,197,63,.22)] bg-[rgba(139,197,63,.09)] px-2.5 py-1 text-xs font-black text-[color:var(--km-green-2)]">{{ $availabilitySlots->count() }}</span>
                    </div>
                    <p class="mt-2 text-sm leading-6 text-white/55">Gli slot attivi rendono piu' immediata la prenotazione e riducono richieste fuori agenda.</p>

                    <div class="mt-4 space-y-2">
                        @forelse ($availabilitySlots as $slot)
                            <div class="rounded-2xl border border-white/[.08] bg-white/[.04] p-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-black text-white">{{ $weekdayOptions[$slot->weekday] ?? 'Giorno' }}</p>
                                        <p class="mt-1 text-sm text-white/65">{{ substr($slot->starts_at, 0, 5) }} - {{ substr($slot->ends_at, 0, 5) }}</p>
                                        <p class="mt-0.5 text-xs text-white/40">{{ $slot->meeting_mode === 'online' ? 'Online' : 'In presenza' }}{{ $slot->location ? ' · '.$slot->location : '' }}</p>
                                    </div>
                                    <form method="POST" action="{{ route('one-to-ones.availability.destroy', $slot) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-bold text-[#FDA4AF]">Elimina</button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/[.12] bg-white/[.02] p-4 text-sm leading-6 text-white/55">
                                Nessuna disponibilita' pubblicata. Aggiungi almeno uno slot settimanale.
                            </div>
                        @endforelse
                    </div>
                </section>

                <section class="km-dark-card p-5">
                    <p class="km-eyebrow">Nuovo slot</p>
                    {{-- FIX #4: slot di esattamente 1 ora — ends_at calcolato automaticamente lato server --}}
                    <form method="POST" action="{{ route('one-to-ones.availability.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <select name="weekday" class="km-dark-input" required>
                            <option value="">Giorno della settimana</option>
                            @foreach ($weekdayOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <div>
                            <input type="time" name="starts_at" class="km-dark-input w-full" required placeholder="Ora inizio">
                            <p class="mt-1 text-xs" style="color:var(--km-text-muted);">Lo slot dura sempre 1 ora (es. 10:00 → 11:00)</p>
                        </div>
                        <select name="meeting_mode" class="km-dark-input">
                            <option value="online">Online</option>
                            <option value="in_person">In presenza</option>
                        </select>
                        <input type="text" name="location" class="km-dark-input" placeholder="Luogo o nota logistica">
                        <button type="submit" class="km-button-secondary w-full">Aggiungi disponibilita'</button>
                    </form>
                </section>
            </aside>
        </div>
    </main>

    {{-- NUOVO 1:1: si sceglie la persona, poi si apre il pannello unico "Prenota con …" --}}
    <div id="one-to-one-create-modal" style="display:none;position:fixed;inset:0;z-index:50;overflow-y:auto;background:rgba(2,11,18,.8);backdrop-filter:blur(4px);padding:1.5rem;">
        <div style="margin:4rem auto 0;width:100%;max-width:34rem;">
            <div class="km-dark-modal" style="display:flex;flex-direction:column;max-height:calc(100vh - 8rem);width:100%;overflow:hidden;border-radius:1.5rem;">
                <div style="display:flex;flex-shrink:0;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid var(--km-line-dark);">
                    <h2 style="font-size:1.1rem;font-weight:800;color:var(--km-text);margin:0;">{{ __('oto.agenda_new_title') }}</h2>
                    <button type="button" data-close-one-to-one-modal class="km-button-secondary">{{ __('oto.agenda_close') }}</button>
                </div>
                <div style="padding:1.1rem 1.25rem;display:flex;flex-direction:column;min-height:0;">
                    <input id="one-to-one-member-query" type="text" class="km-dark-input" placeholder="{{ __('oto.agenda_search_ph') }}" autocomplete="off">
                    <p id="one-to-one-member-idle" class="km-muted" style="margin-top:.6rem;font-size:.78rem;">{{ __('oto.agenda_search_hint') }}</p>
                    <p id="one-to-one-member-empty" class="km-muted" style="display:none;margin-top:.6rem;font-size:.8rem;">{{ __('oto.agenda_none') }}</p>
                    <div id="one-to-one-member-results" style="margin-top:.7rem;overflow-y:auto;display:flex;flex-direction:column;gap:.4rem;"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const modal = document.getElementById('one-to-one-create-modal');
            const openButton = document.getElementById('open-one-to-one-create-modal');
            const queryInput = document.getElementById('one-to-one-member-query');
            const results = document.getElementById('one-to-one-member-results');
            const empty = document.getElementById('one-to-one-member-empty');
            const idle = document.getElementById('one-to-one-member-idle');
            const searchUrl = @json(route('members.search'));
            const noCompany = @json(__('oto.agenda_company_none'));
            if (!modal || !openButton) return;

            const esc = (v) => String(v ?? '').replace(/[&<>"'`]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;','`':'&#96;'}[c]));
            let timer = null;

            const search = () => {
                const q = queryInput.value.trim();
                clearTimeout(timer);
                if (q.length < 2) { results.innerHTML = ''; empty.style.display = 'none'; idle.style.display = ''; return; }
                timer = setTimeout(async () => {
                    let data = [];
                    try {
                        const resp = await fetch(`${searchUrl}?q=${encodeURIComponent(q)}`, { headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'} });
                        if (resp.ok) data = await resp.json();
                    } catch (e) { data = []; }
                    idle.style.display = 'none';
                    empty.style.display = data.length ? 'none' : '';
                    results.innerHTML = data.map((m) => `
                        <a href="${esc(m.url)}" style="display:block;padding:.65rem .9rem;border-radius:1rem;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.04);text-decoration:none;">
                            <div style="font-weight:700;font-size:.88rem;color:var(--km-text);">${esc(m.name)}</div>
                            <div style="font-size:.75rem;color:var(--km-text-muted);">${m.company ? esc(m.company) : esc(noCompany)}${m.city ? ' · ' + esc(m.city) : ''}</div>
                        </a>`).join('');
                }, 300);
            };

            const openModal = () => { modal.style.display = 'block'; queryInput.focus(); search(); };
            const closeModal = () => { modal.style.display = 'none'; };
            openButton.addEventListener('click', openModal);
            document.querySelectorAll('[data-close-one-to-one-modal]').forEach((b) => b.addEventListener('click', closeModal));
            modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal.style.display !== 'none') closeModal(); });
            queryInput.addEventListener('input', search);
            @if ((int) request('compose'))
                openModal();
            @endif
        })();
    </script>
</x-app-layout>
