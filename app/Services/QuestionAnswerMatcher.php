<?php

namespace App\Services;

use App\Models\Chat;
use App\Services\AI\AIFailoverService;
use Illuminate\Support\Facades\Log;

/**
 * AI-powered service untuk menghubungkan pertanyaan dan jawaban
 * bahkan ketika tidak ada explicit reply (replied_to_id).
 *
 * Berguna untuk:
 * - FAQ clustering yang akurat
 * - Analisis pertanyaan berulang
 * - Menghindari mismatch Q&A
 */
class QuestionAnswerMatcher
{
    public function __construct(
        private readonly AIFailoverService $failover
    ) {}

    /**
     * B6 — panggil AI lewat failover + circuit breaker.
     */
    private function askAi(string $prompt): string
    {
        $result = $this->failover->generate($prompt);

        return $result['success'] ? (string) $result['response'] : '';
    }

    /**
     * Auto-match jawaban dengan pertanyaan terakhir yang belum dijawab.
     *
     * Algoritma:
     * 1. Jika replied_to_id sudah ada → skip (sudah explicit)
     * 2. Ambil pertanyaan terakhir yang belum dijawab (dalam 10 pesan terakhir)
     * 3. Cek context/timing (max 5 menit gap)
     * 4. Validasi dengan AI: apakah jawaban cocok dengan pertanyaan?
     * 5. Jika cocok (confidence > 70%) → set replied_to_id
     */
    public function autoMatchAnswer(Chat $answer): ?Chat
    {
        // Skip jika bukan outbound atau sudah ada replied_to_id
        if ($answer->direction !== 'outbound' || $answer->replied_to_id) {
            return null;
        }

        // Cari pertanyaan terakhir yang belum dijawab
        $unansweredQuestion = $this->findUnansweredQuestion($answer);

        if (! $unansweredQuestion) {
            return null;
        }

        // Validasi dengan AI
        $isMatch = $this->validateMatchWithAI(
            $unansweredQuestion->message,
            $answer->message
        );

        if ($isMatch) {
            // Update replied_to_id
            $answer->update(['replied_to_id' => $unansweredQuestion->id]);

            Log::info('AI auto-matched Q&A', [
                'question_id' => $unansweredQuestion->id,
                'answer_id' => $answer->id,
                'question' => substr($unansweredQuestion->message, 0, 50),
                'answer' => substr($answer->message, 0, 50),
            ]);

            return $unansweredQuestion;
        }

        return null;
    }

    /**
     * Validasi apakah pertanyaan cocok dengan jawaban utama menggunakan AI.
     * Method public untuk digunakan oleh controller lain (monitoring, dll).
     *
     * @param  string  $question  Teks pertanyaan
     * @param  string  $answer  Teks jawaban utama BPS
     * @return bool true jika AI mengkonfirmasi cocok (confidence > 70%)
     */
    public function validateMatch(string $question, string $answer): bool
    {
        return $this->validateMatchWithAI($question, $answer);
    }

