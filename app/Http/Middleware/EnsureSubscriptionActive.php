<?php

namespace App\Http\Middleware;

use App\Services\Activation;
use App\Support\PlanAbilities;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chi deve ancora attivare l'account va all'abbonamento. Chi è attivo apre solo le sezioni incluse nel suo piano. */
class EnsureSubscriptionActive
{
    public function __construct(private readonly Activation $activation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->activation->needed($request->user())) {
            return $this->inPlan($request, $next);
        }

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['message' => __('subscription.gate'), 'redirect' => route('subscriptions.index')], 403)
            : redirect()->route('subscriptions.index');
    }

    /** Abbonamento attivo: passa se il piano include la sezione aperta. */
    private function inPlan(Request $request, Closure $next): Response
    {
        $ability = PlanAbilities::blockedByPath($request->user(), '/' . $request->path());
        if (! $ability) {
            return $next($request);
        }

        $message = __('subscription.not_in_plan', ['ability' => PlanAbilities::labels()[$ability]]);

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['message' => $message], 403)
            : redirect()->route('dashboard')->with('error', $message);
    }
}
