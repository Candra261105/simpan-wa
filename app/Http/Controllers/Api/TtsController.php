<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Services\TextToSpeechService;
use App\Services\WaAudioPipelineService;

use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TtsController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $wa,
        private readonly TextToSpeechService $tts,
        private readonly WaAudioPipelineService $audioPipeline,
    ) {}

    /**
     * Daftar pesan audio masuk yang dapat dibalas dari halaman TTS.
     */
    public function pendingAudios(Request $request): JsonResponse
    {
        $user = Auth::user();
        $days = (int) $request->input('days', 31);

        $items = Chat::query()
            ->select([
                'id', 'contact_number', 'contact_name', 'message',
                'transcription', 'ai_summary', 'media_path', 'timestamp',
                'status', 'needs_voice_reply', 'wilayah',
            ])
            ->where('wilayah', $user->wilayah)
            ->where('direction', 'inbound')
            ->where('message_type', 'audio')
            ->where('timestamp', '>=', now()->subDays($days))
            ->orderByDesc('timestamp')
            ->limit(40)
            ->get()
            ->map(fn (Chat $c) => $this->formatAudioChat($c));

        return response()->json([
            'items'            => $items,
            'server_tts_ready' => $this->tts->isAvailable(),
        ]);
    }

    public function showAudioChat(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = Chat::findOrFail($id);

        if ($chat->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($chat->message_type !== 'audio' || $chat->direction !== 'inbound') {
            return response()->json(['error' => 'Bukan pesan audio masuk.'], 422);
        }

        if ($chat->status === 'unread') {
            $chat->update(['status' => 'read']);
        }

        $prepared = $this->prepareAudioInsight($user, $chat->fresh());

        return response()->json([
            'chat'             => $prepared['chat'],
            'server_tts_ready' => $this->tts->isAvailable(),
            'answer_source'    => $prepared['source'],
            'match_score'      => $prepared['score'],
        ]);
    }

    /**
     * Balas pesan audio ke nomor WA pengirim (teks atau suara TTS server).
     */
    public function reply(Request $request): JsonResponse
    {
        $request->validate([
            'chat_id' => ['required', 'string'],
            'message' => ['required', 'string', 'max:4096'],
            'mode'    => ['required', 'in:text,voice,both'],
        ]);

        $user = Auth::user();
        $orig = Chat::findOrFail($request->chat_id);

        if ($orig->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if ($orig->message_type !== 'audio' || $orig->direction !== 'inbound') {
            return response()->json(['error' => 'Hanya dapat membalas pesan audio masuk.'], 422);
        }

        $session = WhatsAppSession::connectedForWilayah($user->wilayah);

        if (! $session) {
            return response()->json([
                'error' => 'WhatsApp belum terhubung. Hubungkan di menu WhatsApp.',
            ], 422);
        }

        $to      = $this->normalizeWaContact($orig->contact_number);
        $message = trim($request->message);
        $sent    = false;
        $stored  = $message;
        $ttsAudioPath = null;
        $audioDuration = null;
        $isVoiceAnswer = false;

        if ($request->mode === 'voice' || $request->mode === 'both') {
            if (! $this->tts->isAvailable()) {
                return response()->json([
                    'error' => 'TTS server belum siap. Gunakan mode kirim teks saja atau coba preview audio nanti.',
                ], 422);
            }

            $audioPath = $this->tts->synthesize($message);
            if (! $audioPath || ! file_exists($audioPath)) {
                return response()->json(['error' => 'Gagal membuat file suara TTS.'], 500);
            }

            // Get audio duration
            $audioDuration = $this->getAudioDuration($audioPath);

            // Copy TTS file to voice folder untuk persistent storage
            $ttsFolder = 'voice/tts/' . date('Ymd');
            $ttsFilename = $ttsFolder . '/' . Str::uuid() . '.mp3';
            $storagePath = storage_path('app/public/' . $ttsFilename);
            
            if (!is_dir(dirname($storagePath))) {
                mkdir(dirname($storagePath), 0755, true);
            }
            
            copy($audioPath, $storagePath);
            $ttsAudioPath = $ttsFilename;

            if ($request->mode === 'both') {
                // Kirim teks dulu
                $this->wa->sendMessage($session->session_key, $to, $message);
                // Baru kirim suaranya, fallback tetap sukses jika teks sudah terkirim.
                $sent = $this->wa->sendAudio($session->session_key, $to, $audioPath) ?: true;
                $stored = $message . ' [Dibalas Teks + Suara]';
                $isVoiceAnswer = true;
            } else {
                $sent = $this->wa->sendAudio($session->session_key, $to, $audioPath);
                if (! $sent) {
                    $sent = $this->wa->sendMessage($session->session_key, $to, $message);
                    $stored = $message . ' [Fallback teks karena TTS/voice gagal]';
                    $isVoiceAnswer = false;
                } else {
                    $stored = $message;
                    $isVoiceAnswer = true;
                }
            }
        } else {
            $sent = $this->wa->sendMessage($session->session_key, $to, $message);
        }

        if (! $sent) {
            return response()->json(['error' => 'Gagal mengirim ke WhatsApp. Cek koneksi WA.'], 500);
        }

        // Mark original inbound audio as voice_question
        Chat::where('id', $orig->id)->update([
            'status'            => 'replied',
            'needs_voice_reply' => false,
            'is_voice_question' => true, // Mark as voice question
        ]);

        // Save reply with tracking
        $out = Chat::create([
            'id'                     => Str::uuid(),
            'user_id'                => $user->id,
            'contact_number'         => $orig->contact_number,
            'contact_name'           => $orig->contact_name,
            'message'                => $stored,
            'direction'              => 'outbound',
            'status'                 => 'replied',
            'wilayah'                => $orig->wilayah,
            'is_auto_replied'        => false,
            'is_voice_answer'        => $isVoiceAnswer,
            'message_type'           => $request->mode === 'voice' ? 'audio' : 'text',
            'tts_audio_path'         => $ttsAudioPath,
            'audio_duration_seconds' => $audioDuration,
            'timestamp'              => now(),
        ]);

        // Record to repeated questions service (untuk FAQ clustering)
        $questionText = $orig->transcription ?: $orig->message;
        if ($questionText && $questionText !== '[Pesan Suara]') {
            $this->recordToRepeatedQuestions($user, $questionText, $stored, $orig->contact_number);
        }

        $this->invalidateWilayahCache($orig->wilayah);

        return response()->json([
            'success'       => true,
            'chat'          => $out,
            'mode'          => $request->mode,
            'to'            => $to,
            'voice_tracked' => $isVoiceAnswer,
            'audio_duration' => $audioDuration,
        ]);
    }

    /**
     * Convert text to audio (TTS) tanpa kirim ke WhatsApp.
     * Returns audio file untuk preview/download.
     */
    public function convertToAudio(Request $request)
    {
        $request->validate([
            'text' => ['required', 'string', 'max:1000'],
        ]);

        if (! $this->tts->isAvailable()) {
            return response()->json([
                'error' => 'TTS server belum siap. Install edge-tts terlebih dahulu.',
            ], 422);
        }

        $text = trim($request->text);
        
        try {
            $audioPath = $this->tts->synthesize($text);
            
            if (! $audioPath || ! file_exists($audioPath)) {
                return response()->json(['error' => 'Gagal generate audio'], 500);
            }

            // Return audio file as download
            return response()->download($audioPath, 'tts-' . time() . '.mp3', [
                'Content-Type' => 'audio/mpeg',
            ])->deleteFileAfterSend(true);
            
        } catch (\Throwable $e) {
            \Log::error('TTS convert error: ' . $e->getMessage());
            return response()->json(['error' => 'Gagal convert ke audio: ' . $e->getMessage()], 500);
        }
    }

    private function formatAudioChat(Chat $chat, ?array $pipeline = null): array
    {
        $transcript = trim((string) ($pipeline['transcription'] ?? $chat->transcription ?? ''));
        if ($transcript === '' || $transcript === '[Pesan Suara]') {
            $transcript = trim((string) ($chat->message ?? ''));
            if ($transcript === '[Pesan Suara]') {
                $transcript = '';
            }
        }

        $summary  = $pipeline['summary'] ?? $chat->ai_summary;
        $suggested = $pipeline['answer'] ?? null;
        $ttsText  = $suggested ?: ($summary ?: $transcript);

        return [
            'id'                => $chat->id,
            'contact_number'    => $chat->contact_number,
            'contact_name'      => $chat->contact_name,
            'contact'           => $chat->contact_name ?: $chat->contact_number,
            'transcription'     => $transcript,
            'summary'           => $summary,
            'clarified'         => $pipeline['clarified'] ?? null,
            'suggested_answer'  => $suggested,
            'answer_source'     => $pipeline['source'] ?? null,
            'tts_text'          => $ttsText,
            'media_url'         => $chat->media_path ? asset('storage/' . $chat->media_path) : null,
            'timestamp'         => $chat->timestamp?->toIso8601String(),
            'status'            => $chat->status,
            'needs_voice_reply' => (bool) $chat->needs_voice_reply,
        ];
    }

    /**
     * @return array{chat: array, source: ?string, score: float}
     */
    private function prepareAudioInsight($user, Chat $chat): array
    {
        $empty = [
            'chat'   => $this->formatAudioChat($chat),
            'source' => null,
            'score'  => 0.0,
        ];

        $path = null;
        if ($chat->media_path) {
            $candidate = storage_path('app/public/' . $chat->media_path);
            if (file_exists($candidate)) {
                $path = $candidate;
            }
        }

        try {
            $pipeline = $this->audioPipeline->process(
                $user, $chat, $path, $chat->transcription
            );

            $chat->update([
                'transcription' => $pipeline['transcription'] ?: $chat->transcription,
                'ai_summary'    => $pipeline['summary'] ?: $chat->ai_summary,
                'message'       => $pipeline['transcription'] ?: $chat->message,
            ]);

            return [
                'chat'   => $this->formatAudioChat($chat->fresh(), $pipeline),
                'source' => $pipeline['source'],
                'score'  => (float) ($pipeline['score'] ?? 0),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    private function normalizeWaContact(string $number): string
    {
        $clean = preg_replace('/\D/', '', $number) ?? '';

        if (str_starts_with($clean, '08')) {
            return '62' . substr($clean, 1);
        }

        if (str_starts_with($clean, '62')) {
            return $clean;
        }

        return $clean;
    }

    private function invalidateWilayahCache(string $wilayah): void
    {
        User::where('wilayah', $wilayah)
            ->select(['id'])
            ->each(fn ($u) => Cache::forget("dashboard_stats_{$u->id}_" . today()->format('Ymd')));
    }

    /**
     * Get audio file duration in seconds.
     */
    private function getAudioDuration(string $audioPath): ?int
    {
        if (!file_exists($audioPath)) {
            return null;
        }

        try {
            // Try using ffprobe if available
            $ffprobe = config('services.tts.ffprobe', 'ffprobe');
            $cmd = sprintf(
                '%s -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s 2>%s',
                escapeshellcmd($ffprobe),
                escapeshellarg($audioPath),
                PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'
            );

            exec($cmd, $output, $code);
            
            if ($code === 0 && isset($output[0]) && is_numeric($output[0])) {
                return (int) round((float) $output[0]);
            }

            // Fallback: estimate from file size (very rough: ~1KB per second for opus/ogg)
            $filesize = filesize($audioPath);
            return (int) round($filesize / 1024); // Rough estimate
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Record question & answer to repeated questions service.
     */
    private function recordToRepeatedQuestions(User $user, string $question, string $answer, string $contactNumber): void
    {
        try {
            $repeatedService = app(\App\Services\RepeatedQuestionRecorder::class);
            
            $repeatedService->recordQuestion(
                userId: $user->id,
                question: $question,
                wilayah: $user->wilayah,
                sentiment: 'netral', // Default, could be analyzed
                contactNumber: $contactNumber
            );

            \Log::info('Voice Q&A recorded to repeated questions', [
                'user_id' => $user->id,
                'question' => substr($question, 0, 100),
                'answer' => substr($answer, 0, 100),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Failed to record voice Q&A to repeated questions: ' . $e->getMessage());
        }
    }
}
