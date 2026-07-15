<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\MessageTag;
use App\Services\AI\AIProviderManager;
use Illuminate\Support\Facades\Log;

class MessageEnrichmentService
{
    private const INTENT_CATEGORIES = [
        'permintaan_data', 'konsultasi_statistik', 'keluhan', 'informasi_umum',
        'administrasi', 'konfirmasi', 'permohonan_survei', 'kerja_sama',
        'rekomendasi', 'koordinasi_internal', 'lainnya',
    ];

    private const URGENCY_LEVELS = ['rendah', 'sedang', 'tinggi', 'darurat'];

    public function __construct(
        private readonly AIProviderManager $ai,
    ) {}

    public function enrich(Chat $chat): void
    {
        try {
            $message = $this->getMessageText($chat);
            if (empty($message)) {
                return;
            }

            $enrichment = $this->classifyWithAI($message, $chat->wilayah);
            if ($enrichment === null) {
                return;
            }

            $this->storeEnrichment($chat, $enrichment);
        } catch (\Throwable $e) {
            Log::warning('MessageEnrichment failed', [
                'chat_id' => $chat->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function enrichBatch(\Illuminate\Support\Collection $chats, int $concurrency = 3): array
    {
        $results = ['processed' => 0, 'failed' => 0];
        $batch = [];

        foreach ($chats as $chat) {
            if ($chat->intent_category !== null) {
                continue;
            }
            $batch[] = $chat;
            if (count($batch) >= $concurrency) {
                $this->processBatch($batch, $results);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            $this->processBatch($batch, $results);
        }

        return $results;
    }

    private function processBatch(array $batch, array &$results): void
    {
        foreach ($batch as $chat) {
            try {
                $this->enrich($chat);
                $results['processed']++;
            } catch (\Throwable $e) {
                $results['failed']++;
                Log::warning('Batch enrich failed', ['chat_id' => $chat->id]);
            }
        }
    }

    private function getMessageText(Chat $chat): string
    {
        if ($chat->direction === 'inbound') {
            return $chat->transcription ?? $chat->message;
        }
        return $chat->message;
    }

    private function classifyWithAI(string $message, ?string $wilayah): ?array
    {
        $keywordResult = $this->classifyByKeywords($message);

        $intentsList = implode(', ', self::INTENT_CATEGORIES);
        $urgencyList = implode(', ', self::URGENCY_LEVELS);

        $prompt = <<<PROMPT
Anda adalah asisten analisis data untuk BPS. Analisis pesan WhatsApp berikut dan ekstrak informasi terstruktur.

PESAN: """{$message}"""

INSTRUKSI:
1. Kategorikan intent pesan ke SALAH SATU dari: {$intentsList}
2. Tentukan urgensi: {$urgencyList}
3. Ekstrak topik/tags (maks 5 kata kunci, dalam Bahasa Indonesia, pisahkan koma)
4. Ekstrak entitas yang disebut (contoh: angka, tanggal, nama daerah, nama instansi) — jika tidak ada, jawab "tidak ada"
5. Berikan ringkasan 1 kalimat

JAWAB dalam format JSON PERSIS seperti ini tanpa teks lain:
{
  "intent_category": "...",
  "urgency_level": "...",
  "topic_tags": ["tag1", "tag2"],
  "entities": {"angka": [], "tanggal": [], "lokasi": ["..."], "instansi": []},
  "summary": "..."
}
PROMPT;

        try {
            $result = $this->ai->generateForUseCase('analysis', $prompt, [
                'system' => 'Anda adalah AI analis data yang hanya merespon dalam format JSON valid.',
                'temperature' => 0.1,
                'max_tokens' => 500,
            ]);

            if (empty($result)) {
                return $keywordResult;
            }

            $parsed = $this->parseResponse($result);
            return $parsed ?? $keywordResult;
        } catch (\Throwable $e) {
            Log::warning('AI enrichment failed, using keyword fallback', ['error' => $e->getMessage()]);
            return $keywordResult;
        }
    }

    private function classifyByKeywords(string $message): array
    {
        $lower = mb_strtolower($message);

        $intent = 'informasi_umum';
        $intentPatterns = [
            'permintaan_data'      => ['data', 'angka', 'statistik', 'berapa', 'jumlah', 'tabel', 'grafik'],
            'konsultasi_statistik' => ['konsultasi', 'metode', 'rumus', 'analisis', 'regresi', 'uji', 'spss'],
            'keluhan'              => ['keluhan', 'tidak bisa', 'error', 'gagal', 'salah', 'kecewa', 'marah'],
            'administrasi'         => ['surat', 'dokumen', 'berkas', 'formulir', 'daftar', 'registrasi'],
            'konfirmasi'           => ['konfirmasi', 'verifikasi', 'cek', 'validasi', 'status', 'sudah'],
            'permohonan_survei'    => ['survei', 'pendataan', 'sensus', 'kuesioner', 'responden'],
            'koordinasi_internal'  => ['koordinasi', 'rapat', 'pertemuan', 'tugas', 'laporan'],
        ];

        $scores = [];
        foreach ($intentPatterns as $cat => $keywords) {
            $score = 0;
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) $score++;
            }
            if ($score > 0) $scores[$cat] = $score;
        }
        if (!empty($scores)) {
            arsort($scores);
            $intent = array_key_first($scores);
        }

        $urgency = 'rendah';
        foreach (['darurat', 'segera', 'penting', 'critical', 'urgent', 'mendesak', 'tolong cepat'] as $kw) {
            if (str_contains($lower, $kw)) { $urgency = 'tinggi'; break; }
        }
        if ($urgency === 'rendah') {
            foreach (['tolong', 'bantuan', 'butuh', 'perlu', 'mohon'] as $kw) {
                if (str_contains($lower, $kw)) { $urgency = 'sedang'; break; }
            }
        }

        $tags = [];
        $topicPatterns = [
            'data'          => ['data', 'angka', 'statistik', 'informasi'],
            'survei'        => ['survei', 'sensus', 'pendataan'],
            'keluhan'       => ['keluhan', 'komplain', 'masalah'],
            'administrasi'  => ['surat', 'dokumen', 'administrasi'],
            'koordinasi'    => ['koordinasi', 'rapat', 'tugas'],
        ];
        foreach ($topicPatterns as $tag => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) { $tags[] = $tag; break; }
            }
        }

        $entities = [];
        preg_match_all('/\b\d{4,}\b/', $message, $angkaMatches);
        if (!empty($angkaMatches[0])) {
            $entities['angka'] = array_values(array_unique($angkaMatches[0]));
        }

        $daerahList = ['Bangka', 'Belitung', 'Pangkalpinang', 'Sungailiat', 'Tanjungpandan',
            'Babat', 'Toboali', 'Mentok', 'Koba', 'Manggar'];
        $foundLocations = [];
        foreach ($daerahList as $daerah) {
            if (str_contains($lower, mb_strtolower($daerah))) $foundLocations[] = $daerah;
        }
        if (!empty($foundLocations)) $entities['lokasi'] = $foundLocations;

        return [
            'intent_category'    => $intent,
            'urgency_level'      => $urgency,
            'topic_tags'         => array_slice(array_unique($tags), 0, 5),
            'extracted_entities' => $entities,
            'summary'            => null,
            'metadata'           => [
                'enriched_at' => now()->toIso8601String(),
                'method'      => 'keyword',
                'version'     => '1.0',
            ],
        ];
    }

    private function parseResponse(string $response): ?array
    {
        $json = $response;

        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/s', $response, $m)) {
            $json = $m[1];
        }

        $data = json_decode(trim($json), true);

        if (!is_array($data)) {
            $start = strpos($json, '{');
            $end = strrpos($json, '}');
            if ($start !== false && $end !== false) {
                $json = substr($json, $start, $end - $start + 1);
                $data = json_decode($json, true);
            }
        }

        if (!is_array($data)) {
            return null;
        }

        $intent = $data['intent_category'] ?? null;
        if ($intent && !in_array($intent, self::INTENT_CATEGORIES)) {
            $intent = 'lainnya';
        }

        $urgency = $data['urgency_level'] ?? null;
        if ($urgency && !in_array($urgency, self::URGENCY_LEVELS)) {
            $urgency = 'sedang';
        }

        $topicTags = $data['topic_tags'] ?? [];
        if (is_string($topicTags)) {
            $topicTags = array_map('trim', explode(',', $topicTags));
        }
        if (!is_array($topicTags)) {
            $topicTags = [];
        }

        return [
            'intent_category'    => $intent ?? 'lainnya',
            'urgency_level'      => $urgency ?? 'sedang',
            'topic_tags'         => array_slice($topicTags, 0, 5),
            'extracted_entities' => $data['entities'] ?? [],
            'summary'            => $data['summary'] ?? null,
            'metadata'           => [
                'enriched_at' => now()->toIso8601String(),
                'ai_provider' => 'auto',
                'version'     => '1.0',
            ],
        ];
    }

