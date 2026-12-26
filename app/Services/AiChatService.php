<?php

namespace App\Services;

use App\Models\AIChat;
use App\Models\AIChatSession;
use App\Models\Chat;
use App\Models\User;
use App\Services\AI\AIAgentService;
use App\Services\AI\AIFailoverService;
use App\Services\AI\AIProviderManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiChatService
{
    public function __construct(
        private readonly AIProviderManager $ai,
        private readonly AIFailoverService $failover,
        private readonly AiDatabaseService $dbContext,
        private readonly AIAgentService $agent,
    ) {}

    public function listSessions(User $user, ?string $search = null)
    {
        $q = AIChatSession::where('user_id', $user->id)
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_message_at');

        if ($search) {
            $q->where('title', 'like', '%'.$search.'%');
        }

        return $q->get(['id', 'title', 'is_pinned', 'last_message_at', 'created_at']);
    }

    public function createSession(User $user, ?string $title = null): AIChatSession
    {
        return AIChatSession::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'title' => $title ?? 'Percakapan Baru',
            'last_message_at' => now(),
        ]);
    }

    public function renameSession(User $user, string $sessionId, string $title): bool
    {
        return (bool) AIChatSession::where('id', $sessionId)
            ->where('user_id', $user->id)
            ->update(['title' => mb_substr($title, 0, 120)]);
    }

    public function deleteSession(User $user, string $sessionId): bool
    {
        $session = AIChatSession::where('id', $sessionId)
            ->where('user_id', $user->id)
            ->first();

        if (! $session) {
            return false;
        }

        AIChat::where('session_uuid', $sessionId)->delete();
        $session->delete();

        return true;
    }

    public function getHistory(User $user, string $sessionId): array
    {
        $session = AIChatSession::where('id', $sessionId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        return AIChat::where('session_uuid', $session->id)
            ->orderBy('id')
            ->get(['id', 'role', 'message', 'created_at'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'role' => $c->role,
                'content' => $c->message,
                'time' => $c->created_at?->toIso8601String(),
            ])
            ->toArray();
    }

    public function chat(User $user, string $sessionId, string $message, bool $useDbContext = true): array
    {
        $session = AIChatSession::where('id', $sessionId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        AIChat::create([
            'session_id' => $sessionId,
            'session_uuid' => $sessionId,
            'user_id' => $user->id,
            'role' => 'user',
            'message' => $message,
        ]);

        $history = AIChat::where('session_uuid', $sessionId)
            ->orderByDesc('id')->limit(10)
            ->get()->reverse()->values()
            ->map(fn ($c) => ['role' => $c->role, 'content' => $c->message])
            ->toArray();

        if (count($history) > 10) {
            $history = array_slice($history, -10);
        }

        // Classify query complexity for model routing
        $complexity = $this->classifyComplexity($message);

        // Build context with smart data loading
        $systemPrompt = $this->buildAdminSystemPrompt($user, $useDbContext, $message);
        $userPrompt = $this->formatUserPrompt($history);

        // Determine max_tokens based on complexity
        $maxTokens = $complexity === 'high' ? 3000 : ($complexity === 'medium' ? 1600 : 800);

        // Try AI provider first, fallback to local database response
        try {
            // B6 — gunakan failover + circuit breaker per provider
            $result = $this->failover->generate($userPrompt, [
                'max_tokens' => $maxTokens,
                'system' => $systemPrompt,
                'complexity' => $complexity,
            ]);

            $reply = $result['success'] ? (string) $result['response'] : '';

            // If AI returns fallback error message, use local response instead
            if ($reply === '' || $this->isFallbackMessage($reply)) {
                $reply = $this->generateLocalResponse($user, $message);
            }
        } catch (\Throwable $e) {
            // AI completely unavailable - use local database response
            Log::warning('AI unavailable for chatbot, using local response', [
                'error' => $e->getMessage(),
            ]);
            $reply = $this->generateLocalResponse($user, $message);
        }

        AIChat::create([
            'session_id' => $sessionId,
            'session_uuid' => $sessionId,
            'user_id' => $user->id,
            'role' => 'assistant',
            'message' => $reply,
        ]);

        if ($session->title === 'Percakapan Baru') {
            $session->update(['title' => mb_substr($message, 0, 50)]);
        }

        $session->update(['last_message_at' => now()]);

        return ['reply' => $reply, 'session_id' => $sessionId];
    }

    /**
     * Check if AI response is a fallback/error message
     */
    private function isFallbackMessage(string $reply): bool
    {
        $fallbackPatterns = [
            'AI cloud sedang tidak tersedia',
            'tidak tersedia',
            'silakan coba lagi',
            'mohon maaf',
            'maaf, terjadi kesalahan',
            '[FALLBACK]',
        ];

        $lower = mb_strtolower($reply);
        foreach ($fallbackPatterns as $pattern) {
            if (str_contains($lower, mb_strtolower($pattern))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate response from database without AI - smart local fallback
     */
    public function generateLocalResponse(User $user, string $message): string
    {
        $filters = $this->dbContext->extractFilters($message);
        $msg = mb_strtolower(trim($message));

        // Route to appropriate method based on intent
        // Each returns null if it can't handle, falling through to the next

        // Sentiment queries
        if ($this->matchesAny($msg, ['negatif', 'keluhan', 'marah', 'kecewa', 'sentimen negatif'])) {
            return $this->dbContext->getMessagesBySentiment($user, 'negatif', $filters);
        }
        if ($this->matchesAny($msg, ['positif', 'puas', 'bagus', 'senang', 'terima kasih', 'makasih', 'sentimen positif'])) {
            return $this->dbContext->getMessagesBySentiment($user, 'positif', $filters);
        }
        if ($this->matchesAny($msg, ['netral', 'sentimen netral', 'sentimen'])) {
            return $this->dbContext->getMessagesBySentiment($user, 'netral', $filters);
        }

        // Stats by region
        if ($this->matchesAny($msg, ['wilayah', 'statistik', 'data pesan', 'semua wilayah',
            'per wilayah', 'masing-masing', 'seluruh wilayah', 'provinsi'])) {
            return $this->dbContext->getStatsByRegion($user, $filters['region']);
        }

        // Response time
        if ($this->matchesAny($msg, ['respon', 'waktu', 'kecepatan', 'sla', 'lambat', 'cepat',
            'detik', 'menit', 'response time'])) {
            return $this->dbContext->getResponseTimeStats($user, $filters);
        }

        // Audio/voice
        if ($this->matchesAny($msg, ['audio', 'suara', 'voice', 'pesan suara', 'voice note'])) {
            return $this->dbContext->getAudioStats($user, $filters);
        }

        // Auto-reply
        if ($this->matchesAny($msg, ['auto', 'otomatis', 'bot', 'replied', 'balas otomatis'])) {
            return $this->dbContext->getAutoReplyStats($user, $filters);
        }

        // Handover/escalation
        if ($this->matchesAny($msg, ['eskalasi', 'handover', 'komplain', 'dialihkan',
            'diteruskan', 'petugas lain'])) {
            return $this->dbContext->getHandoverAdvanced($user, $filters);
        }

        // Top contacts
        if ($this->matchesAny($msg, ['aktif', 'sering', 'top', 'terbanyak', 'teratas',
            'paling', 'kontak aktif', 'nomor aktif'])) {
            return $this->dbContext->getTopContacts($user, $filters);
        }

        // Contacts
        if ($this->matchesAny($msg, ['kontak', 'nomor', 'siapa', 'menghubungi', 'contact'])) {
            return $this->dbContext->getContactsAdvanced($user, $filters);
        }

        // Messages/chat
        if ($this->matchesAny($msg, ['chat', 'pesan', 'terbaru', 'terakhir', 'percakapan',
            'inbound', 'outbound', 'masuk', 'keluar'])) {
            return $this->dbContext->getMessagesAdvanced($user, $filters);
        }

        // Daily stats
        if ($this->matchesAny($msg, ['harian', 'hari ini', 'kemarin', 'minggu ini', 'bulan ini',
            'tanggal', 'per hari', 'tren'])) {
            return $this->dbContext->getDailyStats($user, $filters);
        }

        // FAQ
        if ($this->matchesAny($msg, ['faq', 'pertanyaan berulang', 'sering ditanya',
            'pertanyaan umum', 'knowledge'])) {
            return $this->dbContext->getFaqStats($user);
        }

        // Comparison
        if ($this->matchesAny($msg, ['banding', 'perbandingan', 'naik', 'turun', 'selisih',
            'lebih banyak', 'lebih sedikit', 'perbedaan'])) {
            return $this->dbContext->getComparisonStats($user)."\n\n".$this->dbContext->getStatsByRegion($user, $filters['region']);
        }

        // Summary/report
        if ($this->matchesAny($msg, ['laporan', 'ringkasan', 'aktivitas', 'kondisi',
            'situasi', 'gambaran', 'overview'])) {
            return "📊 LAPORAN RINGKASAN\n\n"
                .$this->dbContext->getChatStats($user)."\n\n"
                .$this->dbContext->getComparisonStats($user)."\n\n"
                .$this->dbContext->getResponseTimeStats($user, $filters);
        }

        // Phone number lookup
        if ($filters['phone']) {
            return $this->dbContext->getPhoneDetails($user, $message);
        }

        // Date range queries
        if ($filters['date_from']) {
            return $this->dbContext->getMessagesByDateRange($user, $filters);
        }

        // Default: comprehensive overview
        return $this->getDefaultLocalResponse($user, $message);
    }

    /**
     * Check if message matches any keyword
     */
    private function matchesAny(string $msg, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($msg, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Default response when no specific intent detected
     */
    private function getDefaultLocalResponse(User $user, string $message): string
    {
        $msg = mb_strtolower(trim($message));

        // Check for unreasonable/out-of-domain questions
        $unreasonablePatterns = [
            '1+1', '2+2', 'hitung', 'tambah', 'kurang', 'kali', 'bagi', 'math',
            'cerita', 'dongeng', 'puisi', 'lagu', 'lucu', 'lelucon', 'joke',
            'hack', 'crack', 'password', 'pinjam', 'transfer', 'kirim uang',
            'buatkan', 'gambarkan', 'foto', 'gambar',
        ];

        foreach ($unreasonablePatterns as $pattern) {
            if (str_contains($msg, $pattern)) {
                $wilayah = $user->wilayah ?? 'BPS';

                return "Mohon maaf, saya adalah asisten AI SIMPAN WA untuk PST BPS {$wilayah}. "
                    .'Saya khusus membantu mengakses data chat WhatsApp, statistik per wilayah, '
                    .'informasi kontak, dan data operasional PST. '
                    ."Silakan ajukan pertanyaan terkait data dan informasi yang tersedia di sistem.\n\n"
                    .'Tips: coba tanyakan "Data per wilayah" atau "Chat terbaru" untuk memulai.';
            }
        }

        $stats = $this->dbContext->getChatStats($user);
        $allRegions = implode(', ', $this->dbContext->getAllWilayah());
        $wilayah = $user->wilayah ?? 'BPS';

        return "🤖 Asisten SIMPAN WA {$wilayah}\n\n"
            ."Saya bisa membantu Anda mengakses data dari database.\n\n"
            ."Wilayah tersedia: {$allRegions}\n\n"
            ."Contoh pertanyaan:\n\n"
            ."📊 Statistik:\n"
            ."  - Data per wilayah: Lihat statistik semua wilayah\n"
            ."  - Berapa pesan masuk di Pangkalpinang?\n"
            ."  - Statistik Bangka Barat\n"
            ."  - Data pesan bulan Juni\n\n"
            ."💬 Chat:\n"
            ."  - Tampilkan chat negatif\n"
            ."  - 5 chat terbaru\n"
            ."  - Pesan dengan sentimen positif\n\n"
            ."👥 Kontak:\n"
            ."  - Kontak paling aktif\n"
            ."  - Kontak dari Pangkalpinang\n"
            ."  - Detail nomor 62819xxxxxxx\n\n"
            ."⏱️ Performa:\n"
            ."  - Waktu rata-rata respon\n"
            ."  - Berapa waktu respon?\n\n"
            ."🎤 Audio dan Eskalasi:\n"
            ."  - Statistik pesan suara\n"
            ."  - Riwayat eskalasi\n\n"
            ."{$stats}";
    }

    /**
     * Classify query complexity for model routing and token allocation.
     * - low: simple lookups, greetings, single fact
     * - medium: multi-part questions, comparisons, stats
     * - high: analysis, trends, correlations, detailed reports
     */
    private function classifyComplexity(string $message): string
    {
        $msg = mb_strtolower(trim($message));

        // Short messages are simple
        if (strlen($message) < 30) {
            return 'low';
        }

        // Multiple questions = higher complexity
        $qCount = substr_count($msg, '?');
        if ($qCount >= 3) {
            return 'high';
        }
        if ($qCount >= 2) {
            return 'medium';
        }

        // Analytical keywords trigger higher complexity
        $highTriggers = [
            'analisa', 'analisis', 'sebab', 'akibat', 'hubungan', 'korelasi',
            'rekomendasi', 'saran', 'pendapat', 'menurut', 'prediksi',
            'perkiraan', 'bandingkan', 'perbedaan', 'persamaan',
            'tren', 'pola', 'kecenderungan', 'peningkatan', 'penurunan',
            'rata-rata', 'distribusi', 'persentase', 'proporsi',
            'efektivitas', 'evaluasi', 'dampak', 'pengaruh',
        ];
        foreach ($highTriggers as $trigger) {
            if (str_contains($msg, $trigger)) {
                return 'high';
            }
        }

        // Medium triggers
        $mediumTriggers = [
            'berapa', 'bagaimana', 'mengapa', 'kenapa', 'kapan', 'siapa',
            'tolong', 'bantuan', 'jelaskan', 'detail', 'rinci',
            'statistik', 'data', 'laporan', 'ringkasan', 'semua',
            'per', 'setiap', 'masing-masing', 'seluruh wilayah',
        ];
        foreach ($mediumTriggers as $trigger) {
            if (str_contains($msg, $trigger)) {
                return 'medium';
            }
        }

        // Long messages are at least medium
        if (strlen($message) > 150) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Prompt untuk Bot Chat AI — compact, directive, data-focused
     */
    public function buildAdminSystemPrompt(User $user, bool $useDbContext = true, ?string $userMessage = null): string
    {
        $role = $user->role ?? 'petugas';
        $wilayah = $user->wilayah ?? 'BPS';

        $base = "Anda adalah asisten AI cerdas untuk {$role} PST {$wilayah}.\n"
            ."Sistem: SIMPAN WA — Sistem Informasi Percakapan WhatsApp BPS.\n\n"
            ."TUGAS ANDA:\n"
            .'Anda menjawab pertanyaan ADMIN tentang data chat WhatsApp, statistik wilayah, performa petugas, dan informasi operasional. '
            ."Gunakan KONTEKS DATABASE di bawah untuk menjawab. Jika konteks tidak cukup, akui keterbatasan Anda dan sarankan pertanyaan alternatif.\n\n"
            ."ATURAN FORMAT:\n"
            ."- Gunakan Bahasa Indonesia yang baik dan benar. JANGAN pakai bahasa lain.\n"
            ."- Tulis angka sebagai digit (150, bukan seratus lima puluh).\n"
            ."- Gunakan bullet point (-) dan nomor (1. 2. 3.). JANGAN pakai | --- === atau simbol tabel.\n"
            ."- Setiap data statistik WAJIB menyertakan wilayah dan periode.\n"
            ."- Gunakan emoji hemat: 📊 💬 👥 ⏱️ 🎤 📱 saja.\n"
            ."- Jika data tidak ditemukan: katakan jujur dan beri alternatif pertanyaan.\n"
            ."- Jawab serumit dan selengkap mungkin. Jika admin bertanya analisis, berikan analisis data yang dalam dengan angka dan perbandingan.\n"
            ."- Jika admin menanyakan chat/percakapan dari nomor tertentu atau topik tertentu, KELUARKAN SELURUH ISI PESAN. Jangan dipotong/disarikan. Tampilkan pesan lengkapnya.\n"
            ."- URUTKAN CHAT BERDASARKAN WAKTU (timestamp) dari PALING LAMA ke PALING BARU (15:23 → 15:27 → 15:30) agar percakapan terbaca berurutan. Jangan dibalik atau diacak.\n"
            ."- TIDAK perlu menyapa berulang kali. Langsung ke jawaban.\n\n"
            ."STRUKTUR DATABASE:\n"
            .'Tabel utama: chats (pesan WA), users (petugas), handover_logs (eskalasi), whatsapp_sessions (koneksi WA), '
            .'faq_clusters (FAQ), chat_daily_stats (statistik harian), knowledge_items (Q&A), '
            .'message_tags (tag AI), repeated_question_stats (pertanyaan berulang), '
            ."ai_operations (operasi AI), activity_logs (log aktivitas), user_login_logs (log login).\n";

        if ($useDbContext) {
            $ctx = $this->dbContext->buildContextForUser($user, null, $userMessage);
            $base .= "\n--- KONTEKS DATABASE ---\n{$ctx}\n--- AKHIR KONTEKS ---";
        }

        $base .= "\n\n⚠️ INGAT: Anda adalah asisten SIMPAN WA. Jawab dalam Bahasa Indonesia. Data yang diberikan adalah data riil dari database. Gunakan data tersebut untuk memberikan jawaban yang akurat dan informatif.";

        return $base;
    }

    /**
     * Format user message + history (tanpa system prompt — dikirim via options['system'])
     */
    private function formatUserPrompt(array $history): string
    {
        if (empty($history)) {
            return 'Pertanyaan: ';
        }

        $lastQuestion = end($history)['content'];
        $historyPop = array_slice($history, 0, -1);

        $prompt = "--- RIWAYAT PERCAKAPAN ---\n\n";

        foreach ($historyPop as $msg) {
            $role = $msg['role'] === 'user' ? 'Pertanyaan' : 'Jawaban';
            $content = mb_strlen($msg['content']) > 3000 ? mb_substr($msg['content'], 0, 3000).'...(dipotong)' : $msg['content'];
            $prompt .= "{$role}: {$content}\n\n";
        }

        $prompt .= "--- PERTANYAAN BARU ---\n\nPertanyaan: {$lastQuestion}\n\nJawaban:";

        if (mb_strlen($prompt) > 12000) {
            $prompt = "--- PERTANYAAN BARU ---\n\nPertanyaan: {$lastQuestion}\n\nJawaban:";
        }

        return $prompt;
    }
}
