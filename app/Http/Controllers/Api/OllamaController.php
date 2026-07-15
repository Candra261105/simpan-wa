<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AiDatabaseService;
use App\Services\OllamaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class OllamaController extends Controller
{
    public function __construct(
        private readonly OllamaService $ollama,
        private readonly AiDatabaseService $dbContext,
    ) {}

    public function chat(Request $request): JsonResponse
    {
        $request->validate([
            'messages'           => ['required', 'array', 'min:1'],
            'messages.*.role'    => ['required', 'in:user,assistant,system'],
            'messages.*.content' => ['required', 'string'],
            'system_prompt'      => ['nullable', 'string'],
            'use_db_context'     => ['nullable', 'boolean'],
        ]);

        $user = Auth::user();
        $system = $request->system_prompt ?? '';

        if ($request->boolean('use_db_context', false)) {
            $system .= "\n\n" . $this->dbContext->buildContextForUser($user);
        }

        try {
            $reply = $this->ollama->chat(
                $request->messages,
                $system ?: null
            );

            return response()->json(['success' => true, 'reply' => $reply]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Ollama tidak dapat dijangkau. Pastikan Ollama berjalan.',
            ], 503);
        }
    }

    public function stream(Request $request)
    {
        $request->validate([
            'messages'       => ['required', 'array', 'min:1'],
            'system_prompt'  => ['nullable', 'string'],
            'use_db_context' => ['nullable', 'boolean'],
        ]);

        $user = Auth::user();
        $system = $request->system_prompt ?? '';

        if ($request->boolean('use_db_context', false)) {
            $system .= "\n\n" . $this->dbContext->buildContextForUser($user);
        }

        return $this->ollama->chatStream($request->messages, $system ?: null);
    }

    public function status(): JsonResponse
    {
        try {
            $baseUrl = config('services.ollama.base_url');
            $resp    = Http::timeout(3)->get("{$baseUrl}/api/tags");

            if ($resp->successful()) {
                $models = collect($resp->json('models', []))->pluck('name');

                return response()->json([
                    'running' => true,
                    'models'  => $models,
                    'current' => config('services.ollama.model'),
                ]);
            }

            return response()->json(['running' => false]);
        } catch (\Throwable) {
            return response()->json(['running' => false]);
        }
    }

    public function dbContext(): JsonResponse
    {
        return response()->json([
            'context' => $this->dbContext->buildContextForUser(Auth::user()),
        ]);
    }
}
