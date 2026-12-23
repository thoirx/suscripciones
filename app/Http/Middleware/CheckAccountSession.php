<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckAccountSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $authenticated = $request->user();
        $user = $authenticated?->fresh();
        if ($authenticated && (! $user || $user->status->restricted() || (int) $request->session()->get('auth_version', -1) !== $user->auth_version)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login')->with('status', __('account.session_ended'));
        }

        if ($user) {
            Auth::setUser($user);
        }

        return $next($request);
    }
}
