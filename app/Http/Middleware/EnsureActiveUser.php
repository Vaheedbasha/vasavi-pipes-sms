<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Signed-in users of the new UI must be active and hold a role; a temporary password confines them to the profile page. */
class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->is_active && $user->role, 403, 'Your account is disabled.');

        if ($user->must_change_password) {
            return redirect('/admin/profile'); // Replaced by the new profile screen in Milestone 1.
        }

        return $next($request);
    }
}
