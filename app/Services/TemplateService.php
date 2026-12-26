<?php

namespace App\Services;

use App\Models\ChatTemplate;
use App\Models\TemplateUsage;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Layanan template / canned response:
 * - daftar template dengan cache
 * - ekstraksi variabel {{nama}} dari konten
 * - render template dengan variabel dinamis
 */
class TemplateService
{
    private const CACHE_TTL = 3600;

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

    public function search(string $search = '', string $category = '', bool $includeDrafts = false): array
    {
        $scope = auth()->user()?->isProvinsi() ? 'province' : (auth()->user()?->wilayah ?? 'global');
        $key = 'templates:list:'.$this->version().':'.md5($search.'|'.$category.'|'.(int) $includeDrafts.'|'.$scope);

        return Cache::remember($key, self::CACHE_TTL, function () use ($search, $category, $includeDrafts) {
            $query = ChatTemplate::visibleTo()->when(! $includeDrafts, fn ($q) => $q->where('is_active', true));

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
        $key = 'templates:categories:'.$this->version().':'.hash('sha256', auth()->user()?->id ?? 'guest');

        return Cache::remember($key, self::CACHE_TTL, function () {
            return ChatTemplate::visibleTo()->where('is_active', true)
                ->whereNotNull('category')
                ->select('category')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->toArray();
        });
    }

    /**
     * Catat riwayat penggunaan template (E5).
     */
    public function recordUsage(int $templateId, ?string $chatId = null, ?string $contactNumber = null, array $variables = []): void
    {
        try {
            TemplateUsage::create([
                'template_id' => $templateId,
                'user_id' => auth()->id(),
                'chat_id' => $chatId,
                'contact_number' => $contactNumber,
                'variables' => $variables ?: null,
                'used_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('TemplateService: gagal mencatat penggunaan template', [
                'template_id' => $templateId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * E3 — render template untuk dikirim ke WhatsApp.
     * Template bertipe 'buttons' (tombol interaktif) dirender sebagai teks
     * bernomor karena tombol native tidak tersedia untuk akun WhatsApp personal.
     */
    public function renderForWhatsApp(ChatTemplate $template, array $vars = []): string
    {
        $content = $this->render((string) $template->content, $vars);
        $buttons = is_array($template->buttons) ? $template->buttons : [];

        if ($template->type === 'buttons' && $buttons !== []) {
            $lines = [];
            $i = 1;
            foreach ($buttons as $button) {
                $label = is_array($button)
                    ? (string) ($button['label'] ?? $button['text'] ?? '')
                    : (string) $button;
                $label = trim($this->render($label, $vars));

                if ($label === '') {
                    continue;
                }

                $lines[] = $i.'. '.$label;
                $i++;
            }

            if ($lines !== []) {
                $content .= "\n\nPilihan:\n".implode("\n", $lines);
            }
        }

        return $content;
    }

    /**
     * E5 — riwayat penggunaan template (terbaru).
     */
    public function usageHistory(int $templateId, int $limit = 50): array
    {
        return TemplateUsage::where('template_id', $templateId)
            ->when(auth()->user() && ! auth()->user()->isProvinsi(),
                fn ($q) => $q->whereHas('user', fn ($u) => $u->where('wilayah', auth()->user()->wilayah)))
            ->with('user:id,nama')
            ->orderByDesc('used_at')
            ->limit(min(200, max(1, $limit)))
            ->get()
            ->map(fn (TemplateUsage $u) => [
                'id' => $u->id,
                'user' => $u->user?->nama,
                'chat_id' => $u->chat_id,
                'contact' => $u->contact_number ? PhoneNumber::mask($u->contact_number) : null,
                'variable_names' => array_keys($u->variables ?? []),
                'used_at' => $u->used_at?->toIso8601String(),
            ])
            ->toArray();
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

            $pattern = '/\{\{\s*'.preg_quote((string) $key, '/').'\s*\}\}/';
            $replacement = (string) ($value ?? '');

            $content = preg_replace_callback($pattern, fn () => $replacement, $content);
        }

        return $content;
    }
}
