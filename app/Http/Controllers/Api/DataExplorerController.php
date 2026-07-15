<?php

namespace App\Http\Controllers\Api;

use App\Exports\DataExplorerSearchExport;
use App\Http\Controllers\Controller;
use App\Models\AiOperation;
use App\Models\Chat;
use App\Models\MessageTag;
use App\Services\AiWorkflowService;
use App\Services\KnowledgeBaseService;
use App\Services\MessageEnrichmentService;
use App\Support\PeriodFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class DataExplorerController extends Controller
{
    public function __construct(
        private readonly MessageEnrichmentService $enricher,
        private readonly KnowledgeBaseService $kb,
        private readonly AiWorkflowService $workflow,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'query'          => 'nullable|string|max:200',
            'intent'         => 'nullable|string|max:60',
            'sentiment'      => 'nullable|in:positif,netral,negatif',
            'urgency'        => 'nullable|in:rendah,sedang,tinggi',
            'wilayah'        => 'nullable|string|max:100',
            'contact'        => 'nullable|string|max:30',
            'date_from'      => 'nullable|date',
            'date_to'        => 'nullable|date|after_or_equal:date_from',
            'limit'          => 'nullable|integer|min:1|max:100',
            'page'           => 'nullable|integer|min:1',
        ]);

        $user = $request->user();
        $limit = min((int) $request->input('limit', 25), 100);
        $page = max(1, (int) $request->input('page', 1));

        $q = Chat::inbound()->with('tags');

        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        if ($wilayah = $request->input('wilayah')) {
            $q->where('wilayah', 'like', "%{$wilayah}%");
        }
        if ($intent = $request->input('intent')) {
            $q->where('intent_category', $intent);
        }
        if ($sentiment = $request->input('sentiment')) {
            $q->where('sentiment', $sentiment);
        }
        if ($urgency = $request->input('urgency')) {
            $q->where('urgency_level', $urgency);
        }
        if ($contact = $request->input('contact')) {
            $q->where('contact_number', 'like', "%{$contact}%");
        }
        if ($dateFrom = $request->input('date_from')) {
            $q->whereDate('timestamp', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('date_to')) {
            $q->whereDate('timestamp', '<=', $dateTo);
        }

        if ($query = $request->input('query')) {
            $words = array_filter(explode(' ', mb_strtolower(trim($query))));
            $q->where(function ($sub) use ($words, $query) {
                foreach ($words as $word) {
                    if (strlen($word) > 2) {
                        $sub->where('message', 'like', "%{$word}%");
                    }
                }
                $sub->orWhere('transcription', 'like', "%{$query}%");
                $sub->orWhere('contact_name', 'like', "%{$query}%");
                $sub->orWhere('contact_number', 'like', "%{$query}%");
            });
        }

        $total = $q->count();
        $chats = $q->orderByDesc('timestamp')
            ->skip(($page - 1) * $limit)
            ->take($limit)
            ->get([
                'id', 'contact_number', 'contact_name', 'message', 'transcription',
                'direction', 'sentiment', 'intent_category', 'urgency_level',
                'wilayah', 'region_code', 'timestamp', 'topic_tags',
                'extracted_entities', 'is_auto_replied', 'frustration_count',
            ]);

        return response()->json([
            'data' => $chats,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $limit,
                'last_page' => max(1, (int) ceil($total / $limit)),
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);

        $q = Chat::inbound();
        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }
        if ($year) {
            PeriodFilter::apply($q, $year, $month);
        }

        return response()->json([
            'total_chats'       => $q->count(),
            'with_intent'       => (clone $q)->whereNotNull('intent_category')->count(),
            'with_urgency'      => (clone $q)->whereNotNull('urgency_level')->count(),
            'with_entities'     => (clone $q)->whereNotNull('extracted_entities')->count(),
            'intents'           => (clone $q)
                ->selectRaw('intent_category, COUNT(*) as count')
                ->whereNotNull('intent_category')
                ->groupBy('intent_category')
                ->orderByDesc('count')
                ->pluck('count', 'intent_category'),
            'urgencies'         => (clone $q)
                ->selectRaw('urgency_level, COUNT(*) as count')
                ->whereNotNull('urgency_level')
                ->groupBy('urgency_level')
                ->orderByDesc('count')
                ->pluck('count', 'urgency_level'),
            'sentiments'        => (clone $q)
                ->selectRaw('sentiment, COUNT(*) as count')
                ->groupBy('sentiment')
                ->orderByDesc('count')
                ->pluck('count', 'sentiment'),
            'by_wilayah'        => (clone $q)
                ->selectRaw('wilayah, COUNT(*) as count')
                ->whereNotNull('wilayah')
                ->groupBy('wilayah')
                ->orderByDesc('count')
                ->limit(15)
                ->pluck('count', 'wilayah'),
            'by_wilayah_intent' => (clone $q)
                ->selectRaw('wilayah, intent_category, COUNT(*) as count')
                ->whereNotNull('wilayah')
                ->whereNotNull('intent_category')
                ->groupBy('wilayah', 'intent_category')
                ->orderByDesc('count')
                ->limit(30)
                ->get(),
            'top_tags'          => MessageTag::where('tag_type', 'topic')
                ->selectRaw('tag_value, COUNT(*) as count')
                ->groupBy('tag_value')
                ->orderByDesc('count')
                ->limit(20)
                ->pluck('count', 'tag_value'),
            'top_tags_by_intent' => MessageTag::where('message_tags.tag_type', 'topic')
                ->join('chats', 'chats.id', '=', 'message_tags.chat_id')
                ->selectRaw('chats.intent_category, message_tags.tag_value, COUNT(*) as count')
                ->whereNotNull('chats.intent_category')
                ->groupBy('chats.intent_category', 'message_tags.tag_value')
                ->orderByDesc('count')
                ->limit(50)
                ->get(),
        ]);
    }

    public function enrich(Request $request): JsonResponse
    {
        $request->validate(['id' => 'required|string|exists:chats,id']);
        $chat = Chat::findOrFail($request->input('id'));

        $op = $this->workflow->startOperation('enrichment', $request->user(), [
            'chat_id' => $chat->id,
            'contact' => $chat->contact_number,
        ], 'DataExplorerController::enrich');

        try {
            $this->workflow->markRunning($op);
            $this->enricher->enrich($chat);
            $this->workflow->markCompleted($op, [
                'chat_id' => $chat->id,
                'intent'  => $chat->intent_category,
                'urgency' => $chat->urgency_level,
            ]);
        } catch (\Throwable $e) {
            $this->workflow->markFailed($op, $e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()]);
        }

        return response()->json([
            'status' => 'ok',
            'chat' => $chat->fresh(),
            'operation_id' => $op->id,
        ]);
    }

    public function enrichBatch(Request $request): JsonResponse
    {
        $limit = min((int) $request->input('limit', 50), 200);
        $user = $request->user();

        $op = $this->workflow->startOperation('enrichment', $user, [
            'limit' => $limit,
            'batch' => true,
        ], 'DataExplorerController::enrichBatch');

        try {
            $this->workflow->markRunning($op);
            $this->workflow->markProgress($op, 10);

            $chats = Chat::inbound()->whereNull('intent_category')->limit($limit)->get();
            $total = $chats->count();

            if ($total === 0) {
                $this->workflow->markCompleted($op, ['processed' => 0, 'message' => 'Tidak ada chat perlu enrichment']);
                return response()->json(['status' => 'ok', 'processed' => 0, 'message' => 'Tidak ada chat perlu enrichment']);
            }

            $result = $this->enricher->enrichBatch($chats);

            $this->workflow->markProgress($op, 90);
            $this->workflow->markCompleted($op, $result);

            return response()->json(array_merge($result, ['operation_id' => $op->id]));
        } catch (\Throwable $e) {
            $this->workflow->markFailed($op, $e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    public function knowledgeSearch(Request $request): JsonResponse
    {
        $request->validate([
            'query'    => 'nullable|string|max:200',
            'category' => 'nullable|string|max:60',
            'wilayah'  => 'nullable|string|max:100',
            'limit'    => 'nullable|integer|min:1|max:50',
        ]);

        $items = $this->kb->search(
            $request->input('query', ''),
            $request->input('category'),
            $request->input('wilayah'),
            min((int) $request->input('limit', 20), 50)
        );

        return response()->json(['data' => $items, 'meta' => ['total' => count($items)]]);
    }

    public function knowledgeStats(): JsonResponse
    {
        return response()->json($this->kb->getStats());
    }

    public function tags(Request $request): JsonResponse
    {
        $request->validate([
            'type'  => 'nullable|string|in:topic,intent,location',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $q = MessageTag::query();
        if ($type = $request->input('type')) {
            $q->where('tag_type', $type);
        }
        $tags = $q->selectRaw('tag_type, tag_value, COUNT(*) as count')
            ->groupBy('tag_type', 'tag_value')
            ->orderByDesc('count')
            ->limit(min((int) $request->input('limit', 50), 100))
            ->get();

        return response()->json(['data' => $tags]);
    }

    public function intentCategories(): JsonResponse
    {
        $fromChats = Chat::inbound()
            ->whereNotNull('intent_category')
            ->distinct()
            ->pluck('intent_category');

        $fromTags = MessageTag::where('tag_type', 'intent')
            ->distinct()
            ->pluck('tag_value');

        $intents = $fromChats->merge($fromTags)
            ->unique()
            ->sort()
            ->values();

        return response()->json(['data' => $intents]);
    }

    public function export(Request $request): JsonResponse
    {
        $user = $request->user();
        $format = $request->input('format', 'json');

        $q = Chat::inbound()->with('tags');
        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        $limit = min((int) $request->input('limit', 1000), 5000);
        $chats = $q->orderByDesc('timestamp')->limit($limit)->get();

        if ($format === 'csv') {
            $csv = "id,contact_number,contact_name,message,sentiment,intent_category,urgency_level,wilayah,timestamp,tags\n";
            foreach ($chats as $c) {
                $tags = $c->tags->pluck('tag_value')->implode('; ');
                $message = str_replace(["\n", "\r", '"'], [' ', ' ', '""'], $c->transcription ?? $c->message);
                $csv .= "\"{$c->id}\",\"{$c->contact_number}\",\"{$c->contact_name}\",\"{$message}\",\"{$c->sentiment}\",\"{$c->intent_category}\",\"{$c->urgency_level}\",\"{$c->wilayah}\",\"{$c->timestamp}\",\"{$tags}\"\n";
            }

            return response()->json(['format' => 'csv', 'data' => $csv]);
        }

        return response()->json(['format' => 'json', 'data' => $chats, 'count' => $chats->count()]);
    }

    public function downloadSearchPdf(Request $request): Response
    {
        $request->validate([
            'query'          => 'nullable|string|max:200',
            'intent'         => 'nullable|string|max:60',
            'sentiment'      => 'nullable|in:positif,netral,negatif',
            'urgency'        => 'nullable|in:rendah,sedang,tinggi',
            'wilayah'        => 'nullable|string|max:100',
            'contact'        => 'nullable|string|max:30',
            'date_from'      => 'nullable|date',
            'date_to'        => 'nullable|date|after_or_equal:date_from',
        ]);

        $user = $request->user();

        $q = Chat::inbound()->with('tags');

        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }

        if ($wilayah = $request->input('wilayah')) {
            $q->where('wilayah', 'like', "%{$wilayah}%");
        }
        if ($intent = $request->input('intent')) {
            $q->where('intent_category', $intent);
        }
        if ($sentiment = $request->input('sentiment')) {
            $q->where('sentiment', $sentiment);
        }
        if ($urgency = $request->input('urgency')) {
            $q->where('urgency_level', $urgency);
        }
        if ($contact = $request->input('contact')) {
            $q->where('contact_number', 'like', "%{$contact}%");
        }
        if ($dateFrom = $request->input('date_from')) {
            $q->whereDate('timestamp', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('date_to')) {
            $q->whereDate('timestamp', '<=', $dateTo);
        }

        if ($query = $request->input('query')) {
            $words = array_filter(explode(' ', mb_strtolower(trim($query))));
            $q->where(function ($sub) use ($words, $query) {
                foreach ($words as $word) {
                    if (strlen($word) > 2) {
                        $sub->where('message', 'like', "%{$word}%");
                    }
                }
                $sub->orWhere('transcription', 'like', "%{$query}%");
                $sub->orWhere('contact_name', 'like', "%{$query}%");
                $sub->orWhere('contact_number', 'like', "%{$query}%");
            });
        }

        $chats = $q->orderByDesc('timestamp')->limit(200)->get();

        $filterLabels = [];
        if ($query = $request->input('query')) $filterLabels['Kata Kunci'] = $query;
        if ($intent = $request->input('intent')) $filterLabels['Intent'] = str_replace('_', ' ', $intent);
        if ($sentiment = $request->input('sentiment')) $filterLabels['Sentimen'] = ucfirst($sentiment);
        if ($urgency = $request->input('urgency')) $filterLabels['Urgensi'] = ucfirst($urgency);
        if ($wilayah = $request->input('wilayah')) $filterLabels['Wilayah'] = $wilayah;
        if ($dateFrom = $request->input('date_from')) $filterLabels['Dari Tanggal'] = $dateFrom;
        if ($dateTo = $request->input('date_to')) $filterLabels['Sampai Tanggal'] = $dateTo;

        $pdf = Pdf::loadView('data-explorer.search-pdf', [
            'user'          => $user,
            'chats'         => $chats,
            'filterLabels'  => $filterLabels,
            'total'         => $chats->count(),
        ]);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->download('data-explorer-search.pdf');
    }

    public function updateChat(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'intent_category' => 'nullable|string|max:60',
            'sentiment'      => 'nullable|in:positif,netral,negatif',
            'urgency_level'  => 'nullable|in:rendah,sedang,tinggi',
            'topic_tags'     => 'nullable|array',
            'topic_tags.*'   => 'string|max:60',
        ]);

        $chat = Chat::findOrFail($id);

        $user = $request->user();
        if ($user && !$user->isProvinsi() && $chat->wilayah !== $user->wilayah) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $updates = [];
        if ($request->has('intent_category')) {
            $updates['intent_category'] = $request->input('intent_category');
        }
        if ($request->has('sentiment')) {
            $updates['sentiment'] = $request->input('sentiment');
        }
        if ($request->has('urgency_level')) {
            $updates['urgency_level'] = $request->input('urgency_level');
        }
        if ($request->has('topic_tags')) {
            $updates['topic_tags'] = $request->input('topic_tags');
        }

        if (!empty($updates)) {
            $chat->update($updates);
        }

        if ($request->has('intent_category')) {
            MessageTag::updateOrCreate(
                ['chat_id' => $chat->id, 'tag_type' => 'intent'],
                ['tag_value' => $request->input('intent_category'), 'ai_generated' => false]
            );
        }

        return response()->json([
            'status' => 'ok',
            'chat'   => $chat->fresh()->load('tags'),
        ]);
    }

    public function downloadSearchExcel(Request $request): Response
    {
        $request->validate([
            'query'          => 'nullable|string|max:200',
            'intent'         => 'nullable|string|max:60',
            'sentiment'      => 'nullable|in:positif,netral,negatif',
            'urgency'        => 'nullable|in:rendah,sedang,tinggi',
            'wilayah'        => 'nullable|string|max:100',
            'contact'        => 'nullable|string|max:30',
            'date_from'      => 'nullable|date',
            'date_to'        => 'nullable|date|after_or_equal:date_from',
        ]);

        $params = $request->only([
            'query', 'intent', 'sentiment', 'urgency',
            'wilayah', 'contact', 'date_from', 'date_to',
        ]);

        $user = $request->user();

        return Excel::download(
            new DataExplorerSearchExport($params, $user),
            'data-explorer-search.xlsx'
        );
    }

    public function downloadPdf(Request $request): Response
    {
        $user = $request->user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);

        $q = Chat::inbound();
        if ($user && !$user->isProvinsi()) {
            $q->where('wilayah', $user->wilayah);
        }
        if ($year) {
            PeriodFilter::apply($q, $year, $month);
        }

        $totalChats = $q->count();

        $intents = (clone $q)->whereNotNull('intent_category')
            ->selectRaw('intent_category, COUNT(*) as count')
            ->groupBy('intent_category')->orderByDesc('count')
            ->pluck('count', 'intent_category');

        $sentiments = (clone $q)
            ->selectRaw('sentiment, COUNT(*) as count')
            ->groupBy('sentiment')->orderByDesc('count')
            ->pluck('count', 'sentiment');

        $urgencies = (clone $q)->whereNotNull('urgency_level')
            ->selectRaw('urgency_level, COUNT(*) as count')
            ->groupBy('urgency_level')->orderByDesc('count')
            ->pluck('count', 'urgency_level');

        $byWilayah = (clone $q)->whereNotNull('wilayah')
            ->selectRaw('wilayah, COUNT(*) as count')
            ->groupBy('wilayah')->orderByDesc('count')->limit(15)
            ->pluck('count', 'wilayah');

        $topTags = MessageTag::where('tag_type', 'topic')
            ->selectRaw('tag_value, COUNT(*) as count')
            ->groupBy('tag_value')->orderByDesc('count')->limit(20)
            ->pluck('count', 'tag_value');

        $topTagsByIntent = MessageTag::where('message_tags.tag_type', 'topic')
            ->join('chats', 'chats.id', '=', 'message_tags.chat_id')
            ->selectRaw('chats.intent_category, message_tags.tag_value, COUNT(*) as count')
            ->whereNotNull('chats.intent_category')
            ->groupBy('chats.intent_category', 'message_tags.tag_value')
            ->orderByDesc('count')
            ->limit(50)
            ->get();

        $periodLabel = $month
            ? \Carbon\Carbon::create($year, $month, 1)->translatedFormat('F Y')
            : ($year ? (string) $year : 'Semua Periode');

        $pdf = Pdf::loadView('data-explorer.pdf', [
            'user'         => $user,
            'period'       => $periodLabel,
            'total_chats'  => $totalChats,
            'intents'      => $intents,
            'sentiments'   => $sentiments,
            'urgencies'    => $urgencies,
            'by_wilayah'   => $byWilayah,
            'top_tags'     => $topTags,
            'top_tags_by_intent' => $topTagsByIntent,
        ]);
        $pdf->setPaper('a4', 'portrait');

        $slug = $year . ($month ? '-' . str_pad($month, 2, '0', STR_PAD_LEFT) : '');

        return $pdf->download("data-explorer-{$slug}.pdf");
    }
}
