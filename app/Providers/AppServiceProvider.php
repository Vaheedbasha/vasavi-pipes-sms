<?php

namespace App\Providers;

use App\Listeners\RecordAuthEvents;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Event::listen(Login::class, [RecordAuthEvents::class, 'handleLogin']);
        Event::listen(Logout::class, [RecordAuthEvents::class, 'handleLogout']);
        Event::listen(Failed::class, [RecordAuthEvents::class, 'handleFailed']);
    }
}
