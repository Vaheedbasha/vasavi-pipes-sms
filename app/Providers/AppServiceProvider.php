<?php

namespace App\Providers;

use App\Listeners\RecordAuthEvents;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('admin-only', fn (User $user): bool => $user->isAdmin());

        // One gate per permission key ("inward.post", "reports.view", "money.view", ...) for routes, menus and views.
        foreach (Permissions::all() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        // Registered here only; automatic discovery is off (bootstrap/app.php), or each event would be recorded twice.
        Event::listen(Login::class, [RecordAuthEvents::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordAuthEvents::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordAuthEvents::class, 'handleFailed']);
    }
}
