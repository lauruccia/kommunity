<?php

namespace App\Http\Middleware;

use App\Services\ProfileEssentials;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboardingComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $profile = $user->memberProfile()->first();

            if (! $profile || ! $profile->onboarding_completed) {
                // Le chiamate AJAX/fetch (Alpine.js, fetch API) ricevono JSON,
                // non un redirect HTML che causerebbe errori silenziosi lato JS.
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'message' => __('profile_essentials.gate_json'),
                        'redirect' => route('profile.essentials'),
                    ], 403);
                }

                // guest(): dopo il salvataggio si torna alla sezione che si stava aprendo.
                return redirect()->guest(route('profile.essentials'))
                    ->with('warning', __('profile_essentials.gate', [
                        'fields' => ProfileEssentials::sentence(ProfileEssentials::missing($profile) ?: ProfileEssentials::FIELDS),
                    ]));
            }
        }

        return $next($request);
    }
}
