<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailPreferences;
use App\Services\KMatch\KMatchService;
use App\Services\KMatch\MemberNetwork;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmailPreferencesController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user()->load('memberProfile');

        return view('profile.notifications', [
            'user'          => $user,
            'categories'    => EmailPreferences::CATEGORIES,
            'profile'       => $user->memberProfile,
            'kmatchEnabled' => KMatchService::enabled(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email'           => ['nullable', 'array'],
            'email.*'         => ['boolean'],
            'match_enabled'   => ['nullable', 'boolean'],
            'match_frequency' => ['nullable', Rule::in(array_keys(KMatchService::FREQUENCY_DAYS))],
            'match_scope'     => ['nullable', Rule::in(['planet', 'region', 'italy'])],
            'match_per_week'  => ['nullable', 'integer', 'between:1,' . KMatchService::MAX_PER_WEEK],
            'match_paused_until' => ['nullable', 'date', 'after_or_equal:today'],
            'messages_instant' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        // Ogni checkbox ha un campo nascosto "0": aggiorno solo le categorie mostrate nel form
        // (quelle di funzioni spente non compaiono e restano come sono).
        $values = [];
        foreach (EmailPreferences::CATEGORIES as $category) {
            if (array_key_exists($category, $data['email'] ?? [])) {
                $values[$category] = (bool) $data['email'][$category];
            }
        }
        if ($request->has('messages_instant')) {
            $values[EmailPreferences::MESSAGES_INSTANT] = $request->boolean('messages_instant');
        }
        EmailPreferences::update($user, $values);

        if ($user->memberProfile && $request->has('match_frequency')) {
            $user->memberProfile->update([
                'match_enabled'   => $request->boolean('match_enabled'),
                'match_frequency' => $data['match_frequency'] ?? 'weekly',
                'match_scope'     => $data['match_scope'] ?? 'italy',
                'match_per_week'  => (int) ($data['match_per_week'] ?? 1),
                'match_paused_until' => $data['match_paused_until'] ?? null,
            ] + ($request->has('match_tables') ? ['match_tables' => $request->boolean('match_tables')] : [])
              + (MemberNetwork::bridgeChoiceOn() && $request->has('match_bridge') ? ['match_bridge' => $request->boolean('match_bridge')] : []));
        }

        return back()->with('success', __('email_prefs.saved'));
    }

    /** Link firmato dalle email: conferma (GET) senza login. */
    public function confirmUnsubscribe(Request $request, User $user, string $category): View
    {
        abort_unless(in_array($category, EmailPreferences::CATEGORIES, true), 404);

        return view('email.unsubscribe', [
            'user'      => $user,
            'category'  => $category,
            'done'      => false,
            'actionUrl' => $request->fullUrl(),
        ]);
    }

    /** Disiscrizione effettiva (POST, stesso link firmato): evita che i filtri antispam disiscrivano cliccando. */
    public function unsubscribe(Request $request, User $user, string $category): View
    {
        abort_unless(in_array($category, EmailPreferences::CATEGORIES, true), 404);

        EmailPreferences::update($user, [$category => false]);

        return view('email.unsubscribe', [
            'user'      => $user,
            'category'  => $category,
            'done'      => true,
            'actionUrl' => null,
        ]);
    }
}
