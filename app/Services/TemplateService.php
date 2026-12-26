<?php

namespace App\Services;

use App\Models\ChatTemplate;
use Illuminate\Support\Facades\Cache;

/**
 * Layanan template / canned response:
 * - daftar template dengan cache
 * - ekstraksi variabel {{nama}} dari konten
 * - render template dengan variabel dinamis
 */
class TemplateService
{
    private const CACHE_TTL = 600;

    private function version(): int
    {
        return (int) Cache::get('templates:version', 1);
    }

    /**
     * Naikkan versi cache agar seluruh cache daftar template lama tidak terpakai.
     */
    public function bumpVersion(): void
    {
        Cache::forever('templates:version', $this->version() + 1);
    }

    public function search(string $search = '', string $category = ''): array
    {
        $key = 'templates:list:' . $this->version() . ':' . md5($search . '|' . $category);

        return Cache::remember($key, self::CACHE_TTL, function () use ($search, $category) {
            $query = ChatTemplate::where('is_active', true);

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('content', 'like', "%{$search}%");
                });
            }

            if ($category !== '') {
                $query->where('category', $category);
            }

            return $query->orderBy('sort_order')->orderBy('title')->get()->toArray();
        });
    }

    public function categories(): array
    {
        $key = 'templates:categories:' . $this->version();

        return Cache::remember($key, self::CACHE_TTL, function () {
            return ChatTemplate::where('is_active', true)
                ->whereNotNull('category')
                ->select('category')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->toArray();
        });
    }

    /**
     * Ambil daftar nama variabel dari konten, contoh: "Halo {{nama}}" => ['nama'].
     */
    public function extractVariables(string $content): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $content, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * Ganti placeholder {{nama}}, {{ wilayah }}, dst. dengan nilai yang diberikan.
     * Placeholder yang tidak memiliki nilai dibiarkan apa adanya.
     */
    public function render(string $content, array $vars = []): string
    {
        foreach ($vars as $key => $value) {
            if (! is_scalar($value) && $value !== null) {
                continue;
            }

            $pattern     = '/\{\{\s*' . preg_quote((string) $key, '/') . '\s*\}\}/';
            $replacement = (string) ($value ?? '');

            $content = preg_replace_callback($pattern, fn () => $replacement, $content);
        }

        return $content;
    }
}
