<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ExportConversationPdfJob;
use App\Models\Chat;
use App\Services\PiiAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatExportController extends Controller
{
    public function store(Request $request, string $id)
    {
        $chat = Chat::forUser($request->user())->findOrFail($id);
        $exportId = (string) Str::uuid();
        Cache::put('chat-export:'.$exportId, [
            'owner' => $request->user()->id, 'chat_id' => $chat->id, 'status' => 'queued',
        ], now()->addHour());
        ExportConversationPdfJob::dispatch($exportId, $chat->id, $request->user()->id);

        return response()->json(['id' => $exportId, 'status' => 'queued'], 202);
    }

    public function show(Request $request, string $id)
    {
        $state = $this->authorized($request, $id);

        return response()->json(['id' => $id, 'status' => $state['status'], 'message' => $state['message'] ?? null]);
    }

    public function download(Request $request, string $id, PiiAuditService $audit)
    {
        $state = $this->authorized($request, $id);
        abort_unless($state['status'] === 'ready', 409);
        $chat = Chat::forUser($request->user())->findOrFail($state['chat_id']);
        $path = 'exports/'.$id.'.enc';
        abort_unless(Storage::disk('local')->exists($path), 404);
        $audit->log('chat.export_download', $chat->contact_number, $chat->id);

        return response(Crypt::decryptString(Storage::disk('local')->get($path)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="percakapan.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorized(Request $request, string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        $state = Cache::get('chat-export:'.$id);
        abort_unless($state && $state['owner'] === $request->user()->id, 404);

        return $state;
    }
}