    private function storeEnrichment(Chat $chat, array $enrichment): void
    {
        $chat->update([
            'intent_category'    => $enrichment['intent_category'],
            'urgency_level'      => $enrichment['urgency_level'],
            'topic_tags'         => $enrichment['topic_tags'],
            'extracted_entities' => $enrichment['extracted_entities'],
            'metadata'           => $enrichment['metadata'],
        ]);

        foreach ($enrichment['topic_tags'] as $tag) {
            $tag = trim($tag);
            if (empty($tag)) continue;

            MessageTag::create([
                'chat_id'    => $chat->id,
                'tag_type'   => 'topic',
                'tag_value'  => $tag,
                'confidence' => 0.85,
            ]);
        }

        MessageTag::create([
            'chat_id'    => $chat->id,
            'tag_type'   => 'intent',
            'tag_value'  => $enrichment['intent_category'],
            'confidence' => 0.90,
        ]);

        if (!empty($enrichment['extracted_entities']['lokasi'])) {
            foreach ($enrichment['extracted_entities']['lokasi'] as $lokasi) {
                $lokasi = trim($lokasi);
                if (empty($lokasi)) continue;

                MessageTag::create([
                    'chat_id'    => $chat->id,
                    'tag_type'   => 'location',
                    'tag_value'  => $lokasi,
                    'confidence' => 0.80,
                ]);
            }
        }
    }
}
