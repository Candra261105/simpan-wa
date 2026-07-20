<?php

namespace App\Http\Controllers;

use App\Services\Skills\Lifecycle\AILifecycleManager;
use App\Services\Skills\Lifecycle\AIVitalStats;
use App\Services\Skills\Lifecycle\SelfTuningEngine;

class AiLifecycleController extends Controller
{
    public function __construct(
        private readonly AIVitalStats $stats,
        private readonly SelfTuningEngine $tuner,
    ) {}

    public function index()
    {
        $vital = $this->stats->getAll();
        $params = $this->tuner->getCurrentParams();
        $gaps = $this->tuner->identifyGaps();

        return view('ai-lifecycle', compact('vital', 'params', 'gaps'));
    }
}
