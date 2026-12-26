<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // AI Services moved to Node.js (wa-sidecar) for ultra-fast performance.
        // Laravel now acts as an asynchronous logging and auditing service.
    }

    public function boot(): void
    {
        // Set locale Carbon ke Indonesia
        Carbon::setLocale('id');

        // Rate Limiter khusus untuk request AI yang berat
        RateLimiter::for('ai-expensive-calls', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Rate Limiter terkonfigurasi (config/services.php -> rate_limit)
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute((int) config('services.rate_limit.login', 10))->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute((int) config('services.rate_limit.api', 120))
                ->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('wa-send', function (Request $request) {
            return Limit::perMinute((int) config('services.rate_limit.wa_send', 30))
                ->by($request->user()?->id ?: $request->ip());
        });

        // Optimasi Database Global
        if (config('app.env') === 'production') {
            DB::connection()->disableQueryLog();
        }

        // Log slow queries di development
        if (config('app.debug')) {
            DB::listen(function ($query) {
                if ($query->time > 500) {
                    Log::warning('Slow query detected', [
                        'sql'      => $query->sql,
                        'bindings' => $query->bindings,
                        'time'     => $query->time . 'ms',
                    ]);
                }
            });
        }
    }
}
