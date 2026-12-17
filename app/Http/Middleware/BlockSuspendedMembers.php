<?php

namespace App\Http\Middleware;

use App\Enums\MemberProfileStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un membro sospeso dall'admin non deve più usare il sito: viene disconnesso
 * e riportato al login con un messaggio. Gli admin non vengono mai bloccati.
 */
class BlockSuspendedMembers
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $status = $user->memberProfile?->status;

        if ($status !== MemberProfileStatus::Suspended || $user->hasAnyRole(['super-admin', 'admin-community'])) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('auth.account_suspended')], 403);
        }

        return redirect()->route('login')->with('error', __('auth.account_suspended'));
    }
}
