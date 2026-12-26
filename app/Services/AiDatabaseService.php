<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\HandoverLog;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Support\PhoneNumber;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Complete Database Access Layer for AI Chatbot
 * Reads ALL tables dynamically with their actual contents.
 * All models work together — AI has full data awareness.
 */
class AiDatabaseService
{
    private const MONTH_MAP = [
        'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
        'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
        'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
    ];

    private const MEDIUM_LIMIT = 15;

    private const LARGE_LIMIT = 10;

    /**
     * Build comprehensive context — RBAC applied per user role.
     * Admin Provinsi: akses seluruh database.
     * Admin Kabkota / Koordinator / Petugas: hanya data wilayahnya sendiri.
     */
    private const MAX_CONTEXT_CHARS = 12000;

    public function buildContextForUser(User $user, ?string $intent = null, ?string $userMessage = null): string
    {
        $msg = mb_strtolower(trim($userMessage ?? ''));
        $filters = $this->extractFilters($userMessage ?? '');

        $parts = [];

        // Always include full summary
        $parts[] = $this->buildFullSummary($user);

        // When phone number is mentioned, include FULL chat history (not just stats)
        if ($filters['phone']) {
            $parts[] = $this->getFullChatHistory($user, $filters['phone']);
        }

        // Add recent conversations for chat/message queries
        if ($this->matchesIntent($msg, [
            'terbaru', 'terakhir', 'baru', 'recent', 'chat', 'pesan',
            'percakapan', 'hari ini', 'kemarin', 'tadi',
        ])) {
            $parts[] = $this->buildRecentConversations($user);
        }

        // For topic-specific queries, search chats by topic keywords
        $topicKeywords = ['kemiskinan', 'inflasi', 'pdrb', 'penduduk', 'tenaga kerja',
            'pertumbuhan', 'ekonomi', 'data', 'statistik', 'survei', 'sensus',
            'pengangguran', 'pendidikan', 'kesehatan', 'ekspor', 'impor',
            'harga', 'pangan', 'pertanian', 'industri', 'pariwisata'];
        $hasTopic = false;
        foreach ($topicKeywords as $kw) {
            if (str_contains($msg, $kw)) {
                $parts[] = $this->getChatsByTopic($user, $msg);
                $hasTopic = true;
                break;
            }
        }

        // Targeted: only include schema + data for tables relevant to the query
        $relevantTables = $this->detectRelevantTables($msg);
        if (! empty($relevantTables)) {
            $parts[] = $this->buildTargetedTableData($user, $relevantTables);
        }

        $result = implode("\n\n", array_filter($parts));

        // Conditional deep-dives — provide actual data the AI can reference
        if (mb_strlen($result) < self::MAX_CONTEXT_CHARS) {
            if ($filters['region']) {
                $result .= "\n\n".mb_substr($this->getChatStatsByRegion($user, $filters['region']), 0, 500);
            }
            if (! $filters['phone']) {
                if ($this->matchesIntent($msg, ['negatif', 'keluhan', 'marah', 'kecewa'])) {
                    $result .= "\n\n".$this->getMessagesBySentiment($user, 'negatif', $filters);
                } elseif ($this->matchesIntent($msg, ['positif', 'puas', 'bagus', 'senang'])) {
                    $result .= "\n\n".$this->getMessagesBySentiment($user, 'positif', $filters);
                }
            }
            if ($this->matchesIntent($msg, ['respon', 'waktu', 'kecepatan', 'sla', 'lambat', 'cepat'])) {
                $result .= "\n\n".mb_substr($this->getResponseTimeStats($user, $filters), 0, 500);
            }
            if ($this->matchesIntent($msg, ['eskalasi', 'handover', 'dialihkan', 'komplain'])) {
                $result .= "\n\n".mb_substr($this->getHandoverAdvanced($user, $filters), 0, 500);
            }
            if ($this->matchesIntent($msg, ['perbandingan', 'banding', 'naik', 'turun', 'selisih'])) {
                $result .= "\n\n".mb_substr($this->getComparisonStats($user), 0, 500);
            }
        }

        // Hard cap
        if (mb_strlen($result) > self::MAX_CONTEXT_CHARS) {
            $result = mb_substr($result, 0, self::MAX_CONTEXT_CHARS)
                ."\n\n[Konteks dipotong karena terlalu panjang]";
        }

        return $result;
    }

