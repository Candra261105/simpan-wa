<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Service untuk caching data monitoring yang expensive.
 * Mengurangi load database dengan caching hasil query kompleks.
 */
class MonitoringCacheService
{
    private const CACHE_TTL = 300; // 5 menit
    private const CACHE_PREFIX = 'monitoring:';

    /**
     * Get atau rebuild monitoring stats dengan cache.
     */
    public function getStats(int $year, ?int $month, ?string $wilayah, callable $builder): array
    {
        $cacheKey = $this->buildCacheKey('stats', $year, $month, $wilayah);
        
        return Cache::remember($cacheKey, self::CACHE_TTL, $builder);
    }

    /**
     * Get atau rebuild overview dengan cache.
     */
    public function getOverview(int $year, ?int $month, ?string $wilayah, callable $builder): array
    {
        $cacheKey = $this->buildCacheKey('overview', $year, $month, $wilayah);
        
        return Cache::remember($cacheKey, self::CACHE_TTL, $builder);
    }

    /**
     * Get atau rebuild units data dengan cache.
     */
    public function getUnits(int $year, ?int $month, ?string $wilayah, callable $builder): array
    {
        $cacheKey = $this->buildCacheKey('units', $year, $month, $wilayah);
        
        return Cache::remember($cacheKey, self::CACHE_TTL, $builder);
    }

    /**
     * Invalidate cache untuk wilayah tertentu.
     */
    public function forgetWilayah(?string $wilayah = null): void
    {
        if ($wilayah) {
            $pattern = self::CACHE_PREFIX . '*:' . $this->sanitizeWilayah($wilayah) . ':*';
        } else {
            $pattern = self::CACHE_PREFIX . '*';
        }
        
        // Laravel cache doesn't support wildcard delete by default
        // So we track keys and delete them manually
        $keys = $this->getCacheKeys();
        
        foreach ($keys as $key) {
            if ($wilayah && str_contains($key, $this->sanitizeWilayah($wilayah))) {
                Cache::forget($key);
            } elseif (!$wilayah) {
                Cache::forget($key);
            }
        }
    }

    /**
     * Force refresh cache untuk periode tertentu.
     */
    public function refresh(int $year, ?int $month, ?string $wilayah): void
    {
        $patterns = ['stats', 'overview', 'units'];
        
        foreach ($patterns as $pattern) {
            $cacheKey = $this->buildCacheKey($pattern, $year, $month, $wilayah);
            Cache::forget($cacheKey);
        }
    }

    /**
     * Build cache key dengan parameter.
     */
    private function buildCacheKey(string $type, int $year, ?int $month, ?string $wilayah): string
    {
        $wilayahPart = $wilayah ? $this->sanitizeWilayah($wilayah) : 'all';
        $monthPart = $month ?? 'year';
        
        return self::CACHE_PREFIX . "{$type}:{$wilayahPart}:{$year}:{$monthPart}";
    }

    /**
     * Sanitize wilayah name untuk cache key.
     */
    private function sanitizeWilayah(string $wilayah): string
    {
        return str_replace([' ', ',', '.'], '_', strtolower($wilayah));
    }

    /**
     * Get all monitoring cache keys (for invalidation).
     */
    private function getCacheKeys(): array
    {
        // Untuk production dengan Redis, bisa pakai SCAN command
        // Untuk file cache, kita track secara manual
        
        // Simplified: return empty array for now
        // Production implementation should use Redis SCAN or maintain key registry
        return [];
    }

    /**
     * Warm up cache untuk periode current.
     */
    public function warmUp(int $year, ?int $month, ?string $wilayah, array $builders): void
    {
        foreach ($builders as $type => $builder) {
            $cacheKey = $this->buildCacheKey($type, $year, $month, $wilayah);
            
            if (!Cache::has($cacheKey)) {
                Cache::put($cacheKey, $builder(), self::CACHE_TTL);
            }
        }
    }
}
