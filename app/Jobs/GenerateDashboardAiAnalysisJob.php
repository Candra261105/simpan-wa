<?php

namespace App\Jobs;

use App\Http\Controllers\Api\DashboardController;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GenerateDashboardAiAnalysisJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 180;

    public function __construct(
        public string $userId,
        public string $period = 'bulanan',
        public ?string $wilayah = null,
    ) {}

    public function handle(DashboardController $controller): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        Auth::login($user);
        $request = Request::create('/api/dashboard/ai-analysis', 'POST', [
            'period' => $this->period,
            'wilayah' => $this->wilayah,
            'regenerate' => true,
        ]);

        $controller->generateAiAnalysis($request, app(\App\Services\AI\AIProviderManager::class));
        Auth::logout();
    }
}
