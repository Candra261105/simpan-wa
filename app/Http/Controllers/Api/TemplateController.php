<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatTemplate;
use App\Services\TemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TemplateController extends Controller
{
    public function __construct(
        private readonly TemplateService $templates,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $search = (string) $request->input('search', '');
        $category = (string) $request->input('category', '');

        return response()->json([
            'success' => true,
            'data' => $this->templates->search($search, $category,
                $request->boolean('drafts') && in_array($request->user()->role,
                    ['admin_provinsi', 'koordinator_provinsi', 'admin_kabkota', 'koordinator_kabkota'], true)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'category' => 'nullable|string|max:100',
            'keywords' => 'nullable|array',
            'keywords.*' => 'string|max:50',
            'variables' => 'nullable|array',
            'variables.*' => 'string|max:50',
            'sort_order' => 'nullable|integer|min:0',
            'type' => 'nullable|in:text,buttons,quick_reply',
            'buttons' => 'nullable|array|max:3',
            'buttons.*' => 'nullable',
            'source' => 'nullable|string|max:40',
            'source_id' => 'nullable|string|max:64',
        ]);

        $variables = $validated['variables'] ?? $this->templates->extractVariables($validated['content']);

        $template = ChatTemplate::create([
            'wilayah' => $request->user()->isProvinsi() ? null : $request->user()->wilayah,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'type' => $validated['type'] ?? 'text',
            'buttons' => $this->normalizeButtons($validated['buttons'] ?? null),
            'category' => $validated['category'] ?? null,
            'keywords' => $validated['keywords'] ?? [],
            'variables' => array_values($variables),
            'source' => $validated['source'] ?? null,
            'source_id' => $validated['source_id'] ?? null,
            'is_active' => true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $this->templates->bumpVersion();

        Log::info('Template created', ['id' => $template->id, 'title' => $template->title]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil ditambahkan',
            'data' => $template,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $template = ChatTemplate::visibleTo()->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $template,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $template = ChatTemplate::visibleTo()->findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'sometimes|string',
            'category' => 'nullable|string|max:100',
            'keywords' => 'nullable|array',
            'keywords.*' => 'string|max:50',
            'variables' => 'nullable|array',
            'variables.*' => 'string|max:50',
            'is_active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',
            'type' => 'sometimes|in:text,buttons,quick_reply',
            'buttons' => 'nullable|array|max:3',
        ]);

        if (array_key_exists('buttons', $validated)) {
            $validated['buttons'] = $this->normalizeButtons($validated['buttons']);
        }

        if (! array_key_exists('variables', $validated) && array_key_exists('content', $validated)) {
            $validated['variables'] = $this->templates->extractVariables($validated['content']);
        }

        $template->update($validated);

        $this->templates->bumpVersion();

        Log::info('Template updated', ['id' => $template->id, 'title' => $template->title]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil diperbarui',
            'data' => $template,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $template = ChatTemplate::visibleTo()->findOrFail($id);
        $template->delete();

        $this->templates->bumpVersion();

        Log::info('Template deleted', ['id' => $id]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil dihapus',
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->templates->categories(),
        ]);
    }

    /**
     * Preview / render template dengan variabel dinamis sebelum dikirim.
     */
    public function preview(Request $request, int $id): JsonResponse
    {
        $template = ChatTemplate::visibleTo()->findOrFail($id);

        $validated = $request->validate([
            'variables' => 'nullable|array',
            'variables.*' => 'nullable|string|max:500',
        ]);

        $variables = $validated['variables'] ?? [];

        return response()->json([
            'success' => true,
            'data' => [
                'rendered' => $this->templates->render($template->content, $variables),
                'rendered_wa' => $this->templates->renderForWhatsApp($template, $variables),
                'variables' => $template->variables ?? $this->templates->extractVariables($template->content),
                'type' => $template->type ?? 'text',
                'buttons' => $template->buttons ?? [],
            ],
        ]);
    }

    /**
     * E5 — riwayat penggunaan template.
     */
    public function usages(Request $request, int $id): JsonResponse
    {
        ChatTemplate::visibleTo()->findOrFail($id);

        $limit = (int) $request->input('limit', 50);

        return response()->json([
            'success' => true,
            'data' => $this->templates->usageHistory($id, $limit),
        ]);
    }

    /**
     * @return array<int, array{label: string}>|null
     */
    private function normalizeButtons(?array $buttons): ?array
    {
        if ($buttons === null) {
            return null;
        }

        $normalized = [];
        foreach ($buttons as $button) {
            $label = is_array($button)
                ? trim((string) ($button['label'] ?? $button['text'] ?? ''))
                : trim((string) $button);

            if ($label !== '') {
                $normalized[] = ['label' => mb_substr($label, 0, 60)];
            }
        }

        return $normalized ?: null;
    }
}
