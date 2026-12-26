<?php

namespace App\Services;

use App\Helpers\KeywordHelper;
use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Services\AI\AIProviderManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class KnowledgeBaseService
{
    public function __construct(
        private readonly AIProviderManager $ai,
    ) {}

    public function buildFromChat(Chat $inbound, ?Chat $reply = null): ?KnowledgeItem
    {
        if ($inbound->direction !== 'inbound') {
            return null;
        }

        $question = $this->getQuestionText($inbound);
        $answer = $reply ? $this->getAnswerText($reply) : $this->findReply($inbound);

        if (empty($question) || empty($answer)) {
            return null;
        }

        // Hanya simpan Q&A pair jika ada minimal 1 kata kunci yang sama
        if (!KeywordHelper::hasCommonKeyword($question, $answer)) {
            Log::info('KnowledgeBase: Q&A pair skipped — no shared keywords', [
                'question' => mb_substr($question, 0, 100),
                'answer' => mb_substr($answer, 0, 100),
            ]);
            return null;
        }

        $normalized = $this->normalizeQuestion($question);
        $existing = $this->findSimilar($normalized, $inbound->wilayah);

        if ($existing) {
            $existing->increment('frequency');
            $sources = $existing->source_chat_ids ?? [];
            if (!in_array($inbound->id, $sources)) {
                $sources[] = $inbound->id;
                $existing->update(['source_chat_ids' => $sources]);
            }
            $this->bumpCacheVersion();
            return $existing;
        }

        $category = $inbound->intent_category ?? $this->detectCategory($question);

        $created = KnowledgeItem::create([
            'question'       => $question,
            'answer'         => $answer,
            'category'       => $category,
            'wilayah'        => $inbound->wilayah,
            'source_chat_ids' => [$inbound->id],
            'frequency'      => 1,
            'ai_generated'   => true,
            'verified'       => false,
            'metadata'       => [
                'contact_number' => $inbound->contact_number,
                'created_from'   => 'auto',
            ],
        ]);

        $this->bumpCacheVersion();

        return $created;
    }

    /**
     * Naikkan versi cache pencarian agar hasil lama tidak terpakai setelah ada perubahan data.
     */
    private function bumpCacheVersion(): void
    {
        Cache::forever('kb:search_version', ((int) Cache::get('kb:search_version', 1)) + 1);
    }

    public function batchBuild(int $limit = 100): array
    {
        $results = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        $inbounds = Chat::inbound()
            ->whereNull('intent_category')
            ->orWhere(function ($q) {
                $q->whereDoesntHave('tags');
            })
            ->limit($limit)
            ->get();

        foreach ($inbounds as $chat) {
            $reply = $this->findReply($chat);
            if ($reply) {
                $item = $this->buildFromChat($chat, $reply);
                if ($item) {
                    $item->wasRecentlyCreated ? $results['created']++ : $results['updated']++;
                } else {
                    $results['skipped']++;
                }
            }
        }

        return $results;
    }

    public function search(string $query, ?string $category = null, ?string $wilayah = null, int $limit = 20): array
    {
        $version  = (int) Cache::get('kb:search_version', 1);
        $cacheKey = 'kb:search:' . $version . ':' . md5(json_encode([$query, $category, $wilayah, $limit]));

        return Cache::remember($cacheKey, 300, function () use ($query, $category, $wilayah, $limit) {
            $q = KnowledgeItem::query();

            // Filter hanya item aktif (jika kolom is_active ada)
            if (Schema::hasColumn('knowledge_items', 'is_active')) {
                $q->where('is_active', true);
            }

            if (!empty($query)) {
                $q->where(function ($sub) use ($query) {
                    $sub->where('question', 'like', "%{$query}%")
                        ->orWhere('answer', 'like', "%{$query}%");
                });
            }

            if ($category) {
                $q->where('category', $category);
            }

            if ($wilayah) {
                $q->where('wilayah', $wilayah);
            }

            return $q->orderByDesc('frequency')
                ->limit($limit)
                ->get()
                ->toArray();
        });
    }

    public function getCategories(): array
    {
        return KnowledgeItem::query()
            ->select('category')
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->toArray();
    }

    public function getStats(): array
    {
        return [
            'total_items'    => KnowledgeItem::count(),
            'by_category'    => KnowledgeItem::query()
                ->selectRaw('category, COUNT(*) as count')
                ->whereNotNull('category')
                ->groupBy('category')
                ->pluck('count', 'category')
                ->toArray(),
            'by_wilayah'     => KnowledgeItem::query()
                ->selectRaw('wilayah, COUNT(*) as count')
                ->whereNotNull('wilayah')
                ->groupBy('wilayah')
                ->pluck('count', 'wilayah')
                ->toArray(),
            'total_frequency' => KnowledgeItem::sum('frequency'),
            'verified'        => KnowledgeItem::where('verified', true)->count(),
        ];
    }

    public function findAnswer(string $question, ?string $wilayah = null): ?string
    {
        $normalized = $this->normalizeQuestion($question);
        $item = $this->findSimilar($normalized, $wilayah);

        if ($item) {
            $item->increment('frequency');
            return $item->answer;
        }

        return null;
    }

    private function getQuestionText(Chat $chat): string
    {
        return $chat->transcription ?? $chat->message;
    }

    private function getAnswerText(Chat $chat): string
    {
        return $chat->message;
    }

    private function findReply(Chat $inbound): ?Chat
    {
        return Chat::where('replied_to_id', $inbound->id)
            ->where('direction', 'outbound')
            ->first();
    }

    private function normalizeQuestion(string $question): string
    {
        $text = preg_replace('/[^a-z0-9\s]/i', '', $question);
        $text = preg_replace('/\s+/', ' ', $text);
        return mb_strtolower(trim($text));
    }

    private function findSimilar(string $normalized, ?string $wilayah): ?KnowledgeItem
    {
        $items = KnowledgeItem::query();

        if (Schema::hasColumn('knowledge_items', 'is_active')) {
            $items->where('is_active', true);
        }

        if ($wilayah) {
            $items->where('wilayah', $wilayah);
        }

        foreach ($items->cursor() as $item) {
            $existingNorm = $this->normalizeQuestion($item->question);
            $similarity = similar_text($normalized, $existingNorm, $percent);

            if ($percent > 75) {
                return $item;
            }
        }

        return null;
    }

    private function detectCategory(string $question): string
    {
        $patterns = [
            'permintaan_data'  => ['data', 'angka', 'statistik', 'berapa', 'jumlah', 'tabel', 'grafik'],
            'konsultasi_statistik' => ['konsultasi', 'cara', 'metode', 'rumus', 'analisis', 'regresi'],
            'keluhan'          => ['keluhan', 'tidak bisa', 'error', 'gagal', 'salah', 'kecewa'],
            'informasi_umum'   => ['informasi', 'apa', 'siapa', 'kapan', 'dimana', 'bagaimana'],
            'administrasi'     => ['surat', 'dokumen', 'berkas', 'pendaftaran', 'formulir'],
            'konfirmasi'       => ['konfirmasi', 'verifikasi', 'cek', 'validasi', 'status'],
        ];

        $lower = mb_strtolower($question);

        $scores = [];
        foreach ($patterns as $category => $keywords) {
            $score = 0;
            foreach ($keywords as $keyword) {
                if (str_contains($lower, $keyword)) {
                    $score++;
                }
            }
            if ($score > 0) {
                $scores[$category] = $score;
            }
        }

        if (!empty($scores)) {
            arsort($scores);
            return array_key_first($scores);
        }

        return 'lainnya';
    }
}
