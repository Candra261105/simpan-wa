<?php

namespace App\Services;

use App\Models\KnowledgeItem;
use App\Models\Chat;
use Illuminate\Support\Facades\DB;

/**
 * AI untuk membalas pelanggan WhatsApp (bukan asisten admin internal).
 */
class WaCustomerAiService
{
    public function __construct(
        private readonly \App\Services\AI\AIProviderManager $aiManager,
        private readonly RepeatedQuestionService $repeatedService,
    ) {}

    public function answerFromTranscript(string $clarified, string $wilayah, ?string $rawTranscript = null): string
    {
        $clarified = trim($clarified);
        if ($clarified === '') {
            return '';
        }

        $keywords = $this->extractKeywords($clarified);

        \Log::info('[WaCustomerAi] Starting answer search', [
            'question' => $clarified,
            'keywords' => $keywords,
            'wilayah' => $wilayah,
        ]);

        // PRIORITAS 1: Cari di Knowledge Base
        $knowledgeAnswer = $this->searchKnowledgeBase($clarified, $wilayah);
        if ($knowledgeAnswer && $this->isRelevantAnswer($knowledgeAnswer, $keywords)) {
            \Log::info('[WaCustomerAi] ✅ Found in Knowledge Base');
            return $knowledgeAnswer;
        }

        // PRIORITAS 2: Cari di Repeated Questions (historical data)
        $historicalAnswer = $this->searchHistoricalAnswers($clarified, $wilayah);
        if ($historicalAnswer && $this->isRelevantAnswer($historicalAnswer, $keywords)) {
            \Log::info('[WaCustomerAi] ✅ Found in Historical Data');
            return $historicalAnswer;
        }

        // PRIORITAS 3: Cari di Chat History (similar questions)
        $chatAnswer = $this->searchSimilarChats($clarified, $wilayah);
        if ($chatAnswer && $this->isRelevantAnswer($chatAnswer, $keywords)) {
            \Log::info('[WaCustomerAi] ✅ Found in Chat History');
            return $chatAnswer;
        }

        // PRIORITAS 4: Exact keyword matching (backup untuk question yang sangat umum)
        $keywordAnswer = $this->searchByKeywords($clarified, $wilayah);
        if ($keywordAnswer && $this->isRelevantAnswer($keywordAnswer, $keywords)) {
            \Log::info('[WaCustomerAi] ✅ Found by Keywords');
            return $keywordAnswer;
        }

        \Log::warning('[WaCustomerAi] ❌ No match found, falling back to AI generation');

        // FALLBACK: AI Generation dengan context dari database
        return $this->generateAiAnswer($clarified, $wilayah, $rawTranscript);
    }

    /**
     * Sanity check: jawaban harus mengandung setidaknya 1 keyword dari pertanyaan
     * (mencegah false positive dari historical/chats yang tidak relevan)
     */
    private function isRelevantAnswer(string $answer, array $keywords): bool
    {
        if (empty($keywords)) {
            return true;
        }
        $normalized = $this->normalize($answer);
        foreach ($keywords as $kw) {
            if (str_contains($normalized, $kw)) {
                return true;
            }
        }
        \Log::info('[WaCustomerAi] Answer rejected: no keyword overlap', [
            'keywords' => $keywords,
            'answer_sample' => mb_substr($answer, 0, 60),
        ]);
        return false;
    }

