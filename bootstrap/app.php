<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackUserActivity;
use App\Http\Middleware\VerifyWaSecret;
use App\Providers\AppServiceProvider;
use App\Providers\BroadcastServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\SkillServiceProvider;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        AppServiceProvider::class,
        SkillServiceProvider::class,
        BroadcastServiceProvider::class,
        HorizonServiceProvider::class,
    ])
    ->withEvents(discover: [
        __DIR__.'/../app/Listeners',
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'wa.secret' => VerifyWaSecret::class,
        ]);

        $middleware->append(ForceHttps::class);
        $middleware->prepend(RequestId::class);

        $middleware->api(prepend: [
            EncryptCookies::class,
            StartSession::class,
        ]);

        $middleware->web(append: [
            TrackUserActivity::class,
            SecurityHeaders::class,
        ]);

        $middleware->api(append: [
            ValidateCsrfToken::class,
            TrackUserActivity::class,
            SecurityHeaders::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/wa/*',
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
