<?php

namespace App\Providers;

use App\Listeners\RecordAuthEvents;
use App\Models\User;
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

        Event::listen(Login::class, [RecordAuthEvents::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordAuthEvents::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordAuthEvents::class, 'handleFailed']);
    }
}