    /**
     * Search by exact keywords (backup method)
     */
    private function searchByKeywords(string $question, string $wilayah): ?string
    {
        $normalized = strtolower($question);
        
        // Common keywords untuk pertanyaan BPS
        $keywordMap = [
            'inflasi' => ['inflasi', 'harga', 'naik'],
            'sensus' => ['sensus', 'penduduk', 'cacah jiwa'],
            'pdrb' => ['pdrb', 'ekonomi', 'pertumbuhan'],
            'kemiskinan' => ['miskin', 'kemiskinan', 'poverty'],
            'pengangguran' => ['menganggur', 'pengangguran', 'kerja', 'pekerjaan'],
            'pendidikan' => ['sekolah', 'pendidikan', 'pelajar'],
            'pajak' => ['pajak', 'pph', 'ppn', 'npwp'],
            'susu' => ['susu', 'produksi susu', 'peternakan'],
            'pertanian' => ['pertanian', 'panen', 'padi', 'beras', 'tanaman'],
            'ekspor' => ['ekspor', 'impor', 'perdagangan'],
            'wisatawan' => ['wisatawan', 'pariwisata', 'hotel', 'pengunjung'],
        ];

        foreach ($keywordMap as $category => $keywords) {
            foreach ($keywords as $kw) {
                if (stripos($normalized, $kw) !== false) {
                    // Cari di knowledge base by category (without is_active - column may not exist)
                    $match = KnowledgeItem::where(function($q) use ($wilayah) {
                            $q->where('wilayah', $wilayah)
                              ->orWhere('wilayah', 'Semua Wilayah')
                              ->orWhereNull('wilayah');
                        })
                        ->where(function($q) use ($category, $kw) {
                            $q->whereRaw('LOWER(question) LIKE ?', ['%' . $kw . '%'])
                              ->orWhere('category', $category)
                              ->orWhereRaw('LOWER(answer) LIKE ?', ['%' . $category . '%']);
                        })
                        ->orderByDesc('frequency')
                        ->first();

                    if ($match) {
                        \Log::info('[WaCustomerAi] Keyword match', ['keyword' => $kw, 'category' => $category]);
                        return $match->answer;
                    }
                }
            }
        }

        return null;
    }

    // Indonesian stopwords yang tidak bermakna untuk pencocokan
    private const STOPWORDS = [
        'halo', 'hai', 'hay', 'hy', 'assalamualaikum', ' ass', 'punten', 'permisi',
        'saya', 'aku', 'kami', 'kita', 'anda', 'kau', 'mu', 'nya',
        'tolong', 'mohon', 'minta', 'berikan', 'kasih', 'bagi',
        'pak', 'bu', 'kak', 'mas', 'mbak', 'bang', 'bro', 'sis',
        'yang', 'dan', 'di', 'ke', 'dari', 'pada', 'dengan', 'untuk', 'oleh',
        'ini', 'itu', 'adalah', 'tersebut', 'sebagai', 'secara',
        'bisa', 'dapat', 'mau', 'ingin', 'sudah', 'telah', 'belum', 'akan',
        'tidak', 'ada', 'iya', 'ya', 'oh', 'wah', 'nah',
        'maaf', 'iya', 'ok', 'oke', 'baik', 'siap', 'mantap',
        'lagi', 'juga', 'saja', 'hanya', 'selalu', 'sering',
        'satu', 'dua', 'tiga', 'semua', 'setiap',
        'kalau', 'jika', 'maka', 'karena', 'sebab', 'agar', 'supaya',
        'tentang', 'soal', 'mengenai', 'perihal',
        'dulu', 'nanti', 'sekarang', 'baru', 'masih',
        'info', 'informasi', 'layanan', 'layan',
        'apa', 'dimana', 'kapan', 'kenapa', 'bagaimana',
    ];

    private function extractKeywords(string $text): array
    {
        $normalized = $this->normalize($text);
        $words = explode(' ', $normalized);
        $words = array_filter($words, fn($w) => mb_strlen($w) >= 3 && !in_array($w, self::STOPWORDS, true));
        return array_values(array_unique($words));
    }

    private function keywordMatchCount(array $keywords, string $target): int
    {
        $target = $this->normalize($target);
        $count = 0;
        foreach ($keywords as $kw) {
            if (str_contains($target, $kw)) {
                $count++;
                continue;
            }
            // Phonetic fallback: cocokkan kata per kata
            foreach (explode(' ', $target) as $tw) {
                if (mb_strlen($tw) >= 3 && ($this->phoneticMatch($kw, $tw) || levenshtein($kw, $tw) <= 1)) {
                    $count++;
                    break;
                }
            }
        }
        return $count;
    }

