<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Services\PiiAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProtectedMediaController extends Controller
{
    public function __invoke(Request $request, string $path, PiiAuditService $audit)
    {
        abort_if(str_contains($path, '..') || str_contains($path, "\0"), 404);
        $chat = Chat::forUser($request->user())->where(function ($q) use ($path) {
            $q->where('media_path', $path)->orWhere('screenshot_path', $path)->orWhere('tts_audio_path', $path);
        })->firstOrFail();
        abort_unless(Storage::disk('public')->exists($path), 404);
        $audit->log('chat.media', $chat->contact_number, $chat->id);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
