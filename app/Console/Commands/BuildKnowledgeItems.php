<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Services\AI\AIProviderManager;
use App\Services\KnowledgeBaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BuildKnowledgeItems extends Command
{
    protected $signature = 'knowledge:build 
                            {--force : Hapus semua item yang ada dan build ulang}
                            {--limit=500 : Maksimal Q&A pairs yang diproses}
                            {--wilayah= : Filter wilayah tertentu}';

    protected $description = 'Bangun Knowledge Items dari data chat history yang sudah ada';

    public function handle(KnowledgeBaseService $kbService, AIProviderManager $ai): int
    {
        $force = $this->option('force');
        $limit = (int) $this->option('limit');
        $wilayah = $this->option('wilayah');

        if ($force) {
            if ($this->confirm('Hapus semua Knowledge Items yang ada dan build ulang?')) {
                KnowledgeItem::query()->delete();
                $this->info('Semua Knowledge Items lama telah dihapus.');
            } else {
                $this->warn('Dibatalkan.');
                return 0;
            }
        }

        $this->info('Membangun Knowledge Items dari chat history...');
        $this->line('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        // Ambil Q&A pairs dari data chat
        $query = DB::table('chats as q')
            ->join('chats as a', function ($join) {
                $join->on('q.contact_number', '=', 'a.contact_number')
                     ->whereRaw('a.timestamp > q.timestamp')
                     ->whereRaw('a.timestamp <= DATE_ADD(q.timestamp, INTERVAL 30 MINUTE)');
            })
            ->where('q.direction', 'inbound')
            ->where('a.direction', 'outbound')
            ->whereNotNull('q.message')
            ->whereNotNull('a.message')
            ->where(DB::raw('LENGTH(a.message)'), '>=', 20)
            ->select(
                'q.id as chat_id',
                'q.message as question',
                'a.message as answer',
                'q.wilayah',
                'q.intent_category',
                'q.contact_number',
                'q.timestamp'
            )
            ->orderByDesc('q.timestamp');

        if ($wilayah) {
            $query->where('q.wilayah', $wilayah);
        }

        $pairs = $query->limit($limit)->get();

        $this->info("Ditemukan {$pairs->count()} Q&A pairs untuk diproses.");

        $created = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($pairs as $pair) {
            $question = trim($pair->question);
            $answer = trim($pair->answer);

            if (empty($question) || empty($answer)) {
                $skipped++;
                continue;
            }

            if (mb_strlen($question) < 4 || mb_strlen($answer) < 10) {
                $skipped++;
                continue;
            }

            $normalized = $this->normalize($question);

            // Cek duplicate
            $existing = KnowledgeItem::where('wilayah', $pair->wilayah)
                ->get()
                ->first(fn($item) => $this->isSimilar($normalized, $this->normalize($item->question)));

            if ($existing) {
                $existing->increment('frequency');
                $sources = $existing->source_chat_ids ?? [];
                if (!in_array($pair->chat_id, $sources)) {
                    $sources[] = $pair->chat_id;
                    $existing->update(['source_chat_ids' => $sources]);
                }
                $skipped++;
                continue;
            }

            try {
                // Truncate question to 500 chars max (column limit)
                if (mb_strlen($question) > 500) {
                    $question = mb_substr($question, 0, 497) . '...';
                }
                // Truncate answer if needed as well
                if (mb_strlen($answer) > 5000) {
                    $answer = mb_substr($answer, 0, 4997) . '...';
                }

                KnowledgeItem::create([
                    'question'       => $question,
                    'answer'         => $answer,
                    'category'       => $pair->intent_category ?? $this->detectCategory($question),
                    'wilayah'        => $pair->wilayah ?? 'Semua Wilayah',
                    'source_chat_ids' => [$pair->chat_id],
                    'frequency'      => 1,
                    'ai_generated'   => false,
                    'verified'       => false,
                    'is_active'      => true,
                    'metadata'       => [
                        'contact_number' => $pair->contact_number,
                        'created_from'   => 'batch_build',
                        'built_at'       => now()->toDateTimeString(),
                    ],
                ]);
                $created++;
            } catch (\Throwable $e) {
                $this->error("Error: {$e->getMessage()}");
                $errors++;
            }
        }

        $this->line('');
        $this->info("✅ Selesai! Created: {$created}, Skipped: {$skipped}, Errors: {$errors}");
        $this->line("Total Knowledge Items sekarang: " . KnowledgeItem::count());

        return 0;
    }

    private function normalize(string $text): string
    {
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9\s]/i', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private function isSimilar(string $a, string $b): bool
    {
        similar_text($a, $b, $percent);
        return $percent > 70;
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
                if (str_contains($lower, $keyword)) $score++;
            }
            if ($score > 0) $scores[$category] = $score;
        }

        if (!empty($scores)) {
            arsort($scores);
            return array_key_first($scores);
        }

        return 'lainnya';
    }
}
