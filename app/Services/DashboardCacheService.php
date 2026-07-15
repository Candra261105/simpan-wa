<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class DashboardCacheService
{
    public static function key(string $area, string $userId, string $period, ?string $wilayah = null): string
    {
        $scope = $wilayah ?: 'semua';
        return "{$area}_{$userId}_{$scope}_{$period}_" . today()->format('Ymd');
    }

    public static function forgetWilayah(string $wilayah): void
    {
        $periods = ['harian', 'mingguan', 'bulanan', 'tahunan'];

        User::query()
            ->where(function ($q) use ($wilayah) {
                $q->where('wilayah', $wilayah)->orWhereIn('role', ['admin_provinsi', 'koordinator_provinsi']);
            })
            ->select(['id', 'wilayah'])
            ->each(function (User $user) use ($periods, $wilayah) {
                foreach ($periods as $period) {
                    foreach (['dashboard_stats', 'dashboard_chart', 'monitoring', 'analisis_sentiment', 'analisis_faq'] as $area) {
                        Cache::forget(self::key($area, $user->id, $period, $wilayah));
                        Cache::forget(self::key($area, $user->id, $period));
                    }
                }
            });
    }
}
