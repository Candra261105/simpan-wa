<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LaporanController extends Controller
{
    public function getData(Request $request): JsonResponse
    {
        $user = Auth::user();
        $year = (int) $request->input('year', now()->year);
        $month = $request->input('month') ? (int) $request->input('month') : null;

        $q = $this->baseInboundQuery($user, $year, $month);

        $summary = $this->aggregateSummary($q);

        if ($month) {
            $series = (clone $q)->select(DB::raw('DAY(timestamp) as period'), DB::raw('COUNT(*) as count'))
                ->groupBy('period')->orderBy('period')->get()
                ->map(fn ($r) => ['period' => "Tgl {$r->period}", 'count' => (int) $r->count]);
        } else {
            $series = (clone $q)->select(DB::raw('MONTH(timestamp) as period'), DB::raw('COUNT(*) as count'))
                ->groupBy('period')->orderBy('period')->get()
                ->map(fn ($r) => [
                    'period' => Carbon::create()->month($r->period)->translatedFormat('F'),
                    'count' => (int) $r->count,
                ]);
        }

        $topContacts = (clone $q)->select('contact_number', DB::raw('COUNT(*) as count'))
            ->groupBy('contact_number')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'contact_number' => $r->contact_number,
                'contact_name' => $this->resolveContactName($r->contact_number),
                'count' => (int) $r->count,
            ]);

        return response()->json([
            'summary' => $summary,
            'series' => $series,
            'top_contacts' => $topContacts,
            'period' => $month
                ? Carbon::create($year, $month)->translatedFormat('F Y')
                : (string) $year,
        ]);
    }

    /**
     * Daftar baris untuk tabel + checkbox export (pesan masuk / kontak).
     */
    public function listRows(Request $request): JsonResponse
    {
        $user = Auth::user();
        $year = (int) $request->input('year', now()->year);
        $month = $request->input('month') ? (int) $request->input('month') : null;
        $type = $request->input('type', 'messages'); // messages | contacts

        // Cache monitoring data for 10 minutes to prevent repeated heavy aggregations
        $cacheKey = "monitoring_{$type}_{$user->id}_{$year}_{$month}";

        $data = Cache::remember($cacheKey, 600, function () use ($user, $year, $month, $type) {
            $q = $this->baseInboundQuery($user, $year, $month);

            if ($type === 'contacts') {
                return (clone $q)
                    ->select(
                        DB::raw('MIN(id) as id'),
                        'contact_number',
                        DB::raw('COUNT(*) as message_count'),
                        DB::raw('MAX(timestamp) as last_message_at')
                    )
                    ->groupBy('contact_number')
                    ->orderByDesc('message_count')
                    ->limit(200) // Reduced from 500 for better performance
                    ->get()
                    ->map(function ($r) {
                        $name = $this->resolveContactName($r->contact_number);

                        return [
                            'id' => $r->id,
                            'contact_number' => $r->contact_number,
                            'contact_name' => $name,
                            'message_count' => (int) $r->message_count,
                            'last_message_at' => $r->last_message_at,
                            'label' => ($name ?: $r->contact_number)." ({$r->message_count} pesan)",
                        ];
                    });
            }

            return (clone $q)
                ->select(['id', 'contact_number', 'contact_name', 'message', 'message_type', 'sentiment', 'is_auto_replied', 'timestamp'])
                ->orderByDesc('timestamp')
                ->limit(200) // Reduced from 500
                ->get()
                ->map(fn (Chat $c) => [
                    'id' => $c->id,
                    'contact_number' => $c->contact_number,
                    'contact_name' => $c->contact_name,
                    'message' => mb_substr($c->message ?? '', 0, 100),
                    'message_type' => $c->message_type,
                    'sentiment' => $c->sentiment,
                    'is_auto_replied' => (bool) $c->is_auto_replied,
                    'timestamp' => $c->timestamp?->toIso8601String(),
                    'label' => ($c->contact_name ?: $c->contact_number).' — '.mb_substr($c->message ?? '', 0, 50),
                ]);
        });

        return response()->json(['type' => $type, 'rows' => $data]);
    }

    public function downloadPdf(Request $request): Response
    {
        $user = Auth::user();
        $year = (int) $request->input('year', now()->year);
        $month = $request->input('month') ? (int) $request->input('month') : null;

        $sections = $request->input('sections', 'summary,sentiment,contacts,volume');
        if (is_string($sections)) {
            $sections = array_filter(array_map('trim', explode(',', $sections)));
        }
        $sections = array_values($sections);

        $scope = $request->input('scope', 'summary'); // summary | messages | contacts | selected
        $ids = $request->input('ids', []);
        if (is_string($ids)) {
            $ids = array_filter(array_map('trim', explode(',', $ids)));
        }

        $q = $this->baseInboundQuery($user, $year, $month);
        $summary = $this->aggregateSummary($q);

        $period = $month
            ? Carbon::create($year, $month)->translatedFormat('F Y')
            : (string) $year;

        $series = [];
        if (in_array('volume', $sections, true)) {
            if ($month) {
                $series = (clone $q)->select(DB::raw('DAY(timestamp) as period'), DB::raw('COUNT(*) as count'))
                    ->groupBy('period')->orderBy('period')->get()
                    ->map(fn ($r) => ['period' => "Tgl {$r->period}", 'count' => (int) $r->count])
                    ->values()
                    ->all();
            } else {
                $series = (clone $q)->select(DB::raw('MONTH(timestamp) as period'), DB::raw('COUNT(*) as count'))
                    ->groupBy('period')->orderBy('period')->get()
                    ->map(fn ($r) => [
                        'period' => Carbon::create()->month($r->period)->translatedFormat('F'),
                        'count' => (int) $r->count,
                    ])
                    ->values()
                    ->all();
            }
        }

        $topContacts = collect();
        if (in_array('contacts', $sections, true) && $scope !== 'messages') {
            $topContacts = (clone $q)->select('contact_number', DB::raw('COUNT(*) as count'))
                ->groupBy('contact_number')
                ->orderByDesc('count')
                ->limit(50)
                ->get()
                ->map(fn ($r) => (object) [
                    'contact_number' => $r->contact_number,
                    'contact_name' => $this->resolveContactName($r->contact_number),
                    'count' => (int) $r->count,
                ]);
        }

        $messageRows = collect();
        if ($scope === 'messages' || ($scope === 'selected' && ! empty($ids) && $request->input('row_type') === 'messages')) {
            $mq = clone $q;
            if ($scope === 'selected' && ! empty($ids)) {
                $mq->whereIn('id', $ids);
            }
            $messageRows = $mq->orderByDesc('timestamp')->limit(200)->get();
        }

        $contactRows = collect();
        if ($scope === 'contacts' || ($scope === 'selected' && ! empty($ids) && $request->input('row_type') === 'contacts')) {
            $cq = (clone $q)->select(
                'contact_number',
                DB::raw('COUNT(*) as count'),
                DB::raw('MAX(timestamp) as last_at')
            )->groupBy('contact_number');

            if ($scope === 'selected' && ! empty($ids)) {
                $cq->whereIn('id', $ids);
            }

            $contactRows = $cq->orderByDesc('count')->limit(100)->get()
                ->map(fn ($r) => (object) [
                    'contact_number' => $r->contact_number,
                    'contact_name' => $this->resolveContactName($r->contact_number),
                    'count' => (int) $r->count,
                    'last_at' => $r->last_at,
                ]);
        }

        $pdf = Pdf::loadView('laporan.pdf', compact(
            'summary',
            'topContacts',
            'series',
            'period',
            'user',
            'sections',
            'messageRows',
            'contactRows',
            'scope',
        ));
        $pdf->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($period));

        return $pdf->download("laporan-pst-{$slug}.pdf");
    }

    private function baseInboundQuery(User $user, int $year, ?int $month)
    {
        return Chat::inbound()
            ->whereYear('timestamp', $year)
            ->when($month, fn ($q) => $q->whereMonth('timestamp', $month))
            ->forUser($user);
    }

    private function aggregateSummary($q): array
    {
        $row = (clone $q)->selectRaw('
            COUNT(*) as total_messages,
            COUNT(DISTINCT contact_number) as total_contacts,
            SUM(is_auto_replied) as auto_replied,
            SUM(message_type = "audio") as voice_messages,
            SUM(sentiment = "positif") as positif,
            SUM(sentiment = "netral") as netral,
            SUM(sentiment = "negatif") as negatif
        ')->first();

        return [
            'total_messages' => (int) ($row->total_messages ?? 0),
            'total_contacts' => (int) ($row->total_contacts ?? 0),
            'auto_replied' => (int) ($row->auto_replied ?? 0),
            'voice_messages' => (int) ($row->voice_messages ?? 0),
            'positif' => (int) ($row->positif ?? 0),
            'netral' => (int) ($row->netral ?? 0),
            'negatif' => (int) ($row->negatif ?? 0),
        ];
    }

    private function resolveContactName(?string $contactNumber): ?string
    {
        if (! $contactNumber) {
            return null;
        }

        return Chat::query()
            ->forUser(Auth::user())
            ->where('contact_number', $contactNumber)
            ->whereNotNull('contact_name')
            ->orderByDesc('timestamp')
            ->value('contact_name');
    }
}