    /**
     * Cari jawaban di Knowledge Base — prioritas jumlah kata kunci cocok (3→2→1)
     */
    private function searchKnowledgeBase(string $question, string $wilayah): ?string
    {
        $keywords = $this->extractKeywords($question);

        if (empty($keywords)) {
            \Log::info('[WaCustomerAi] KB Search: no keywords extracted', ['question' => $question]);
            return null;
        }

        $query = KnowledgeItem::where(function($q) use ($wilayah) {
                $q->where('wilayah', $wilayah)
                  ->orWhere('wilayah', 'Semua Wilayah')
                  ->orWhereNull('wilayah');
            });

        if (\Illuminate\Support\Facades\Schema::hasColumn('knowledge_items', 'is_active')) {
            $query->where('is_active', true);
        }

        $knowledge = $query->get(['question', 'answer', 'category', 'frequency']);

        \Log::info('[WaCustomerAi] KB Search', [
            'question' => $question,
            'keywords' => $keywords,
            'wilayah' => $wilayah,
            'total_items' => $knowledge->count(),
        ]);

        $candidates = []; // matchCount => [item, ...]

        foreach ($knowledge as $item) {
            $questionText = $item->question;
            $count = $this->keywordMatchCount($keywords, $questionText);

            // Also check category
            if ($item->category && $count < 3) {
                $catCount = $this->keywordMatchCount($keywords, $item->category);
                $count = max($count, (int) ceil($catCount / 2));
            }

            if ($count > 0) {
                $candidates[$count][] = $item;
                \Log::debug('[WaCustomerAi] KB keyword match', [
                    'kb_question' => mb_substr($questionText, 0, 50),
                    'keyword_matches' => $count,
                ]);
            }
        }

        // Priority: most keyword matches first, then highest frequency
        for ($target = 3; $target >= 1; $target--) {
            if (!empty($candidates[$target])) {
                // Skip if only 1 keyword matched but question had 2+ keywords (too vague)
                if ($target <= 1 && count($keywords) >= 2) {
                    \Log::info('[WaCustomerAi] KB: only 1 keyword matched out of ' . count($keywords) . ', skipping to AI');
                    continue;
                }
                usort($candidates[$target], fn($a, $b) => ($b->frequency ?? 0) <=> ($a->frequency ?? 0));
                $best = $candidates[$target][0];
                \Log::info('[WaCustomerAi] KB match found', [
                    'keyword_matches' => $target,
                    'kb_question' => mb_substr($best->question, 0, 50),
                    'frequency' => $best->frequency ?? 0,
                ]);
                return $best->answer;
            }
        }

        \Log::info('[WaCustomerAi] KB: no keyword match found');
        return null;
    }

