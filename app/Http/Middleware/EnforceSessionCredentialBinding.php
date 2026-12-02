<?php

namespace App\Http\Middleware;

use App\Services\Auth\SessionCredentialBinding;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class EnforceSessionCredentialBinding
{
    public function handle(Request $request, Closure $next)
    {
        // Stateless public probes deliberately omit StartSession.
        if (! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');

        // Persisted authenticated sessions must have been bound at login.
        // Remember-cookie authentication binds through the Login event.
        if ($request->session()->has($guard->getName())) {
            $user = $guard->user();
            if ($user && ! SessionCredentialBinding::matches($request->session(), $user)) {
                // Do not rotate the shared remember token on stale-device rejection.
                $guard->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson()
                    ? response()->json(['message' => __('Unauthenticated.')], 401)
                    : redirect()->route('login');
            }
        }

        return $next($request);
    }
}
