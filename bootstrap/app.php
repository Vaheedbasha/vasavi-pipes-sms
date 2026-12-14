<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\SecurityHeaders;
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
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostinger terminates HTTPS at its proxy; trust it so URLs, cookies and redirects use https.
        $middleware->trustProxies(at: '*');

        // Guests are sent to the application's sign-in page; signed-in users are sent away from it.
        $middleware->redirectGuestsTo(fn () => route('sms.login'));
        $middleware->redirectUsersTo(fn () => route('sms.home'));
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->alias(['active' => EnsureActiveUser::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
