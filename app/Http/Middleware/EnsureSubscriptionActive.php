<?php

namespace App\Http\Middleware;

use App\Services\Activation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chi deve ancora attivare l'account va alla pagina dell'abbonamento, qualunque sezione apra. */
class EnsureSubscriptionActive
{
    public function __construct(private readonly Activation $activation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->activation->needed($request->user())) {
            return $next($request);
        }

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['message' => __('subscription.gate'), 'redirect' => route('subscriptions.index')], 403)
            : redirect()->route('subscriptions.index');
    }
}