    /**
     * Detect which tables are relevant based on user message keywords.
     */
    private function detectRelevantTables(string $msg): array
    {
        $map = [
            'handover_logs' => ['eskalasi', 'handover', 'dialihkan', 'komplain', 'alien',
                'diteruskan', 'lanjut', 'handle', 'petugas lain',
                'bukan bidang', 'bukan tugas'],
            'whatsapp_sessions' => ['wa', 'whatsapp', 'koneksi', 'sesi', 'terhubung',
                'disconnect', 'qr', 'scan', 'nomor wa', 'sidecar'],
            'faq_clusters' => ['faq', 'pertanyaan', 'berulang', 'sering', 'umum',
                'cluster', 'klasifikasi'],
            'repeated_question_stats' => ['faq', 'pertanyaan', 'berulang', 'sering', 'repeat',
                'hit_count', 'question'],
            'knowledge_items' => ['pengetahuan', 'knowledge', 'q&a', 'qa', 'tanya jawab',
                'solusi', 'jawaban', 'panduan'],
            'activity_logs' => ['aktivitas', 'log', 'login', 'logout', 'masuk sistem',
                'kapan', 'siapa', 'user'],
            'handover_logs' => ['eskalasi', 'handover', 'dialihkan'],
            'users' => ['user', 'petugas', 'admin', 'staf', 'pegawai', 'siapa',
                'akun', 'pengguna'],
            'user_login_logs' => ['login', 'logout', 'masuk', 'keluar sistem', 'akses'],
            'message_tags' => ['tag', 'label', 'topik', 'klasifikasi ai', 'intent'],
            'chat_daily_stats' => ['harian', 'harian', 'per hari', 'tren', 'grafik',
                'mingguan', 'bulanan', 'rata-rata per'],
            'ai_operations' => ['operasi ai', 'ai operation', 'enrich', 'proses ai',
                'ai sedang', 'status ai'],
            'ai_chat_sessions' => ['sesi chat', 'riwayat chat ai', 'bot chat'],
            'ai_chats' => ['riwayat chat ai', 'pesan bot', 'ai chat'],
            'ai_models' => ['model ai', 'ai model', 'provider ai'],
            'provider_api_keys' => ['api key', 'kunci api', 'provider'],
        ];

        $relevant = ['chats']; // chats is always relevant
        foreach ($map as $table => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($msg, $kw)) {
                    $relevant[] = $table;
                    break;
                }
            }
        }

        return array_unique($relevant);
    }

    /**
     * Build compact table data only for specified tables.
     */
    private function buildTargetedTableData(User $user, array $tables): string
    {
        $parts = ['DATA TABEL TERKAIT:'];

        foreach ($tables as $table) {
            if (! in_array($table, $this->getAllTables(), true)) {
                continue;
            }

            $count = $this->scopedCount($user, $table);
            if ($count === 0) {
                $parts[] = "{$table}: (kosong)";

                continue;
            }

            $cols = Schema::getColumnListing($table);
            $colList = implode(', ', $cols);

            $limit = $count > 20 ? 5 : $count;
            $query = $this->scopedQuery($user, $table);

            // Use timestamp ordering for chats, id for other tables
            if ($table === 'chats') {
                $query->orderBy('timestamp');
            } else {
                $query->orderByDesc('id');
            }

            $rows = $query->limit($limit)->get();

            $rowLines = [];
            foreach ($rows as $row) {
                $vals = [];
                foreach ($cols as $col) {
                    $val = $row->$col ?? '';
                    if ($val === '' || $val === null) {
                        continue;
                    }
                    if (in_array($col, ['password', 'api_key_encrypted', 'encrypted_key', 'remember_token', 'qr_code'])) {
                        continue;
                    }
                    $v = is_string($val) ? $val : json_encode($val);
                    // Only truncate very long non-message fields; keep message full
                    if ($col !== 'message' && $col !== 'transcription') {
                        $v = mb_substr($v, 0, 80);
                    }
                    $vals[] = "{$col}={$v}";
                }
                if (! empty($vals)) {
                    $rowLines[] = '  | '.implode(', ', $vals);
                }
            }

            $label = $count > $limit ? "{$table} ({$count} total, {$limit} sampel)" : "{$table} ({$count})";
            $parts[] = $label."\n  Kolom: {$colList}".(empty($rowLines) ? '' : "\n".implode("\n", $rowLines));
        }

        return implode("\n\n", $parts);
    }

    /**
     * Recent WhatsApp conversations — formatted for easy AI reading.
     * Full message text included — no truncation.
     */
    private function buildRecentConversations(User $user): string
    {
        $isProvinsi = $user->isProvinsi();
        $wilayah = $user->wilayah;

        $query = Chat::query()
            ->select(['contact_number', 'contact_name', 'message', 'direction', 'timestamp', 'wilayah', 'is_auto_replied', 'sentiment'])
            ->when(! $isProvinsi, fn ($q) => $q->where('chats.wilayah', $wilayah))
            ->orderByDesc('timestamp')
            ->limit(15);

        if ($isProvinsi && $wilayah) {
            $query->where('chats.wilayah', $wilayah);
        }

        $chats = $query->get();

        if ($chats->isEmpty()) {
            return '';
        }

        $lines = ['PERCAKAPAN WHATSAPP TERBARU (15 pesan terakhir):'];

        foreach ($chats as $c) {
            $arah = $c->direction === 'inbound' ? 'MASYARAKAT' : 'PETUGAS';
            $auto = $c->is_auto_replied ? ' [AUTO]' : '';
            $waktu = $c->timestamp ? $c->timestamp->format('d M Y H:i') : '—';
            $label = $c->contact_name ?: $c->contact_number;
            $lines[] = "- [{$waktu}] {$label} ({$arah}{$auto}, {$c->wilayah}): {$c->message}";
        }

        return implode("\n", $lines);
    }

    /**
     * Build compact schema — table names with column count.
     */
    private function buildSchemaOverview(User $user): string
    {
        $scope = $user->isProvinsi() ? 'Seluruh Wilayah' : $user->wilayah;
        $lines = ["STRUKTUR DATABASE LENGKAP ({$scope}):"];

        foreach ($this->getAllTables() as $table) {
            $count = $this->scopedCount($user, $table);
            $cols = Schema::getColumnListing($table);
            $colList = implode(', ', $cols);
            $lines[] = "- {$table} ({$count} baris): {$colList}";
        }

        return implode("\n", $lines);
    }

    /**
     * Build compact contents of ALL tables — RBAC applied.
     * Provinsi: semua data. Kabkota: hanya data wilayahnya.
     */
    private function buildAllTableContents(User $user): string
    {
        $parts = ['DATA SELURUH TABEL:'];

        foreach ($this->getAllTables() as $table) {
            $count = $this->scopedCount($user, $table);
            if ($count === 0) {
                $parts[] = "{$table}: (kosong)";

                continue;
            }

            $isLarge = $count > self::MEDIUM_LIMIT;
            $limit = $isLarge ? self::LARGE_LIMIT : $count;
            $label = $isLarge ? "{$table} ({$count} total, {$limit} terbaru)" : "{$table} ({$count})";

            $query = $this->scopedQuery($user, $table);
            $columns = Schema::getColumnListing($table);

            $orderCol = $table === 'chats' ? 'timestamp' : 'id';
            $orderDir = $table === 'chats' ? 'asc' : 'desc';
            $rows = (clone $query)
                ->orderBy($orderCol, $orderDir)
                ->limit($limit)
                ->get();

            $rowLines = [];
            foreach ($rows as $row) {
                $vals = [];
                foreach ($columns as $col) {
                    $val = $row->$col ?? '';
                    if ($val === '' || $val === null) {
                        continue;
                    }
                    if (in_array($col, ['password', 'api_key_encrypted', 'encrypted_key', 'remember_token', 'qr_code'])) {
                        continue;
                    }
                    $v = is_string($val) ? $val : json_encode($val);
                    $v = mb_substr($v, 0, 80);
                    $vals[] = "{$col}={$v}";
                }
                if (! empty($vals)) {
                    $rowLines[] = '  | '.implode(', ', $vals);
                }
            }

            $parts[] = $label.(empty($rowLines) ? '' : "\n".implode("\n", $rowLines));
        }

        return implode("\n\n", $parts);
    }

    /**
     * Aggregate summary — RBAC applied.
     */
    private function buildFullSummary(User $user): string
    {
        $isProvinsi = $user->isProvinsi();
        $wilayah = $user->wilayah;

        $chatQuery = Chat::query()->when(! $isProvinsi, fn ($q) => $q->where('wilayah', $wilayah));
        $userQuery = User::where('status', 'aktif')->when(! $isProvinsi, fn ($q) => $q->where('wilayah', $wilayah));

        $totalChats = (clone $chatQuery)->count();
        $inbound = (clone $chatQuery)->where('direction', 'inbound')->count();
        $outbound = (clone $chatQuery)->where('direction', 'outbound')->count();
        $unread = (clone $chatQuery)->where('status', 'unread')->count();
        $autoReplied = (clone $chatQuery)->where('is_auto_replied', true)->count();
        $audio = (clone $chatQuery)->where('message_type', 'audio')->count();
        $negatif = (clone $chatQuery)->where('sentiment', 'negatif')->count();
        $positif = (clone $chatQuery)->where('sentiment', 'positif')->count();
        $uniqueContacts = (clone $chatQuery)->where('direction', 'inbound')->distinct('contact_number')->count('contact_number');
        $todayChats = (clone $chatQuery)->whereDate('timestamp', today())->count();
        $avgResponseTime = (clone $chatQuery)->whereNotNull('response_time_seconds')->avg('response_time_seconds');
        $totalUsers = (clone $userQuery)->count();

        $waQuery = WhatsAppSession::query()->when(! $isProvinsi, fn ($q) => $q->where('wilayah', $wilayah));
        $connectedWA = (clone $waQuery)->where('connected', true)->count();

        $handoverQuery = HandoverLog::query();
        if (! $isProvinsi) {
            $chatIds = Chat::where('wilayah', $wilayah)->pluck('id');
            $handoverQuery->whereIn('chat_id', $chatIds);
        }
        $handoverTotal = (clone $handoverQuery)->count();

        $autoPercent = $inbound > 0 ? round(($autoReplied / $inbound) * 100, 1) : 0;
        $avgResp = $avgResponseTime ? round($avgResponseTime) : 0;

        $scope = $isProvinsi ? 'seluruh wilayah' : $wilayah;

        return "RINGKASAN DATABASE ({$scope}):\n"
            ."CHATS: {$totalChats} total ({$inbound} masuk, {$outbound} keluar) "
            ."dari {$uniqueContacts} kontak unik. "
            ."Hari ini: {$todayChats} pesan. "
            ."Belum dibaca: {$unread}. "
            ."Auto-reply: {$autoReplied} ({$autoPercent}%). "
            ."Audio: {$audio}. "
            ."Sentimen positif: {$positif}, negatif: {$negatif}. "
            ."Rata-rata response time: {$avgResp} detik.\n"
            ."USERS: {$totalUsers} petugas aktif. "
            ."WA TERHUBUNG: {$connectedWA} sesi. "
            ."ESKALASI: {$handoverTotal} total.";
    }

    /**
     * Build feature overview — describes all SIMPAN WA features.
     */
    private function buildFeatureOverview(User $user): string
    {
        return "FITUR SISTEM SIMPAN WA:\n"
            ."- Dashboard: ringkasan real-time (total chat, kontak unik, sentimen, voice, response time, tren per minggu, chat terbanyak, evaluasi AI). Bisa filter periode dan wilayah.\n"
            ."- Dokumentasi Chat: arsip percakapan dengan filter (wilayah, status, sentimen, tanggal, kontak). Lihat thread percakapan, balas pesan, replay otomatis, saran AI dari Knowledge Base, kirim TTS.\n"
            ."- Balas Suara (TTS): transkripsi pesan audio, lihat jawaban yang direkomendasikan, kirim balasan otomatis melalui TTS (text-to-speech) ke WhatsApp.\n"
            ."- WhatsApp: scan QR untuk konek, lihat status koneksi, disconnect/logout (admin). Satu nomor WA per wilayah — semua petugas/koordinator di wilayah itu akses nomor yang sama.\n"
            ."- Analisis Lanjutan: tren sentimen per periode, statistik pertanyaan berulang (FAQ), clustering FAQ otomatis oleh AI, export PDF.\n"
            ."- Monitoring: overview (user aktif, WA connected/disconnected, chat hari ini/minggu/bulan, unread, auto-reply rate, audio, handover), distribusi SLA (<1mnt, 1-5mnt, >5mnt), response time rata-rata/tercepat/terlama, detail per unit (role, WA status, messages, response time), top kontak, rekomendasi otomatis, export PDF.\n"
            ."- Data Explorer: cari data chat dengan filter (wilayah, tanggal, sentiment, kontak, teks), enrich otomatis dengan AI (sentimen, intent, urgensi, topik, ringkasan, tag), enrich batch (proses banyak chat), statistik agregat, export PDF (detail + search).\n"
            ."- Bot Chat AI: asisten AI internal, multi-session, riwayat chat, toggle penggunaan database, pilih provider AI (Otomatic/Groq/Gemini/OpenRouter/DeepSeek/Custom), pin session.\n"
            ."- Laporan: ringkasan statistik per periode (total, kontak unik, sentimen, voice, auto-reply, response time), grafik volume chat harian, top kontak aktif, top FAQ, rekomendasi otomatis, export PDF.\n"
            ."- Pengaturan AI: kelola provider AI (Otomatic, Groq, Gemini, OpenRouter, DeepSeek, Ollama, Custom), API key auto-detect, routing per use-case (chatbot, sentiment, enrich, transcription, image), testing koneksi.\n"
            ."- Manajemen User: CRUD user (nama, username, password, role, wilayah, status), filter per wilayah, aktivitas log, histori login.\n"
            ."- System Health: cek real-time status database, cache, WhatsApp sidecar, storage, queue scheduler, uptime server.\n"
            ."- FAQ: daftar pertanyaan berulang + jawaban dari sistem, filter wilayah, export PDF.\n"
            ."- Riwayat Chat AI: histori percakapan dengan Bot Chat AI.\n\n"
            .'Gunakan fitur-fitur ini untuk menjawab pertanyaan pengguna tentang data dan fungsionalitas sistem.';
    }

    /**
     * Get scoped row count for a table based on user role.
     */
    private function scopedCount(User $user, string $table): int
    {
        return $this->scopedQuery($user, $table)->count();
    }

    /**
     * Get scoped query builder for a table based on user role.
     * Provinsi: no filter. Kabkota: filter by wilayah.
     */
    private function scopedQuery(User $user, string $table)
    {
        $q = DB::table($table);

        if ($user->isProvinsi()) {
            return $q; // no filter — full access
        }

        $w = $user->wilayah;

        // Tables with direct wilayah column
        if (in_array($table, ['chats', 'chat_daily_stats', 'whatsapp_sessions', 'knowledge_items'], true)) {
            return $q->where('wilayah', $w);
        }

        // users table
        if ($table === 'users') {
            return $q->where('wilayah', $w);
        }

        // Tables linked via user_id to users.wilayah
        if (in_array($table, ['faq_clusters', 'repeated_question_stats'], true)) {
            $userIds = User::where('wilayah', $w)->pluck('id');

            return $q->whereIn('user_id', $userIds);
        }

        // Tables linked via chat_id to chats.wilayah
        if (in_array($table, ['message_tags', 'handover_logs'], true)) {
            $chatIds = Chat::where('wilayah', $w)->pluck('id');

            return $q->whereIn('chat_id', $chatIds);
        }

        // activity_logs linked via user_id to users.wilayah
        if ($table === 'activity_logs') {
            $userIds = User::where('wilayah', $w)->pluck('id');

            return $q->whereIn('user_id', $userIds);
        }

        // user_login_logs
        if ($table === 'user_login_logs') {
            $userIds = User::where('wilayah', $w)->pluck('id');

            return $q->whereIn('user_id', $userIds);
        }

        // System tables (ai_*, provider_*): semua user bisa lihat
        return $q;
    }

    // ═══════════════════════════════════════════════════════════════
    // TABLE LIST
    // ═══════════════════════════════════════════════════════════════

    private function getAllTables(): array
    {
        $skip = ['migrations', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'personal_access_tokens'];
        $tables = DB::select('SHOW TABLES');
        $result = [];
        foreach ($tables as $t) {
            $name = current((array) $t);
            if (! in_array($name, $skip, true)) {
                $result[] = $name;
            }
        }
        sort($result);

        return $result;
    }

    // ═══════════════════════════════════════════════════════════════
    // EXTRACTION METHODS
    // ═══════════════════════════════════════════════════════════════

    public function extractFilters(string $message): array
    {
        $msg = mb_strtolower(trim($message));

        return [
            'region' => $this->extractRegionFromMessage($message),
            'sentiment' => $this->extractSentiment($msg),
            'direction' => $this->extractDirection($msg),
            'message_type' => $this->extractMessageType($msg),
            'status' => $this->extractStatus($msg),
            'limit' => $this->extractLimit($msg),
            'date_from' => $this->extractDateFrom($msg),
            'date_to' => $this->extractDateTo($msg),
            'phone' => $this->extractPhone($msg),
        ];
    }

    private function matchesIntent(string $message, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($message, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private const TRUNCATED_TABLE_LIMIT = 2;

    private const TRUNCATED_COL_LIMIT = 5;

    private function buildSchemaTruncated(User $user): string
    {
        $scope = $user->isProvinsi() ? 'Seluruh Wilayah' : $user->wilayah;
        $lines = ["STRUKTUR DATABASE ({$scope}):"];

        foreach ($this->getAllTables() as $table) {
            $count = $this->scopedCount($user, $table);
            $cols = Schema::getColumnListing($table);
            $colList = implode(', ', array_slice($cols, 0, 5)).(count($cols) > 5 ? ', ...' : '');
            $lines[] = "- {$table} ({$count} baris): {$colList}";
        }

        return implode("\n", $lines);
    }

    private function buildAllTableContentsTruncated(User $user): string
    {
        $parts = ['DATA TABEL (2 baris teratas):'];

        foreach ($this->getAllTables() as $table) {
            $count = $this->scopedCount($user, $table);
            if ($count === 0) {
                $parts[] = "{$table}: (kosong)";

                continue;
            }

            $query = $this->scopedQuery($user, $table);
            $columns = Schema::getColumnListing($table);
            $keyCols = array_slice($columns, 0, self::TRUNCATED_COL_LIMIT);

            $orderCol = $table === 'chats' ? 'timestamp' : 'id';
            $rows = (clone $query)
                ->orderByDesc($orderCol)
                ->limit(self::TRUNCATED_TABLE_LIMIT)
                ->get();

            $rowLines = [];
            foreach ($rows as $row) {
                $vals = [];
                foreach ($keyCols as $col) {
                    $val = $row->$col ?? '';
                    if ($val === '' || $val === null) {
                        continue;
                    }
                    if (in_array($col, ['password', 'api_key_encrypted', 'encrypted_key', 'remember_token', 'qr_code'])) {
                        continue;
                    }
                    $v = is_string($val) ? $val : json_encode($val);
                    $v = mb_substr($v, 0, 40);
                    $vals[] = "{$col}={$v}";
                }
                if (! empty($vals)) {
                    $rowLines[] = '  | '.implode(', ', $vals);
                }
            }

            $parts[] = "{$table} ({$count})".(empty($rowLines) ? '' : "\n".implode("\n", $rowLines));
        }

        return implode("\n\n", $parts);
    }

    public function getAllWilayah(): array
    {
        return User::whereNotNull('wilayah')
            ->where('wilayah', '!=', '')
            ->distinct()->pluck('wilayah')->values()->toArray();
    }

    public function extractRegionFromMessage(string $message): ?string
    {
        $msg = mb_strtolower(trim($message));
        if (str_contains($msg, 'semua') || str_contains($msg, 'seluruh')) {
            return null;
        }

        $regionKeywords = [
            'bangka barat' => 'BPS Kabupaten Bangka Barat',
            'bangkabarat' => 'BPS Kabupaten Bangka Barat',
            'bangka tengah' => 'BPS Kabupaten Bangka Tengah',
            'bangkatengah' => 'BPS Kabupaten Bangka Tengah',
            'bangka selatan' => 'BPS Kabupaten Bangka Selatan',
            'bangkaselatan' => 'BPS Kabupaten Bangka Selatan',
            'bangka timur' => 'BPS Kabupaten Bangka Timur',
            'bangkatinur' => 'BPS Kabupaten Bangka Timur',
            'belitung timur' => 'BPS Kabupaten Belitung Timur',
            'belitungtimur' => 'BPS Kabupaten Belitung Timur',
            'beltim' => 'BPS Kabupaten Belitung Timur',
            'belitung' => 'BPS Kabupaten Belitung',
            'pangkalpinang' => 'BPS Kota Pangkalpinang',
            'pangkal pinang' => 'BPS Kota Pangkalpinang',
            'sungailiat' => 'BPS Kabupaten Bangka',
            'bangka belitung' => 'BPS Provinsi Kepulauan Bangka Belitung',
            'provinsi' => 'BPS Provinsi Kepulauan Bangka Belitung',
            'babel' => 'BPS Provinsi Kepulauan Bangka Belitung',
            'bangka' => 'BPS Kabupaten Bangka',
            'babar' => 'BPS Kabupaten Bangka Barat',
            'bateng' => 'BPS Kabupaten Bangka Tengah',
            'basel' => 'BPS Kabupaten Bangka Selatan',
            'batim' => 'BPS Kabupaten Bangka Timur',
        ];

        foreach ($regionKeywords as $keyword => $region) {
            if (str_contains($msg, $keyword)) {
                return $region;
            }
        }

        return null;
    }

    private function extractSentiment(string $msg): ?string
    {
        if ($this->matchesIntent($msg, ['negatif', 'keluhan', 'marah', 'kecewa'])) {
            return 'negatif';
        }
        if ($this->matchesIntent($msg, ['positif', 'puas', 'bagus', 'makasih'])) {
            return 'positif';
        }
        if ($this->matchesIntent($msg, ['netral'])) {
            return 'netral';
        }

        return null;
    }

    private function extractDirection(string $msg): ?string
    {
        if ($this->matchesIntent($msg, ['masuk', 'inbound'])) {
            return 'inbound';
        }
        if ($this->matchesIntent($msg, ['keluar', 'outbound', 'balasan'])) {
            return 'outbound';
        }

        return null;
    }

    private function extractMessageType(string $msg): ?string
    {
        if ($this->matchesIntent($msg, ['audio', 'suara', 'voice'])) {
            return 'audio';
        }
        if ($this->matchesIntent($msg, ['teks', 'text'])) {
            return 'text';
        }

        return null;
    }

    private function extractStatus(string $msg): ?string
    {
        if ($this->matchesIntent($msg, ['belum dibaca', 'unread'])) {
            return 'unread';
        }
        if ($this->matchesIntent($msg, ['dibalas', 'replied'])) {
            return 'replied';
        }

        return null;
    }

    private function extractLimit(string $msg): int
    {
        if (preg_match('/(\d+)\s*(chat|pesan|kontak|data)/', $msg, $m)) {
            return min((int) $m[1], 50);
        }
        if (str_contains($msg, 'semua') || str_contains($msg, 'seluruh')) {
            return 50;
        }
        if (str_contains($msg, 'terbaru') || str_contains($msg, 'terakhir')) {
            return 10;
        }

        return 10;
    }

    private function extractDateFrom(string $msg): ?string
    {
        foreach (self::MONTH_MAP as $name => $num) {
            if (str_contains($msg, $name)) {
                $year = now()->year;
                if (str_contains($msg, 'tahun lalu')) {
                    $year--;
                }

                return "{$year}-".str_pad($num, 2, '0', STR_PAD_LEFT).'-01';
            }
        }
        if (str_contains($msg, 'hari ini')) {
            return now()->startOfDay()->toDateString();
        }
        if (str_contains($msg, 'kemarin')) {
            return now()->subDay()->startOfDay()->toDateString();
        }
        if (str_contains($msg, 'minggu ini')) {
            return now()->startOfWeek()->toDateString();
        }
        if (str_contains($msg, 'bulan ini')) {
            return now()->startOfMonth()->toDateString();
        }
        if (preg_match('/(\d+)\s*hari\s*terakhir/', $msg, $m)) {
            return now()->subDays((int) $m[1])->toDateString();
        }

        return null;
    }

    private function extractDateTo(string $msg): ?string
    {
        if (str_contains($msg, 'sampai') || str_contains($msg, 'sekarang')) {
            return now()->toDateString();
        }

        return now()->toDateString();
    }

    private function extractPhone(string $msg): ?string
    {
        if (preg_match('/(62\d{10,13})/', $msg, $m)) {
            return $m[1];
        }

        return null;
    }

    // ═══════════════════════════════════════════════════════════════
    // QUERY METHODS — FIXED: use wilayah instead of user_id
    // ═══════════════════════════════════════════════════════════════

    public function getChatStats(User $user): string
    {
        $q = Chat::query()->where('wilayah', $user->wilayah);

        $total = (clone $q)->count();
        $unread = (clone $q)->where('status', 'unread')->count();
        $inbound = (clone $q)->where('direction', 'inbound')->count();
        $outbound = (clone $q)->where('direction', 'outbound')->count();
        $replied = (clone $q)->where('is_auto_replied', true)->count();
        $audio = (clone $q)->where('message_type', 'audio')->count();
        $today = (clone $q)->whereDate('timestamp', today())->count();
        $negatif = (clone $q)->where('sentiment', 'negatif')->count();
        $positif = (clone $q)->where('sentiment', 'positif')->count();

        $autoPercent = $inbound > 0 ? round(($replied / $inbound) * 100, 1) : 0;

        return "STATISTIK CHAT ({$user->wilayah}):\n"
            ."- Total: {$total} pesan\n"
            ."- Masuk: {$inbound} | Keluar: {$outbound}\n"
            ."- Auto-reply: {$replied} ({$autoPercent}%)\n"
            ."- Audio: {$audio} | Hari ini: {$today}\n"
            ."- Sentimen: Negatif {$negatif} | Positif {$positif}";
    }

    public function getChatStatsByRegion(User $user, string $region): string
    {
        $q = Chat::query()->where('wilayah', $region);

        $total = (clone $q)->count();
        $inbound = (clone $q)->where('direction', 'inbound')->count();
        $outbound = (clone $q)->where('direction', 'outbound')->count();
        $replied = (clone $q)->where('is_auto_replied', true)->count();
        $audio = (clone $q)->where('message_type', 'audio')->count();
        $negatif = (clone $q)->where('sentiment', 'negatif')->count();

        $autoPercent = $inbound > 0 ? round(($replied / $inbound) * 100, 1) : 0;

        return "STATISTIK {$region}:\n"
            ."- Total: {$total} pesan\n"
            ."- Masuk: {$inbound} | Keluar: {$outbound}\n"
            ."- Auto-reply: {$replied} ({$autoPercent}%)\n"
            ."- Audio: {$audio} | Negatif: {$negatif}";
    }

    public function getStatsByRegion(User $user, ?string $targetRegion = null): string
    {
        $query = Chat::query();

        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }

        if ($targetRegion) {
            $query->where('wilayah', $targetRegion);
        }

        $stats = $query
            ->select(
                'wilayah',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN direction="inbound" THEN 1 ELSE 0 END) as masuk'),
                DB::raw('SUM(CASE WHEN direction="outbound" THEN 1 ELSE 0 END) as keluar'),
                DB::raw('SUM(CASE WHEN is_auto_replied=1 THEN 1 ELSE 0 END) as auto'),
                DB::raw('SUM(CASE WHEN message_type="audio" THEN 1 ELSE 0 END) as audio'),
                DB::raw('SUM(CASE WHEN sentiment="negatif" THEN 1 ELSE 0 END) as negatif'),
                DB::raw('COUNT(DISTINCT contact_number) as kontak')
            )
            ->groupBy('wilayah')
            ->orderByDesc('total')
            ->get();

        if ($stats->isEmpty()) {
            return 'DATA: Tidak ada untuk '.($targetRegion ?: 'seluruh wilayah');
        }

        $title = $targetRegion ? $targetRegion : 'PER WILAYAH';
        $grand = ['total' => 0, 'masuk' => 0, 'keluar' => 0, 'auto' => 0, 'negatif' => 0];

        $lines = $stats->map(function ($s) use (&$grand) {
            $w = $s->wilayah ?: 'Tidak Diketahui';
            foreach ($grand as $k => &$v) {
                $v += $s->$k;
            }

            return "- {$w}: {$s->total} total ({$s->masuk} masuk, {$s->keluar} keluar) | Auto: {$s->auto} | Audio: {$s->audio} | Negatif: {$s->negatif} | {$s->kontak} kontak";
        })->implode("\n");

        return "{$title}:\n{$lines}\n\nTOTAL: {$grand['total']} | Masuk: {$grand['masuk']} | Keluar: {$grand['keluar']}";
    }

    public function getMessagesAdvanced(User $user, array $filters): string
    {
        $query = Chat::query();

        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }
        if ($filters['region']) {
            $query->where('wilayah', $filters['region']);
        }
        if ($filters['sentiment']) {
            $query->where('sentiment', $filters['sentiment']);
        }
        if ($filters['direction']) {
            $query->where('direction', $filters['direction']);
        }
        if ($filters['message_type']) {
            $query->where('message_type', $filters['message_type']);
        }
        if ($filters['status']) {
            $query->where('status', $filters['status']);
        }
        if ($filters['date_from']) {
            $query->whereDate('timestamp', '>=', $filters['date_from']);
        }
        if ($filters['date_to']) {
            $query->whereDate('timestamp', '<=', $filters['date_to']);
        }
        if ($filters['phone']) {
            $normalizedPhone = PhoneNumber::normalize($filters['phone']);
            if (PhoneNumber::isValidMobile($normalizedPhone)) {
                $query->where('contact_number', $normalizedPhone);
            } else {
                $query->textSearch((string) $filters['phone']);
            }
        }

        $limit = $filters['limit'] ?? 10;
        $messages = $query->select(['id', 'contact_number', 'contact_name', 'message', 'direction', 'status', 'timestamp', 'wilayah', 'sentiment', 'message_type'])
            ->orderBy('timestamp')->limit($limit)->get();

        if ($messages->isEmpty()) {
            return 'PESAN: Tidak ditemukan.';
        }

        $lines = $messages->map(function ($c) {
            $name = $c->contact_name ?? $c->contact_number;
            $icon = $c->direction === 'inbound' ? 'Masuk' : 'Keluar';
            $type = $c->message_type === 'audio' ? '[Audio]' : '';
            $date = $c->timestamp ? Carbon::parse($c->timestamp)->format('d/m H:i') : '-';

            return "- {$icon}{$type} {$name} [{$c->wilayah}] ({$date}): {$c->message}";
        })->implode("\n");

        return "PESAN ({$messages->count()}):\n{$lines}";
    }

    public function getMessagesBySentiment(User $user, string $sentiment, array $filters): string
    {
        $query = Chat::query()->where('sentiment', $sentiment);
        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }
        if ($filters['region']) {
            $query->where('wilayah', $filters['region']);
        }
        if ($filters['date_from']) {
            $query->whereDate('timestamp', '>=', $filters['date_from']);
        }

        $limit = $filters['limit'] ?? 5;
        $total = (clone $query)->count();
        $messages = $query->select(['id', 'contact_number', 'contact_name', 'message', 'wilayah', 'timestamp', 'direction'])
            ->orderBy('timestamp')->limit($limit)->get();

        $title = $sentiment === 'negatif' ? 'CHAT NEGATIF' : 'CHAT POSITIF';
        if ($messages->isEmpty()) {
            return "{$title}: Tidak ada data.";
        }

        $lines = $messages->map(function ($c) {
            $name = $c->contact_name ?? $c->contact_number;
            $dir = $c->direction === 'inbound' ? 'Masuk' : 'Keluar';
            $date = $c->timestamp ? Carbon::parse($c->timestamp)->format('d/m/Y H:i') : '-';

            return "- {$dir} {$name} [{$c->wilayah}] ({$date}): {$c->message}";
        })->implode("\n");

        return "{$title}: {$total} total:\n{$lines}";
    }

    public function getContactsAdvanced(User $user, array $filters): string
    {
        $query = Chat::query();
        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }
        if ($filters['region']) {
            $query->where('wilayah', $filters['region']);
        }

        $contacts = $query->select(
            'contact_number', 'wilayah',
            DB::raw('COUNT(*) as total'),
            DB::raw('SUM(CASE WHEN direction="inbound" THEN 1 ELSE 0 END) as masuk'),
            DB::raw('SUM(CASE WHEN sentiment="negatif" THEN 1 ELSE 0 END) as negatif'),
            DB::raw('MAX(timestamp) as terakhir')
        )->groupBy('contact_number', 'wilayah')
            ->orderByDesc('total')
            ->limit($filters['limit'] ?? 10)
            ->get();

        if ($contacts->isEmpty()) {
            return 'KONTAK: Tidak ditemukan.';
        }

        $lines = $contacts->map(function ($c) {
            $nama = Chat::where('contact_number', $c->contact_number)
                ->where('wilayah', $c->wilayah)
                ->whereNotNull('contact_name')
                ->orderByDesc('timestamp')
                ->value('contact_name');
            $name = $nama ? " ({$nama})" : '';
            $warn = $c->negatif > 0 ? " [{$c->negatif} negatif]" : '';

            return "- {$c->contact_number}{$name} [{$c->wilayah}]: {$c->total} pesan{$warn}";
        })->implode("\n");

        return "KONTAK ({$contacts->count()}):\n{$lines}";
    }

    public function getResponseTimeStats(User $user, array $filters): string
    {
        $query = Chat::query()->whereNotNull('response_time_seconds')->where('response_time_seconds', '>', 0);
        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }
        if ($filters['region']) {
            $query->where('wilayah', $filters['region']);
        }

        $stats = $query->selectRaw('COUNT(*) as total, AVG(response_time_seconds) as avg_time, MIN(response_time_seconds) as min_time, MAX(response_time_seconds) as max_time')->first();
        if ($stats->total == 0) {
            return 'WAKTU RESPON: Tidak ada data.';
        }

        $fast = (clone $query)->where('response_time_seconds', '<=', 60)->count();
        $slow = (clone $query)->where('response_time_seconds', '>', 300)->count();

        return "WAKTU RESPON ({$stats->total} data):\n"
            .'- Rata-rata: '.round($stats->avg_time)." detik\n"
            ."- Tercepat: {$stats->min_time} detik\n"
            ."- Terlama: {$stats->max_time} detik\n"
            ."- Cepat (<1mnt): {$fast}\n"
            ."- Lambat (>5mnt): {$slow}";
    }

    public function getHandoverAdvanced(User $user, array $filters): string
    {
        $query = HandoverLog::query();
        if (! $user->isProvinsi()) {
            $chatIds = Chat::where('wilayah', $user->wilayah)->pluck('id');
            $query->whereIn('chat_id', $chatIds);
        }
        if ($filters['date_from']) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        $total = (clone $query)->count();
        $recent = (clone $query)->orderByDesc('created_at')->limit(5)
            ->get(['contact_number', 'reason', 'handled_by', 'created_at']);

        $lines = $recent->map(function ($h) {
            return "- {$h->contact_number} ({$h->reason}) -> ".($h->handled_by ?: '-')." [{$h->created_at->format('d/m H:i')}]";
        })->implode("\n");

        return "ESKALASI ({$total} total):\n{$lines}";
    }

    public function getComparisonStats(User $user): string
    {
        $thisMonth = Chat::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->whereMonth('timestamp', now()->month)
            ->whereYear('timestamp', now()->year)->count();

        $lastMonth = Chat::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->whereMonth('timestamp', now()->subMonth()->month)
            ->whereYear('timestamp', now()->subMonth()->year)->count();

        $diff = $thisMonth - $lastMonth;
        $percent = $lastMonth > 0 ? round(($diff / $lastMonth) * 100, 1) : 0;

        return "PERBANDINGAN: Bulan ini {$thisMonth} | Bulan lalu {$lastMonth} | Selisih {$diff} ({$percent}%)";
    }

    public function getPhoneDetails(User $user, string $message): string
    {
        preg_match('/(62\d{10,13})/', $message, $matches);
        $phone = $matches[1] ?? null;
        if (! $phone) {
            return '';
        }

        $normalizedPhone = PhoneNumber::normalize($phone) ?: $phone;
        $stats = Chat::where('contact_number', $normalizedPhone)
            ->forUser($user)
            ->select(DB::raw('MAX(wilayah) as wilayah, COUNT(*) as total, SUM(CASE WHEN direction="inbound" THEN 1 ELSE 0 END) as masuk, SUM(CASE WHEN direction="outbound" THEN 1 ELSE 0 END) as keluar, SUM(CASE WHEN message_type="audio" THEN 1 ELSE 0 END) as audio, MIN(timestamp) as pertama, MAX(timestamp) as terakhir'))
            ->first();

        if (! $stats || $stats->total == 0) {
            return "Nomor {$phone}: Tidak ditemukan.";
        }

        $contactName = Chat::where('contact_number', $normalizedPhone)
            ->forUser($user)
            ->whereNotNull('contact_name')
            ->orderByDesc('timestamp')
            ->value('contact_name');

        return "DETAIL NOMOR {$phone}:\n"
            .'- Nama: '.($contactName ?: '-')."\n"
            ."- Wilayah: {$stats->wilayah}\n"
            ."- Total: {$stats->total} pesan ({$stats->masuk} masuk, {$stats->keluar} keluar)\n"
            ."- Audio: {$stats->audio}\n"
            ."- Pertama: {$stats->pertama} | Terakhir: {$stats->terakhir}";
    }

    /**
     * Get ALL chat messages for a phone number — full content, oldest first.
     * Used when admin asks about a specific contact.
     */
    public function getFullChatHistory(User $user, string $phone, int $limit = 50): string
    {
        $query = Chat::where('contact_number', PhoneNumber::normalize($phone) ?: $phone)
            ->select(['id', 'contact_number', 'contact_name', 'message', 'transcription', 'direction', 'wilayah', 'timestamp', 'sentiment', 'is_auto_replied', 'message_type'])
            ->orderBy('timestamp')
            ->limit($limit);

        if (! $user->isProvinsi()) {
            $query->where('wilayah', $user->wilayah);
        }

        $chats = $query->get();

        if ($chats->isEmpty()) {
            return "RIWAYAT CHAT {$phone}: Tidak ditemukan.";
        }

        $lines = ["RIWAYAT CHAT {$phone} ({$chats->count()} pesan, urut dari paling lama):"];

        foreach ($chats as $c) {
            $arah = $c->direction === 'inbound' ? 'MASUK' : 'KELUAR';
            $auto = $c->is_auto_replied ? ' [AUTO]' : '';
            $waktu = $c->timestamp ? $c->timestamp->format('d M Y H:i') : '—';
            $label = $c->contact_name ?: $c->contact_number;
            $konten = $c->transcription ?? $c->message;
            $type = $c->message_type === 'audio' ? ' [AUDIO]' : '';
            $sentimen = $c->sentiment ? " ({$c->sentiment})" : '';
            $lines[] = "--- [{$waktu}] {$arah}{$auto}{$type} ---{$sentimen}";
            $lines[] = "Pesan: {$konten}";
            $lines[] = '';
        }

        $stats = Chat::where('contact_number', PhoneNumber::normalize($phone) ?: $phone)
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->count();

        $lines[] = "TOTAL: {$stats} pesan untuk nomor {$phone}.";

        return implode("\n", $lines);
    }

    /**
     * Search chats by topic keywords — returns full messages, oldest first.
     */
    public function getChatsByTopic(User $user, string $query, int $limit = 20): string
    {
        $words = array_filter(explode(' ', mb_strtolower(trim($query))));

        $q = Chat::inbound()
            ->select(['id', 'contact_number', 'contact_name', 'message', 'transcription', 'direction', 'wilayah', 'timestamp', 'sentiment', 'intent_category', 'topic_tags', 'is_auto_replied'])
            ->orderBy('timestamp')
            ->limit($limit);

        if (! $user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        $q->textSearch((string) $query);

        $chats = $q->get();

        if ($chats->isEmpty()) {
            return "Pencarian \"{$query}\": Tidak ditemukan.";
        }

        $lines = ["PENCARIAN \"{$query}\" — {$chats->count()} chat terbaru:"];

        foreach ($chats as $c) {
            $waktu = $c->timestamp ? $c->timestamp->format('d M Y H:i') : '—';
            $label = $c->contact_name ?: $c->contact_number;
            $konten = $c->transcription ?? $c->message;
            $intent = $c->intent_category ? " [{$c->intent_category}]" : '';
            $sentimen = $c->sentiment ? " ({$c->sentiment})" : '';
            $lines[] = '';
            $lines[] = "📞 {$label} ({$c->wilayah}) — {$waktu}{$intent}{$sentimen}";
            $lines[] = "💬 {$konten}";
        }

        return implode("\n", $lines);
    }
}
