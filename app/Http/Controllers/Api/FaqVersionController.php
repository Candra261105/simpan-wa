<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FaqVersion;
use App\Models\KnowledgeItem;
use App\Support\FaqConfidence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * D6 — Siklus hidup versi FAQ/knowledge:
 * draft → review → published → archived.
 *
 * Versi yang dipublikasikan disinkronkan ke `knowledge_items` sehingga langsung
 * dipakai KnowledgeBaseService (hanya item published yang dicari).
 */
class FaqVersionController extends Controller
{
    private const REVIEWER_ROLES = [
        'admin_provinsi',
        'koordinator_provinsi',
        'admin_kabkota',
        'koordinator_kabkota',
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => 'nullable|in:draft,review,published,archived',
            'knowledge_item_id' => 'nullable|uuid',
            'search' => 'nullable|string|max:150',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $query = FaqVersion::query()->with('knowledgeItem:id,question,status,version');
        if (! $request->user()->isProvinsi()) {
            $query->where('wilayah', $request->user()->wilayah);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('knowledge_item_id')) {
            $query->where('knowledge_item_id', $request->knowledge_item_id);
        }
        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($sub) use ($term) {
                $sub->where('question', 'like', $term)
                    ->orWhere('answer', 'like', $term);
            });
        }

        $limit = (int) $request->input('limit', 50);

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('updated_at')
                ->limit($limit)
                ->get(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $version = $this->authorizedVersion($id)->load('knowledgeItem');

        return response()->json([
            'success' => true,
            'data' => $version,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureReviewer();

        $validated = $request->validate([
            'knowledge_item_id' => 'nullable|uuid',
            'question' => 'required_without:knowledge_item_id|nullable|string|max:500',
            'answer' => 'required_without:knowledge_item_id|nullable|string',
            'category' => 'nullable|string|max:60',
            'wilayah' => 'nullable|string|max:100',
            'confidence' => 'nullable|numeric|min:0|max:1',
            'change_note' => 'nullable|string|max:1000',
        ]);

        $item = null;
        if (! empty($validated['knowledge_item_id'])) {
            $item = KnowledgeItem::findOrFail($validated['knowledge_item_id']);
            $this->authorizeWilayah($item->wilayah);
        }

        $question = $validated['question'] ?? $item?->question;
        $answer = $validated['answer'] ?? $item?->answer;

        if (! $question || ! $answer) {
            return response()->json([
                'success' => false,
                'message' => 'Pertanyaan dan jawaban wajib diisi.',
            ], 422);
        }

        $latestVersion = $item
            ? FaqVersion::where('knowledge_item_id', $item->id)->max('version')
            : null;

        $version = FaqVersion::create([
            'knowledge_item_id' => $item?->id,
            'question' => $question,
            'answer' => $answer,
            'category' => $validated['category'] ?? $item?->category,
            'wilayah' => Auth::user()->isProvinsi()
                ? ($validated['wilayah'] ?? $item?->wilayah ?? Auth::user()->wilayah)
                : Auth::user()->wilayah,
            'version' => max((int) $latestVersion, (int) $item?->version) + 1,
            'status' => FaqVersion::STATUS_DRAFT,
            'confidence' => $validated['confidence'] ?? $item?->confidence ?? FaqConfidence::forKnowledgeItem((object) ['frequency' => max(1, (int) ($item?->frequency ?? 1))]),
            'change_note' => $validated['change_note'] ?? null,
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Draft versi FAQ berhasil dibuat.',
            'data' => $version,
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureReviewer();

        $version = $this->authorizedVersion($id);

        if ($version->status === FaqVersion::STATUS_PUBLISHED) {
            return response()->json([
                'success' => false,
                'message' => 'Versi yang sudah dipublikasikan tidak dapat diubah. Buat draft versi baru.',
            ], 422);
        }

        $validated = $request->validate([
            'question' => 'sometimes|required|string|max:500',
            'answer' => 'sometimes|required|string',
            'category' => 'nullable|string|max:60',
            'wilayah' => 'nullable|string|max:100',
            'confidence' => 'nullable|numeric|min:0|max:1',
            'change_note' => 'nullable|string|max:1000',
        ]);

        if (array_key_exists('wilayah', $validated)) {
            $this->authorizeWilayah($validated['wilayah']);
        }
        // Perubahan isi membatalkan review terdahulu.
        $validated['status'] = FaqVersion::STATUS_DRAFT;
        $version->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Draft versi FAQ diperbarui.',
            'data' => $version->fresh(),
        ]);
    }

    public function submitReview(string $id): JsonResponse
    {
        $this->ensureReviewer();

        $version = $this->authorizedVersion($id);

        if (! in_array($version->status, [FaqVersion::STATUS_DRAFT, FaqVersion::STATUS_REVIEW], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya draft yang dapat diajukan untuk review.',
            ], 422);
        }

        $version->update(['status' => FaqVersion::STATUS_REVIEW]);

        return response()->json([
            'success' => true,
            'message' => 'Versi FAQ diajukan untuk review.',
            'data' => $version->fresh(),
        ]);
    }

    public function publish(string $id): JsonResponse
    {
        $this->ensureReviewer();

        $version = $this->authorizedVersion($id);
        if ($version->status !== FaqVersion::STATUS_REVIEW) {
            return response()->json(['message' => 'Ajukan review sebelum publikasi.'], 422);
        }

        if ($version->status === FaqVersion::STATUS_PUBLISHED) {
            return response()->json([
                'success' => false,
                'message' => 'Versi ini sudah dipublikasikan.',
            ], 422);
        }

        if ($version->status === FaqVersion::STATUS_ARCHIVED) {
            return response()->json([
                'success' => false,
                'message' => 'Versi yang diarsipkan tidak dapat dipublikasikan langsung.',
            ], 422);
        }

        $item = DB::transaction(function () use ($version) {
            $version->update([
                'status' => FaqVersion::STATUS_PUBLISHED,
                'published_at' => now(),
                'reviewed_by' => Auth::id(),
            ]);

            $confidence = $version->confidence ?? FaqConfidence::threshold();

            if ($version->knowledge_item_id) {
                $item = KnowledgeItem::withTrashed()->find($version->knowledge_item_id);
            } else {
                $item = null;
            }

            if (! $item) {
                $item = KnowledgeItem::create([
                    'question' => $version->question,
                    'answer' => $version->answer,
                    'category' => $version->category,
                    'wilayah' => $version->wilayah,
                    'frequency' => 1,
                    'ai_generated' => false,
                    'verified' => true,
                    'confidence' => $confidence,
                    'status' => 'published',
                    'version' => max(1, (int) $version->version),
                    'is_active' => true,
                ]);

                $version->update([
                    'knowledge_item_id' => $item->id,
                    'version' => $item->version,
                ]);
            } else {
                // Versi published lain untuk item yang sama diarsipkan.
                FaqVersion::where('knowledge_item_id', $item->id)
                    ->where('id', '!=', $version->id)
                    ->where('status', FaqVersion::STATUS_PUBLISHED)
                    ->update(['status' => FaqVersion::STATUS_ARCHIVED]);

                $item->fill([
                    'question' => $version->question,
                    'answer' => $version->answer,
                    'category' => $version->category ?? $item->category,
                    'wilayah' => $version->wilayah ?? $item->wilayah,
                    'confidence' => $confidence,
                    'status' => 'published',
                    'version' => max((int) $item->version, (int) $version->version),
                    'verified' => true,
                    'is_active' => true,
                ]);
                if (method_exists($item, 'restore') && $item->trashed()) {
                    $item->restore();
                }
                $item->save();

                $version->update(['version' => $item->version]);
            }

            return $item;
        });

        $this->bumpKnowledgeCache();

        return response()->json([
            'success' => true,
            'message' => 'Versi FAQ dipublikasikan dan disinkronkan ke knowledge base.',
            'data' => [
                'version' => $version->fresh(),
                'knowledge_item' => $item,
            ],
        ]);
    }

    public function archive(string $id): JsonResponse
    {
        $this->ensureReviewer();

        $version = $this->authorizedVersion($id);

        if ($version->status === FaqVersion::STATUS_ARCHIVED) {
            return response()->json([
                'success' => true,
                'message' => 'Versi sudah diarsipkan.',
                'data' => $version,
            ]);
        }

        DB::transaction(function () use ($version) {
            $version->update(['status' => FaqVersion::STATUS_ARCHIVED]);

            if (! $version->knowledge_item_id) {
                return;
            }

            $hasPublished = FaqVersion::where('knowledge_item_id', $version->knowledge_item_id)
                ->where('status', FaqVersion::STATUS_PUBLISHED)
                ->exists();

            if (! $hasPublished) {
                KnowledgeItem::where('id', $version->knowledge_item_id)->update([
                    'status' => 'archived',
                    'is_active' => false,
                ]);
            }
        });

        $this->bumpKnowledgeCache();

        return response()->json([
            'success' => true,
            'message' => 'Versi FAQ diarsipkan.',
            'data' => $version->fresh(),
        ]);
    }

    private function ensureReviewer(): void
    {
        $user = Auth::user();

        if (! $user || ! in_array($user->role, self::REVIEWER_ROLES, true)) {
            abort(403, 'Hanya admin/koordinator yang dapat mengelola versi FAQ.');
        }
    }

    private function authorizeWilayah(?string $wilayah): void
    {
        abort_unless(Auth::user()->isProvinsi() || $wilayah === Auth::user()->wilayah, 403);
    }

    private function authorizedVersion(string $id): FaqVersion
    {
        $version = FaqVersion::findOrFail($id);
        $this->authorizeWilayah($version->wilayah);

        return $version;
    }

    private function bumpKnowledgeCache(): void
    {
        Cache::forever('kb:search_version', ((int) Cache::get('kb:search_version', 1)) + 1);
    }
}
