<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostinger terminates HTTPS at its proxy; trust it so URLs, cookies and redirects use https.
        $middleware->trustProxies(at: '*');

        // New TallStackUI app (/app): guests go to the sign-in page (Filament's until Milestone 1 builds ours).
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->alias(['active' => \App\Http\Middleware\EnsureActiveUser::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