    /**
     * Cari pertanyaan yang paling cocok dengan jawaban utama dari kumpulan kandidat.
     * AI akan menganalisis semua kandidat dan memilih yang paling relevan.
     *
     * @param  string  $answer  Teks jawaban utama BPS
     * @param  string[]  $candidates  Daftar teks pertanyaan kandidat
     * @return string|null Teks pertanyaan yang paling cocok, atau null jika tidak ada
     */
    public function findBestQuestion(string $answer, array $candidates): ?string
    {
        if (empty($candidates)) {
            return null;
        }

        if (count($candidates) === 1) {
            $single = $candidates[0];

            return $this->validateMatchWithAI($single, $answer) ? $single : null;
        }

        try {
            $list = '';
            foreach ($candidates as $i => $q) {
                $num = $i + 1;
                $list .= "[{$num}] {$q}\n";
            }

            $prompt = <<<PROMPT
Seorang petugas BPS memberikan JAWABAN berikut kepada masyarakat:

JAWABAN (dari petugas BPS):
{$answer}

Berikut adalah daftar PERTANYAAN yang diterima dari masyarakat:

{$list}

Tugas Anda:
1. Analisis setiap pertanyaan dan tentukan mana yang PALING MUNGKIN memicu jawaban di atas.
2. Pertimbangkan konteks, topik, dan relevansi.
3. Jika ada pertanyaan yang jelas-jelas tidak cocok, abaikan.

PENTING:
- Hanya pilih 1 pertanyaan yang paling cocok.
- Jika TIDAK ADA pertanyaan yang cocok sama sekali, jawab 0.
- Jangan memaksakan mencocokkan jika tidak relevan.

Response format (JSON):
{
  "selected": 3,
  "confidence": 85,
  "reason": "Penjelasan singkat"
}

Hanya return JSON, tidak ada teks lain.
PROMPT;

            $response = $this->askAi($prompt);
            $data = json_decode($response, true);

            if (! $data || ! isset($data['selected'])) {
                return null;
            }

            $selected = (int) $data['selected'];
            $confidence = (int) ($data['confidence'] ?? 0);

            if ($selected < 1 || $selected > count($candidates)) {
                return null;
            }

            if ($confidence < 70) {
                Log::debug('AI findBestQuestion: confidence too low', [
                    'confidence' => $confidence,
                    'reason' => $data['reason'] ?? 'N/A',
                ]);

                return null;
            }

            return $candidates[$selected - 1];

        } catch (\Throwable $e) {
            Log::error('AI findBestQuestion error: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Cari pertanyaan terakhir yang belum dijawab dalam thread.
     *
     * UPGRADE: Jika ada banyak pertanyaan, gunakan AI untuk pilih yang paling cocok.
     */
    private function findUnansweredQuestion(Chat $answer): ?Chat
    {
        // Ambil 10 pesan terakhir sebelum jawaban ini
        $recentMessages = Chat::where('contact_number', $answer->contact_number)
            ->where('wilayah', $answer->wilayah)
            ->where('timestamp', '<', $answer->timestamp)
            ->where('timestamp', '>=', $answer->timestamp->subMinutes(10)) // Max 10 menit gap (extended)
            ->orderBy('timestamp', 'desc')
            ->take(10)
            ->get();

        // Kumpulkan pertanyaan yang belum dijawab
        $unansweredQuestions = [];

        foreach ($recentMessages as $msg) {
            if ($msg->direction === 'inbound') {
                // Cek apakah sudah ada jawaban untuk pertanyaan ini
                $hasAnswer = Chat::where('replied_to_id', $msg->id)
                    ->where('direction', 'outbound')
                    ->exists();

                if (! $hasAnswer && ! $this->isNonQuestion($msg->message)) {
                    $unansweredQuestions[] = $msg;
                }
            }
        }

        if (empty($unansweredQuestions)) {
            return null;
        }

        // Jika hanya 1 pertanyaan, langsung return
        if (count($unansweredQuestions) === 1) {
            return $unansweredQuestions[0];
        }

        // Jika banyak pertanyaan, gunakan AI untuk pilih yang paling cocok
        return $this->selectBestQuestionWithAI($unansweredQuestions, $answer);
    }

    /**
     * Gunakan AI untuk memilih pertanyaan mana yang paling cocok dengan jawaban.
     *
     * Ini menangani kasus dimana ada banyak pertanyaan yang tertimbun,
     * dan petugas baru balas setelah beberapa pertanyaan masuk.
     */
    private function selectBestQuestionWithAI(array $questions, Chat $answer): ?Chat
    {
        try {
            // Format pertanyaan untuk AI dengan timestamp
            $questionsText = '';
            foreach ($questions as $index => $q) {
                $timestamp = $q->timestamp->format('H:i:s');
                $questionsText .= sprintf(
                    "[%d] (%s) %s\n",
                    $index + 1,
                    $timestamp,
                    $q->message
                );
            }

            $prompt = <<<PROMPT
Kamu adalah AI yang ahli dalam mencocokkan pertanyaan dengan jawaban di percakapan WhatsApp layanan publik BPS.

KONTEKS:
Ada beberapa pertanyaan dari masyarakat yang belum dijawab, dan petugas baru saja mengirim jawaban.
Tugasmu adalah menentukan pertanyaan MANA yang paling cocok dengan jawaban yang diberikan.

PERTANYAAN-PERTANYAAN (urutan dari terbaru ke terlama):
{$questionsText}

JAWABAN PETUGAS:
{$answer->message}

INSTRUKSI:
1. Analisis semantic similarity antara setiap pertanyaan dengan jawaban
2. Pertimbangkan konteks dan topik yang dibahas
3. Pilih pertanyaan yang PALING TEPAT dijawab oleh jawaban ini
4. Pertanyaan lebih baru (timestamp lebih dekat) biasanya lebih relevan

ATURAN PENTING:
- Jangan pilih pertanyaan yang tidak ada hubungannya dengan jawaban
- Jika jawaban berisi informasi spesifik (alamat, jam, data), cocokkan dengan pertanyaan yang meminta info tersebut
- Jika tidak ada pertanyaan yang cocok, set confidence < 60

CONTOH:
Pertanyaan 1: "Berikan lagu saya dengan lirik indah..."
Pertanyaan 2: "Jam buka BPS kapan?"
Jawaban: "Senin-Jumat pukul 08:00-16:00 WIB"
→ Pilih pertanyaan 2 (confidence 90%)

RESPONSE FORMAT (JSON):
{
  "selected_index": <nomor urut pertanyaan yang dipilih, 1-based>,
  "confidence": <0-100, seberapa yakin pilihan ini benar>,
  "reasoning": "<penjelasan singkat kenapa memilih pertanyaan ini>"
}

PENTING: Hanya return JSON, tidak ada teks lain.
PROMPT;

            $response = $this->askAi($prompt);

            // Parse JSON response
            $data = json_decode($response, true);

            if (! $data || ! isset($data['selected_index']) || ! isset($data['confidence'])) {
                Log::warning('AI question selection: Invalid response format', ['response' => $response]);

                return $questions[0]; // Fallback: ambil pertanyaan terbaru
            }

            $confidence = (int) $data['confidence'];
            $selectedIndex = (int) $data['selected_index'] - 1; // Convert to 0-based

            // Log AI decision
            Log::info('AI selected best question match', [
                'answer' => substr($answer->message, 0, 100),
                'selected_index' => $selectedIndex + 1,
                'confidence' => $confidence,
                'reasoning' => $data['reasoning'] ?? '',
                'total_questions' => count($questions),
            ]);

            // Jika confidence rendah (<60%), jangan match
            if ($confidence < 60) {
                Log::info('AI question selection: Confidence too low, no match', [
                    'confidence' => $confidence,
                ]);

                return null;
            }

            // Return selected question
            if (isset($questions[$selectedIndex])) {
                return $questions[$selectedIndex];
            }

            // Fallback jika index tidak valid
            return $questions[0];

        } catch (\Throwable $e) {
            Log::error('AI question selection error: '.$e->getMessage());

            // Fallback: return pertanyaan terbaru
            return $questions[0];
        }
    }

    /**
     * Validasi dengan AI: apakah jawaban cocok dengan pertanyaan?
     *
     * @return bool True jika cocok (confidence > 70%)
     */
    private function validateMatchWithAI(string $question, string $answer): bool
    {
        // PRE-FILTER: Skip jika pertanyaan bukan pertanyaan valid
        if ($this->isNonQuestion($question)) {
            Log::debug('Skipped non-question', ['text' => substr($question, 0, 100)]);

            return false;
        }

        try {
            $prompt = <<<PROMPT
Analisis apakah JAWABAN di bawah ini cocok dengan PERTANYAAN.

PERTANYAAN:
{$question}

JAWABAN:
{$answer}

Tugas Anda:
1. Cek apakah PERTANYAAN adalah pertanyaan VALID (bukan spam, lirik lagu, ucapan terima kasih, dll)
2. Tentukan apakah JAWABAN menjawab PERTANYAAN (ya/tidak)
3. Berikan confidence score (0-100%)

PENTING: 
- Jika pertanyaan bukan pertanyaan valid → is_match = false
- Jika jawaban tidak relevan dengan pertanyaan → is_match = false
- Confidence harus tinggi (>70%) untuk match

Contoh MISMATCH:
- Pertanyaan: "In another life, I would be your girl..." (lirik lagu)
- Jawaban: "Komplek Perkantoran..." (alamat BPS)
- Result: is_match = false (pertanyaan bukan pertanyaan valid)

Response format (JSON):
{
  "is_match": true/false,
  "confidence": 85,
  "reason": "Penjelasan singkat",
  "is_valid_question": true/false
}

PENTING: Hanya return JSON, tidak ada teks lain.
PROMPT;

            $response = $this->askAi($prompt);

            // Parse JSON response
            $data = json_decode($response, true);

            if (! $data || ! isset($data['is_match'], $data['confidence'])) {
                Log::warning('AI validation response invalid', ['response' => $response]);

                return false;
            }

            $isMatch = $data['is_match'] === true;
            $confidence = (int) $data['confidence'];
            $isValidQuestion = $data['is_valid_question'] ?? true;

            // Reject jika bukan pertanyaan valid
            if (! $isValidQuestion) {
                Log::info('AI rejected: not a valid question', [
                    'question' => substr($question, 0, 60),
                    'reason' => $data['reason'] ?? 'N/A',
                ]);

                return false;
            }

            // Match jika confidence > 70%
            if ($isMatch && $confidence >= 70) {
                Log::info('AI validated Q&A match', [
                    'confidence' => $confidence,
                    'reason' => $data['reason'] ?? 'N/A',
                ]);

                return true;
            }

            Log::debug('AI rejected Q&A match', [
                'is_match' => $isMatch,
                'confidence' => $confidence,
                'is_valid_question' => $isValidQuestion,
                'reason' => $data['reason'] ?? 'N/A',
            ]);

            return false;

        } catch (\Throwable $e) {
            Log::error('AI validation error: '.$e->getMessage());

            return false; // Fail-safe: jangan match jika error
        }
    }

    /**
     * Pre-filter: Deteksi jika text bukan pertanyaan valid.
     * Skip pattern yang jelas bukan pertanyaan (lirik lagu, spam, dll).
     */
    private function isNonQuestion(string $text): bool
    {
        $text = strtolower($text);

        // Pattern yang jelas bukan pertanyaan
        $nonQuestionPatterns = [
            '/^ok$/i',
            '/^oke$/i',
            '/^ya$/i',
            '/^terima\s*kasih/i',
            '/^thank\s*you/i',
            '/^thanks/i',
            '/terimakasih\s*telah/i',
            '/i\s+would\s+be\s+your/i', // Lirik lagu "In another life"
            '/we\s+keep\s+all\s+our\s+promises/i',
            '/against\s+the\s+world/i',
        ];

        foreach ($nonQuestionPatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return true; // Bukan pertanyaan valid
            }
        }

        // Jika terlalu pendek (< 5 karakter), kemungkinan bukan pertanyaan
        if (strlen(trim($text)) < 5) {
            return true;
        }

        // Jika tidak ada kata tanya dan tidak ada tanda tanya
        $hasQuestionWord = preg_match(
            '/(apa|siapa|dimana|di\s*mana|kapan|bagaimana|berapa|kenapa|mengapa|apakah|bisakah|bolehkah)/i',
            $text
        );
        $hasQuestionMark = str_contains($text, '?');

        // Jika panjang > 100 karakter tapi tidak ada indikator pertanyaan, kemungkinan spam/lirik
        if (strlen($text) > 100 && ! $hasQuestionWord && ! $hasQuestionMark) {
            return true;
        }

        return false; // Kemungkinan pertanyaan valid
    }

    /**
     * Batch process: auto-match semua jawaban yang belum ter-link.
     *
     * @param  int  $limit  Max berapa chat yang diproses
     * @return array Stats
     */
    public function batchAutoMatch(int $limit = 100): array
    {
        $unmatchedAnswers = Chat::whereNull('replied_to_id')
            ->where('direction', 'outbound')
            ->where('timestamp', '>=', now()->subDays(7)) // 7 hari terakhir
            ->orderBy('timestamp', 'desc')
            ->limit($limit)
            ->get();

        $matched = 0;
        $skipped = 0;

        foreach ($unmatchedAnswers as $answer) {
            $question = $this->autoMatchAnswer($answer);

            if ($question) {
                $matched++;
            } else {
                $skipped++;
            }

            // Rate limiting untuk avoid API overload
            usleep(100000); // 100ms delay
        }

        return [
            'processed' => $unmatchedAnswers->count(),
            'matched' => $matched,
            'skipped' => $skipped,
        ];
    }

    /**
     * Validate existing Q&A pairs untuk quality check.
     * Cek apakah replied_to_id yang ada benar-benar cocok.
     *
     * @return array Pairs yang mismatch
     */
    public function validateExistingPairs(int $limit = 50): array
    {
        $pairs = Chat::whereNotNull('replied_to_id')
            ->with('repliedTo')
            ->where('direction', 'outbound')
            ->where('timestamp', '>=', now()->subDays(7))
            ->orderBy('timestamp', 'desc')
            ->limit($limit)
            ->get();

        $mismatches = [];

        foreach ($pairs as $answer) {
            if (! $answer->repliedTo) {
                continue;
            }

            $isMatch = $this->validateMatchWithAI(
                $answer->repliedTo->message,
                $answer->message
            );

            if (! $isMatch) {
                $mismatches[] = [
                    'answer_id' => $answer->id,
                    'question_id' => $answer->repliedTo->id,
                    'question' => $answer->repliedTo->message,
                    'answer' => $answer->message,
                    'timestamp' => $answer->timestamp->toIso8601String(),
                ];
            }

            usleep(100000); // Rate limiting
        }

        return $mismatches;
    }
}
