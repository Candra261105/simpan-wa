<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class AudioTranscriptionService
{
    public function __construct(
        private readonly \App\Services\AI\AIProviderManager $aiManager,
        private readonly SpeechTranscriptionApiService $speechApi,
    ) {}

    /**
     * Hanya transkripsi (untuk auto-reply audio WA — jawaban diputuskan terpisah).
     *
     * @return array{transcription: ?string, summary: ?string}
     */
    public function transcribeOnly(string $audioPath, ?string $existingTranscription = null): array
    {
        $transcription = trim((string) $existingTranscription);

        if ($transcription === '' && $this->speechApi->isConfigured()) {
            $transcription = $this->speechApi->transcribeFile($audioPath);
        }

        if ($transcription === '' && ! $this->speechApi->isConfigured()) {
            Log::warning('Transkripsi dilewati — set TRANSCRIPTION_PROVIDER dan GROQ_API_KEY di .env');
        }

        return [
            'transcription' => $transcription !== '' ? $transcription : null,
            'summary'       => $transcription !== '' ? mb_substr($transcription, 0, 300) : 'Pesan suara diterima.',
        ];
    }

    /**
     * @param  string|null  $existingTranscription  Dari sidecar (API cloud)
     */
    public function processAudio(
        string $audioPath,
        string $contactName = '',
        string $wilayah = '',
        ?string $existingTranscription = null
    ): array {
        $result = [
            'transcription' => null,
            'summary'       => null,
            'ai_answer'     => null,
            'clarified'     => null,
        ];

        $transcription = trim((string) $existingTranscription);

        if ($transcription === '' && $this->speechApi->isConfigured()) {
            $transcription = $this->speechApi->transcribeFile($audioPath);
        }

        if ($transcription === '' && ! $this->speechApi->isConfigured()) {
            Log::warning('Transkripsi dilewati — set TRANSCRIPTION_PROVIDER dan API key di .env');
        }

        $result['transcription'] = $transcription;

        if ($transcription === '') {
            $result['summary']   = 'Pesan suara diterima.';
            $result['clarified'] = '';
            $result['ai_answer'] = 'Terima kasih atas pesan suara Anda. Mohon kirim pertanyaan dalam bentuk teks, '
                . 'atau ketik *1* untuk dihubungkan ke petugas PST BPS.';

            return $result;
        }

        $result['summary']   = mb_substr($transcription, 0, 300);
        $result['clarified'] = $transcription;

        try {
            $summaryPrompt = "Transkripsi pesan suara dari {$contactName}:\n\"{$transcription}\"\n\n"
                . "Buat format:\nRINGKASAN: ...\nPESAN_BERSIH: ...\n"
                . "Gunakan Bahasa Indonesia, singkat, dan jangan mengarang data.";
            $summaryRaw = $this->aiManager->generateForUseCase('analysis', $summaryPrompt, ['max_tokens' => 300]);
            if ($summaryRaw !== '' && ! str_starts_with($summaryRaw, '⚠️')) {
                $parsed = $this->parseSummary($summaryRaw);
                $result['summary']   = $parsed['ringkasan'] ?: $result['summary'];
                $result['clarified'] = $parsed['pesan_bersih'] ?: $result['clarified'];
            }

            $question = "Kamu adalah petugas PST BPS {$wilayah}. Bahasa Indonesia formal dan ramah.\n"
                . "Pelanggan mengirim pesan suara.\nTranskripsi: {$transcription}\n"
                . "Berikan jawaban profesional, singkat, dan relevan.";

            $answer = $this->aiManager->generateForUseCase('customer_reply', $question, ['max_tokens' => 500]);

            $result['ai_answer'] = (! str_starts_with($answer, '⚠️') && $answer !== '')
                ? $answer
                : null;
        } catch (\Throwable $e) {
            Log::warning('Audio AI failed: ' . $e->getMessage());
        }

        if (str_starts_with((string) $result['ai_answer'], '⚠️') || $result['ai_answer'] === '') {
            $result['ai_answer'] = 'Terima kasih, pesan suara Anda telah kami terima: '
                . mb_substr($transcription, 0, 200)
                . (mb_strlen($transcription) > 200 ? '…' : '')
                . "\n\nPetugas PST akan menindaklanjuti. Ketik *1* jika ingin langsung dihubungkan ke petugas.";
        }

        return $result;
    }

    private function parseSummary(string $raw): array
    {
        $result = ['ringkasan' => '', 'jenis' => 'umum', 'pesan_bersih' => ''];

        if (preg_match('/RINGKASAN:\s*(.+?)(?=JENIS:|PESAN[\s_]*BERSIH:|$)/si', $raw, $m)) {
            $result['ringkasan'] = trim($m[1]);
        }
        if (preg_match('/PESAN[\s_]*BERSIH:\s*(.+)$/si', $raw, $m)) {
            $result['pesan_bersih'] = trim($m[1]);
        }

        if (empty($result['ringkasan'])) {
            $result['ringkasan'] = trim(preg_replace('/\s+/', ' ', $raw));
        }

        return $result;
    }
}
