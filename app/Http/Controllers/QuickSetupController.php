<?php

namespace App\Http\Controllers;

use App\Services\KMatch\PickerOptions;
use App\Services\KMatch\QuickSetup;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "K-Match in un minuto": tre domande rapide, solo per ciò che manca nel profilo. */
class QuickSetupController extends Controller
{
    private const MAX_CHOICES = 10;

    private const MAX_HOURS = 3;

    private const SUGGESTED = 12;

    public function __construct(private readonly QuickSetup $setup) {}

    public function edit(Request $request): View|RedirectResponse
    {
        abort_unless(QuickSetup::enabled(), 404);
        $profile = $request->user()->memberProfile()->firstOrFail();
        $missing = $this->setup->missing($profile);
        if ($missing === []) {
            return redirect()->route('dashboard')->with('success', __('quick_setup.nothing_missing'));
        }

        $lists = array_filter([
            QuickSetup::PROFESSIONS => in_array(QuickSetup::PROFESSIONS, $missing, true) ? PickerOptions::professions($profile->id) : null,
            QuickSetup::CLIENTS     => in_array(QuickSetup::CLIENTS, $missing, true) ? PickerOptions::clients($profile->id) : null,
        ]);

        return view('kmatch.quick_setup', [
            'missing'   => $missing,
            'lists'     => $lists,
            'max'       => self::MAX_CHOICES,
            'maxHours'  => self::MAX_HOURS,
            'suggested' => self::SUGGESTED,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(QuickSetup::enabled(), 404);
        $profile = $request->user()->memberProfile()->firstOrFail();

        if ($request->input('action') === 'later') {
            $this->setup->snooze($profile);

            return redirect()->intended(route('dashboard'))->with('success', __('quick_setup.snoozed'));
        }

        $tooMany = __('kmatch_network.intro_too_many', ['max' => self::MAX_CHOICES]);
        $data = $request->validate([
            'professions'   => ['nullable', 'array', 'max:' . self::MAX_CHOICES],
            'professions.*' => ['integer', 'distinct', Rule::exists('professions', 'id')->where('is_active', true)],
            'clients'       => ['nullable', 'array', 'max:' . self::MAX_CHOICES],
            'clients.*'     => ['integer', 'distinct', Rule::exists('company_interest_types', 'id')->where('is_active', true)],
            'days'          => ['nullable', 'required_with:hours', 'array', 'max:7'],
            'days.*'        => ['integer', 'distinct', 'between:1,7'],
            'hours'         => ['nullable', 'required_with:days', 'array', 'max:' . self::MAX_HOURS],
            'hours.*'       => ['distinct', Rule::in(QuickSetup::HOURS)],
            'meeting_mode'  => ['nullable', Rule::in(['online', 'in_person'])],
            'location'      => ['nullable', 'string', 'max:255'],
        ], [
            'professions.max'     => $tooMany,
            'clients.max'         => $tooMany,
            'days.required_with'  => __('quick_setup.error_times'),
            'hours.required_with' => __('quick_setup.error_times'),
            'hours.max'           => __('quick_setup.error_hours', ['max' => self::MAX_HOURS]),
        ]);

        if (empty($data['professions']) && empty($data['clients']) && empty($data['days'])) {
            return back()->withErrors(['empty' => __('quick_setup.error_empty')]);
        }
        $this->setup->save($profile, $data);

        return redirect()->intended(route('dashboard'))->with('success', __('quick_setup.saved'));
    }
}
