<?php

namespace App\Jobs;

use App\Http\Controllers\Api\ChatController;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * C2 — Pemrosesan webhook WhatsApp secara asinkron.
 * Controller langsung membalas 202 ke sidecar; job ini menangani simpan media,
 * deduplikasi, penyimpanan chat, dan dispatch job AI.
 */
class ProcessWaIncomingMessageJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 15, 30];

    public function __construct(public array $data) {}

    public function handle(): void
    {
        try {
            $response = app(ChatController::class)->processIncoming($this->data);
            $status = $response->getStatusCode();

            if ($status >= 500) {
                throw new \RuntimeException("Pemrosesan webhook gagal (HTTP {$status})");
            }
        } catch (\Throwable $e) {
            Log::error('ProcessWaIncomingMessageJob gagal', [
                'error' => $e->getMessage(),
                'session_key' => $this->data['session_key'] ?? null,
            ]);
            throw $e;
        }
    }
}
