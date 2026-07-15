<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Service untuk analitik lanjutan dan prediksi.
 * Fitur: Peak hour analysis, trend prediction, correlation analysis.
 */
class AdvancedAnalyticsService
{
    private const CACHE_TTL = 3600; // 1 jam

    /**
     * Analisis jam sibuk (peak hours).
     * Identifikasi jam-jam dengan volume pesan tertinggi.
     */
    public function peakHoursAnalysis(User $user, int $days = 30): array
    {
        $cacheKey = "analytics:peak_hours:{$user->id}:{$days}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($user, $days) {
            $query = Chat::query()
                ->where('direction', 'inbound')
                ->where('timestamp', '>=', now()->subDays($days));

            if (! $user->isProvinsi()) {
                $query->where('wilayah', $user->wilayah);
            }

            $hourlyData = $query
                ->select(DB::raw('HOUR(timestamp) as hour, COUNT(*) as count'))
                ->groupBy('hour')
                ->orderBy('hour')
                ->get();

            $peakHour = $hourlyData->sortByDesc('count')->first();
            
            return [
                'hourly_distribution' => $hourlyData->mapWithKeys(fn($item) => [
                    sprintf('%02d:00', $item->hour) => (int) $item->count
                ])->toArray(),
                'peak_hour' => $peakHour ? sprintf('%02d:00 - %02d:00', $peakHour->hour, ($peakHour->hour + 1) % 24) : null,
                'peak_volume' => $peakHour ? (int) $peakHour->count : 0,
                'analysis_period' => "{$days} hari terakhir",
                'recommendation' => $this->getPeakHourRecommendation($peakHour),
            ];
        });
    }

    /**
     * Prediksi trend pesan untuk 7 hari ke depan.
     * Menggunakan simple moving average.
     */
    public function predictTrend(User $user, int $historicalDays = 30): array
    {
        $cacheKey = "analytics:trend_prediction:{$user->id}:{$historicalDays}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($user, $historicalDays) {
            $query = Chat::query()
                ->where('direction', 'inbound')
                ->where('timestamp', '>=', now()->subDays($historicalDays));

            if (! $user->isProvinsi()) {
                $query->where('wilayah', $user->wilayah);
            }

            $dailyData = $query
                ->select(DB::raw('DATE(timestamp) as date, COUNT(*) as count'))
                ->groupBy('date')
                ->orderBy('date')
                ->get();

            if ($dailyData->isEmpty()) {
                return [
                    'historical' => [],
                    'prediction' => [],
                    'trend' => 'stable',
                    'confidence' => 0,
                ];
            }

            // Calculate moving average
            $values = $dailyData->pluck('count')->toArray();
            $movingAvg = $this->calculateMovingAverage($values, 7);
            
            // Simple trend detection
            $recentAvg = array_sum(array_slice($values, -7)) / min(7, count($values));
            $olderAvg = array_sum(array_slice($values, -14, 7)) / min(7, count(array_slice($values, -14, 7)));
            
            $trendDirection = $recentAvg > $olderAvg * 1.1 ? 'increasing' : 
                            ($recentAvg < $olderAvg * 0.9 ? 'decreasing' : 'stable');

            // Predict next 7 days
            $prediction = $this->generatePrediction($values, 7);

            return [
                'historical' => $dailyData->map(fn($item) => [
                    'date' => $item->date,
                    'count' => (int) $item->count,
                ])->toArray(),
                'prediction' => $prediction,
                'trend' => $trendDirection,
                'moving_average' => $movingAvg,
                'confidence' => $this->calculateConfidence($values),
                'recommendation' => $this->getTrendRecommendation($trendDirection, $recentAvg),
            ];
        });
    }

    /**
     * Analisis korelasi antar wilayah (untuk admin provinsi).
     * Identifikasi pola yang sama di berbagai wilayah.
     */
    public function crossWilayahCorrelation(int $days = 30): array
    {
        $cacheKey = "analytics:wilayah_correlation:{$days}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($days) {
            $wilayahData = Chat::query()
                ->where('direction', 'inbound')
                ->where('timestamp', '>=', now()->subDays($days))
                ->select('wilayah', DB::raw('COUNT(*) as total, AVG(response_time_seconds) as avg_response'))
                ->groupBy('wilayah')
                ->having('total', '>', 10)
                ->get();

            $insights = [];

            foreach ($wilayahData as $data) {
                $avgResponse = round($data->avg_response ?? 0, 1);
                
                $insights[] = [
                    'wilayah' => $data->wilayah,
                    'volume' => (int) $data->total,
                    'avg_response_minutes' => round($avgResponse / 60, 1),
                    'performance' => $avgResponse < 300 ? 'good' : ($avgResponse < 600 ? 'moderate' : 'poor'),
                ];
            }

            usort($insights, fn($a, $b) => $b['volume'] <=> $a['volume']);

            return [
                'wilayah_insights' => $insights,
                'total_wilayah' => count($insights),
                'busiest' => $insights[0] ?? null,
                'best_performance' => collect($insights)->sortBy('avg_response_minutes')->first(),
            ];
        });
    }

    /**
     * KPI tracking untuk evaluasi performa.
     */
    public function kpiTracking(User $user, int $days = 30): array
    {
        $cacheKey = "analytics:kpi:{$user->id}:{$days}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($user, $days) {
            $query = Chat::query()
                ->where('direction', 'inbound')
                ->where('timestamp', '>=', now()->subDays($days));

            if (! $user->isProvinsi()) {
                $query->where('wilayah', $user->wilayah);
            }

            $totalInbound = (clone $query)->count();
            $autoReplied = (clone $query)->where('is_auto_replied', true)->count();
            $withResponseTime = (clone $query)->whereNotNull('response_time_seconds')->count();
            $avgResponseTime = (clone $query)->whereNotNull('response_time_seconds')->avg('response_time_seconds');
            
            $autoReplyRate = $totalInbound > 0 ? round(($autoReplied / $totalInbound) * 100, 1) : 0;
            $responseRate = $totalInbound > 0 ? round(($withResponseTime / $totalInbound) * 100, 1) : 0;

            return [
                'total_messages' => $totalInbound,
                'auto_reply_rate' => $autoReplyRate,
                'response_rate' => $responseRate,
                'avg_response_time_seconds' => round($avgResponseTime ?? 0, 1),
                'avg_response_time_minutes' => round(($avgResponseTime ?? 0) / 60, 1),
                'kpi_score' => $this->calculateKpiScore($autoReplyRate, $responseRate, $avgResponseTime),
                'period' => "{$days} hari terakhir",
            ];
        });
    }

    /**
     * Calculate moving average.
     */
    private function calculateMovingAverage(array $values, int $window): array
    {
        $result = [];
        $count = count($values);
        
        for ($i = 0; $i < $count; $i++) {
            $start = max(0, $i - $window + 1);
            $slice = array_slice($values, $start, $i - $start + 1);
            $result[] = array_sum($slice) / count($slice);
        }
        
        return $result;
    }

    /**
     * Generate simple prediction based on historical data.
     */
    private function generatePrediction(array $values, int $days): array
    {
        if (empty($values)) {
            return [];
        }

        // Use last 7 days average as baseline
        $recentValues = array_slice($values, -7);
        $baseline = array_sum($recentValues) / count($recentValues);
        
        // Calculate trend
        $firstHalf = array_slice($recentValues, 0, intdiv(count($recentValues), 2));
        $secondHalf = array_slice($recentValues, intdiv(count($recentValues), 2));
        
        $trend = 0;
        if (!empty($firstHalf) && !empty($secondHalf)) {
            $trend = (array_sum($secondHalf) / count($secondHalf)) - (array_sum($firstHalf) / count($firstHalf));
        }

        $prediction = [];
        for ($i = 1; $i <= $days; $i++) {
            $predictedValue = max(0, round($baseline + ($trend * $i)));
            $prediction[] = [
                'date' => now()->addDays($i)->format('Y-m-d'),
                'predicted_count' => $predictedValue,
            ];
        }

        return $prediction;
    }

    /**
     * Calculate confidence score for prediction.
     */
    private function calculateConfidence(array $values): int
    {
        if (count($values) < 7) {
            return 30; // Low confidence with insufficient data
        }

        // Calculate variance
        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(fn($v) => pow($v - $mean, 2), $values)) / count($values);
        $stdDev = sqrt($variance);
        
        // Lower variance = higher confidence
        $coefficientOfVariation = $mean > 0 ? ($stdDev / $mean) : 1;
        $confidence = max(40, min(95, 100 - ($coefficientOfVariation * 100)));
        
        return (int) round($confidence);
    }

    /**
     * Calculate KPI score (0-100).
     */
    private function calculateKpiScore(float $autoReplyRate, float $responseRate, ?float $avgResponseTime): int
    {
        // Weights
        $autoReplyWeight = 0.3;
        $responseRateWeight = 0.4;
        $responseTimeWeight = 0.3;

        // Auto reply score (higher is better)
        $autoReplyScore = min(100, $autoReplyRate);

        // Response rate score (higher is better)
        $responseRateScore = min(100, $responseRate);

        // Response time score (lower is better)
        // Target: < 5 minutes = 100, > 30 minutes = 0
        $responseTimeMinutes = ($avgResponseTime ?? 0) / 60;
        $responseTimeScore = $responseTimeMinutes <= 5 ? 100 : 
                           ($responseTimeMinutes >= 30 ? 0 : 
                           (100 - (($responseTimeMinutes - 5) / 25 * 100)));

        $totalScore = ($autoReplyScore * $autoReplyWeight) +
                     ($responseRateScore * $responseRateWeight) +
                     ($responseTimeScore * $responseTimeWeight);

        return (int) round($totalScore);
    }

    /**
     * Get recommendation based on peak hour.
     */
    private function getPeakHourRecommendation($peakHour): string
    {
        if (!$peakHour) {
            return 'Data tidak cukup untuk memberikan rekomendasi.';
        }

        $hour = $peakHour->hour;
        
        if ($hour >= 8 && $hour <= 10) {
            return 'Volume tertinggi di pagi hari. Pastikan petugas standby sebelum jam 8.';
        } elseif ($hour >= 13 && $hour <= 15) {
            return 'Volume tertinggi di siang hari. Siapkan FAQ untuk pertanyaan umum.';
        } elseif ($hour >= 19 && $hour <= 21) {
            return 'Volume tertinggi di malam hari. Pertimbangkan auto-reply untuk jam setelah kantor.';
        }
        
        return 'Distribusi pesan cukup merata. Pertahankan standar layanan saat ini.';
    }

    /**
     * Get recommendation based on trend.
     */
    private function getTrendRecommendation(string $trend, float $recentAvg): string
    {
        if ($trend === 'increasing') {
            if ($recentAvg > 50) {
                return 'Volume meningkat signifikan. Pertimbangkan tambahan petugas atau optimisasi auto-reply.';
            }
            return 'Volume meningkat. Pantau terus dan siapkan template FAQ.';
        } elseif ($trend === 'decreasing') {
            return 'Volume menurun. Evaluasi apakah layanan sudah efektif atau ada kendala lain.';
        }
        
        return 'Volume stabil. Pertahankan kualitas layanan saat ini.';
    }

    /**
     * Invalidate all analytics cache untuk user tertentu.
     */
    public function invalidateCache(User $user): void
    {
        $patterns = ['peak_hours', 'trend_prediction', 'kpi'];
        
        foreach ($patterns as $pattern) {
            Cache::forget("analytics:{$pattern}:{$user->id}:*");
        }
    }
}
