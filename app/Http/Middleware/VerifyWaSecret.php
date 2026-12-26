<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifikasi header X-WA-Secret dari sidecar.
 *
 * Mendukung rotasi secret: WA_SECRET (aktif) dan WA_SECRET_PREVIOUS (masa transisi).
 * Perbandingan memakai hash_equals (timing-safe).
 */
class VerifyWaSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = (array) config('services.wa_sidecar.allowed_ips', []);
        if ($allowed !== [] && ! in_array($request->ip(), $allowed, true)) {
            return response()->json(['error' => 'Sidecar tidak terdaftar'], 403);
        }
        $provided = (string) $request->header('X-WA-Secret', '');

        if ($provided === '' || ! self::isValid($provided)) {
            return response()->json(['error' => 'Tidak terautentikasi'], 401);
        }

        return $next($request);
    }

    public static function isValid(string $provided): bool
    {
        $secrets = array_filter([
            (string) config('services.wa_sidecar.secret'),
            (string) config('services.wa_sidecar.previous_secret'),
        ]);

        if ($secrets === []) {
            return false;
        }

        foreach ($secrets as $secret) {
            if (hash_equals($secret, $provided)) {
                return true;
            }
        }

        return false;
    }
}
