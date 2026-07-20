<?php

namespace App\Services\Skills\Skills;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Services\AI\AIProviderManager;
use App\Services\Skills\ContextBag;
use App\Services\Skills\SkillInterface;
use App\Services\Skills\SkillResult;
use Illuminate\Support\Facades\Log;

class AiFallbackSkill implements SkillInterface
{
    public function __construct(
        private readonly AIProviderManager $aiManager,
    ) {}

    public function name(): string
    {
        return 'ai_fallback';
    }

    public function canHandle(ContextBag $context): bool
    {
        return true;
    }

    public function confidence(ContextBag $context): float
    {
        return 0.3;
    }

    public function execute(ContextBag $context): SkillResult
    {
        try {
            $referensi = $this->getReferensi($context);

            $system = "Anda adalah layanan respon otomatis PST BPS.";
            if ($context->wilayah) {
                $system .= " Melayani wilayah {$context->wilayah}.";
            }
            $system .= "\n\n### ATURAN ###\n"
                . "1. Jawab sopan dan profesional (maks. 6 kalimat).\n"
                . "2. Gunakan Bahasa Indonesia.\n"
                . "3. PRIORITASKAN data dari referensi database jika relevan.\n"
                . "4. Jangan mengarang angka statistik atau data yang tidak pasti.\n"
                . "5. Output HANYA jawaban final, tanpa proses berpikir.\n";

            $body = "Pertanyaan pelanggan: \"{$context->question}\"";

            if (!empty($referensi)) {
                $body .= "\n\n### REFERENSI DATABASE ###\n" . implode("\n\n", $referensi);
            }

            $reply = $this->aiManager->generateForUseCase('customer_reply', $body, [
                'max_tokens' => 500,
                'system' => $system,
                'temperature' => 0.7,
            ]);

            $reply = $this->cleanResponse($reply);

            if (empty($reply)) {
                return new SkillResult(['found' => false, 'skillName' => $this->name()]);
            }

            return new SkillResult([
                'found' => true,
                'answer' => $reply,
                'confidence' => 0.5,
                'matchLevel' => 0,
                'skillName' => $this->name(),
                'source' => 'ai_generated',
                'metadata' => ['has_referensi' => !empty($referensi)],
            ]);

        } catch (\Throwable $e) {
            Log::warning('[AiFallbackSkill] Error: ' . $e->getMessage());
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }
    }

    public function learn(Chat $question, Chat $answer, bool $wasHelpful): void
    {
    }

    private function getReferensi(ContextBag $context): array
    {
        try {
            $items = KnowledgeItem::where(function ($q) use ($context) {
                    $q->where('wilayah', $context->wilayah)
                      ->orWhere('wilayah', 'Semua Wilayah')
                      ->orWhereNull('wilayah');
                })
                ->orderByDesc('frequency')
                ->limit(10)
                ->get(['question', 'answer']);

            if ($items->isEmpty()) return [];

            $refs = [];
            foreach ($items as $item) {
                $relevance = 0;
                foreach ($context->topics as $topic) {
                    if (stripos($item->question, $topic) !== false || stripos($item->answer, $topic) !== false) {
                        $relevance++;
                    }
                }
                if ($relevance > 0 || empty($context->topics)) {
                    $refs[] = "- Q: {$item->question}\n  A: {$item->answer}";
                }
            }

            return $refs;

        } catch (\Throwable $e) {
            Log::warning('[AiFallbackSkill] Gagal ambil referensi: ' . $e->getMessage());
            return [];
        }
    }

    private function cleanResponse(string $response): string
    {
        $response = preg_replace('/<think>.*?(?:<\/think>|\z)/is', '', $response);
        $response = preg_replace('/<\/?[a-z]+>/i', '', $response);
        $response = preg_replace('/\n{3,}/', "\n\n", $response);
        return trim($response);
    }
}
