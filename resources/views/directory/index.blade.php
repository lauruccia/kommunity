<x-app-layout>




<style>

.km-directory-avatar img,
.km-directory-avatar span{
    position:relative;
    z-index:1;
}

.km-directory-card{
    position:relative!important;
    display:flex!important;
    flex-direction:column!important;
    overflow:visible!important;
    border-radius:1.75rem;
    background:#fff;
    box-shadow:0 8px 28px rgba(66,87,103,0.10);
}

/* Avatar centrato che fuoriesce dalla card del 50% in alto */

.km-directory-avatar-wrap{
    position:absolute!important;
    left:50%!important;
    top:0!important;
    transform:translate(-50%, -50%)!important;
    z-index:5!important;
}

.km-directory-avatar{
    position:relative!important;
    width:6rem!important;
    height:6rem!important;
    border-radius:9999px!important;
    border:4px solid #fff!important;
    box-shadow:0 8px 24px rgba(0,0,0,.15);
    overflow:hidden!important;
    display:flex!important;
    align-items:center;
    justify-content:center;
    background:#e2e8f0;
}

.km-directory-avatar img{
    width:100%!important;
    height:100%!important;
    object-fit:cover!important;
}

/* Spazio in alto per l'avatar che esce dalla card (metà avatar = 3rem + gap) */
.km-directory-body{
    padding:3.75rem 1rem .9rem 1rem!important;
    margin-top:0!important;
    flex:1!important;
    display:flex!important;
    flex-direction:column!important;
}

