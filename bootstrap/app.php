<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackUserActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        App\Providers\SkillServiceProvider::class,
        App\Providers\BroadcastServiceProvider::class,
    ])
    ->withEvents(discover: [
        __DIR__ . '/../app/Listeners',
    ])
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role'   => RoleMiddleware::class,
            'active' => EnsureUserIsActive::class,
        ]);

        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
        ]);

        $middleware->web(append: [
            TrackUserActivity::class,
            SecurityHeaders::class,
        ]);

        $middleware->api(append: [
            TrackUserActivity::class,
            SecurityHeaders::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'login',
            'logout',
        ]);

        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
