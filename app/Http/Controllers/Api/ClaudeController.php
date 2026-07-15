<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ClaudeController extends Controller
{
    private string $apiKey;
    private string $model;
    private string $apiUrl = 'https://api.anthropic.com/v1/messages';

    public function __construct()
    {
        $this->apiKey = config('services.anthropic.key', env('ANTHROPIC_API_KEY', ''));
        $this->model  = config('services.anthropic.model', 'claude-haiku-4-5-20251001');
    }

    /**
     * Cek apakah Claude API tersedia.
     */
    public function status(): JsonResponse
    {
        $available = ! empty($this->apiKey);
        return response()->json([
            'available' => $available,
            'model'     => $this->model,
        ]);
    }

    /**
     * Chat dengan Claude AI.
     */
    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'messages'          => ['required', 'array', 'min:1'],
            'messages.*.role'   => ['required', 'in:user,assistant'],
            'messages.*.content'=> ['required', 'string', 'max:8000'],
            'system_prompt'     => ['nullable', 'string', 'max:2000'],
        ]);

        if (empty($this->apiKey)) {
            return response()->json([
                'success' => false,
                'error'   => 'ANTHROPIC_API_KEY belum dikonfigurasi di .env',
            ], 503);
        }

        try {
            $messages = collect($request->messages)
                ->filter(fn($m) => in_array($m['role'], ['user', 'assistant']))
                ->values()
                ->toArray();

            $payload = [
                'model'      => $this->model,
                'max_tokens' => 1024,
                'messages'   => $messages,
            ];

            if ($request->system_prompt) {
                $payload['system'] = $request->system_prompt;
            }

            $response = Http::timeout(30)
                ->withHeaders([
                    'x-api-key'         => $this->apiKey,
                    'anthropic-version' => '2023-06-01',
                    'Content-Type'      => 'application/json',
                ])
                ->post($this->apiUrl, $payload);

            if (! $response->successful()) {
                Log::error('Claude API error: ' . $response->body());
                return response()->json([
                    'success' => false,
                    'error'   => 'Claude API error: ' . ($response->json('error.message') ?? $response->status()),
                ], 503);
            }

            $reply = $response->json('content.0.text', '');

            return response()->json([
                'success' => true,
                'reply'   => $reply,
                'model'   => $this->model,
            ]);

        } catch (\Throwable $e) {
            Log::error('Claude chat error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => 'Tidak dapat menghubungi Claude API.',
            ], 503);
        }
    }
}
