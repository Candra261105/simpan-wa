<?php

namespace App\Http\Controllers\Api;

use App\Events\NewChatMessageEvent;
use App\Helpers\KeywordHelper;
use App\Http\Controllers\Controller;
use App\Http\Middleware\VerifyWaSecret;
use App\Http\Requests\Chat\ReplyRequest;
use App\Jobs\AnalyzeChatSentimentJob;
use App\Jobs\AutoMatchAnswerJob;
use App\Jobs\EnrichChatMessageJob;
use App\Jobs\ProcessWaIncomingMessageJob;
use App\Jobs\RefreshChatDailyStatsJob;
use App\Jobs\ReplyFromReviewedKnowledgeJob;
use App\Models\Chat;
use App\Models\ChatNote;
use App\Models\ChatTemplate;
use App\Models\ConversationSummary;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Services\AI\AIProviderManager;
use App\Services\AudioTranscriptionService;
use App\Services\ConversationLease;
use App\Services\DashboardCacheService;
use App\Services\PiiAuditService;
use App\Services\QuestionAnswerMatcher;
use App\Services\RegionCodeService;
use App\Services\TemplateService;
use App\Services\WhatsAppService;
use App\Support\MediaValidator;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $wa,
        private readonly AudioTranscriptionService $audioService,
        private readonly AIProviderManager $aiManager,
        private readonly QuestionAnswerMatcher $qaMatcher,
        private readonly PiiAuditService $piiAudit,
        private readonly TemplateService $templates,
    ) {}

    /**
     * Daftar chat — paginated, select kolom spesifik.
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        $query = Chat::select([
            'id', 'user_id', 'contact_number', 'contact_name',
            'message', 'direction', 'status', 'priority', 'needs_human',
            'assigned_to', 'escalated_at', 'wilayah',
            'is_auto_replied', 'sentiment', 'message_type',
            'transcription', 'ai_summary', 'timestamp', 'created_at',
        ])
            ->with(['user:id,nama,wilayah', 'assignedTo:id,nama'])
            ->forUser($user)
            ->when($request->status && $request->status !== 'all', fn ($q) => $q->where('status', $request->status)
            )
            ->when($request->direction && $request->direction !== 'all', fn ($q) => $q->where('direction', $request->direction)
            )
            ->when($request->message_type, fn ($q) => $q->where('message_type', $request->message_type)
            )
            ->when($request->priority && $request->priority !== 'all', fn ($q) => $q->where('priority', $request->priority)
            )
            ->when($request->boolean('needs_human'), fn ($q) => $q->where('needs_human', true)
            )
            ->when($request->boolean('mine'), fn ($q) => $q->where('assigned_to', $user->id)
            )
            ->when($request->wilayah, fn ($q) => $q->where('wilayah', $request->wilayah)
            )
            ->when($request->search, fn ($q) => $q->textSearch((string) $request->search)
            )
            ->orderBy('timestamp', 'desc')
            ->orderBy('id');

        // B3: cursor pagination opsional (?cursor=1) untuk volume besar & infinite scroll.
        if ($request->boolean('use_cursor') || $request->filled('cursor')) {
            return response()->json($query->cursorPaginate($perPage)->withQueryString());
        }

        return response()->json($query->paginate($perPage)->withQueryString());
    }

    /**
     * Thread percakapan satu kontak.
     */
    public function show(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = Chat::select([
            'id', 'user_id', 'contact_number', 'contact_name',
            'message', 'direction', 'status', 'priority', 'needs_human',
            'assigned_to', 'escalated_at', 'sentiment',
            'message_type', 'media_path', 'transcription', 'ai_summary',
            'is_auto_replied', 'timestamp', 'wilayah',
        ])
            ->with(['assignedTo:id,nama'])
            ->findOrFail($id);

        // Akses: provinsi bisa lihat semua, kabkota hanya wilayahnya sendiri
        if (! $user->isProvinsi() && $chat->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $thread = Chat::select([
            'id', 'replied_to_id', 'contact_number', 'message', 'direction',
            'status', 'message_type', 'media_path',
            'transcription', 'is_auto_replied', 'timestamp',
        ])
            ->with(['repliedTo:id,message,contact_name,message_type,timestamp'])
            ->where('wilayah', $chat->wilayah)
            ->where('contact_number', $chat->contact_number)
            ->orderBy('timestamp', 'asc')
            ->get();

        Chat::where('id', $id)->where('status', 'unread')->update(['status' => 'read']);

        // F6 / G — catatan internal & ringkasan percakapan
        $notes = ChatNote::forContact($chat->wilayah, $chat->contact_number)
            ->with('user:id,nama')
            ->orderByDesc('created_at')
            ->get();

        $summary = ConversationSummary::forContact($chat->wilayah, $chat->contact_number)->first();

        // A3 — catat akses PII (siapa, kapan, chat/kontak mana)
        $this->piiAudit->log('chat.show', $chat->contact_number, $chat->id, ['thread_count' => $thread->count()]);

        return response()->json([
            'chat' => $chat,
            'thread' => $thread,
            'notes' => $notes,
            'summary' => $summary,
        ]);
    }

    /**
     * Balas pesan teks — menggunakan session WA WILAYAH user login.
     */
    public function reply(ReplyRequest $request): JsonResponse
    {
        $user = Auth::user();
        $orig = Chat::select(['id', 'wa_message_id', 'user_id', 'wilayah', 'contact_number', 'contact_name', 'message', 'transcription', 'timestamp', 'direction', 'response_time_seconds'])
            ->findOrFail($request->chat_id);

        if (! $user->isProvinsi() && $orig->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Akses ditolak'], 403);
        }

        // E3 — bila balasan memakai template, render isi template (termasuk tombol bernomor).
        $message = (string) $request->input('message', '');
        $templateId = $request->input('template_id');
        if ($templateId) {
            $template = ChatTemplate::visibleTo()->find($templateId);
            if (! $template) {
                return response()->json(['error' => 'Template tidak ditemukan.'], 422);
            }
            if (! $template->is_active) {
                return response()->json(['error' => 'Template belum dipublikasikan.'], 422);
            }
            if (trim($message) === '') {
                $message = $this->templates->renderForWhatsApp($template, (array) $request->input('variables', []));
            }
        }

        if (trim($message) === '' || mb_strlen($message) > 4096) {
            return response()->json(['error' => 'Pesan balasan tidak boleh kosong.'], 422);
        }

        // I3 — pastikan nomor tujuan valid (+62) atau identifier LID yang dikenali
        if (! PhoneNumber::isValidMobile($orig->contact_number) && ! PhoneNumber::isLidIdentifier($orig->contact_number)) {
            return response()->json([
                'error' => 'Nomor tujuan bukan nomor WhatsApp +62 yang valid.',
            ], 422);
        }

        // Validasi keyword: skip jika dari template
        if (! $templateId) {
            $questionText = $orig->transcription ?? $orig->message;
            if (! KeywordHelper::hasCommonKeyword($questionText, $message)) {
                return response()->json([
                    'error' => 'Balasan tidak memiliki kata kunci yang sama dengan pertanyaan. Pastikan balasan mengandung minimal 1 kata kunci dari pertanyaan pengguna.',
                    'hint' => 'Kata kunci yang terdeteksi: '.implode(', ', KeywordHelper::extractKeywords($questionText)),
                ], 422);
            }
        }

        if (! app(ConversationLease::class)->claim($orig->wilayah, $orig->contact_number, (string) $user->id)) {
            return response()->json(['error' => 'Petugas lain sedang membalas percakapan ini.'], 409);
        }
        $session = WhatsAppSession::connectedForWilayah($orig->wilayah);

        if (! $session) {
            return response()->json(['error' => 'WhatsApp wilayah Anda belum terhubung. Hubungi admin untuk scan QR.'], 400);
        }

        // C3 — tampilkan indikator "sedang mengetik" sebelum mengirim (best-effort)
        $this->wa->sendTyping($session->session_key, $orig->contact_number);

        // Kirim dengan quote jika wa_message_id tersedia
        $sent = $this->wa->sendMessageWithQuote(
            $session->session_key,
            $orig->contact_number,
            $message,
            $orig->wa_message_id // Quote message asli
        );

        if (! $sent) {
            return response()->json([
                'error' => 'Gagal mengirim pesan ke WhatsApp. Cek status koneksi WA Sidecar atau nomor tujuan.',
                'debug' => [
                    'session' => $session->session_key,
                    'contact' => $orig->contact_number,
                    'wa_message_id' => $orig->wa_message_id,
                ],
            ], 500);
        }

        // Tandai SEMUA pesan unread dari kontak ini sebagai read
        Chat::where('contact_number', $orig->contact_number)
            ->where('wilayah', $orig->wilayah)
            ->where('status', 'unread')
            ->update(['status' => 'read']);

        $repliedAt = now();

        // Calculate response time if this is the first reply to an inbound message
        $isFirstReply = $orig->direction === 'inbound' && ! $orig->response_time_seconds;
        $responseTimeSeconds = null;

        if ($isFirstReply) {
            $responseTimeSeconds = $orig->timestamp->diffInSeconds($repliedAt);

            // Update the original inbound chat with response time
            $orig->update([
                'response_time_seconds' => $responseTimeSeconds,
                'is_first_reply' => true,
                'replied_at' => $repliedAt,
                'status' => 'replied',
            ]);
        }

        // Gunakan format dedup_hash yang sama dengan incoming() webhook
        // agar webhook callback tidak membuat duplikat
        $replyDedupHash = md5(
            $orig->contact_number.'|'.
            'O'.'|'.
            $message.'|'.
            $repliedAt->format('YmdHis')
        );

        $out = Chat::create([
            'id' => Str::uuid(),
            'dedup_hash' => $replyDedupHash,
            'replied_to_id' => $orig->id,
            'user_id' => $user->id,
            'contact_number' => $orig->contact_number,
            'contact_name' => $orig->contact_name,
            'message' => $message,
            'direction' => 'outbound',
            'status' => 'replied',
            'wilayah' => $orig->wilayah,
            'region_code' => RegionCodeService::getCode($orig->wilayah),
            'timestamp' => $repliedAt,
            'is_first_reply' => $isFirstReply,
            'replied_at' => $repliedAt,
            'response_time_seconds' => $isFirstReply ? $responseTimeSeconds : null,
        ]);

        if (! $isFirstReply) {
            Chat::where('id', $orig->id)->update(['status' => 'replied']);
        }

        // F4 — balasan manual dari petugas menutup status eskalasi percakapan
        Chat::where('contact_number', $orig->contact_number)
            ->where('wilayah', $orig->wilayah)
            ->where('needs_human', true)
            ->update(['needs_human' => false, 'assigned_to' => $user->id]);

        // AI Auto-match: jika replied_to_id tidak diset (manual reply tanpa click specific message),
        // gunakan AI untuk match dengan pertanyaan terakhir yang belum dijawab
        if (! $out->replied_to_id) {
            AutoMatchAnswerJob::dispatch((string) $out->id);
        }

        RefreshChatDailyStatsJob::dispatch($repliedAt->toDateString(), $orig->wilayah);

        // Invalidate cache notif semua petugas di wilayah ini
        $this->invalidateWilayahCache($orig->wilayah);

        // E5 — catat riwayat penggunaan template (bila balasan berasal dari template)
        if ($templateId) {
            $this->templates->recordUsage((int) $templateId, (string) $out->id, $orig->contact_number, (array) $request->input('variables', []));
        }

        // A3 — audit akses & aksi terhadap data pribadi
        $this->piiAudit->log('chat.reply', $orig->contact_number, $orig->id, [
            'outbound_chat_id' => $out->id,
            'from_template' => $request->boolean('from_template'),
            'template_id' => $templateId ?: null,
        ]);

        return response()->json(['success' => true, 'chat' => $out->load('repliedTo')]);
    }

    /**
     * Balas dengan pesan suara (TTS browser).
     */
    public function replyVoice(Request $request): JsonResponse
    {
        $request->validate([
            'chat_id' => ['required', 'string'],
            'text' => ['required', 'string', 'max:4096'],
        ]);

        $user = Auth::user();
        $orig = Chat::select(['id', 'wilayah', 'contact_number'])->findOrFail($request->chat_id);

        if (! $user->isProvinsi() && $orig->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json([
            'success' => true,
            'tts_text' => $request->text,
            'method' => 'browser_tts',
            'contact' => $orig->contact_number,
        ]);
    }

    /**
     * API endpoint: Auto-match Q&A menggunakan AI.
     * Untuk batch processing manual via web interface.
     */
    public function autoMatchQA(Request $request): JsonResponse
    {
        $limit = $request->input('limit', 50);

        try {
            $stats = $this->qaMatcher->batchAutoMatch($limit);

            return response()->json([
                'success' => true,
                'message' => "Berhasil memproses {$stats['processed']} chat",
                'stats' => $stats,
            ]);
        } catch (\Throwable $e) {
            Log::error('Auto-match QA API error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'Gagal melakukan auto-match',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Hapus satu chat.
     */
    public function destroy(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = Chat::select(['id', 'wilayah', 'media_path'])->findOrFail($id);

        if (! $user->isProvinsi() && $chat->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // Lampiran mengikuti retensi permanen, sehingga soft-delete dapat dipulihkan.

        $chat->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Hapus massal.
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:100']]);

        $user = Auth::user();

        return \DB::transaction(function () use ($request, $user) {
            $chats = Chat::whereIn('id', $request->ids)
                ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
                ->select(['id', 'media_path'])
                ->get();

            $mediaPaths = $chats->pluck('media_path')->filter()->toArray();

            // Lampiran tidak dihapus pada soft-delete; chats:prune menangani retensi.

            $deletedCount = Chat::whereIn('id', $chats->pluck('id'))->delete();

            return response()->json([
                'success' => true,
                'deleted' => $deletedCount,
                'media_deleted' => count($mediaPaths),
            ]);
        });
    }

    /**
     * Webhook dari WA sidecar — menerima pesan masuk.
     *
     * PERUBAHAN PENTING:
     * - Session dicari berdasarkan session_key → ambil wilayah dari session
     * - Notif dikirim ke SEMUA petugas aktif di wilayah tersebut
     */
    public function incoming(Request $request): JsonResponse
    {
        if (! VerifyWaSecret::isValid((string) $request->header('X-WA-Secret'))) {
            return response()->json(['error' => 'Tidak terautentikasi'], 401);
        }

        $data = $request->validate([
            'session_key' => ['required', 'string'],
            'contact_number' => ['required', 'string', 'max:30'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string'],
            'timestamp' => ['nullable', 'string'],
            'message_type' => ['nullable', 'string', 'in:text,audio,image,document,video,sticker'],
            'media_base64' => ['nullable', 'string'],
            'media_filename' => ['nullable', 'string'],
            'transcription' => ['nullable', 'string', 'max:8000'],
            'from_me' => ['nullable', 'boolean'],
            'is_group' => ['nullable', 'boolean'],
            'wa_message_id' => ['nullable', 'string', 'max:255'],
        ]);

        // C2 — ack instan: seluruh pemrosesan berat (media, dedup, AI) dikerjakan queue worker.
        ProcessWaIncomingMessageJob::dispatch($data);

        return response()->json([
            'success' => true,
            'queued' => true,
            'message' => 'Pesan masuk dalam antrean pemrosesan',
        ], 202);
    }

    /**
     * Proses pesan masuk dari sidecar (dipanggil oleh ProcessWaIncomingMessageJob).
     */
    public function processIncoming(array $data): JsonResponse
    {

        // ═══════════════════════════════════════════════════════════════════
        // FILTER: Skip Group & Channel Messages
        // ═══════════════════════════════════════════════════════════════════
        // Channels/Newsletters di WhatsApp punya karakteristik:
        // 1. contact_number mengandung '@newsletter' atau dimulai dengan '120363'
        // 2. is_group = true (untuk beberapa channel)
        // 3. Nama channel biasanya punya emoji dan format khusus
        // 4. contact_number untuk group mengandung '@g.us'

        $sender = $data['contact_number'] ?? '';
        $contactName = $data['contact_name'] ?? '';

        // I3 — validasi & normalisasi nomor +62 (LID 14–15 digit tetap diterima)
        $normalizedIncoming = PhoneNumber::forIncoming($sender);
        if ($normalizedIncoming === null) {
            Log::warning('incoming: nomor kontak tidak valid diabaikan', ['contact' => PhoneNumber::mask($sender)]);

            return response()->json([
                'success' => true,
                'note' => 'Nomor kontak tidak valid (bukan +62) — pesan diabaikan',
            ]);
        }

        // Deteksi channel/newsletter/group
        $isChannel = false;

        // 1. Check if it's a group message
        if (! empty($data['is_group']) || str_contains($sender, '@g.us')) {
            $isChannel = true;
        }

        // 2. Check if it's a newsletter/channel (WhatsApp Newsletter format)
        if (str_contains($sender, '@newsletter')) {
            $isChannel = true;
        }

        // 3. Check if sender starts with '120363' (WhatsApp Channel ID pattern)
        // Format: 120363206867990433@newsletter atau sejenisnya
        if (str_starts_with($sender, '120363')) {
            $isChannel = true;
        }

        // 4. Check contact name patterns yang umum untuk channel
        // Channel biasanya punya emoji, format khusus, atau kata kunci tertentu
        $channelNamePatterns = [
            'Channel', 'Saluran', 'Official', 'Community', 'Komunitas',
            'Newsletter', 'Broadcast', 'Info', 'News', 'Berita',
            'PUBG', 'Mobile Legends', 'Free Fire', 'Gaming',
        ];

        foreach ($channelNamePatterns as $pattern) {
            if (str_contains($contactName, $pattern)) {
                $isChannel = true;
                break;
            }
        }

        // 5. Check jika nama memiliki banyak emoji (ciri khas channel)
        // Count emoji characters - channel biasanya punya 2+ emoji
        preg_match_all('/[\x{1F300}-\x{1F9FF}]/u', $contactName, $emojiMatches);
        if (count($emojiMatches[0]) >= 2) {
            $isChannel = true;
        }

        // 6. Blacklist nama channel spesifik (bisa ditambah sesuai kebutuhan)
        $blacklistedNames = [
            'Belajar Bahasa Jepang 🇯🇵',
            'PUBG MOBILE Indonesia',
            'Mobile Legends',
            'Free Fire Indonesia',
        ];

        foreach ($blacklistedNames as $blacklisted) {
            if (str_contains($contactName, $blacklisted)) {
                $isChannel = true;
                break;
            }
        }

        // Log & skip jika terdeteksi sebagai channel
        if ($isChannel) {
            Log::info('Incoming message from channel/group skipped', [
                'sender' => $sender,
                'contact_name' => $contactName,
                'is_group' => $data['is_group'] ?? false,
            ]);

            return response()->json([
                'success' => true,
                'note' => 'Channel/Group message ignored',
                'reason' => 'Non-private contact detected',
            ]);
        }

        $session = $this->resolveWaSession($data['session_key']);

        if (! $session) {
            Log::warning('incoming: session tidak ditemukan', ['session_key' => $data['session_key']]);

            return response()->json(['error' => 'Session not found', 'session_key' => $data['session_key']], 404);
        }

        $wilayah = $session->wilayah;
        $ownerId = $session->user_id;
        $messageType = $data['message_type'] ?? 'text';
        $mediaPath = null;

        $primaryUser = $ownerId
            ? User::where('id', $ownerId)->where('status', 'aktif')->first()
            : null;

        if (! $primaryUser) {
            $primaryUser = User::where('wilayah', $wilayah)
                ->where('status', 'aktif')
                ->orderByRaw("FIELD(role, 'admin_kabkota', 'koordinator_kabkota', 'admin_provinsi', 'koordinator_provinsi', 'petugas')")
                ->first();
        }

        if (! $primaryUser) {
            Log::warning("incoming: tidak ada user aktif untuk session [{$data['session_key']}]");

            return response()->json(['error' => 'No active user'], 422);
        }

        // Simpan file media jika ada (audio, image, document, video, sticker)
        // B8 — validasi ukuran maksimum & MIME asli (magic bytes) sebelum disimpan.
        if (in_array($messageType, ['audio', 'image', 'document', 'video', 'sticker']) && ! empty($data['media_base64'])) {
            $mediaCheck = MediaValidator::validateBase64(
                (string) $data['media_base64'],
                $messageType,
                (string) ($data['media_filename'] ?? '')
            );

            if (! $mediaCheck['ok']) {
                Log::warning('incoming: media ditolak validasi', [
                    'type' => $messageType,
                    'reason' => $mediaCheck['error'] ?? 'unknown',
                ]);
            } else {
                try {
                    $folder = $this->getMediaFolder($messageType);
                    $filename = $folder.'/'.date('Ymd').'/'.$session->session_key.'_'.time().'_'.Str::lower(Str::random(6)).'.'.$mediaCheck['extension'];
                    Storage::disk('public')->put($filename, $mediaCheck['binary']);
                    $mediaPath = $filename;

                    Log::info("Media file saved: {$filename}", ['type' => $messageType, 'mime' => $mediaCheck['mime'], 'size' => $mediaCheck['size']]);
                } catch (\Throwable $e) {
                    Log::error("Gagal simpan {$messageType}: ".$e->getMessage());
                }
            }
        }

        $fromMe = (bool) ($data['from_me'] ?? false);
        $isGroup = (bool) ($data['is_group'] ?? false);
        $sentiment = 'netral';

        $inboundMessage = $data['message'];
        if ($messageType === 'audio') {
            $inboundMessage = ! empty($data['transcription'])
                ? $data['transcription']
                : '[Pesan Suara]';
        } elseif ($messageType === 'image') {
            $inboundMessage = $data['message'] ?: '[Foto]';
        } elseif ($messageType === 'document') {
            $inboundMessage = $data['message'] ?: '[Dokumen: '.($data['media_filename'] ?? 'file').']';
        } elseif ($messageType === 'video') {
            $inboundMessage = $data['message'] ?: '[Video]';
        } elseif ($messageType === 'sticker') {
            $inboundMessage = '[Stiker]';
        }

        $waMessageId = $data['wa_message_id'] ?? null;
        $contactNumber = $normalizedIncoming;

        // Generate dedup hash — selalu dari konten, bukan wa_message_id
        // agar retry tanpa wa_message_id tetap tertangkap
        $ts = ! empty($data['timestamp'])
            ? Carbon::parse($data['timestamp'])->format('YmdHis')
            : now()->format('YmdHis');
        $dedupHash = md5(
            $contactNumber.'|'.
            ($fromMe ? 'O' : 'I').'|'.
            $inboundMessage.'|'.
            $ts
        );

        // DEDUPLIKASI 1: Jika wa_message_id ada, cek apakah sudah pernah disimpan
        if ($waMessageId) {
            $existing = Chat::where('wa_message_id', $waMessageId)->first();
            if ($existing) {
                return response()->json([
                    'success' => true,
                    'id' => $existing->id,
                    'note' => 'Duplicate message ignored (deduplicated by message_id)',
                ]);
            }
        }

        // DEDUPLIKASI 2: Fallback berbasis dedup_hash (mencakup kontak + isi + waktu)
        $existingDuplicate = Chat::where('dedup_hash', $dedupHash)->first();
        if ($existingDuplicate) {
            if ($waMessageId && ! $existingDuplicate->wa_message_id) {
                $existingDuplicate->update(['wa_message_id' => $waMessageId]);
            }

            return response()->json([
                'success' => true,
                'id' => $existingDuplicate->id,
                'note' => 'Duplicate message ignored (deduplicated by hash)',
            ]);
        }

        // DEDUPLIKASI 3: Jika ini pesan keluar (fromMe), cek apakah sudah ada logAudit yang masuk duluan
        // Window 5 menit untuk mengakomodasi delay webhook WhatsApp
        if ($fromMe) {
            $existingAudit = Chat::where('contact_number', $contactNumber)
                ->where('direction', 'outbound')
                ->where('message', $inboundMessage)
                ->where('timestamp', '>=', now()->subMinutes(5))
                ->whereNull('wa_message_id')
                ->first();

            if ($existingAudit) {
                $existingAudit->update(['wa_message_id' => $waMessageId, 'dedup_hash' => $dedupHash]);

                return response()->json([
                    'success' => true,
                    'id' => $existingAudit->id,
                    'note' => 'Outbound merged with existing audit log',
                ]);
            }
        }

        try {
            $chat = Chat::create([
                'id' => Str::uuid(),
                'wa_message_id' => $waMessageId,
                'dedup_hash' => $dedupHash,
                'user_id' => $primaryUser->id,
                'contact_number' => $contactNumber,
                'contact_name' => $data['contact_name'] ?? null,
                'message' => $inboundMessage,
                'direction' => $fromMe ? 'outbound' : 'inbound',
                'status' => $fromMe ? 'read' : 'unread',
                'wilayah' => $wilayah,
                'region_code' => RegionCodeService::getCode($wilayah),
                'sentiment' => $sentiment,
                'message_type' => $messageType,
                'media_path' => $mediaPath,
                'transcription' => $data['transcription'] ?? null,
                'is_group' => $data['is_group'] ?? false,
                'is_voice_question' => ($messageType === 'audio' && ! $fromMe),
                'audio_duration_seconds' => $messageType === 'audio' ? $this->getAudioDurationFromData($data) : null,
                'timestamp' => ! empty($data['timestamp'])
                                    ? Carbon::parse($data['timestamp'])->setTimezone('Asia/Jakarta')
                                    : Carbon::now('Asia/Jakarta'),
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                // Race condition: Coba cari lagi dengan retry singkat
                sleep(0.1); // 100ms delay untuk memberi kesempatan insert pertama selesai
                $existing = Chat::where('dedup_hash', $dedupHash)->first();
                if ($existing) {
                    if ($waMessageId && ! $existing->wa_message_id) {
                        $existing->update(['wa_message_id' => $waMessageId]);
                    }

                    return response()->json([
                        'success' => true,
                        'id' => $existing->id,
                        'note' => 'Duplicate message caught by database unique constraint',
                    ]);
                }

                // Jika masih tidak ketemu, coba cari by wa_message_id
                if ($waMessageId) {
                    $existing = Chat::where('wa_message_id', $waMessageId)->first();
                    if ($existing) {
                        return response()->json([
                            'success' => true,
                            'id' => $existing->id,
                            'note' => 'Duplicate message caught by wa_message_id',
                        ]);
                    }
                }

                // Terakhir, coba cari by konten + nomor + timestamp (window 10 detik)
                $existing = Chat::where('contact_number', $contactNumber)
                    ->where('message', $inboundMessage)
                    ->where('timestamp', '>=', now()->subSeconds(10))
                    ->first();

                if ($existing) {
                    return response()->json([
                        'success' => true,
                        'id' => $existing->id,
                        'note' => 'Duplicate message caught by content match',
                    ]);
                }

                // Jika benar-benar tidak ketemu, return success (skip duplicate error)
                // Ini lebih baik daripada error 409 yang menyebabkan retry berulang
                Log::warning('Duplicate key exception but no existing record found', [
                    'dedup_hash' => $dedupHash,
                    'wa_message_id' => $waMessageId,
                    'contact' => $contactNumber,
                ]);

                return response()->json([
                    'success' => true,
                    'note' => 'Duplicate prevented by unique constraint (no matching record found, likely deleted)',
                ]);
            }
            throw $e;
        }

        // F4/F5 — eskalasi otomatis berdasarkan kata kunci / keluhan
        if (! $fromMe) {
            $escalation = $this->detectAutoEscalation((string) $chat->message);
            if ($escalation !== null) {
                $chat->update([
                    'needs_human' => true,
                    'priority' => $escalation['priority'],
                    'escalated_at' => now(),
                ]);
            }
        }

        if (! $fromMe && $messageType === 'text' && mb_strlen((string) $chat->message) < 500) {
            AnalyzeChatSentimentJob::dispatch((string) $chat->id);
        }

        if (! $fromMe) {
            EnrichChatMessageJob::dispatch((string) $chat->id);
            ReplyFromReviewedKnowledgeJob::dispatch((string) $chat->id);
        }

        RefreshChatDailyStatsJob::dispatch($chat->timestamp->toDateString(), $wilayah);
        DashboardCacheService::forgetWilayah($wilayah);

        // Broadcast real-time notification
        if (! $fromMe) {
            broadcast(new NewChatMessageEvent($chat))->toOthers();
        }

        // Jika pesan keluar (fromMe), tandai semua pesan masuk sebelumnya sebagai read
        if ($fromMe) {
            Chat::where('contact_number', $contactNumber)
                ->where('wilayah', $wilayah)
                ->where('status', 'unread')
                ->where('direction', 'inbound')
                ->update(['status' => 'read']);

            Log::info("incoming: outbound sync detected for {$contactNumber}, marking preceding inbound as read.");
        }

        $result = [
            'replied' => false,
            'needs_voice_reply' => $messageType === 'audio',
            'type' => $messageType,
        ];

        // Simpan notif ke SEMUA petugas aktif di wilayah ini (polling)
        $notifData = [
            'id' => $chat->id,
            'contact_number' => $chat->contact_number,
            'contact_name' => $chat->contact_name,
            'message' => $chat->message,
            'message_type' => $messageType,
            'timestamp' => $chat->timestamp->toIso8601String(),
            'is_voice' => $messageType === 'audio',
            'needs_voice_reply' => $result['needs_voice_reply'] ?? false,
            'tts_text' => $result['tts_text'] ?? null,
            'transcription' => $result['transcription'] ?? null,
            'summary' => $result['summary'] ?? null,
        ];

        // Broadcast notif ke semua petugas di wilayah
        $this->broadcastToWilayah($wilayah, $notifData, $messageType, $result, $chat->id);

        return response()->json(['success' => true, 'id' => $chat->id, 'type' => $messageType]);
    }

    /**
     * Log audit asinkron dari wa-sidecar (bot independen).
     * Merekam aktivitas auto-reply tanpa memblokir respon.
     */
    public function logAudit(Request $request): JsonResponse
    {
        if (! VerifyWaSecret::isValid((string) $request->header('X-WA-Secret'))) {
            return response()->json(['error' => 'Tidak terautentikasi'], 401);
        }

        $data = $request->validate([
            'session_key' => ['required', 'string'],
            'contact_number' => ['required', 'string'],
            'contact_name' => ['nullable', 'string'],
            'message' => ['nullable', 'string'],
            'direction' => ['required', 'string', 'in:inbound,outbound'],
            'status' => ['nullable', 'string'],
            'message_type' => ['nullable', 'string'],
            'timestamp' => ['nullable', 'string'],
            'is_auto_replied' => ['nullable', 'boolean'],
            'ai_provider' => ['nullable', 'string'],
            'ai_model' => ['nullable', 'string'],
            'response_time' => ['nullable', 'numeric'],
            'trigger_word' => ['nullable', 'string'],
        ]);

        $session = $this->resolveWaSession($data['session_key']);
        if (! $session) {
            return response()->json(['error' => 'Session not found'], 404);
        }

        $timestamp = ! empty($data['timestamp'])
            ? Carbon::parse($data['timestamp'])->setTimezone('Asia/Jakarta')
            : Carbon::now('Asia/Jakarta');

        $contactNumber = $this->normalizeWaContact($data['contact_number']);
        $isOutbound = $data['direction'] === 'outbound';
        $chatId = null;
        $chat = null;

        $dedupHash = md5(
            $contactNumber.'|'.
            ($isOutbound ? 'O' : 'I').'|'.
            ($data['message'] ?? '').'|'.
            $timestamp->format('YmdHis')
        );

        // DEDUPLIKASI: Jika outbound, cek apakah sudah ada record dari webhook incoming (outbound sync)
        // Window 5 menit untuk mengakomodasi delay webhook WhatsApp
        if ($isOutbound) {
            $chat = Chat::where('contact_number', $contactNumber)
                ->where('direction', 'outbound')
                ->where('message', $data['message'])
                ->where('timestamp', '>=', now()->subMinutes(5))
                ->first();

            if ($chat) {
                $chatId = $chat->id;
                $chat->update([
                    'is_auto_replied' => $data['is_auto_replied'] ?? false,
                    'response_time_seconds' => $data['response_time'] ?? null,
                    'dedup_hash' => $dedupHash,
                ]);
            }
        }

        if (! $chat) {
            try {
                $chatId = (string) Str::uuid();
                $chat = Chat::create([
                    'id' => $chatId,
                    'dedup_hash' => $dedupHash,
                    'user_id' => $session->user_id,
                    'contact_number' => $contactNumber,
                    'contact_name' => $data['contact_name'],
                    'message' => $data['message'],
                    'direction' => $data['direction'],
                    'status' => $data['status'] ?? ($data['direction'] === 'inbound' ? 'unread' : 'read'),
                    'wilayah' => $session->wilayah,
                    'region_code' => RegionCodeService::getCode($session->wilayah),
                    'message_type' => $data['message_type'] ?? 'text',
                    'is_auto_replied' => $data['is_auto_replied'] ?? false,
                    'is_group' => true,
                    'timestamp' => $timestamp,
                    'response_time_seconds' => $data['response_time'] ?? null,
                ]);
            } catch (QueryException $e) {
                if ($e->getCode() === '23000') {
                    $existing = Chat::where('dedup_hash', $dedupHash)->first();
                    if ($existing) {
                        return response()->json(['success' => true, 'id' => $existing->id]);
                    }
                    Log::warning('logAudit duplicate key exception, hash: '.$dedupHash);

                    return response()->json(['error' => 'Duplicate entry conflict'], 409);
                }
                throw $e;
            }
        }

        return response()->json(['success' => true, 'id' => $chatId]);
    }

    /**
     * Kirim notif ke semua petugas aktif di wilayah yang sama.
     */
    private function broadcastToWilayah(
        string $wilayah,
        array $notifData,
        string $messageType,
        array $result,
        string $chatId
    ): void {
        // Broadcast hanya ke user yang wilayahnya sama persis dengan wilayah chat.
        // Tidak ada lintas wilayah — notifikasi hanya untuk user di wilayah itu.
        $users = User::active()->get();

        foreach ($users as $u) {
            $isMatch = strtolower($u->wilayah) === strtolower($wilayah);

            if ($isMatch) {
                Cache::put("new_chat_{$u->id}", $notifData, 60);

                if ($messageType === 'audio') {
                    Cache::put("voice_msg_{$u->id}", [
                        'chat_id' => $chatId,
                        'contact' => $notifData['contact_name'] ?? $notifData['contact_number'],
                        'contact_number' => $notifData['contact_number'],
                        'transcription' => $result['transcription'] ?? $notifData['transcription'] ?? '',
                        'summary' => $result['summary'] ?? '',
                        'tts_text' => $result['tts_text'] ?? '',
                        'needs_voice_reply' => $result['needs_voice_reply'] ?? false,
                        'time' => now()->toIso8601String(),
                    ], now()->addMinutes(5));
                }
            }
        }
    }

    /**
     * Invalidate cache dashboard untuk semua user di wilayah.
     */
    private function invalidateWilayahCache(string $wilayah): void
    {
        DashboardCacheService::forgetWilayah($wilayah);
    }

    private function normalizeWaContact(string $number): string
    {
        return PhoneNumber::normalize($number);
    }

    private function safeExt(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return in_array($ext, ['ogg', 'mp3', 'wav', 'm4a', 'opus', 'aac']) ? $ext : 'ogg';
    }

    private function resolveWaSession(string $sessionKey): ?WhatsAppSession
    {
        $session = WhatsAppSession::where('session_key', $sessionKey)
            ->select(['id', 'user_id', 'wilayah', 'session_key'])
            ->first();

        if ($session) {
            return $session;
        }

        if (preg_match('/^wa_user_([a-f0-9]{32})$/i', $sessionKey, $m)) {
            $userId = $this->hex32ToUuid($m[1]);
            $session = WhatsAppSession::where('user_id', $userId)
                ->select(['id', 'user_id', 'wilayah', 'session_key'])
                ->first();

            if ($session) {
                return $session;
            }
        }

        if (str_starts_with($sessionKey, 'session_')) {
            $maybeId = substr($sessionKey, 8);

            return WhatsAppSession::where('user_id', $maybeId)
                ->orWhere('id', $maybeId)
                ->select(['id', 'user_id', 'wilayah', 'session_key'])
                ->first();
        }

        return null;
    }

    private function hex32ToUuid(string $hex): string
    {
        $hex = strtolower($hex);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    /**
     * Get safe file extension based on message type and filename.
     */
    private function getMediaExtension(string $filename, string $messageType): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        // Audio extensions
        if ($messageType === 'audio') {
            return in_array($ext, ['ogg', 'mp3', 'wav', 'm4a', 'opus', 'aac']) ? $ext : 'ogg';
        }

        // Image extensions
        if ($messageType === 'image') {
            return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp']) ? $ext : 'jpg';
        }

        // Document extensions
        if ($messageType === 'document') {
            return in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip', 'rar']) ? $ext : 'pdf';
        }

        // Video extensions
        if ($messageType === 'video') {
            return in_array($ext, ['mp4', 'avi', 'mov', 'mkv', 'webm', 'flv', '3gp']) ? $ext : 'mp4';
        }

        // Sticker (usually webp)
        if ($messageType === 'sticker') {
            return in_array($ext, ['webp', 'png', 'gif']) ? $ext : 'webp';
        }

        return 'bin'; // Fallback for unknown types
    }

    /**
     * Get storage folder path based on message type.
     */
    private function getMediaFolder(string $messageType): string
    {
        return match ($messageType) {
            'audio' => 'voice',
            'image' => 'images',
            'document' => 'documents',
            'video' => 'videos',
            'sticker' => 'stickers',
            default => 'media',
        };
    }

    /**
     * Extract audio duration from webhook data if available.
     */
    private function getAudioDurationFromData(array $data): ?int
    {
        // Check if sidecar sent duration
        if (isset($data['audio_duration']) && is_numeric($data['audio_duration'])) {
            return (int) $data['audio_duration'];
        }

        // Fallback: estimate from file size if media_base64 available
        if (! empty($data['media_base64'])) {
            $size = strlen(base64_decode($data['media_base64']));

            // Rough estimate: ~1KB per second for opus/ogg
            return (int) round($size / 1024);
        }

        return null;
    }

    /**
     * F4/F5 — deteksi eskalasi otomatis ke petugas manusia.
     *
     * @return array{priority: string, reason: string}|null
     */
    private function detectAutoEscalation(string $text): ?array
    {
        $lower = mb_strtolower(trim($text));
        if ($lower === '') {
            return null;
        }

        $humanKeywords = [
            'hubungi petugas', 'bicara dengan petugas', 'bicara dengan admin', 'ngobrol dengan petugas',
            'operator', 'manusia', 'petugas manusia', 'talk to human', 'mau komplain', 'ingin komplain',
            'keluhan', 'lapor', 'laporkan', 'tidak puas', 'minta atasan',
        ];

        foreach ($humanKeywords as $keyword) {
            if (str_contains($lower, $keyword)) {
                return ['priority' => 'high', 'reason' => 'human_request'];
            }
        }

        $urgentKeywords = ['segera', 'darurat', 'mendesak', 'penting sekali', 'urgent', 'deadline', 'besok terakhir'];
        foreach ($urgentKeywords as $keyword) {
            if (str_contains($lower, $keyword)) {
                return ['priority' => 'high', 'reason' => 'urgency'];
            }
        }

        $negativeKeywords = ['marah', 'kecewa', 'parah', 'tidak bisa', 'gagal terus', 'error terus', 'lambat sekali', 'mengecewakan'];
        foreach ($negativeKeywords as $keyword) {
            if (str_contains($lower, $keyword)) {
                return ['priority' => 'high', 'reason' => 'negative_sentiment'];
            }
        }

        return null;
    }
}
