<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Models\MemberProfile;
use App\Models\Profession;
use App\Models\Province;
use App\Models\Region;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use App\Services\DirectorySearch;
use App\Services\Features;
use Illuminate\Support\Facades\Schema;

class DirectoryController extends Controller
{
    /**
     * Ogni quanti minuti cambia l'ordine casuale di chi guarda. Il seme sta in
     * sessione e si rinnova solo aprendo la prima pagina: chi sta sfogliando le
     * pagine successive non vede persone ripetute o saltate.
     */
    private const RANDOM_SEED_TTL_MINUTES = 60;

    public function __invoke(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        // ── Gate abbonamento ─────────────────────────────────────────────────
        // La directory è accessibile solo ai membri con abbonamento attivo.
        // Se nessun piano è configurato (piattaforma in fase di setup), si
        // lascia passare tutti per non bloccare il lancio operativo.
        $user = $request->user();

        // In attesa di entrare in un Pianeta (o non accettato): l'elenco membri non è ancora per lui
        if (app(\App\Services\PlanetMembership::class)->isLeftOut($user)) {
            return redirect()->route('dashboard')->with('error', __('planet_admin.left_out'));
        }

        $subscriptionPlansExist = \App\Models\SubscriptionPlan::query()->where('is_active', true)->exists();

        if ($subscriptionPlansExist && ! $user->hasDirectoryAccess()) {
            return view('directory.no-subscription');
        }

        $filters = $request->only([
            'search', 'profession', 'region', 'province', 'city', 'chapter', 'available', 'new', 'sort',
        ]);
        $filters['search'] = trim((string) ($filters['search'] ?? '')) ?: null;
        $filters['available'] = $request->boolean('available') ? '1' : null;
        $filters['new'] = $request->boolean('new') ? '1' : null;
        // Senza ordinamento scelto l'elenco è in ordine casuale (non è un'opzione visibile).
        $filters['sort'] = match ($filters['sort'] ?? null) {
            'affinity' => 'affinity',
            'az', 'name' => 'az', // "name": link salvati prima del select
            'za' => 'za',
            default => null,
        };
        $byName = in_array($filters['sort'], ['az', 'za'], true);

        // Ricerca "Chi può aiutarmi?": parole significative, ognuna deve comparire
        // in almeno un campo (nome, azienda, descrizione, servizi, competenze,
        // obiettivi, professione, categoria o un annuncio aperto in bacheca).
        $terms = DirectorySearch::terms($filters['search']);
        $boardOn = Features::enabled('opportunity_board') && Schema::hasTable('opportunity_posts');

        $allowedPerPage = [40, 80, 120, 160];
        $perPage = in_array((int) $request->input('per_page'), $allowedPerPage)
            ? (int) $request->input('per_page')
            : 40;

        // Pianeta attivo dell'utente: la directory mostra solo i membri dello stesso Pianeta.
        // Usa chapter_members (non active_chapter_id) così anche chi ha più Pianeti
        // compare in tutti quelli di cui fa parte.
        $activePlanetId = $user->memberProfile?->active_chapter_id;

        // Membri dell'elenco (id del profilo => nome), da mettere in ordine qui:
        // per cognome, oppure casuale con un seme. Così l'ordine resta identico
        // da una pagina all'altra (e si evita ORDER BY RAND()).
        $names = MemberProfile::query()
            ->join('users', 'users.id', '=', 'member_profiles.user_id')
            ->where('member_profiles.is_active', true)
            ->where('member_profiles.is_visible_in_directory', true)
            ->when($activePlanetId, fn ($q) =>
                $q->whereExists(fn ($sub) => $sub
                    ->from('chapter_members')
                    ->whereColumn('chapter_members.user_id', 'member_profiles.user_id')
                    ->where('chapter_members.chapter_id', $activePlanetId)
                    ->where('chapter_members.status', 'active')
                )
            )
            ->pluck('users.name', 'member_profiles.id')
            ->all();

        $orderedIds = $byName
            ? DirectorySearch::sortBySurname($names, $filters['sort'] === 'za')
            : $this->shuffleIds(array_keys($names), $this->randomSeed($request));

        // Ordinamento "Più affini a me": punteggio K-Match tra me e ogni membro del Pianeta.
        $affinityDetails = $filters['sort'] === 'affinity'
            ? DirectorySearch::affinityDetails($user->id, $orderedIds)
            : null;
        $affinityOrder = $affinityDetails === null
            ? null
            : array_map(fn (array $d) => $d['score'], $affinityDetails);

        $build = fn (bool $anyTerm) => MemberProfile::query()
            ->join('users', 'users.id', '=', 'member_profiles.user_id')
            ->select('member_profiles.*')
            ->with(['user.memberOnepage', 'professions', 'categories', 'city.province.region', 'region', 'chapter'])
            ->withExists(['availabilitySlots as has_availability' => fn ($q) => $q->where('is_active', true)])
            ->where('is_active', true)
            ->where('is_visible_in_directory', true)
            // ── Scope Pianeta: mostra solo i membri del Pianeta attivo ────────
            ->when($activePlanetId, fn (Builder $q) =>
                $q->whereExists(fn ($sub) => $sub
                    ->from('chapter_members')
                    ->whereColumn('chapter_members.user_id', 'member_profiles.user_id')
                    ->where('chapter_members.chapter_id', $activePlanetId)
                    ->where('chapter_members.status', 'active')
                )
            )
            ->when($terms, fn (Builder $q) => DirectorySearch::apply($q, $terms, $boardOn, $activePlanetId, $anyTerm))
            ->when($filters['available'], fn (Builder $q) =>
                $q->whereHas('availabilitySlots', fn (Builder $inner) => $inner->where('is_active', true))
            )
            // Nuovi membri: entrati nel Pianeta negli ultimi 7 giorni
            // (se manca la data di ingresso, conta la data di registrazione).
            ->when($filters['new'], fn (Builder $q) => $q->where(function (Builder $inner) use ($activePlanetId): void {
                $since = now()->subDays(DirectorySearch::NEW_MEMBER_DAYS);
                $inner->whereExists(fn ($sub) => $sub
                    ->from('chapter_members')
                    ->whereColumn('chapter_members.user_id', 'member_profiles.user_id')
                    ->when($activePlanetId, fn ($w) => $w->where('chapter_members.chapter_id', $activePlanetId))
                    ->where('chapter_members.status', 'active')
                    ->where('chapter_members.joined_at', '>=', $since))
                    ->orWhere(fn (Builder $w) => $w->where('users.created_at', '>=', $since)
                        ->whereNotExists(fn ($sub) => $sub
                            ->from('chapter_members')
                            ->whereColumn('chapter_members.user_id', 'member_profiles.user_id')
                            ->when($activePlanetId, fn ($x) => $x->where('chapter_members.chapter_id', $activePlanetId))
                            ->whereNotNull('chapter_members.joined_at')));
            }))
            ->when($filters['profession'] ?? null, fn (Builder $q, string $prof) =>
                $q->whereHas('professions', fn (Builder $inner) => $inner->where('professions.id', $prof))
            )
            ->when($filters['region'] ?? null, fn (Builder $q, string $region) =>
                $q->where('region_id', $region)
            )
            ->when($filters['province'] ?? null, fn (Builder $q, string $province) =>
                $q->whereHas('city', fn (Builder $inner) => $inner->where('province_id', $province))
            )
            ->when($filters['city'] ?? null, fn (Builder $q, string $city) =>
                $q->where('city_id', $city)
            )
            ->when($filters['chapter'] ?? null, fn (Builder $q, string $chapter) =>
                $q->where('active_chapter_id', $chapter)
            )
            ->tap(fn (Builder $q) => $this->orderByIds($q, $affinityOrder !== null ? array_keys($affinityOrder) : $orderedIds))
            // Chi non è nell'elenco ordinato (appena entrato) ha comunque un posto fisso.
            ->orderBy('member_profiles.id')
            ->paginate($perPage)
            ->withQueryString();

        $members = $build(false);

        // Albero per filtro localita: Regione → Provincia → Città
        $regions = Region::query()
            ->with(['cities' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get();

        // Aggiungiamo le province solo se la tabella esiste
        $provinces = collect();
        try {
            $provinces = Province::query()
                ->when($filters['region'] ?? null, fn ($q, $region) => $q->where('region_id', $region))
                ->with(['cities' => fn ($q) => $q->orderBy('name')])
                ->orderBy('name')
                ->get();
        } catch (\Throwable) {
            // Tabella province non ancora migrata
        }

        // Solo le professioni con almeno un membro visibile in directory
        // (stesso scope del Pianeta attivo applicato all'elenco membri).
        $professions = Profession::query()
            ->where('is_active', true)
            ->whereHas('memberProfiles', function (Builder $q) use ($activePlanetId): void {
                $q->where('member_profiles.is_active', true)
                    ->where('member_profiles.is_visible_in_directory', true)
                    ->when($activePlanetId, fn (Builder $inner) =>
                        $inner->whereExists(fn ($sub) => $sub
                            ->from('chapter_members')
                            ->whereColumn('chapter_members.user_id', 'member_profiles.user_id')
                            ->where('chapter_members.chapter_id', $activePlanetId)
                            ->where('chapter_members.status', 'active')
                        )
                    );
            })
            ->orderBy('name')
            ->get();

        // Ricerca senza risultati con tutte le parole: riprova con almeno una.
        $partial = false;
        if ($members->total() === 0 && count($terms) > 1) {
            $members = $build(true);
            $partial = $members->total() > 0;
        }

        // Annunci aperti della bacheca del Pianeta che rispondono alla ricerca.
        $boardPosts = ($boardOn && $terms && $activePlanetId)
            ? DirectorySearch::boardPosts($terms, $activePlanetId)
            : collect();

        return view('directory.index', [
            'members'        => $members,
            'terms'          => $terms,
            'partial'        => $partial,
            'boardOn'        => $boardOn,
            'boardPosts'     => $boardPosts,
            'affinity'       => $affinityOrder ?? [],
            'affinityDetails'=> $affinityDetails ?? [],
            'professions'    => $professions,
            'regions'        => $regions,
            'provinces'      => $provinces,
            'chapters'       => Chapter::query()->where('is_active', true)->orderBy('name')->get(),
            'filters'        => $filters,
            'perPage'        => $perPage,
            'perPageOptions' => $allowedPerPage,
        ]);
    }

    /** Seme dell'ordine casuale di chi guarda: si rinnova solo dalla prima pagina. */
    private function randomSeed(Request $request): string
    {
        $saved = $request->session()->get('directory.random');
        $expired = ! is_array($saved)
            || ($saved['at'] ?? 0) < now()->subMinutes(self::RANDOM_SEED_TTL_MINUTES)->getTimestamp();

        if (! isset($saved['seed']) || ($expired && (int) $request->input('page', 1) <= 1)) {
            $saved = ['seed' => bin2hex(random_bytes(8)), 'at' => now()->getTimestamp()];
            $request->session()->put('directory.random', $saved);
        }

        return $saved['seed'];
    }

    /**
     * Mescola gli ID in modo ripetibile: stesso seme, stesso ordine. Chi entra o
     * esce dall'elenco non cambia la posizione relativa degli altri.
     *
     * @param  array<int,int>  $ids
     * @return array<int,int>
     */
    private function shuffleIds(array $ids, string $seed): array
    {
        $keys = [];
        foreach ($ids as $id) {
            $keys[(int) $id] = md5($seed . '.' . $id);
        }
        asort($keys, SORT_STRING);

        return array_keys($keys);
    }

    /** Ordina i risultati secondo l'elenco di ID (FIELD su MySQL/MariaDB, CASE su SQLite). */
    private function orderByIds(Builder $q, array $ids): void
    {
        $ids = array_values(array_map('intval', $ids));
        if ($ids === []) {
            return;
        }

        $driver = config('database.connections.' . config('database.default') . '.driver');
        if ($driver === 'sqlite') {
            $cases = collect($ids)
                ->map(fn ($id, $i) => 'WHEN member_profiles.id = ' . $id . ' THEN ' . $i)
                ->implode(' ');
            $q->orderByRaw('CASE ' . $cases . ' ELSE 99999 END');
        } else {
            $q->orderByRaw('FIELD(member_profiles.id, ' . implode(',', $ids) . ') = 0, FIELD(member_profiles.id, ' . implode(',', $ids) . ')');
        }
    }
}
