<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RefreshChatDailyStatsJob;
use App\Models\AiOperation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemController extends Controller
{
    public function aiOperations(): JsonResponse
    {
        $type = request()->query('type');
        $q = AiOperation::forUser(Auth::id())->latest();

        if ($type) {
            $q->ofType($type);
        }

        $ops = $q->limit(20)->get()->toArray();

        return response()->json(['success' => true, 'operations' => $ops]);
    }

    public function queueStatus(): JsonResponse
    {
        $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        return response()->json([
            'queue_ready' => Schema::hasTable('jobs'),
            'pending_jobs' => $pending,
            'failed_jobs' => $failed,
            'connection' => config('queue.default'),
        ]);
    }

    public function refreshDailyStats(): JsonResponse
    {
        RefreshChatDailyStatsJob::dispatch(now()->toDateString());
        RefreshChatDailyStatsJob::dispatch(now()->subDay()->toDateString());

        return response()->json(['success' => true, 'message' => 'Refresh ringkasan harian dikirim ke queue.']);
    }

    public function operationStatus(string $id): JsonResponse
    {
        $op = AiOperation::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (! $op) {
            return response()->json(['success' => false, 'message' => 'Operation not found']);
        }

        return response()->json([
            'success' => true,
            'operation' => [
                'id'            => $op->id,
                'type'          => $op->type,
                'status'        => $op->status,
                'progress'      => $op->progress,
                'error_message' => $op->error_message,
                'output_data'   => $op->output_data,
                'started_at'    => $op->started_at,
                'completed_at'  => $op->completed_at,
            ],
        ]);
    }
}
