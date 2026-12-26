<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A8 — Paksa HTTPS di produksi.
 *
 * - Redirect 301 untuk request GET/HEAD biasa.
 * - Tolak 403 JSON untuk request API/mutasi yang masih via HTTP.
 * - Nonaktif saat test atau bila FORCE_HTTPS=false.
 */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('app.force_https', false)) {
            return $next($request);
        }

        if ($request->secure()) {
            return $next($request);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect()->away('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
        }

        return response()->json([
            'error' => 'Koneksi aman (HTTPS) diperlukan untuk operasi ini.',
        ], 403);
    }
}
