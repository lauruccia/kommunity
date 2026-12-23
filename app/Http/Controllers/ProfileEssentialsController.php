<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\MembershipApplication;
use App\Models\Profession;
use App\Models\ProfileSuggestion;
use App\Services\KMatch\QuickSetup;
use App\Services\PlanetMembership;
use App\Services\ProfileEssentials;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pagina breve per chi non ha ancora completato il profilo: professione e città
 * (più il telefono, se manca). Il modulo lungo resta in /profile.
 */
class ProfileEssentialsController extends Controller
{
    private const CITY_RESULTS = 20;

    public function edit(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $profile = $user->memberProfile()->with(['professions', 'city.province'])->firstOrFail();
        if ($profile->onboarding_completed) {
            return redirect()->route('profile.edit');
        }

        // Professione scritta a mano nella candidatura: la mostriamo come aiuto nella scelta.
        $declared = $profile->profession_other
            ?: MembershipApplication::query()->where('created_user_id', $user->id)->value('profession');

        return view('profile.essentials', [
            'user'        => $user,
            'profile'     => $profile,
            'missing'     => ProfileEssentials::missing($profile),
            'declared'    => $declared,
            'professions' => Profession::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Profession $p) => ['id' => $p->id, 'label' => $p->name])->all(),
            'cityLabel'   => $this->cityLabel(old('city_id') ? City::query()->with('province')->find(old('city_id')) : $profile->city),
        ]);
    }

    /** Suggerimenti per il campo città (JSON). */
    public function cities(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $term = addcslashes(trim($data['q']), '%_\\');

        $cities = City::query()->with('province')
            ->where('name', 'like', '%' . $term . '%')
            // Prima le città che iniziano con il testo scritto, e tra queste le più corte ("Roma" prima di "Romano").
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$term . '%'])
            ->orderByRaw('LENGTH(name)')
            ->orderBy('name')
            ->limit(self::CITY_RESULTS)
            ->get();

        return response()->json($cities->map(fn (City $c) => ['id' => $c->id, 'label' => $this->cityLabel($c)])->values());
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->memberProfile()->with('professions')->firstOrFail();
        if ($profile->onboarding_completed) {
            return redirect()->route('profile.edit');
        }

        $data = $request->validate([
            'profession_id'    => ['required', 'integer', Rule::exists('professions', 'id')->where('is_active', true)],
            'profession_other' => ['nullable', 'string', 'max:255'],
            'city_id'          => ['required', 'integer', 'exists:cities,id'],
            'phone'            => [blank($profile->phone) ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{6,30}$/'],
        ], [
            'profession_id.*'   => __('profile_essentials.error_profession'),
            'city_id.*'         => __('profile_essentials.error_city'),
            'phone.*'           => __('profile_essentials.error_phone'),
        ]);

        $city = City::query()->findOrFail($data['city_id']);
        $other = trim((string) ($data['profession_other'] ?? ''));
        $previousProfessionId = $profile->profession_id;

        // Come nel modulo lungo: update diretto, così un Pianeta al completo per
        // quella professione non blocca il salvataggio (ci pensa reviewProfession).
        $user->memberProfile()->update([
            'profession_id'        => $data['profession_id'],
            'profession_other'     => $other !== '' ? $other : $profile->profession_other,
            'city_id'              => $city->id,
            'region_id'            => $city->region_id,
            'phone'                => filled($data['phone'] ?? null) ? $data['phone'] : $profile->phone,
            'onboarding_completed' => true,
            'status'               => in_array($profile->status?->value, ['active', 'suspended'], true)
                ? $profile->status->value
                : 'pending_approval',
        ]);

        $profile = $user->memberProfile()->with(['profession', 'city'])->first();
        $profile->professions()->syncWithoutDetaching(Profession::expandWithAncestors([$data['profession_id']]));
        if ((int) $profile->profession_id !== (int) $previousProfessionId) {
            app(PlanetMembership::class)->reviewProfession($profile);
        }

        $user->memberOnepage()->update([
            'hero_subtitle' => $profile->profession->name . ' · ' . $profile->city->name,
        ]);

        // Professione non in elenco: arriva all'admin tra i suggerimenti, una volta sola.
        if ($other !== '') {
            ProfileSuggestion::query()->firstOrCreate(
                ['user_id' => $user->id, 'type' => 'profession', 'value' => $other],
                ['status' => 'pending'],
            );
        }

        // "K-Match in un minuto": poi si torna comunque alla sezione che stava aprendo
        if (app(QuickSetup::class)->toAsk($user->setRelation('memberProfile', $profile)) !== []) {
            return redirect()->route('kmatch.quick-setup')->with('success', __('profile_essentials.saved'));
        }

        // Torna alla sezione che stava aprendo, altrimenti alla dashboard.
        return redirect()->intended(route('dashboard'))->with('success', __('profile_essentials.saved'));
    }

    private function cityLabel(?City $city): ?string
    {
        if (! $city) {
            return null;
        }
        // cities ha anche una vecchia colonna di testo "province", che copre la relazione.
        $related = $city->getRelationValue('province');
        $province = $related?->code ?: ($related?->name ?: $city->getAttributes()['province'] ?? null);

        return $city->name . ($province ? ' (' . $province . ')' : '');
    }
}