/* Ricerca "Chi può aiutarmi?" */
.kd-chips{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;}
.kd-chip{display:inline-flex;align-items:center;gap:.3rem;border:1px solid #e7e5e4;background:#fff;color:#44403c;border-radius:9999px;padding:.4rem .85rem;font-size:.8rem;font-weight:500;text-decoration:none;transition:background .15s,border-color .15s;}
.kd-chip:hover{background:#fafaf9;border-color:#d6d3d1;}
.kd-chip.is-on{background:#ecfdf5;border-color:#6ee7b7;color:#065f46;}
.kd-sort{display:inline-flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin-left:auto;font-size:.78rem;color:#78716c;}
.kd-note{border-radius:1rem;background:#fffbeb;border:1px solid #fde68a;color:#92400e;padding:.6rem 1rem;font-size:.85rem;}
.kd-board{border-radius:1.25rem;background:#fff;border:1px solid #e7e5e4;padding:.9rem 1.1rem;box-shadow:0 8px 24px rgba(66,87,103,.06);}
.kd-board-title{font-size:.8rem;font-weight:600;color:#57534e;margin:0 0 .4rem;}
.kd-board ul{margin:0;padding:0;list-style:none;display:grid;gap:.35rem;}
.kd-board a{color:#292524;font-size:.86rem;text-decoration:none;}
.kd-board a:hover strong{text-decoration:underline;}
.kd-board-type{display:inline-block;font-size:.68rem;font-weight:600;text-transform:uppercase;letter-spacing:.04em;border-radius:9999px;background:#f5f5f4;color:#57534e;padding:.1rem .5rem;margin-right:.35rem;}
.kd-board-by{color:#a8a29e;font-size:.8rem;}
.kd-affinity,.kd-avail{display:inline-block;margin-top:.35rem;border-radius:9999px;font-size:.68rem;font-weight:600;padding:.12rem .55rem;}
.kd-affinity{background:#ecfdf5;color:#047857;}
.kd-avail{background:#eff6ff;color:#1d4ed8;margin-left:.2rem;}

/* MOBILE */
@media(max-width:639px){

    .km-directory-avatar{
        width:5rem!important;
        height:5rem!important;
    }

    .km-directory-body{
        padding:3.25rem .75rem .75rem .75rem!important;
    }
}
</style>


<x-slot name="header">
    <div class="w-full rounded-[2rem] bg-[linear-gradient(135deg,#425767_0%,#4d6474_52%,#5b7d4b_100%)] p-6 text-white shadow-[0_22px_60px_rgba(66,87,103,0.22)]">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs uppercase tracking-[0.24em] text-white/70">K-Members</p>
                <h1 class="mt-2 font-serif text-2xl font-semibold sm:text-3xl">Kommunity business interna</h1>
            </div>
            <div class="shrink-0 rounded-full border border-white/15 bg-white/10 px-4 py-2 text-sm font-medium backdrop-blur">
                {{ $members->total() }} utenti attivi
            </div>
        </div>
    </div>
</x-slot>

@if(session('success'))
    <div x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 5000)"
         class="mx-2 mb-4 mt-2 flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm text-emerald-800 shadow-sm">
        {{ session('success') }}
    </div>
@endif

<div class="pb-12">
    <div class="w-full px-2 sm:px-3 lg:px-4" x-data="{ filtersOpen: window.innerWidth >= 768 }">

        <div class="mb-4 md:hidden">
            <button @click="filtersOpen = !filtersOpen"
                    class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-white px-5 py-2.5 text-sm font-medium text-stone-700 shadow-sm transition hover:bg-stone-50">
                <span x-text="filtersOpen ? 'Chiudi filtri' : 'Filtri'">Filtri</span>
            </button>
        </div>

        <div class="flex gap-5">

            <aside
    class="md:sticky md:top-6 md:self-start md:w-[260px] lg:w-[280px] shrink-0 space-y-4"
    x-show="filtersOpen || window.innerWidth >= 768"
    x-cloak
    style="min-width:0;"
>
                <div class="km-panel overflow-hidden p-0 shadow-[0_14px_34px_rgba(66,87,103,0.08)]">
                    <div class="border-b border-stone-200 bg-[color:var(--km-soft)] px-5 py-3.5">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-semibold text-stone-950">Professioni</h2>
                            @if($filters['profession'] ?? null)
                                <a href="{{ route('directory.index', array_filter(array_merge($filters, ['profession' => null]))) }}"
                                   class="text-xs text-stone-400 hover:text-stone-700">Azzera</a>
                            @endif
                        </div>
                    </div>

                    <div class="divide-y divide-stone-100 text-sm">
                        @foreach ($professions as $profession)
                            <a href="{{ route('directory.index', array_filter(array_merge($filters, ['profession' => $profession->id]))) }}"
                               class="block px-5 py-2.5 font-medium transition hover:bg-stone-50 {{ ($filters['profession'] ?? null) == $profession->id ? 'text-emerald-700 bg-emerald-50/60' : 'text-stone-700' }}">
                                {{ $profession->name }}
                            </a>
                        @endforeach
                    </div>
                </div>

                @php
                    $provinceOptions = $provinces->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'region_id' => $p->region_id])->values();
                    $cityOptions = $regions->flatMap(fn ($r) => $r->cities)
                        ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'province_id' => $c->province_id ?? null, 'region_id' => $c->region_id])
                        ->values();
                @endphp

                <div class="km-panel p-5 shadow-[0_14px_34px_rgba(66,87,103,0.08)]"
                     x-data="{
                         regionId: '{{ $filters['region'] ?? '' }}',
                         provinceId: '{{ $filters['province'] ?? '' }}',
                         provinces: @js($provinceOptions),
                         cities: @js($cityOptions),
                         get filteredProvinces() {
                             return this.regionId ? this.provinces.filter(p => p.region_id == this.regionId) : this.provinces;
                         },
                         get filteredCities() {
                             if (this.provinceId) return this.cities.filter(c => c.province_id == this.provinceId);
                             if (this.regionId) return this.cities.filter(c => c.region_id == this.regionId);
                             return this.cities;
                         }
                     }">
                    <h3 class="text-xs font-semibold uppercase tracking-[0.18em] text-stone-500">Filtri rapidi</h3>

                    <form method="GET" class="mt-3 space-y-3">
                        @if($filters['profession'] ?? null)
                            <input type="hidden" name="profession" value="{{ $filters['profession'] }}">
                        @endif

                        @foreach(['search','available','new','sort'] as $_hk)
                            @if($filters[$_hk] ?? null)
                                <input type="hidden" name="{{ $_hk }}" value="{{ $filters[$_hk] }}">
                            @endif
                        @endforeach

                        <div>
                            <label class="mb-1 block text-xs font-medium text-stone-500">Regione</label>
                            <select name="region" class="km-input text-sm" x-model="regionId" @change="provinceId=''">
                                <option value="">Tutte le regioni</option>
                                @foreach ($regions as $region)
                                    <option value="{{ $region->id }}" @selected(($filters['region'] ?? null) == $region->id)>
                                        {{ $region->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div x-show="filteredProvinces.length > 0" x-cloak>
                            <label class="mb-1 block text-xs font-medium text-stone-500">Provincia</label>
                            <select name="province" class="km-input text-sm" x-model="provinceId">
                                <option value="">Tutte le province</option>
                                <template x-for="p in filteredProvinces" :key="p.id">
                                    <option :value="p.id" x-text="p.name" :selected="provinceId == p.id"></option>
                                </template>
                            </select>
                        </div>

                        <div x-show="filteredCities.length > 0" x-cloak>
                            <label class="mb-1 block text-xs font-medium text-stone-500">Città</label>
                            <select name="city" class="km-input text-sm">
                                <option value="">Tutte le città</option>
                                <template x-for="c in filteredCities" :key="c.id">
                                    <option :value="c.id" x-text="c.name" :selected="c.id == {{ $filters['city'] ?? 0 }}"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-stone-500">Pianeta</label>
                            <select name="chapter" class="km-input text-sm">
                                <option value="">Tutti i Pianeti</option>
                                @foreach ($chapters as $chapter)
                                    <option value="{{ $chapter->id }}" @selected(($filters['chapter'] ?? null) == $chapter->id)>
                                        {{ $chapter->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <button type="submit" class="km-button-primary w-full py-2.5 text-sm">Applica filtri</button>

                        <a href="{{ route('directory.index') }}" class="block text-center text-xs text-stone-400 hover:text-stone-700">
                            Azzera tutti i filtri
                        </a>
                    </form>
                </div>

                <x-banner-placement key="directory_sidebar" />
            </aside>

            <section class="min-w-0 flex-1 space-y-4">

                <x-banner-placement key="directory_top" />

                <form method="GET" class="flex gap-2">
                    <input type="text" name="search"
                           value="{{ $filters['search'] ?? '' }}"
                           class="km-input flex-1 bg-white shadow-sm"
                           placeholder="{{ __('directory.search_placeholder') }}" aria-label="{{ __('directory.search_label') }}">

                    <button type="submit" class="km-button-primary px-5 shrink-0">Cerca</button>

                    @if(array_filter($filters))
                        <a href="{{ route('directory.index') }}" class="km-button-secondary px-4 shrink-0">×</a>
                    @endif

                    @foreach(['profession','region','province','city','chapter','available','new','sort'] as $fk)
                        @if($filters[$fk] ?? null)
                            <input type="hidden" name="{{ $fk }}" value="{{ $filters[$fk] }}">
                        @endif
                    @endforeach
                </form>

                @php
                    $toggleUrl = fn (string $key, $value) => route('directory.index', array_filter(array_merge($filters, [$key => ($filters[$key] ?? null) === $value ? null : $value])));
                @endphp
                <div class="kd-chips" role="group" aria-label="{{ __('directory.quick_filters') }}">
                    <a href="{{ $toggleUrl('available', '1') }}" class="kd-chip {{ ($filters['available'] ?? null) ? 'is-on' : '' }}" title="{{ __('directory.chip_available_help') }}">
                        🗓️ {{ __('directory.chip_available') }}
                    </a>
                    <a href="{{ $toggleUrl('new', '1') }}" class="kd-chip {{ ($filters['new'] ?? null) ? 'is-on' : '' }}" title="{{ __('directory.chip_new_help', ['days' => \App\Services\DirectorySearch::NEW_MEMBER_DAYS]) }}">
                        ✨ {{ __('directory.chip_new') }}
                    </a>
                    <span class="kd-sort">
                        <span>{{ __('directory.sort_label') }}</span>
                        <a href="{{ route('directory.index', array_filter(array_merge($filters, ['sort' => null]))) }}" class="kd-chip {{ ($filters['sort'] ?? null) ? '' : 'is-on' }}">{{ __('directory.sort_random') }}</a>
                        <a href="{{ route('directory.index', array_filter(array_merge($filters, ['sort' => 'affinity']))) }}" class="kd-chip {{ ($filters['sort'] ?? null) === 'affinity' ? 'is-on' : '' }}" title="{{ __('directory.sort_affinity_help') }}">💡 {{ __('directory.sort_affinity') }}</a>
                    </span>
                </div>

                @if ($terms && $partial)
                    <div class="kd-note">{{ __('directory.partial_results', ['words' => implode(', ', $terms)]) }}</div>
                @endif

                @if ($boardPosts->isNotEmpty())
                    <div class="kd-board">
                        <p class="kd-board-title">📌 {{ __('directory.board_matches') }}</p>
                        <ul>
                            @foreach ($boardPosts as $bp)
                                <li>
                                    <a href="{{ route('board.index') }}#annuncio-{{ $bp->id }}">
                                        <span class="kd-board-type">{{ $bp->type === 'offer' ? __('directory.board_offer') : __('directory.board_seek') }}</span>
                                        <strong>{{ $bp->title }}</strong>
                                        <span class="kd-board-by">— {{ $bp->user?->name }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,250px),1fr));gap:1rem;margin-top:1rem;">

                    @forelse ($members as $member)
                        @if ($member->user)
                            {{-- Scheda persona unica (stessa grafica di K-Match, Scopri ed evento) --}}
                            <x-person-card
                                :user="$member->user->setRelation('memberProfile', $member)"
                                :card="$cards[$member->user_id] ?? []"
                                :score="isset($affinity[$member->id]) && $affinity[$member->id] > 0 ? $affinity[$member->id] : null"
                                theme="light"
                                source="directory"
                                :contacts="true" />
                        @endif
                    @empty
                        <div class="km-panel p-8 col-span-full">
                            <h2 class="text-xl font-semibold text-stone-950">{{ __('directory.empty_title') }}</h2>
                            <p class="mt-2 text-sm text-stone-500">{{ __('directory.empty_text') }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @if ($boardOn && ($filters['search'] ?? null))
                                    <a href="{{ route('board.index', ['titolo' => __('directory.board_prefill', ['q' => \Illuminate\Support\Str::limit($filters['search'], 120, '')])]) }}#pubblica" class="km-button-primary inline-flex">
                                        📌 {{ __('directory.empty_board_cta') }}
                                    </a>
                                @endif
                                <a href="{{ route('directory.index') }}" class="km-button-secondary inline-flex">{{ __('directory.empty_reset') }}</a>
                            </div>
                            @if ($boardOn && ($filters['search'] ?? null))
                                <p class="mt-3 text-xs text-stone-400">{{ __('directory.empty_board_help') }}</p>
                            @endif
                        </div>
                    @endforelse
                </div>

                {{-- Barra info + selettore "per pagina" --}}
                <div class="km-panel flex flex-wrap items-center justify-between gap-3 px-4 py-2">
                    <span class="text-sm text-stone-500">
                        {{ $members->total() }} {{ $members->total() === 1 ? 'utente trovato' : 'utenti trovati' }}
                    </span>

                    <form method="GET" class="flex items-center gap-2">
                        {{-- Preserva tutti i filtri attivi --}}
                        @foreach(['search','profession','region','province','city','chapter','available','new','sort'] as $_fk)
                            @if($filters[$_fk] ?? null)
                                <input type="hidden" name="{{ $_fk }}" value="{{ $filters[$_fk] }}">
                            @endif
                        @endforeach

                        <label for="per_page_select" class="text-sm text-stone-500 whitespace-nowrap">Per pagina:</label>
                        <select id="per_page_select" name="per_page"
                                onchange="this.form.submit()"
                                class="km-input py-1 text-sm">
                            @foreach($perPageOptions as $_opt)
                                <option value="{{ $_opt }}" {{ $perPage === $_opt ? 'selected' : '' }}>{{ $_opt }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>

                <div class="km-panel p-4">
                    {{ $members->links() }}
                </div>

            </section>
        </div>
    </div>
</div>

</x-app-layout>
