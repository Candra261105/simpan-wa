<?php

namespace App\Support;

/**
 * D3 — Skor keyakinan jawaban FAQ/knowledge.
 *
 * Semua skor dalam rentang 0..1. Ambang penerimaan otomatis diambil dari
 * config('services.faq.confidence_threshold') (default 0.75).
 */
class FaqConfidence
{
    public static function threshold(): float
    {
        return (float) config('services.faq.confidence_threshold', 0.75);
    }

    /**
     * Skor untuk item knowledge berdasarkan kekuatan sinyal yang tersedia.
     */
    public static function forKnowledgeItem(object $item, int $matchedKeywords = 1, int $totalKeywords = 1): float
    {
        if (isset($item->confidence) && $item->confidence !== null) {
            return (float) $item->confidence;
        }

        $coverage = $totalKeywords > 0 ? min(1.0, $matchedKeywords / $totalKeywords) : 0.0;
        $freq = min(1.0, ((int) ($item->frequency ?? 0)) / 20);
        $verified = ! empty($item->verified) ? 0.10 : 0.0;

        return round(min(1.0, 0.35 + ($coverage * 0.35) + ($freq * 0.15) + $verified), 3);
    }

    /**
     * Skor untuk cluster FAQ berdasarkan frekuensi & jumlah kontak.
     */
    public static function forCluster(int $frequency, int $contactCount = 1, int $sampleCount = 1): float
    {
        $score = 0.35
            + min(0.30, $frequency * 0.03)
            + min(0.20, $contactCount * 0.04)
            + min(0.10, $sampleCount * 0.02);

        return round(min(1.0, $score), 3);
    }

    public static function accepted(float $score): bool
    {
        return $score >= self::threshold();
    }
}
