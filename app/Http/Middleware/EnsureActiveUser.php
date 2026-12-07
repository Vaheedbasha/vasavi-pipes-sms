<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in users of the new UI must be active and hold a role. A user holding an Admin-issued
 * temporary password can reach only the change-password screen (and sign out) until they replace it.
 */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->is_active && $user->role, 403, 'Your account is disabled.');

        if ($user->must_change_password
            && ! $request->routeIs('sms.password', 'sms.logout', 'sms.theme')
            && ! str_starts_with((string) $request->route()?->getName(), 'livewire.')) {
            return redirect()->route('sms.password');
        }

        return $next($request);
    }
}
