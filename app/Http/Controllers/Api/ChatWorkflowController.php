<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\ChatNote;
use App\Models\ConversationSummary;
use App\Models\User;
use App\Services\ConversationLease;
use App\Services\PiiAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * G / F4 / F5 — alur kerja inbox petugas:
 * penugasan (assign), eskalasi ke manusia, prioritas, catatan internal, ringkasan.
 */
class ChatWorkflowController extends Controller
{
    public function __construct(private readonly PiiAuditService $piiAudit) {}

    public function assign(Request $request, string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $validated = $request->validate([
            'user_id' => ['nullable', 'string'],
        ]);

        $targetId = array_key_exists('user_id', $validated) ? $validated['user_id'] : $user->id;

        if ($targetId === 'me' || $targetId === '') {
            $targetId = $user->id;
        }

        if ($targetId === null) {
            $targetId = null;
        } else {
            $target = User::where('status', 'aktif')->find($targetId);
            if (! $target) {
                return response()->json(['error' => 'Petugas tujuan tidak ditemukan atau tidak aktif.'], 422);
            }
            if (! $user->isProvinsi() && $target->wilayah !== $user->wilayah) {
                return response()->json(['error' => 'Tidak dapat menugaskan ke petugas wilayah lain.'], 403);
            }
        }

        Chat::where('wilayah', $chat->wilayah)
            ->where('contact_number', $chat->contact_number)
            ->update(['assigned_to' => $targetId]);

        $this->piiAudit->log('chat.assign', $chat->contact_number, $chat->id, [
            'assigned_to' => $targetId,
        ]);

        return response()->json([
            'success' => true,
            'message' => $targetId ? 'Percakapan ditugaskan.' : 'Penugasan dilepas.',
            'assigned_to' => $targetId,
        ]);
    }

    public function claim(string $id): JsonResponse
    {
        $chat = $this->findAuthorizedChat($id, Auth::user());
        $claimed = app(ConversationLease::class)
            ->claim($chat->wilayah, $chat->contact_number, (string) Auth::id());

        return response()->json([
            'success' => $claimed,
            'message' => $claimed ? 'Percakapan siap dibalas.' : 'Petugas lain sedang menyusun balasan. Tunggu sebentar.',
        ], $claimed ? 200 : 409);
    }

    public function escalate(Request $request, string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $validated = $request->validate([
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'needs_human' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
            'assign_to_me' => ['nullable', 'boolean'],
        ]);

        $needsHuman = $validated['needs_human'] ?? true;
        $priority = $validated['priority'] ?? ($needsHuman ? 'high' : 'normal');

        $updates = [
            'needs_human' => $needsHuman,
            'priority' => $priority,
            'escalated_at' => $needsHuman ? ($chat->escalated_at ?? now()) : null,
        ];

        if ($request->boolean('assign_to_me')) {
            $updates['assigned_to'] = $user->id;
        }

        Chat::where('wilayah', $chat->wilayah)
            ->where('contact_number', $chat->contact_number)
            ->update($updates);

        if (! empty($validated['note'])) {
            ChatNote::create([
                'id' => (string) Str::uuid(),
                'chat_id' => $chat->id,
                'wilayah' => $chat->wilayah,
                'contact_number' => $chat->contact_number,
                'user_id' => $user->id,
                'body' => $validated['note'],
            ]);
        }

        $this->piiAudit->log('chat.escalate', $chat->contact_number, $chat->id, [
            'needs_human' => $needsHuman,
            'priority' => $priority,
        ]);

        return response()->json([
            'success' => true,
            'message' => $needsHuman ? 'Percakapan dieskalasi ke petugas.' : 'Status eskalasi dibersihkan.',
            'needs_human' => $needsHuman,
            'priority' => $priority,
        ]);
    }

    public function updatePriority(Request $request, string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $validated = $request->validate([
            'priority' => ['required', 'in:low,normal,high,urgent'],
        ]);

        Chat::where('wilayah', $chat->wilayah)
            ->where('contact_number', $chat->contact_number)
            ->update(['priority' => $validated['priority']]);

        return response()->json(['success' => true, 'priority' => $validated['priority']]);
    }

    public function summary(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $summary = ConversationSummary::forContact($chat->wilayah, $chat->contact_number)->first();

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function notes(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $notes = ChatNote::forContact($chat->wilayah, $chat->contact_number)
            ->with('user:id,nama')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['success' => true, 'data' => $notes]);
    }

    public function addNote(Request $request, string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = $this->findAuthorizedChat($id, $user);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $note = ChatNote::create([
            'id' => (string) Str::uuid(),
            'chat_id' => $chat->id,
            'wilayah' => $chat->wilayah,
            'contact_number' => $chat->contact_number,
            'user_id' => $user->id,
            'body' => $validated['body'],
        ]);

        $note->load('user:id,nama');

        return response()->json(['success' => true, 'data' => $note], 201);
    }

    public function deleteNote(string $noteId): JsonResponse
    {
        $user = Auth::user();
        $note = ChatNote::findOrFail($noteId);

        if (! $user->isProvinsi() && $note->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($note->user_id !== $user->id && ! in_array($user->role, ['admin_provinsi', 'admin_kabkota'], true)) {
            return response()->json(['error' => 'Hanya pembuat catatan atau admin yang dapat menghapus.'], 403);
        }

        $note->delete();

        return response()->json(['success' => true]);
    }

    private function findAuthorizedChat(string $id, User $user): Chat
    {
        $chat = Chat::select([
            'id', 'wilayah', 'contact_number', 'priority', 'needs_human', 'assigned_to', 'escalated_at',
        ])->findOrFail($id);

        if (! $user->isProvinsi() && $chat->wilayah !== $user->wilayah) {
            abort(403, 'Forbidden');
        }

        return $chat;
    }
}
