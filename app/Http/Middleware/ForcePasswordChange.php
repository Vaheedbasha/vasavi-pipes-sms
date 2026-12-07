<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A user holding an admin-issued temporary password can only reach the profile page (and sign out) until they change it. */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->must_change_password) {
            return $next($request);
        }

        $panel = Filament::getCurrentPanel();
        $profile = $panel?->getProfileUrl();
        $name = (string) $request->route()?->getName();

        if ($request->routeIs('filament.admin.auth.profile', 'filament.admin.auth.logout') || str_starts_with($name, 'livewire.')) {
            return $next($request);
        }

        return redirect()->to($profile ?? url('/admin/profile'));
    }
}
