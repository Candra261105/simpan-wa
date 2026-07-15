<?php

namespace App\Http\Controllers;

use App\Services\AiChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AIChatController extends Controller
{
    public function __construct(
        private readonly AiChatService $aiChat,
    ) {}

    public function sessions(Request $request)
    {
        $user = Auth::user();
        $search = $request->query('search');

        $sessions = $this->aiChat->listSessions($user, $search);

        return response()->json([
            'sessions' => $sessions,
        ]);
    }

    public function createSession(Request $request)
    {
        $user = Auth::user();
        $session = $this->aiChat->createSession($user);

        return response()->json([
            'session' => $session,
        ]);
    }

    public function renameSession(Request $request, string $id)
    {
        $user = Auth::user();
        $title = $request->input('title', 'Percakapan Baru');

        $this->aiChat->renameSession($user, $id, $title);

        return response()->json(['success' => true]);
    }

    public function deleteSession(string $id)
    {
        $user = Auth::user();
        $this->aiChat->deleteSession($user, $id);

        return response()->json(['success' => true]);
    }

    public function history(string $session)
    {
        $user = Auth::user();
        $messages = $this->aiChat->getHistory($user, $session);

        return response()->json([
            'messages' => $messages,
        ]);
    }

    public function chat(Request $request)
    {
        $user = Auth::user();
        $sessionId = $request->input('session_id');
        $message = $request->input('message');
        $useDbContext = $request->boolean('use_db', true);

        try {
            $result = $this->aiChat->chat($user, $sessionId, $message, $useDbContext);

            return response()->json([
                'success'    => true,
                'reply'      => $result['reply'],
                'session_id' => $result['session_id'],
            ]);
        } catch (\Throwable $e) {
            Log::error('AI Chat error', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'error'   => 'Gagal memproses pesan: ' . $e->getMessage(),
            ], 500);
        }
    }
}
