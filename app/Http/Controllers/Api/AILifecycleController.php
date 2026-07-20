<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Skills\Lifecycle\AILifecycleManager;
use App\Services\Skills\Lifecycle\AIVitalStats;
use App\Services\Skills\Lifecycle\SelfTuningEngine;

class AILifecycleController extends Controller
{
    public function __construct(
        private readonly AILifecycleManager $lifecycle,
        private readonly AIVitalStats $stats,
        private readonly SelfTuningEngine $tuner,
    ) {}

    public function vital()
    {
        return response()->json([
            'success' => true,
            'data' => $this->stats->getAll(),
        ]);
    }

    public function tuning()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'current_params' => $this->tuner->getCurrentParams(),
                'history' => $this->tuner->getTuningHistory(20),
            ],
        ]);
    }

    public function gaps()
    {
        return response()->json([
            'success' => true,
            'data' => $this->tuner->identifyGaps(),
        ]);
    }

    public function heartbeat()
    {
        $report = $this->lifecycle->heartbeat();
        return response()->json([
            'success' => true,
            'data' => $report,
        ]);
    }

    public function synthesize()
    {
        $stats = $this->lifecycle->tickHour();
        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
