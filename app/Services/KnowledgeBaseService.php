<?php

namespace App\Services;

use App\Helpers\KeywordHelper;
use App\Models\Chat;
use App\Models\FaqVersion;
use App\Models\KnowledgeItem;
use App\Services\AI\AIProviderManager;
use App\Support\FaqConfidence;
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
        if (! KeywordHelper::hasCommonKeyword($question, $answer)) {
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
            $updates = [];
            if (! in_array($inbound->id, $sources)) {
                $sources[] = $inbound->id;
                $updates['source_chat_ids'] = $sources;
            }
            if (Schema::hasColumn('knowledge_items', 'confidence')) {
                $frequency = (int) $existing->frequency + 1;
                $computed = round(min(0.95, 0.55 + ($frequency * 0.02)), 3);
                $updates['confidence'] = max((float) ($existing->confidence ?? 0), $computed);
            }
            if ($updates !== []) {
                $existing->update($updates);
            }
            $this->bumpCacheVersion();

            return $existing;
        }

        $category = $inbound->intent_category ?? $this->detectCategory($question);

        $created = KnowledgeItem::create([
            'question' => $question,
            'answer' => $answer,
            'category' => $category,
            'wilayah' => $inbound->wilayah,
            'source_chat_ids' => [$inbound->id],
            'frequency' => 1,
            'ai_generated' => true,
            'verified' => false,
            'confidence' => 0.55,
            'status' => 'draft',
            'version' => 1,
            'metadata' => [
                'created_from' => 'auto',
            ],
        ]);

        $this->bumpCacheVersion();

        FaqVersion::create([
            'knowledge_item_id' => $created->id,
            'question' => $question, 'answer' => $answer,
            'category' => $category, 'wilayah' => $inbound->wilayah,
            'version' => 1, 'status' => 'draft', 'confidence' => 0.55,
            'change_note' => 'Draf otomatis dari percakapan; wajib disunting untuk menghapus data pribadi sebelum publikasi.',
        ]);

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
        $version = (int) Cache::get('kb:search_version', 1);
        $cacheKey = 'kb:search:'.$version.':'.md5(json_encode([$query, $category, $wilayah, $limit]));

        return Cache::remember($cacheKey, 3600, function () use ($query, $category, $wilayah, $limit) {
            $q = KnowledgeItem::query();
            $this->applyVisibleScope($q);

            if ($category) {
                $q->where('category', $category);
            }

            if ($wilayah) {
                $q->where('wilayah', $wilayah);
            }

            $query = trim($query);
            if ($query === '') {
                return $q->orderByDesc('frequency')
                    ->limit($limit)
                    ->get()
                    ->toArray();
            }

            // D5 — pencarian toleran: cocok substring + token + kemiripan teks.
            $needle = mb_strtolower($query);
            $tokens = $this->tokenize($query);
            $candidates = $q->orderByDesc('frequency')->limit(500)->get();
            $scored = [];

            foreach ($candidates as $item) {
                $questionLower = mb_strtolower((string) $item->question);
                $answerLower = mb_strtolower((string) $item->answer);
                $score = 0.0;

                if (str_contains($questionLower, $needle)) {
                    $score += 0.60;
                }
                if ($needle !== '' && str_contains($answerLower, $needle)) {
                    $score += 0.30;
                }

                $qTokens = $this->tokenize((string) $item->question);
                $aTokens = $this->tokenize((string) $item->answer);
                $allTokens = array_values(array_unique(array_merge($qTokens, $aTokens)));

                if ($tokens !== [] && $allTokens !== []) {
                    $matched = count(array_intersect($tokens, $allTokens));
                    $score += ($matched / count($tokens)) * 0.50;

                    $matchedQuestion = count(array_intersect($tokens, $qTokens));
                    if ($matchedQuestion > 0) {
                        $score += ($matchedQuestion / count($tokens)) * 0.20;
                    }
                }

                similar_text($needle, $questionLower, $pct);
                $score += ($pct / 100) * 0.25;

                if ($score <= 0.05) {
                    continue;
                }

                $matchedKeywords = $tokens !== []
                    ? max(1, count(array_intersect($tokens, $allTokens)))
                    : 1;
                $computedConfidence = FaqConfidence::forKnowledgeItem(
                    $item,
                    $matchedKeywords,
                    max(1, count($tokens))
                );

                $scored[] = [
                    'score' => $score,
                    'confidence' => $computedConfidence,
                    'item' => $item,
                ];
            }

            usort($scored, function (array $a, array $b) {
                return [$b['score'], (int) $b['item']->frequency]
                    <=> [$a['score'], (int) $a['item']->frequency];
            });

            return collect(array_slice($scored, 0, $limit))
                ->map(function (array $row) {
                    $data = $row['item']->toArray();
                    $data['confidence'] = $data['confidence'] ?? $row['confidence'];
                    $data['relevance'] = round($row['score'], 3);

                    return $data;
                })
                ->values()
                ->all();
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
            'total_items' => KnowledgeItem::count(),
            'by_category' => KnowledgeItem::query()
                ->selectRaw('category, COUNT(*) as count')
                ->whereNotNull('category')
                ->groupBy('category')
                ->pluck('count', 'category')
                ->toArray(),
            'by_wilayah' => KnowledgeItem::query()
                ->selectRaw('wilayah, COUNT(*) as count')
                ->whereNotNull('wilayah')
                ->groupBy('wilayah')
                ->pluck('count', 'wilayah')
                ->toArray(),
            'total_frequency' => KnowledgeItem::sum('frequency'),
            'verified' => KnowledgeItem::where('verified', true)->count(),
        ];
    }

    public function findAnswer(string $question, ?string $wilayah = null): ?string
    {
        $normalized = $this->normalizeQuestion($question);
        $item = $this->findSimilar($normalized, $wilayah, FaqConfidence::threshold());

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

    private function findSimilar(string $normalized, ?string $wilayah, ?float $minConfidence = null): ?KnowledgeItem
    {
        $items = KnowledgeItem::query();
        $this->applyVisibleScope($items);

        if ($wilayah) {
            $items->where('wilayah', $wilayah);
        }

        $queryTokens = $this->tokenize($normalized);

        foreach ($items->orderByDesc('frequency')->cursor() as $item) {
            if ($minConfidence !== null && (! $item->verified
                || FaqConfidence::forKnowledgeItem($item) < $minConfidence)) {
                continue;
            }

            $existingNorm = $this->normalizeQuestion((string) $item->question);
            similar_text($normalized, $existingNorm, $percent);

            if ($percent > 75) {
                return $item;
            }

            $itemTokens = $this->tokenize($existingNorm);
            if ($queryTokens !== [] && $itemTokens !== []) {
                $matched = count(array_intersect($queryTokens, $itemTokens));
                $coverage = $matched / count($queryTokens);
                $precision = $matched / count($itemTokens);

                if ($coverage >= 0.75 && $precision >= 0.5) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * Filter item yang boleh tampil: aktif dan sudah dipublikasikan (D6).
     */
    private function applyVisibleScope($query): void
    {
        if (Schema::hasColumn('knowledge_items', 'is_active')) {
            $query->where('is_active', true);
        }

        if (Schema::hasColumn('knowledge_items', 'status')) {
            $query->where(function ($sub) {
                $sub->where('status', 'published')->orWhereNull('status');
            });
        }
    }

    /**
     * Pecah teks menjadi token bermakna (>= 3 karakter, tanpa stopword umum).
     *
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $stopwords = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'apa', 'itu', 'ini', 'apa', 'bagaimana', 'saya', 'kami', 'kak', 'min', 'dong', 'nya', 'dengan', 'atau', 'pada', 'dalam', 'adalah', 'bisa', 'boleh', 'mau', 'ingin'];

        $tokens = [];
        foreach ($parts as $part) {
            if (mb_strlen($part) >= 3 && ! in_array($part, $stopwords, true)) {
                $tokens[$part] = true;
            }
        }

        return array_keys($tokens);
    }

    private function detectCategory(string $question): string
    {
        $patterns = [
            'permintaan_data' => ['data', 'angka', 'statistik', 'berapa', 'jumlah', 'tabel', 'grafik'],
            'konsultasi_statistik' => ['konsultasi', 'cara', 'metode', 'rumus', 'analisis', 'regresi'],
            'keluhan' => ['keluhan', 'tidak bisa', 'error', 'gagal', 'salah', 'kecewa'],
            'informasi_umum' => ['informasi', 'apa', 'siapa', 'kapan', 'dimana', 'bagaimana'],
            'administrasi' => ['surat', 'dokumen', 'berkas', 'pendaftaran', 'formulir'],
            'konfirmasi' => ['konfirmasi', 'verifikasi', 'cek', 'validasi', 'status'],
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

        if (! empty($scores)) {
            arsort($scores);

            return array_key_first($scores);
        }

        return 'lainnya';
    }
}
