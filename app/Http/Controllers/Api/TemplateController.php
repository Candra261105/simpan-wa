<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->input('search', '');
        $category = $request->input('category', '');

        $query = ChatTemplate::where('is_active', true);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%");
            });
        }

        if ($category) {
            $query->where('category', $category);
        }

        $templates = $query->orderBy('title')->get();

        return response()->json([
            'success' => true,
            'data'    => $templates,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'    => 'required|string|max:255',
            'content'  => 'required|string',
            'category' => 'nullable|string|max:100',
            'keywords' => 'nullable|array',
            'keywords.*' => 'string|max:50',
        ]);

        $template = ChatTemplate::create([
            'title'    => $validated['title'],
            'content'  => $validated['content'],
            'category' => $validated['category'] ?? null,
            'keywords' => $validated['keywords'] ?? [],
            'is_active' => true,
        ]);

        Log::info('Template created', ['id' => $template->id, 'title' => $template->title]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil ditambahkan',
            'data'    => $template,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $template = ChatTemplate::findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $template,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $template = ChatTemplate::findOrFail($id);

        $validated = $request->validate([
            'title'    => 'sometimes|string|max:255',
            'content'  => 'sometimes|string',
            'category' => 'nullable|string|max:100',
            'keywords' => 'nullable|array',
            'keywords.*' => 'string|max:50',
            'is_active' => 'sometimes|boolean',
        ]);

        $template->update($validated);

        Log::info('Template updated', ['id' => $template->id, 'title' => $template->title]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil diperbarui',
            'data'    => $template,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $template = ChatTemplate::findOrFail($id);
        $template->delete();

        Log::info('Template deleted', ['id' => $id]);

        return response()->json([
            'success' => true,
            'message' => 'Template berhasil dihapus',
        ]);
    }

    public function categories(): JsonResponse
    {
        $categories = ChatTemplate::where('is_active', true)
            ->whereNotNull('category')
            ->select('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return response()->json([
            'success' => true,
            'data'    => $categories,
        ]);
    }
}
