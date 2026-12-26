<?php

namespace App\Services;

/**
 * Clustering lokal TF-IDF/cosine. Tidak memerlukan provider AI atau mengirim PII
 * ke luar server. Jawaban keluaran hanya draf dari pasangan Q&A yang tersedia.
 */
class FaqClusteringService
{
    public function cluster(array $items, float $threshold = 0.55): array
    {
        $documents = [];
        $df = [];
        foreach (array_values($items) as $item) {
            $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($item['question'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $words = array_filter($words ?: [], fn ($w) => mb_strlen($w) >= 3
                && ! in_array($w, ['yang', 'dan', 'saya', 'untuk', 'mohon', 'tolong', 'bagaimana', 'apakah', 'bisa'], true));
            if ($words === []) {
                continue;
            }
            $tf = array_count_values($words);
            foreach (array_keys($tf) as $word) {
                $df[$word] = ($df[$word] ?? 0) + 1;
            }
            $documents[] = ['item' => $item, 'tf' => $tf];
        }
        $n = count($documents);
        foreach ($documents as &$doc) {
            $vector = [];
            foreach ($doc['tf'] as $word => $count) {
                $vector[$word] = (1 + log($count)) * (1 + log(($n + 1) / ($df[$word] + 1)));
            }
            $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $vector)));
            $doc['vector'] = array_map(fn ($x) => $x / max($norm, 0.00001), $vector);
        }
        unset($doc);

        $clusters = [];
        foreach ($documents as $doc) {
            $best = null;
            $score = $threshold;
            foreach ($clusters as $i => $cluster) {
                $similarity = 0.0;
                foreach ($doc['vector'] as $word => $weight) {
                    $similarity += $weight * ($cluster['vector'][$word] ?? 0);
                }
                if ($similarity >= $score) {
                    $best = $i;
                    $score = $similarity;
                }
            }
            if ($best === null) {
                $clusters[] = ['vector' => $doc['vector'], 'members' => [$doc['item']], 'scores' => [1.0]];
            } else {
                $clusters[$best]['members'][] = $doc['item'];
                $clusters[$best]['scores'][] = $score;
            }
        }

        return array_values(array_map(function ($cluster) {
            $members = collect($cluster['members'])->sortByDesc('frequency');
            $representative = $members->first();

            return [
                'question_cluster' => mb_substr($representative['question'], 0, 255),
                'suggested_answer' => (string) ($representative['answer'] ?? ''),
                'sample_questions' => $members->pluck('question')->unique()->take(5)->values()->all(),
                'frequency' => (int) $members->sum('frequency'),
                'confidence' => round(array_sum($cluster['scores']) / count($cluster['scores']), 3),
            ];
        }, $clusters));
    }
}
