<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\RepeatedQuestionStat;
use App\Models\User;
use App\Support\ChatCategory;
use App\Support\FaqConfidence;
use App\Support\PeriodFilter;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class RepeatedQuestionService
{
    private const MIN_FREQUENCY = 2;

    private const MATCH_THRESHOLD = 0.38;

    /**
     * Cari jawaban dari riwayat pertanyaan berulang / template yang sering dipakai.
     *
     * @return array{answer: string, source: string, score: float}|null
     */
    public function findAnswerForQuestion(User $user, string $question, ?string $rawTranscript = null): ?array
    {
        $question = trim($question);
        if (mb_strlen($question) < 4) {
            return null;
        }

        $normQ = $this->normalize($question);
        $qCategory = ChatCategory::detect($question);
        $ctxKey = app(RepeatedQuestionRecorder::class)->contextKey($question);
        $best = null;
        $bestScore = 0.0;

        if ($rawTranscript && trim($rawTranscript) !== $question) {
            $normQ = $this->normalize($question.' '.$rawTranscript);
        }

        $stats = RepeatedQuestionStat::query()
            ->whereHas('user', fn ($uq) => $uq->where('wilayah', $user->wilayah))
            ->where('answer_sample', '!=', '')
            ->orderByDesc('hit_count')
            ->limit(120)
            ->get(['question_sample', 'answer_sample', 'hit_count', 'context_key', 'contact_count']);

        foreach ($stats as $stat) {
            $sample = trim((string) $stat->question_sample);
            $answer = trim((string) $stat->answer_sample);
            if ($sample === '' || $answer === '') {
                continue;
            }

            $score = $this->similarityScore($normQ, $this->normalize($sample));
            if ($stat->context_key && $stat->context_key === $ctxKey) {
                $score = min(1.0, $score + 0.25);
            }
            if (ChatCategory::detect($sample) === $qCategory && $qCategory !== 'Lainnya') {
                $score = min(1.0, $score + 0.15);
            }
            $score += min(0.08, ($stat->hit_count ?? 0) * 0.01);
            $score += min(0.06, ($stat->contact_count ?? 0) * 0.02);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [
                    'answer' => $answer,
                    'source' => 'repeated_stat',
                    'score' => round($score, 3),
                    'confidence' => round($score, 3),
                ];
            }
        }

        // D3 — jawaban hanya diterima otomatis bila lolos ambang keyakinan.
        if ($best && $bestScore >= self::MATCH_THRESHOLD
            && mb_strlen($best['answer']) >= 8
            && FaqConfidence::accepted($bestScore)) {
            return $best;
        }

        return null;
    }

    private function similarityScore(string $normA, string $normB): float
    {
        if ($normA === '' || $normB === '') {
            return 0.0;
        }
        if ($normA === $normB) {
            return 1.0;
        }

        similar_text($normA, $normB, $pct);
        $score = $pct / 100;

        $wordsA = array_values(array_filter(
            explode(' ', $normA),
            fn ($w) => mb_strlen($w) >= 3
        ));
        $wordsB = array_values(array_filter(
            explode(' ', $normB),
            fn ($w) => mb_strlen($w) >= 3
        ));

        if ($wordsA !== []) {
            $overlap = count(array_intersect($wordsA, $wordsB)) / count($wordsA);
            $score = max($score, $overlap * 0.9);
        }

        return min(1.0, $score);
    }

    /**
     * Kelompok pertanyaan berulang dari database:
     * - jawaban sama (teks jawaban dinormalisasi), atau
     * - konteks pertanyaan + konteks jawaban sama (kategori/topik).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function collectForUser(User $user, int $year, ?int $month = null, ?string $wilayah = null): Collection
    {
        // 1. Ambil daftar blacklist (hit_count = -1)
        $blacklist = RepeatedQuestionStat::query()
            ->when($wilayah && $wilayah !== 'Semua Wilayah', function ($q) use ($wilayah) {
                $q->whereHas('user', function ($uq) use ($wilayah) {
                    if ($wilayah === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $uq->where('wilayah', $wilayah)
                            ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    } else {
                        $uq->where('wilayah', $wilayah);
                    }
                });
            }, function ($q) use ($user) {
                if (! $user->isProvinsi()) {
                    $q->whereHas('user', fn ($uq) => $uq->where('wilayah', $user->wilayah));
                }
            })
            ->where('hit_count', -1)
            ->get()
            ->map(fn ($r) => md5($this->normalize($r->question_sample)).'|'.md5($this->normalize($r->answer_sample)))
            ->toArray();

        $fromRecorded = $this->groupFromRecordedStats($user, $wilayah);
        $fromChats = $this->groupFromChatPairs($user, $year, $month, $wilayah);

        // Gabungkan semua items
        $allItems = $fromChats->concat($fromRecorded);

        // Filter blacklist terlebih dahulu
        $allItems = $allItems->filter(function ($item) use ($blacklist) {
            $hash = md5($this->normalize($item['question'])).'|'.md5($this->normalize($item['answer']));

            return ! in_array($hash, $blacklist);
        });

        // Deduplicate berdasarkan PERTANYAAN saja (bukan question+answer)
        // Jika pertanyaan sama tapi jawaban beda, ambil yang frequency tertinggi
        $deduplicated = $allItems
            ->groupBy(function ($item) {
                return md5($this->normalize($item['question']));
            })
            ->map(function ($group) {
                // Jika hanya 1 item, return as-is
                if ($group->count() === 1) {
                    return $group->first();
                }

                // Ada multiple items dengan pertanyaan yang sama tapi jawaban beda
                // Ambil yang frequency tertinggi sebagai representatif
                return $group->sortByDesc('frequency')->first();
            })
            ->sortByDesc('frequency')
            ->values()
            ->take(40);

        return $deduplicated;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function groupFromRecordedStats(User $user, ?string $wilayah = null): Collection
    {
        return RepeatedQuestionStat::query()
            ->when($wilayah && $wilayah !== 'Semua Wilayah', function ($q) use ($wilayah) {
                $q->whereHas('user', function ($uq) use ($wilayah) {
                    if ($wilayah === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $uq->where('wilayah', $wilayah)
                            ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    } else {
                        $uq->where('wilayah', $wilayah);
                    }
                });
            }, function ($q) use ($user) {
                if (! $user->isProvinsi()) {
                    $q->whereHas('user', fn ($uq) => $uq->where('wilayah', $user->wilayah));
                }
            })
            ->where(function ($q) {
                $q->where('hit_count', '>=', self::MIN_FREQUENCY)
                    ->orWhere('contact_count', '>=', self::MIN_FREQUENCY);
            })
            ->orderByDesc('contact_count')
            ->orderByDesc('hit_count')
            ->limit(40)
            ->get()
            ->map(function (RepeatedQuestionStat $r) {
                // OPTIMIZATION: Don't call sampleVariationsForGroup() here
                // It causes N+1 query problem (40 stats × 500 queries each = 20,000 queries!)
                // Instead, generate simple variations from the question itself

                $base = $r->question_sample;
                $samples = collect([
                    $base,
                    preg_replace('/^(saya ingin|saya mau|saya minta|saya butuh|saya cari|saya perlu|ingin|minta|butuh|cari)\s+/i', 'Tolong ', $base),
                    preg_replace('/^(mau tanya|mau nanya|tanya|nanya)\s+/i', 'Tolong info ', $base),
                    preg_replace('/^(bagaimana|apakah|dimana|kapan|berapa)\s+/i', 'Tolong info ', $base),
                    preg_replace('/\?\s*$/', ', mohon dibantu informasi detailnya', $base),
                ])->filter(fn ($s) => ! empty(trim($s)))
                    ->unique()
                    ->take(3)
                    ->values();

                $frequency = max($r->hit_count, $r->contact_count);
                $contactCount = (int) ($r->contact_count ?? 0);

                return [
                    'id' => $r->id,
                    'source' => 'recorded',
                    'group_type' => $contactCount >= 2 ? 'multi_contact' : 'same_answer',
                    'question' => $r->question_sample,
                    'answer' => $r->answer_sample ?: '(belum ada jawaban tercatat)',
                    'frequency' => $frequency,
                    'contact_count' => $contactCount,
                    'confidence' => FaqConfidence::forCluster((int) $frequency, $contactCount, $samples->count()),
                    'category' => ChatCategory::detect($r->question_sample),
                    'answer_context' => ChatCategory::detect($r->answer_sample ?: ''),
                    'samples' => $samples->toArray(),
                    'period' => $r->updated_at?->translatedFormat('F Y') ?? now()->translatedFormat('F Y'),
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function groupFromChatPairs(User $user, int $year, ?int $month, ?string $wilayah = null): Collection
    {
        $messages = Chat::query()
            ->when($wilayah && $wilayah !== 'Semua Wilayah', function ($q) use ($wilayah) {
                $q->whereHas('user', function ($uq) use ($wilayah) {
                    if ($wilayah === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $uq->where('wilayah', $wilayah)
                            ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    } else {
                        $uq->where('wilayah', $wilayah);
                    }
                });
            }, function ($q) use ($user) {
                if (! $user->isProvinsi()) {
                    $q->where('wilayah', $user->wilayah);
                }
            })
            ->whereIn('message_type', ['text', 'audio'])
            ->tap(fn ($q) => PeriodFilter::apply($q, $year, $month))
            ->orderBy('contact_number')
            ->orderBy('timestamp')
            ->get(['id', 'contact_number', 'direction', 'message', 'message_type', 'transcription', 'timestamp']);

        $pairs = $this->extractQuestionAnswerPairs($messages);

        if ($pairs === []) {
            return collect();
        }

        $groups = [];

        foreach ($pairs as $pair) {
            $normAnswer = $this->normalize($pair['answer']);
            $questionCtx = ChatCategory::detect($pair['question']);
            $answerCtx = ChatCategory::detect($pair['answer']);

            if (strlen($normAnswer) < 8) {
                continue;
            }

            // Kelompok jawaban sama (teks jawaban identik setelah normalisasi)
            $answerKey = 'ans:'.md5($normAnswer);
            if (! isset($groups[$answerKey])) {
                $groups[$answerKey] = [
                    'group_type' => 'same_answer',
                    'answer' => $pair['answer'],
                    'answer_context' => $answerCtx,
                    'category' => $questionCtx,
                    'questions' => [],
                    'contacts' => [],
                ];
            }
            $groups[$answerKey]['questions'][] = $pair['question'];
            $groups[$answerKey]['contacts'][] = $pair['contact_number'];

            $contextKey = 'ctx:'.$questionCtx.'|'.$answerCtx.'|'.md5(mb_substr($normAnswer, 0, 120));
            if (! isset($groups[$contextKey])) {
                $groups[$contextKey] = [
                    'group_type' => 'same_context',
                    'answer' => $pair['answer'],
                    'answer_context' => $answerCtx,
                    'category' => $questionCtx,
                    'questions' => [],
                    'contacts' => [],
                ];
            }
            $groups[$contextKey]['questions'][] = $pair['question'];
            $groups[$contextKey]['contacts'][] = $pair['contact_number'];
        }

        $emittedAnswerHashes = [];

        return collect($groups)
            ->map(function (array $g, string $key) use (&$emittedAnswerHashes) {
                $uniqueQuestions = array_values(array_unique($g['questions']));
                $uniqueContacts = array_values(array_unique(array_filter($g['contacts'] ?? [])));
                $frequency = count($g['questions']);
                $contactCount = count($uniqueContacts);

                if ($frequency < self::MIN_FREQUENCY && $contactCount < self::MIN_FREQUENCY) {
                    return null;
                }

                $normAnswer = $this->normalize($g['answer']);
                $answerHash = md5($normAnswer);

                if ($g['group_type'] === 'same_context' && isset($emittedAnswerHashes[$answerHash])) {
                    return null;
                }

                if ($g['group_type'] === 'same_answer') {
                    $emittedAnswerHashes[$answerHash] = true;
                }

                $effectiveFrequency = max($frequency, $contactCount);

                return [
                    'id' => Str::uuid()->toString(),
                    'source' => 'database',
                    'group_type' => $contactCount >= 2 ? 'multi_contact' : $g['group_type'],
                    'question' => $this->pickRepresentativeQuestion($uniqueQuestions),
                    'answer' => $g['answer'],
                    'frequency' => $effectiveFrequency,
                    'contact_count' => $contactCount,
                    'confidence' => FaqConfidence::forCluster((int) $effectiveFrequency, $contactCount, count($uniqueQuestions)),
                    'category' => $g['category'],
                    'answer_context' => $g['answer_context'],
                    'samples' => array_slice($uniqueQuestions, 0, 8),
                    'period' => now()->translatedFormat('F Y'),
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  Collection<int, Chat>  $messages
     * @return list<array{question: string, answer: string, contact_number: string}>
     */
    private function extractQuestionAnswerPairs(Collection $messages): array
    {
        $pairs = [];
        $byContact = $messages->groupBy('contact_number');

        foreach ($byContact as $contactNumber => $contactMessages) {
            foreach ($contactMessages as $msg) {
                // PRIORITAS 1: Jika outbound memiliki replied_to_id, gunakan itu
                if ($msg->direction === 'outbound' && $msg->replied_to_id) {
                    $repliedTo = $contactMessages->firstWhere('id', $msg->replied_to_id);

                    if ($repliedTo && $repliedTo->direction === 'inbound') {
                        $questionText = $this->extractMessageText($repliedTo);
                        $answerText = trim($msg->message ?? '');

                        // Filter: Skip non-questions (lirik lagu, spam, dll)
                        // AND check semantic match (prevent "link" question paired with "address" answer)
                        if ($this->isValidQuestion($questionText)
                            && strlen($answerText) >= 8
                            && $this->isSemanticMatch($questionText, $answerText)) {
                            $pairs[] = [
                                'question' => $questionText,
                                'answer' => $answerText,
                                'contact_number' => (string) $contactNumber,
                            ];
                        }
                    }
                }
            }
        }

        // FALLBACK: Jika tidak ada replied_to_id, gunakan pendekatan sequential (legacy)
        // Tapi dengan filter untuk non-questions
        foreach ($byContact as $contactNumber => $contactMessages) {
            $pendingInbound = null;
            $pendingInboundId = null;

            foreach ($contactMessages as $msg) {
                if ($msg->direction === 'inbound') {
                    $text = $this->extractMessageText($msg);

                    if ($this->isSystemPlaceholder($text)) {
                        continue;
                    }

                    // Filter: Skip non-questions
                    if ($this->isValidQuestion($text) && strlen($text) >= 5) {
                        $pendingInbound = $text;
                        $pendingInboundId = $msg->id;
                    }

                    continue;
                }

                if ($msg->direction === 'outbound' && $pendingInbound !== null) {
                    // Skip jika sudah dipasangkan via replied_to_id di atas
                    $alreadyPaired = collect($pairs)->contains(function ($pair) use ($pendingInbound, $msg) {
                        return $pair['question'] === $pendingInbound
                            && $this->normalize($pair['answer']) === $this->normalize($msg->message ?? '');
                    });

                    if (! $alreadyPaired) {
                        $answer = trim($msg->message ?? '');

                        // Validate: answer must be long enough AND semantically match
                        if (strlen($answer) >= 8 && $this->isSemanticMatch($pendingInbound, $answer)) {
                            $pairs[] = [
                                'question' => $pendingInbound,
                                'answer' => $answer,
                                'contact_number' => (string) $contactNumber,
                            ];
                        }
                    }

                    $pendingInbound = null;
                    $pendingInboundId = null;
                }
            }
        }

        return $pairs;
    }

    /**
     * Extract text dari Chat message (handle text/audio/transcription).
     */
    private function extractMessageText(Chat $msg): string
    {
        $text = trim($msg->message ?? '');

        if ($msg->message_type === 'audio' && $msg->transcription) {
            $text = trim($msg->transcription);
        }

        return $text;
    }

    /**
     * Filter: Cek apakah text adalah pertanyaan yang valid.
     * Reject: lirik lagu, spam, ucapan terima kasih, dll.
     */
    private function isValidQuestion(string $text): bool
    {
        $trimmed = trim($text);

        // Reject jika terlalu pendek
        if (mb_strlen($trimmed) < 4) {
            return false;
        }

        $lower = mb_strtolower($trimmed);

        // Filter sapaan dan chat tidak bermakna
        $ignored = [
            'p', 'ok', 'oke', 'tes', 'test', 'halo', 'hai', 'hello', 'hallo',
            'assalamualaikum', 'selamat pagi', 'selamat siang', 'waalaikumsalam',
            'selamat sore', 'selamat malam', 'terima kasih', 'makasih', 'thanks',
            'terimakasih', 'sip', 'siap', 'baik', 'ya', 'tidak', 'iya', 'ngga',
            'nggak', 'gak', 'ga', 'mantap', 'oke siap', 'siap pak', 'siap bu',
            'maaf', 'permisi', 'mohon maaf', 'halo pak', 'halo bu',
        ];

        if (in_array($lower, $ignored, true)) {
            return false;
        }

        // Kata kunci relevan dengan BPS dan layanan
        $bpsKeywords = [
            'bps', 'statistik', 'sensus', 'data', 'indikator', 'publikasi',
            'laporan', 'survei', 'penduduk', 'ekonomi', 'inflasi', 'kemiskinan',
            'tenaga kerja', 'sakernas', 'susenas', 'pertanian', 'industri',
            'perdagangan', 'pdrb', 'produk domestik', 'ekspor', 'impor',
            'konsumsi', 'produksi', 'nilai tukar', 'kependudukan', 'demografi',
            'proyeksi', 'metadata', 'mikrodata', 'raw data', 'master file',
            'tabel', 'grafik', 'angka', 'persentase', 'jumlah penduduk',
            'berita resmi statistik', 'brs', 'unduh', 'download', 'akses data',
            'rilis', 'jadwal rilis', 'pelayanan', 'konsultasi', 'janji temu',
            'webmail', 'romawi', 'silika', 'dashboard', 'indeks', 'pst',
        ];

        $hasRelevantKeyword = false;
        foreach ($bpsKeywords as $keyword) {
            if (str_contains($lower, $keyword)) {
                $hasRelevantKeyword = true;
                break;
            }
        }

        // Jika pendek (di bawah 12 karakter), WAJIB ada kata kunci BPS
        if (mb_strlen($lower) < 12 && ! $hasRelevantKeyword) {
            return false;
        }

        // Pattern yang JELAS BUKAN pertanyaan
        $invalidPatterns = [
            '/^ok$/i',
            '/^oke$/i',
            '/^ya$/i',
            '/^tidak$/i',
            '/^terima\s*kasih/i',
            '/terimakasih\s*telah/i',
            '/^thank\s*you/i',
            '/^thanks/i',
            '/i\s+would\s+be\s+your/i',              // Lirik: "In another life, I would be your girl"
            '/we\s+keep\s+all\s+our\s+promises/i',   // Lirik: "We keep all our promises"
            '/against\s+the\s+world/i',              // Lirik: "against the world"
            '/in\s+another\s+life/i',                // Lirik: "In another life"
            '/telah\s+menonton/i',                   // "Terima kasih telah menonton"
            '/subscribe/i',                           // Spam YouTube
            '/like\s+and\s+subscribe/i',             // Spam YouTube
        ];

        foreach ($invalidPatterns as $pattern) {
            if (preg_match($pattern, $lower)) {
                return false;
            }
        }

        // Cek kata tanya
        $hasQuestionWord = preg_match(
            '/(apa|siapa|dimana|di\s*mana|kapan|bagaimana|berapa|kenapa|mengapa|apakah|bisakah|bolehkah|tolong|mohon|info|informasi|berikan|kasih|minta|butuh|perlu|cari)/i',
            $lower
        );
        $hasQuestionMark = str_contains($text, '?');

        // Harus relevan dengan BPS DAN (punya kata tanya/tanda tanya),
        // ATAU pesan cukup panjang (>25 char) dan relevan dengan BPS
        return ($hasRelevantKeyword && ($hasQuestionWord || $hasQuestionMark))
            || ($hasRelevantKeyword && mb_strlen($lower) >= 25);
    }

    /**
     * Validate apakah jawaban cocok secara semantik dengan pertanyaan.
     * Cegah mismatch seperti: tanya "link web" tapi dijawab "alamat fisik".
     */
    private function isSemanticMatch(string $question, string $answer): bool
    {
        $qLower = mb_strtolower($question);
        $aLower = mb_strtolower($answer);

        // RULE 1: Jika tanya "link", "website", "url" → jawaban harus ada "http" atau "www"
        if (preg_match('/(link|website|web\s+bps|url|situs)/i', $qLower)) {
            $hasUrl = preg_match('/(https?:\/\/|www\.)/i', $answer);

            if (! $hasUrl) {
                return false; // Tanya link tapi jawaban bukan URL → MISMATCH
            }
        }

        // RULE 2: Jika tanya "alamat", "lokasi" (tanpa "link"/"web") → jawaban harus alamat fisik
        if (preg_match('/(alamat|lokasi|kantor|gedung|tempat)/i', $qLower)
            && ! preg_match('/(link|website|web|url)/i', $qLower)) {

            $isPhysicalAddress = preg_match('/(jalan|jl\.|kompleks|komplek|kelurahan|kecamatan|kota|kabupaten)/i', $answer);
            $isUrl = preg_match('/(https?:\/\/|www\.)/i', $answer);

            if ($isUrl && ! $isPhysicalAddress) {
                return false; // Tanya alamat fisik tapi dijawab URL → MISMATCH
            }
        }

        // RULE 3: Jika tanya "email", "kontak email" → jawaban harus ada "@"
        if (preg_match('/(email|e-mail|surel|e\s*mail)/i', $qLower)) {
            $hasEmail = str_contains($answer, '@');
            $isUrl = preg_match('/(https?:\/\/)/i', $answer);
            $isPhone = preg_match('/\b0\d{2,3}[-\s]?\d{6,}/i', $answer);

            if (! $hasEmail && ($isUrl || $isPhone)) {
                return false; // Tanya email tapi dijawab bukan email → MISMATCH
            }
        }

        // RULE 4: Jika tanya "telepon", "nomor", "kontak" → jawaban harus ada angka telepon
        if (preg_match('/(telepon|telp|tlp|nomor\s+(telepon|kontak|hp|wa|whatsapp)|kontak\s*$)/i', $qLower)) {
            $hasPhone = preg_match('/\b0\d{2,3}[-\s]?\d{6,}/i', $answer); // Format: 0717-xxx atau 0717 xxx
            $isUrl = preg_match('/(https?:\/\/)/i', $answer);
            $isEmail = str_contains($answer, '@');

            if (! $hasPhone && ($isUrl || $isEmail)) {
                return false; // Tanya telepon tapi dijawab bukan nomor → MISMATCH
            }
        }

        return true; // Jawaban cocok dengan pertanyaan
    }

    /**
     * @param  list<string>  $questions
     */
    public function sampleVariationsForGroup(
        User $user,
        string $representativeQuestion,
        string $answer,
        ?string $questionContext = null,
        ?string $answerContext = null,
        int $limit = 10,
    ): Collection {
        $normAnswer = $this->normalize($answer);
        $questionContext ??= ChatCategory::detect($representativeQuestion);
        $answerContext ??= ChatCategory::detect($answer);
        $answerCoreHash = md5(mb_substr($normAnswer, 0, 120));

        return Chat::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->where('direction', 'inbound')
            ->where('message_type', 'text')
            ->orderByDesc('timestamp')
            ->limit(500)
            ->get(['id', 'message', 'contact_number', 'timestamp', 'user_id'])
            ->filter(function (Chat $inbound) use ($user, $normAnswer, $questionContext, $answerContext, $answerCoreHash) {
                $reply = $this->findNextOutbound($user, $inbound);
                if (! $reply) {
                    return false;
                }

                $normReply = $this->normalize($reply);

                if ($normReply === $normAnswer) {
                    return true;
                }

                return ChatCategory::detect($inbound->message) === $questionContext
                    && ChatCategory::detect($reply) === $answerContext
                    && md5(mb_substr($normReply, 0, 120)) === $answerCoreHash;
            })
            ->pluck('message')
            ->unique()
            ->take($limit)
            ->values();
    }

    private function findNextOutbound(User $user, Chat $inbound): ?string
    {
        $out = Chat::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->where('contact_number', $inbound->contact_number)
            ->where('direction', 'outbound')
            ->where('message_type', 'text')
            ->where('timestamp', '>', $inbound->timestamp)
            ->orderBy('timestamp')
            ->value('message');

        return $out ? trim($out) : null;
    }

    /**
     * @param  list<string>  $questions
     */
    private function pickRepresentativeQuestion(array $questions): string
    {
        usort($questions, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));

        return $questions[0] ?? '';
    }

    public function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return $text;
    }

    private function isSystemPlaceholder(string $text): bool
    {
        if ($text === '' || (str_starts_with($text, '[') && str_contains($text, ']'))) {
            return true;
        }

        $lower = mb_strtolower($text);

        return str_contains($lower, 'pesan suara anda telah kami terima')
            || str_contains($lower, 'transkripsi:')
            || str_contains($lower, 'anda terhubung ke petugas')
            || str_contains($lower, 'silakan pilih menu:')
            || str_contains($lower, 'balas dengan angka pilihan anda')
            || str_contains($lower, 'kembali ke menu awal')
            || str_contains($lower, 'jam layanan: senin–jumat')
            || str_contains($lower, 'petugas bps provinsi')
            || str_contains($lower, 'akan segera menghubungi anda');
    }
}
