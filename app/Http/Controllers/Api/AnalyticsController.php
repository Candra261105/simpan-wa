<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdvancedAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Controller untuk advanced analytics dan predictive features.
 */
class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AdvancedAnalyticsService $analytics
    ) {}

    /**
     * Analisis jam sibuk (peak hours).
     */
    public function peakHours(Request $request): JsonResponse
    {
        $user = Auth::user();
        $days = (int) $request->input('days', 30);
        
        $data = $this->analytics->peakHoursAnalysis($user, $days);
        
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Prediksi trend volume pesan.
     */
    public function trendPrediction(Request $request): JsonResponse
    {
        $user = Auth::user();
        $historicalDays = (int) $request->input('historical_days', 30);
        
        $data = $this->analytics->predictTrend($user, $historicalDays);
        
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Korelasi antar wilayah (Admin Provinsi only).
     */
    public function crossWilayahCorrelation(Request $request): JsonResponse
    {
        $user = Auth::user();
        
        if (!$user->isProvinsi()) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ini hanya untuk Admin Provinsi',
            ], 403);
        }
        
        $days = (int) $request->input('days', 30);
        $data = $this->analytics->crossWilayahCorrelation($days);
        
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * KPI tracking.
     */
    public function kpiTracking(Request $request): JsonResponse
    {
        $user = Auth::user();
        $days = (int) $request->input('days', 30);
        
        $data = $this->analytics->kpiTracking($user, $days);
        
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Comprehensive analytics dashboard data.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = Auth::user();
        $days = (int) $request->input('days', 30);
        
        $peakHours = $this->analytics->peakHoursAnalysis($user, $days);
        $trend = $this->analytics->predictTrend($user, $days);
        $kpi = $this->analytics->kpiTracking($user, $days);
        
        $data = [
            'peak_hours' => $peakHours,
            'trend_prediction' => $trend,
            'kpi' => $kpi,
        ];
        
        // Tambahkan cross-wilayah untuk admin provinsi
        if ($user->isProvinsi()) {
            $data['cross_wilayah'] = $this->analytics->crossWilayahCorrelation($days);
        }
        
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Invalidate cache manual.
     */
    public function refreshCache(): JsonResponse
    {
        $user = Auth::user();
        $this->analytics->invalidateCache($user);
        
        return response()->json([
            'success' => true,
            'message' => 'Cache berhasil di-refresh',
        ]);
    }
}
