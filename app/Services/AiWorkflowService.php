<?php

namespace App\Services;

use App\Models\AiOperation;
use App\Models\User;
use App\Services\AI\AIProviderManager;
use Illuminate\Support\Facades\Log;

/**
 * Unified orchestrator for all AI operations across features.
 * Ensures consistent caching, queuing, fallback, and status tracking.
 */
class AiWorkflowService
{
    private const CACHE_TTL_SHORT  = 300;   // 5 min
    private const CACHE_TTL_MEDIUM = 900;   // 15 min
    private const CACHE_TTL_LONG   = 3600;  // 1 hour

    public function __construct(
        private readonly AIProviderManager $ai
    ) {}

    // ── Operation Lifecycle ────────────────────────────────────────

    public function startOperation(string $type, User $user, array $input, string $source): AiOperation
    {
        return AiOperation::create([
            'user_id'    => $user->id,
            'type'       => $type,
            'status'     => 'pending',
            'progress'   => 0,
            'input_data' => $input,
            'source'     => $source,
        ]);
    }

    public function markRunning(AiOperation $op): void
    {
        $op->update(['status' => 'running', 'progress' => 10, 'started_at' => now()]);
    }

    public function markProgress(AiOperation $op, int $progress): void
    {
        $op->update(['progress' => min($progress, 99)]);
    }

    public function markCompleted(AiOperation $op, mixed $output, ?string $provider = null, ?string $model = null): void
    {
        $op->update([
            'status'        => 'completed',
            'progress'      => 100,
            'output_data'   => $output,
            'provider_used' => $provider,
            'model_used'    => $model,
            'completed_at'  => now(),
        ]);
    }

    public function markFailed(AiOperation $op, string $error): void
    {
        $op->update([
            'status'         => 'failed',
            'error_message'  => $error,
            'progress'       => 0,
            'completed_at'   => now(),
        ]);
    }

    // ── Cache Helpers ──────────────────────────────────────────────

    public function cacheKey(string $prefix, User $user, array $params = []): string
    {
        $parts = [$prefix, $user->id, $user->wilayah ?? 'all'];
        foreach ($params as $k => $v) {
            $parts[] = "{$k}:{$v}";
        }
        return implode(':', $parts);
    }

    // ── Unified AI Call with Fallback ──────────────────────────────

    /**
     * Execute an AI call with full lifecycle tracking.
     * Returns the operation record for status polling.
     */
    public function executeWithTracking(
        AiOperation   $op,
        string        $useCase,
        string        $prompt,
        array         $options = [],
        ?callable     $onSuccess = null,
        ?callable     $onFallback = null,
    ): AiOperation {
        $this->markRunning($op);
        $this->markProgress($op, 30);

        try {
            $response = $this->ai->generateForUseCase($useCase, $prompt, $options);

            $this->markProgress($op, 80);

            if ($onSuccess) {
                $onSuccess($response);
            }

            $this->markProgress($op, 100);

            $provider = $options['provider'] ?? null;
            $model = $options['model'] ?? null;
            $this->markCompleted($op, $response, $provider, $model);

        } catch (\Throwable $e) {
            Log::warning("AI workflow fallback for {$useCase}", [
                'error' => $e->getMessage(),
                'op_id' => $op->id,
            ]);

            if ($onFallback) {
                try {
                    $fallbackResult = $onFallback($e);
                    $this->markCompleted($op, $fallbackResult, 'fallback', null);
                } catch (\Throwable $fb) {
                    $this->markFailed($op, $fb->getMessage());
                }
            } else {
                $this->markFailed($op, $e->getMessage());
            }
        }

        return $op->fresh();
    }

    public function executeSync(
        string     $useCase,
        string     $prompt,
        array      $options = [],
        ?callable  $onFallback = null,
    ): string {
        try {
            return $this->ai->generateForUseCase($useCase, $prompt, $options);
        } catch (\Throwable $e) {
            Log::warning("AI sync fallback for {$useCase}", ['error' => $e->getMessage()]);
            if ($onFallback) {
                return (string) $onFallback($e);
            }
            throw $e;
        }
    }

    // ── Status / Health ────────────────────────────────────────────

    /**
     * Get last N operations for a user, optionally filtered by type.
     */
    public function recentOperations(User $user, ?string $type = null, int $limit = 10): array
    {
        $q = AiOperation::forUser($user->id)->latest();
        if ($type) {
            $q->ofType($type);
        }
        return $q->limit($limit)->get()->toArray();
    }

    /**
     * Get pending/running operation count for a user (for badge).
     */
    public function pendingCount(User $user): int
    {
        return AiOperation::forUser($user->id)
            ->whereIn('status', ['pending', 'running'])
            ->count();
    }

    /**
     * Clean up old operations (keep latest N per type per user).
     */
    public function cleanOldOps(int $keepPerType = 20): void
    {
        $types = ['chatbot', 'analysis', 'clustering', 'enrichment', 'sentiment', 'suggestion'];
        $users = User::pluck('id');

        foreach ($users as $userId) {
            foreach ($types as $type) {
                $keep = AiOperation::forUser($userId)
                    ->ofType($type)
                    ->latest()
                    ->limit($keepPerType)
                    ->pluck('id');

                AiOperation::forUser($userId)
                    ->ofType($type)
                    ->whereNotIn('id', $keep)
                    ->delete();
            }
        }
    }
}