    /**
     * Cari jawaban di Repeated Questions Stats
     */
    private function searchHistoricalAnswers(string $question, string $wilayah): ?string
    {
        try {
            $user = auth()->user() ?? \App\Models\User::where('wilayah', $wilayah)->first();
            if (!$user) {
                \Log::warning('[WaCustomerAi] No user found for wilayah: ' . $wilayah);
                return null;
            }

            $result = $this->repeatedService->findAnswerForQuestion($user, $question);
            
            \Log::info('[WaCustomerAi] Historical Search', [
                'found' => $result !== null,
                'score' => $result ? $result['score'] : 0,
            ]);
            
            // THRESHOLD DITURUNKAN: 0.5 → 0.38 (sesuai RepeatedQuestionService)
            if ($result && isset($result['answer']) && $result['score'] >= 0.38) {
                return $result['answer'];
            }
        } catch (\Throwable $e) {
            \Log::warning('Failed to search historical answers: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Cari jawaban dari Chat History (similar Q&A pairs)
     */
    private function searchSimilarChats(string $question, string $wilayah): ?string
    {
        $normalized = $this->normalize($question);
        
        // Ambil Q&A pairs dari 3 bulan terakhir
        $pairs = DB::table('chats as q')
            ->join('chats as a', function($join) {
                $join->on('q.contact_number', '=', 'a.contact_number')
                     ->whereRaw('a.timestamp > q.timestamp')
                     ->whereRaw('a.timestamp <= DATE_ADD(q.timestamp, INTERVAL 30 MINUTE)');
            })
            ->where('q.direction', 'inbound')
            ->where('a.direction', 'outbound')
            ->where('q.wilayah', $wilayah)
            ->where('q.timestamp', '>=', now()->subMonths(3))
            ->whereNotNull('a.message')
            ->where(DB::raw('LENGTH(a.message)'), '>=', 20)
            ->select('q.message as question', 'a.message as answer')
            ->limit(200)
            ->get();

        \Log::info('[WaCustomerAi] Chat History Search', [
            'total_pairs' => $pairs->count(),
        ]);

        $bestMatch = null;
        $bestScore = 0.0;

        foreach ($pairs as $pair) {
            $score = $this->similarityScore($normalized, $this->normalize($pair->question));
            
            \Log::debug('[WaCustomerAi] Chat Pair Match', [
                'chat_question' => substr($pair->question, 0, 50),
                'score' => round($score, 3),
            ]);
            
            // THRESHOLD DITURUNKAN: 0.55 → 0.40 (40%)
            if ($score > $bestScore && $score >= 0.40) {
                $bestScore = $score;
                $bestMatch = $pair->answer;
            }
        }

        \Log::info('[WaCustomerAi] Chat History Result', [
            'found' => $bestMatch !== null,
            'best_score' => round($bestScore, 3),
        ]);

        return $bestMatch;
    }

    /**
     * Generate answer menggunakan AI dengan context database
     */
    private function generateAiAnswer(string $clarified, string $wilayah, ?string $rawTranscript): string
    {
        $raw = trim((string) $rawTranscript);
        $body = $raw !== '' && $raw !== $clarified
            ? "Ringkasan pertanyaan: \"{$clarified}\"\nTranskripsi lengkap: \"{$raw}\""
            : "Pertanyaan pelanggan: \"{$clarified}\"";

        // Ambil Knowledge Items terkait sebagai konteks
        $kbContext = '';
        try {
            $relatedItems = KnowledgeItem::where(function($q) use ($wilayah) {
                    $q->where('wilayah', $wilayah)
                      ->orWhere('wilayah', 'Semua Wilayah')
                      ->orWhereNull('wilayah');
                })
                ->orderByDesc('frequency')
                ->limit(10)
                ->get(['question', 'answer']);

            if ($relatedItems->isNotEmpty()) {
                $kbLines = [];
                foreach ($relatedItems as $item) {
                    $kbLines[] = "- Q: {$item->question}\n  A: {$item->answer}";
                }
                $kbContext = "\n\n### DATA REFERENSI DARI DATABASE ###\n"
                    . "Gunakan referensi berikut jika relevan dengan pertanyaan:\n"
                    . implode("\n\n", $kbLines);
            }
        } catch (\Throwable $e) {
            \Log::warning('[WaCustomerAi] Gagal ambil KB context', ['error' => $e->getMessage()]);
        }

        $system = "Anda adalah layanan respon otomatis PST BPS {$wilayah} di WhatsApp.\n"
            . "Sistem melayani seluruh wilayah Kepulauan Bangka Belitung.\n\n"
            . "### ATURAN PENTING ###\n"
            . "1. Berikan jawaban yang paling masuk akal, sopan, dan profesional (maks. 6 kalimat).\n"
            . "2. WAJIB Bahasa Indonesia. JANGAN gunakan bahasa lain.\n"
            . "3. Langsung ke inti pertanyaan. Jangan menyapa berlebihan.\n"
            . "4. PRIORITASKAN data dari referensi database jika ada yang relevan.\n"
            . "5. Jangan mengarang angka statistik atau data yang tidak pasti.\n"
            . "6. JANGAN menampilkan proses berpikir atau tag <think> dalam jawaban.\n"
            . "7. Output HANYA jawaban final yang siap dikirim ke pelanggan.\n"
            . "8. Untuk pertanyaan di luar cakupan PST/BPS, jelaskan ramah dan redirect.\n"
            . "9. Untuk pertanyaan aneh/tidak jelas, minta klarifikasi dengan sopan.\n"
            . "10. Jika pelanggan marah/kecewa, tanggapi dengan empati.\n\n"
            . "### CONTOH JAWABAN ###\n"
            . "Pelanggan: \"ape anjir\"\n"
            . "Jawaban: \"Mohon maaf, saya kurang memahami maksud pesan Anda. Saya adalah layanan PST BPS {$wilayah}. "
            . "Silakan sampaikan pertanyaan dengan lebih jelas, atau beri tahu jika ada informasi statistik yang Anda butuhkan. 😊\"\n\n"
            . "Pelanggan: \"Hitung 1+1\"\n"
            . "Jawaban: \"Hasilnya 2. Apakah ada yang bisa saya bantu terkait data statistik atau layanan PST BPS {$wilayah}? 😊\"\n\n"
            . "⚠️ CRITICAL: Jangan tampilkan <think> atau proses berpikir. Output langsung jawaban final!";

        // Tambahkan referensi dari database ke body
        if ($kbContext) {
            $body .= $kbContext;
        }

        $reply = $this->aiManager->generateForUseCase('customer_reply', $body, [
            'max_tokens' => 500,
            'system' => $system,
            'temperature' => 0.7,
        ]);

        // Clean up AI artifacts
        $reply = $this->cleanAiResponse($reply);

        if ($reply === '' || str_starts_with($reply, '⚠️')) {
            return $this->defaultFallback($wilayah, $clarified);
        }

        return $reply;
    }

    /**
     * Clean AI response dari artifacts seperti <think>, <analysis>, dll
     */
    private function cleanAiResponse(string $response): string
    {
        // Remove <think>...</think> blocks (both closed and unclosed)
        $response = preg_replace('/<think>.*?(?:<\/think>|\z)/is', '', $response);
        
        // Remove other XML-like tags
        $response = preg_replace('/<\/?[a-z]+>/i', '', $response);
        
        // Remove "Here's a thinking process:" and similar
        $response = preg_replace('/Here\'?s? (?:a |the )?(?:thinking|thought) process:.*?(?=\n\n|\z)/is', '', $response);
        
        // Remove markdown-style thinking sections
        $response = preg_replace('/\*\*(?:Thinking|Analysis|Process):\*\*.*?(?=\n\n|\z)/is', '', $response);
        
        // Clean multiple newlines
        $response = preg_replace('/\n{3,}/', "\n\n", $response);
        
        return trim($response);
    }

    /**
     * Calculate similarity score between two normalized strings
     * Improved algorithm dengan multiple methods, optimized untuk transkripsi suara Bahasa Indonesia
     */
    private function similarityScore(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        
        if ($a === $b) {
            return 1.0;
        }

        // Method 1: similar_text (character-based)
        similar_text($a, $b, $percent);
        $score1 = $percent / 100;

        // Method 2: Word overlap (semantic) - dengan phonetic fallback untuk typo transkripsi
        $wordsA = array_filter(explode(' ', $a), fn($w) => mb_strlen($w) >= 3);
        $wordsB = array_filter(explode(' ', $b), fn($w) => mb_strlen($w) >= 3);

        $score2 = 0.0;
        if (count($wordsA) > 0 && count($wordsB) > 0) {
            $exactOverlap = count(array_intersect($wordsA, $wordsB));
            // Phonetic matching untuk kata yang mirip (transkripsi error)
            $phoneticOverlap = 0;
            $remainingA = array_diff($wordsA, $wordsB);
            $remainingB = array_diff($wordsB, $wordsA);
            foreach ($remainingA as $wa) {
                foreach ($remainingB as $wb) {
                    if (levenshtein($wa, $wb) <= 2 || $this->phoneticMatch($wa, $wb)) {
                        $phoneticOverlap++;
                        break;
                    }
                }
            }
            $totalOverlap = $exactOverlap + $phoneticOverlap;
            $score2 = $totalOverlap / max(count($wordsA), 1);
        }

        // Method 3: Levenshtein distance (typo tolerance) - tanpa limit 255
        $score3 = 0.0;
        $maxLen = max(strlen($a), strlen($b));
        $lenA = strlen($a);
        $lenB = strlen($b);
        if ($maxLen > 0) {
            if ($maxLen <= 255) {
                $distance = levenshtein($a, $b);
            } else {
                // Untuk string panjang, gunakan similar_text sebagai proxy
                $distance = (int) (($maxLen - ($percent / 100 * $maxLen)) / 2);
            }
            $score3 = 1 - min(1.0, ($distance / max($maxLen, 1)));
        }

        // Method 4: Substring match (one contains another)
        $score4 = 0.0;
        if (strlen($a) >= 10 && strlen($b) >= 10) {
            if (stripos($a, $b) !== false || stripos($b, $a) !== false) {
                $score4 = 0.7;
            }
        }

        // Method 5: Bigram/trigram overlap untuk partial match
        $score5 = $this->ngramScore($a, $b, 3);

        // Weighted average: prioritize word overlap dan substring
        $finalScore = max(
            $score1 * 0.2 + $score2 * 0.35 + $score3 * 0.15 + $score4 * 0.15 + $score5 * 0.15,
            $score2,
            $score4,
            $score5
        );

        return min(1.0, $finalScore);
    }

    /**
     * N-gram overlap score
     */
    private function ngramScore(string $a, string $b, int $n = 3): float
    {
        if (strlen($a) < $n || strlen($b) < $n) {
            return 0.0;
        }

        $ngramsA = [];
        for ($i = 0; $i <= strlen($a) - $n; $i++) {
            $ngramsA[] = substr($a, $i, $n);
        }

        $ngramsB = [];
        for ($i = 0; $i <= strlen($b) - $n; $i++) {
            $ngramsB[] = substr($b, $i, $n);
        }

        $intersect = count(array_intersect($ngramsA, $ngramsB));
        $union = count(array_unique(array_merge($ngramsA, $ngramsB)));

        return $union > 0 ? $intersect / $union : 0.0;
    }

    /**
     * Phonetic matching untuk Bahasa Indonesia (menangani error transkripsi suara umum)
     */
    private function phoneticMatch(string $a, string $b): bool
    {
        // Mapping fonetik umum untuk Bahasa Indonesia
        static $phoneMap = [
            'f' => 'p', 'v' => 'p', 'sy' => 's', 'sh' => 's',
            'z' => 's', 'kh' => 'h', 'dh' => 'd', 'dz' => 'z',
            'th' => 't', 'gh' => 'g', 'ny' => 'n', 'ng' => 'n',
            'ai' => 'e', 'au' => 'o',
        ];

        $norm = function($s) use ($phoneMap) {
            $s = strtolower($s);
            foreach ($phoneMap as $from => $to) {
                $s = str_replace($from, $to, $s);
            }
            return $s;
        };

        if ($norm($a) === $norm($b)) {
            return true;
        }

        $maxLen = max(strlen($a), strlen($b));
        $sa = soundex($a); $sb = soundex($b);
        $ma = metaphone($a); $mb = metaphone($b);

        // soundex match
        if ($sa !== '' && $sa === $sb) {
            // For short/medium words (max 8 chars), soundex alone is safe
            if ($maxLen <= 8) {
                return true;
            }
            // For longer words, also require metaphone to prevent false positives
            if ($ma !== '' && $ma === $mb) {
                return true;
            }
        }

        // metaphone alone (catches cases soundex misses)
        if ($ma !== '' && $ma === $mb) {
            return true;
        }

        // Levenshtein max 1 — hanya untuk 1 karakter beda (typo/singkatan umum)
        return $maxLen > 0 && $maxLen <= 6 && levenshtein($a, $b) <= 1;
    }

    /**
     * Normalize text untuk comparison
     */
    private function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private function defaultFallback(string $wilayah, string $clarified): string
    {
        $msg = mb_strtolower(trim($clarified));

        if ($this->matchesAny($msg, ['1+1', '2+2', 'hitung', 'math', 'kalkulasi', 'plus', 'tambah', 'kurang', 'kali', 'bagi'])) {
            return "Maaf, saya adalah layanan PST BPS {$wilayah} yang khusus menangani informasi statistik dan pelayanan publik. Untuk perhitungan matematika, silakan gunakan kalkulator. Ada yang bisa saya bantu terkait data BPS atau layanan PST? 😊";
        }

        if ($this->matchesAny($msg, ['cerita', 'dongeng', 'kisah', 'puisi', 'lagu', 'lucu', 'lelucon', 'joke'])) {
            return "Mohon maaf, saya adalah asisten PST BPS {$wilayah} yang berfokus pada layanan informasi statistik dan publik. Saya tidak memiliki kemampuan untuk membuat cerita atau hiburan. Silakan tanyakan hal lain terkait data BPS atau layanan WhatsApp kami! 😊";
        }

        if ($this->matchesAny($msg, ['marah', 'kecewa', 'jelek', 'buruk', 'tidak puas', 'komplain', 'keluhan'])) {
            return "Mohon maaf atas ketidaknyamanannya. Kami di PST BPS {$wilayah} akan terus berbenah untuk memberikan pelayanan terbaik. Jika ada keluhan spesifik, silakan sampaikan agar dapat kami tindak lanjuti. Terima kasih atas masukannya. 😊";
        }

        if ($this->matchesAny($msg, ['hore', 'yes', 'mantap', 'hebat', 'keren', 'makasih', 'terima kasih'])) {
            return "Terima kasih! Senang bisa membantu. 😊 Jika ada pertanyaan lain seputar layanan PST BPS {$wilayah}, jangan ragu untuk bertanya lagi. Selamat beraktivitas! 👍";
        }

        return "Terima kasih telah menghubungi PST BPS {$wilayah}. Pesan Anda telah kami terima. Ada yang bisa kami bantu terkait data statistik, pelayanan publik, atau informasi BPS lainnya? 😊";
    }

    private function matchesAny(string $msg, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($msg, $kw)) return true;
        }
        return false;
    }
}
