<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\AiOperation;
use App\Models\Chat;
use App\Models\HandoverLog;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Services\QuestionAnswerMatcher;
use App\Support\PeriodFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MonitoringController extends Controller
{
    public function __construct(
        private readonly \App\Services\MonitoringCacheService $cacheService
    ) {}
    
    public function index(Request $request): JsonResponse
    {
        $data = $this->gatherData($request);

        $user = Auth::user();
        $pendingAiOps = AiOperation::forUser($user->id)->whereIn('status', ['pending', 'running'])->count();

        return response()->json([
            'period'           => $data['period'],
            'overview'         => $data['overview'],
            'response_time'    => $data['response_time'],
            'sla_distribution' => $data['sla_distribution'],
            'handover_details' => $data['handover_details'],
            'units'            => $data['units'],
            'top_contacts'     => $data['top_contacts'],
            'top_messages'     => $data['top_messages'],
            'recent_logins'    => $data['recent_logins'],
            'busiest_wilayah'  => $data['busiest_wilayah'],
            'recommendations'   => $data['recommendations'],
            'pending_ai_ops'   => $pendingAiOps,
            'cached_at'        => now()->toIso8601String(),
        ]);
    }

    public function downloadPdf(Request $request): Response
    {
        $data = $this->gatherData($request);
        $user = Auth::user();

        $sections = $request->input('sections', 'summary,units,top_contacts,recent_logins,busiest_wilayah');
        if (is_string($sections)) {
            $sections = array_filter(array_map('trim', explode(',', $sections)));
        }
        $sections = array_values($sections);

        $periodLabel = $data['period_label'];
        $wilayahFilter = $request->input('wilayah') && $request->input('wilayah') !== 'Semua Wilayah' ? $request->input('wilayah') : 'Semua Wilayah';

        $pdf = Pdf::loadView('monitoring.pdf', [
            'user'           => $user,
            'period'         => $periodLabel,
            'wilayah_filter' => $wilayahFilter,
            'sections'       => $sections,
            'overview'       => $data['overview'],
            'units'          => collect($data['units']),
            'topContacts'    => collect($data['top_contacts']),
            'topMessages'    => collect($data['top_messages']),
            'recentLogins'   => collect($data['recent_logins']),
            'busiestWilayah' => collect($data['busiest_wilayah']),
            'recommendations' => collect($data['recommendations']),
            'responseTime'   => $data['response_time'],
            'slaDistribution' => $data['sla_distribution'],
        ]);
        $pdf->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($periodLabel));
        $wilayahSlug = $wilayahFilter ? '-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($wilayahFilter)) : '';

        return $pdf->download("monitoring-pst-{$slug}{$wilayahSlug}.pdf");
    }

    private function gatherData(Request $request): array
    {
        $actor = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $periodLabel = $month
            ? Carbon::create($year, $month)->translatedFormat('F Y')
            : (string) $year;

        $userQuery = User::query()->where('status', 'aktif');
        if (! $actor->isProvinsi()) {
            $userQuery->where('wilayah', $actor->wilayah);
        } elseif ($wilayahFilter && $wilayahFilter !== 'Semua Wilayah') {
            if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                $userQuery->where(function($q) use ($wilayahFilter) {
                    $q->where('wilayah', $wilayahFilter)
                      ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                });
            } else {
                $userQuery->where('wilayah', $wilayahFilter);
            }
        }

        $userIds = (clone $userQuery)->pluck('id');
        $wilayahs = (clone $userQuery)->distinct()->pluck('wilayah');

        $chatBase = Chat::query();
        if (! $actor->isProvinsi()) {
            $chatBase->where('wilayah', $actor->wilayah);
        } elseif ($wilayahFilter && $wilayahFilter !== 'Semua Wilayah') {
            if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                $chatBase->where(function($q) use ($wilayahFilter) {
                    $q->where('wilayah', $wilayahFilter)
                      ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                });
            } else {
                $chatBase->where('wilayah', $wilayahFilter);
            }
        }

        $periodInbound = (clone $chatBase)->where('direction', 'inbound');
        PeriodFilter::apply($periodInbound, $year, $month);

        $todayStart = now()->startOfDay();
        $todayEnd   = $todayStart->copy()->addDay();
        $weekStart  = now()->startOfWeek()->startOfDay();

        $overview = [
            'active_users'       => $userIds->count(),
            'wa_connected'       => WhatsAppSession::whereIn('wilayah', $wilayahs)->where('connected', true)->count(),
            'wa_disconnected'    => WhatsAppSession::whereIn('wilayah', $wilayahs)->where('connected', false)->count(),
            'chats_period'       => (clone $periodInbound)->count(),
            'chats_today'        => (clone $chatBase)->inbound()->where('timestamp', '>=', $todayStart)->where('timestamp', '<', $todayEnd)->count(),
            'chats_week'         => (clone $chatBase)->inbound()->where('timestamp', '>=', $weekStart)->count(),
            'unique_contacts'    => (clone $periodInbound)->distinct('contact_number')->count('contact_number'),
            'auto_replied'       => (clone $periodInbound)->where('is_auto_replied', true)->count(),
            'pending_reply'      => (clone $chatBase)->inbound()->where('status', 'unread')->count(),
            'handovers_period'   => $this->handoverCount($actor, $userIds, $year, $month, $wilayahFilter),
            
            // AI Resolution Rate
            'ai_handled'         => (clone $periodInbound)->where('is_auto_replied', true)->count(),
            'manual_handled'     => (clone $periodInbound)->where('is_auto_replied', false)->count(),
            'resolution_rate'    => (clone $periodInbound)->count() > 0 
                ? round(((clone $periodInbound)->where('is_auto_replied', true)->count() / (clone $periodInbound)->count()) * 100, 1) 
                : 0,

            // Voice Statistics
            'voice_questions'    => (clone $periodInbound)->where('is_voice_question', true)->count(),
            'voice_answers'      => (clone $chatBase)->where('direction', 'outbound')->where('is_voice_answer', true)->whereYear('timestamp', $year)->when($month, fn($q) => $q->whereMonth('timestamp', $month))->count(),
            'total_voice_duration' => (clone $chatBase)->whereYear('timestamp', $year)->when($month, fn($q) => $q->whereMonth('timestamp', $month))->sum('audio_duration_seconds'),
        ];

        $units = $this->buildUnitsTable($actor, $userIds, $year, $month, $todayStart->toDateString());

        $topContacts = (clone $periodInbound)
            ->select('contact_number', 'contact_name', 'wilayah', DB::raw('COUNT(*) as message_count'))
            ->groupBy('contact_number', 'contact_name', 'wilayah')
            ->orderByDesc('message_count')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'contact_number' => $row->contact_number,
                'contact_name'   => $row->contact_name,
                'wilayah'        => $row->wilayah,
                'message_count'  => (int) $row->message_count,
            ])
            ->all();

        // ── Smart Q&A Pairing: AI cari pertanyaan dari jawaban utama BPS ──
        // Logika: Ambil jawaban BPS (outbound substantive), lalu AI cari pertanyaan yang cocok
        // walau tertimbun banyak chat. 1 kontak = 1 pasangan Q&A dalam 12 jam.

        // Ambil inbound untuk kebutuhan AI search (per kontak)
        $allInboundByContact = (clone $periodInbound)
            ->where('is_group', false)
            ->whereIn('message_type', ['text', 'audio'])
            ->select('contact_number', 'message', 'message_type', 'transcription', 'id', 'timestamp')
            ->orderByDesc('timestamp')
            ->limit(5000)
            ->get()
            ->groupBy('contact_number');

        // Ambil outbound substantive (jawaban BPS)
        $outboundMessages = (clone $chatBase)
            ->where('direction', 'outbound')
            ->where('is_group', false)
            ->whereIn('message_type', ['text', 'audio'])
            ->select('contact_number', 'contact_name', 'wilayah', 'message', 'message_type', 'transcription', 'id', 'user_id', 'timestamp', 'replied_to_id')
            ->orderByDesc('timestamp')
            ->limit(5000)
            ->get();

        $qaPairs = [];
        $twelveHoursAgo = now()->subHours(12);

        $repliedIds = $outboundMessages->pluck('replied_to_id')->filter()->unique()->values();
        $repliedChats = $repliedIds->isNotEmpty()
            ? Chat::whereIn('id', $repliedIds)->get()->keyBy('id')
            : collect();

        foreach ($outboundMessages as $row) {
            if (isset($contactsProcessed[$row->contact_number])) {
                $lastProcessedTime = $contactsProcessed[$row->contact_number];
                if ($lastProcessedTime->greaterThan($twelveHoursAgo)) {
                    continue;
                }
            }

            $answerText = trim($row->message ?? '');
            if ($row->message_type === 'audio' && !empty($row->transcription)) {
                $answerText = trim($row->transcription);
            }

            if ($this->isGreetingOrSpam($answerText) || $this->isFormatRequest($answerText)) {
                continue;
            }
            if (str_starts_with($answerText, '[') && str_contains($answerText, ']') && $row->message_type === 'text') {
                continue;
            }

            $questionText = null;

            if ($row->replied_to_id && $repliedChats->has($row->replied_to_id)) {
                $question = $repliedChats->get($row->replied_to_id);
                $questionText = trim($question->message ?? '');
                if ($question->message_type === 'audio' && !empty($question->transcription)) {
                    $questionText = trim($question->transcription);
                }
                if ($this->isGreetingOrSpam($questionText)) {
                    $questionText = null;
                }
            }

            if (!$questionText) {
                // Cari pertanyaan awal (pertama secara kronologis) yang bukan sapaan
                $inboundPool = ($allInboundByContact[$row->contact_number] ?? collect())
                    ->filter(fn($m) => $m->timestamp < $row->timestamp)
                    ->reverse()
                    ->first(function ($m) {
                        $text = trim($m->message ?? '');
                        if ($m->message_type === 'audio' && !empty($m->transcription)) {
                            $text = trim($m->transcription);
                        }
                        return !$this->isGreetingOrSpam($text);
                    });

                if ($inboundPool) {
                    $questionText = trim($inboundPool->message ?? '');
                    if ($inboundPool->message_type === 'audio' && !empty($inboundPool->transcription)) {
                        $questionText = trim($inboundPool->transcription);
                    }
                }
            }

            $contactsProcessed[$row->contact_number] = $row->timestamp;

            if (!$questionText) {
                continue;
            }

            $topic = $this->extractTopic($questionText, $answerText);

            $qaPairs[] = [
                'topic'          => $topic,
                'contact_number' => $row->contact_number,
                'contact_name'   => $row->contact_name ?? 'Tanpa Nama',
                'wilayah'        => $row->wilayah ?? 'Tidak Diketahui',
                'message'        => $questionText,
                'answer'         => $answerText,
                'timestamp'      => $row->timestamp->toIso8601String(),
            ];
        }

        // Per kontak: cari pertanyaan awal (bukan sapaan) lalu cocokkan dengan jawaban
        // yang memiliki kata kunci bersama terbanyak — menggunakan AI keyword matching
        $allInboundRaw = $allInboundByContact; // capture for closure
        $outboundSorted = $outboundMessages->groupBy('contact_number');
        $topMessages = collect($qaPairs)
            ->groupBy('contact_number')
            ->map(function ($items) use ($allInboundRaw, $outboundSorted) {
                $contact = $items->first()['contact_number'];
                $wilayah = $items->first()['wilayah'];
                $contactName = $items->first()['contact_name'];

                // Cari pertanyaan dari chat
                $inbounds = $allInboundRaw[$contact] ?? collect();
                $question = null;

                // Prioritas 1: Jika admin mengirim format data diri, jadikan jawaban user sebagai pertanyaan
                $outbounds = $outboundSorted[$contact] ?? collect();
                $formatRequest = null;
                foreach ($outbounds->sortBy('timestamp') as $ob) {
                    $obText = trim($ob->message ?? '');
                    if ($ob->message_type === 'audio' && !empty($ob->transcription)) {
                        $obText = trim($ob->transcription);
                    }
                    if ($this->isFormatRequest($obText)) {
                        $formatRequest = $ob;
                        break;
                    }
                }

                if ($formatRequest) {
                    // Cari inbound setelah format request — utamakan yang berisi format terisi (Nama:, Email:, dll)
                    $sortedInbounds = $inbounds->sortBy('timestamp');
                    $formatResponse = null;
                    $firstSubstantive = null;
                    foreach ($sortedInbounds as $in) {
                        if ($in->timestamp > $formatRequest->timestamp) {
                            $text = trim($in->message ?? '');
                            if ($in->message_type === 'audio' && !empty($in->transcription)) {
                                $text = trim($in->transcription);
                            }
                            if ($text === '' || $this->isGreetingOrSpam($text)) {
                                continue;
                            }
                            if (!$firstSubstantive) {
                                $firstSubstantive = $text;
                            }
                            if ($this->isFormatResponse($text)) {
                                $formatResponse = $text;
                                break;
                            }
                        }
                    }
                    $question = $formatResponse ?: $firstSubstantive;
                }

                // Prioritas 2: Fallback — cari pertanyaan pertama (kronologis) yang bukan sapaan
                if (!$question) {
                    foreach ($inbounds->sortBy('timestamp') as $in) {
                        $text = trim($in->message ?? '');
                        if ($in->message_type === 'audio' && !empty($in->transcription)) {
                            $text = trim($in->transcription);
                        }
                        if ($text !== '' && !$this->isGreetingOrSpam($text)) {
                            $question = $text;
                            break;
                        }
                    }
                }
                if (!$question) {
                    return null;
                }

                // Cari jawaban yang paling cocok (kata kunci bersama terbanyak)
                $qKeywords = \App\Helpers\KeywordHelper::extractKeywords($question);
                $dataKeywords = $this->extractDataKeywords($question);
                $bestAnswer = null;
                $bestScore = 0;
                $bestTimestamp = null;
                $outbounds = $outboundSorted[$contact] ?? collect();

                $hasDataKeywords = !empty($dataKeywords);
                $keywordSource = $hasDataKeywords ? $dataKeywords : $qKeywords;

                if (!empty($keywordSource)) {
                    foreach ($outbounds as $ob) {
                        $aText = trim($ob->message ?? '');
                        if ($ob->message_type === 'audio' && !empty($ob->transcription)) {
                            $aText = trim($ob->transcription);
                        }
                        if ($this->isGreetingOrSpam($aText) || $this->isFormatRequest($aText) || str_starts_with($aText, '[')) {
                            continue;
                        }
                        $aKeywords = \App\Helpers\KeywordHelper::extractKeywords($aText);

                        $score = 0;

                        // Jika ada kata kunci dari Data/Layanan, pastikan jawaban memuatnya
                        if ($hasDataKeywords) {
                            $dataShared = array_intersect($dataKeywords, $aKeywords);
                            if (empty($dataShared)) {
                                continue; // Jawaban WAJIB mengandung kata kunci Data/Layanan
                            }
                            $score += count($dataShared) * 3; // Bobot lebih tinggi
                        }

                        // Tambahkan skor dari semua kata kunci pertanyaan
                        $shared = array_intersect($qKeywords, $aKeywords);
                        $score += count($shared);

                        if ($score > $bestScore || ($score === $bestScore && $ob->timestamp > $bestTimestamp)) {
                            $bestScore = $score;
                            $bestAnswer = $aText;
                            $bestTimestamp = $ob->timestamp;
                        }
                    }
                }

                if ($bestAnswer && $bestScore > 0) {
                    return [
                        'contact_number' => $contact,
                        'contact_name'   => $contactName,
                        'wilayah'        => $wilayah,
                        'message'        => $question,
                        'answer'         => $bestAnswer,
                        'timestamp'      => $bestTimestamp?->toIso8601String(),
                    ];
                }

                // Fallback cerdas: cari jawaban dengan skor konten tertinggi
                $topic = $this->extractTopic($question, '');
                $coreAnswer = $this->findCoreAnswer($items, $topic);
                if ($coreAnswer && !$this->isGreetingOrSpam($coreAnswer)) {
                    return [
                        'contact_number' => $contact,
                        'contact_name'   => $contactName,
                        'wilayah'        => $wilayah,
                        'message'        => $question,
                        'answer'         => $coreAnswer,
                        'timestamp'      => $items->sortByDesc('timestamp')->first()['timestamp'] ?? now()->toIso8601String(),
                    ];
                }

                return null;
            })
            ->filter()
            ->sortByDesc('timestamp')
            ->values()
            ->take(30)
            ->toArray();

        $recentLogins = ActivityLog::query()
            ->where('action', 'login')
            ->whereIn('user_id', $userIds)
            ->with(['user:id,nama,username,wilayah,role'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($log) => [
                'user_id'    => $log->user_id,
                'nama'       => $log->user?->nama,
                'username'   => $log->user?->username,
                'wilayah'    => $log->user?->wilayah,
                'role'       => $log->user?->role,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at,
            ])
            ->all();

        $busiestWilayah = [];
        if ($actor->isProvinsi() && (!$wilayahFilter || $wilayahFilter === 'Semua Wilayah')) {
            $wilayahQ = Chat::query()
                ->where('direction', 'inbound')
                ->whereIn('wilayah', $wilayahs);
            PeriodFilter::apply($wilayahQ, $year, $month);

            $busiestWilayah = $wilayahQ
                ->select('wilayah', DB::raw('COUNT(*) as total'))
                ->groupBy('wilayah')
                ->orderByDesc('total')
                ->limit(10)
                ->get()
                ->map(fn ($row) => [
                    'wilayah' => $row->wilayah,
                    'total'   => (int) $row->total,
                ])
                ->all();
        }

        // ── Response Time Calculations ────────────────────────────────────────
        $responseTimeData = $this->calculateResponseTimes($actor, $userIds, $year, $month, $wilayahFilter);

        // ── SLA Distribution ──────────────────────────────────────────────────
        $slaDistribution = $this->calculateSlaDistribution($responseTimeData['raw_times']);

        // ── Handover Details ──────────────────────────────────────────────────
        $handoverDetails = $this->getHandoverDetails($actor, $userIds, $year, $month, $wilayahFilter);
        $recommendations = $this->buildRecommendations($overview, $responseTimeData['summary'], $slaDistribution, $busiestWilayah);

        return [
            'period'           => ['year' => $year, 'month' => $month],
            'period_label'     => $periodLabel,
            'overview'         => $overview,
            'response_time'    => $responseTimeData['summary'],
            'sla_distribution' => $slaDistribution,
            'handover_details' => $handoverDetails,
            'units'            => $units,
            'top_contacts'     => $topContacts,
            'top_messages'     => $topMessages,
            'recent_logins'    => $recentLogins,
            'busiest_wilayah'  => $busiestWilayah,
            'recommendations'   => $recommendations,
        ];
    }

    private function buildRecommendations(array $overview, array $responseTime, array $sla, array $busiestWilayah): array
    {
        $items = [];
        if (($overview['pending_reply'] ?? 0) > 0) {
            $items[] = ['level' => 'danger', 'title' => 'Prioritaskan pesan belum dibalas', 'detail' => ($overview['pending_reply'] ?? 0) . ' pesan masih menunggu tindak lanjut petugas.'];
        }
        if (($responseTime['average_minutes'] ?? 0) > 5) {
            $items[] = ['level' => 'warning', 'title' => 'Response time perlu diturunkan', 'detail' => 'Rata-rata respons ' . $responseTime['average_minutes'] . ' menit. Evaluasi beban petugas dan template jawaban.'];
        }
        if (($sla['over_5min']['percentage'] ?? 0) > 30) {
            $items[] = ['level' => 'warning', 'title' => 'SLA merah meningkat', 'detail' => $sla['over_5min']['percentage'] . '% respons lebih dari 5 menit.'];
        }
        if (!empty($busiestWilayah[0])) {
            $items[] = ['level' => 'info', 'title' => 'Wilayah permintaan tertinggi', 'detail' => $busiestWilayah[0]['wilayah'] . ' menerima ' . $busiestWilayah[0]['total'] . ' pesan pada periode ini.'];
        }
        if (($overview['unique_contacts'] ?? 0) > 20) {
            $items[] = ['level' => 'success', 'title' => 'Susun template FAQ bulanan', 'detail' => 'Kontak unik cukup tinggi. Gunakan topik berulang untuk membuat template jawaban resmi BPS.'];
        }
        return $items;
    }

    private function handoverCount($actor, $userIds, int $year, ?int $month, ?string $wilayahFilter = null): int
    {
        $q = HandoverLog::query()
            ->when(! $actor->isProvinsi(), fn ($query) => $query->whereHas('chat', fn($cq) => $cq->where('wilayah', $actor->wilayah)))
            ->when($actor->isProvinsi() && $userIds->isNotEmpty(), function ($query) use ($userIds) {
                $wilayahs = User::whereIn('id', $userIds)->distinct()->pluck('wilayah');
                $query->whereHas('chat', fn($cq) => $cq->whereIn('wilayah', $wilayahs));
            });

        return PeriodFilter::apply($q, $year, $month, 'created_at')->count();
    }

    private function buildUnitsTable($actor, $userIds, int $year, ?int $month, string $today): array
    {
        $users = User::query()
            ->whereIn('id', $userIds)
            ->with('whatsappSession')
            ->orderBy('wilayah')
            ->orderBy('nama')
            ->get(['id', 'nama', 'username', 'role', 'wilayah', 'status', 'last_login']);

        $todayStart = Carbon::parse($today)->startOfDay();
        $todayEnd = $todayStart->copy()->addDay();

        return $users->map(function (User $user) use ($year, $month, $todayStart, $todayEnd) {
            $session = $user->whatsappSession;

            $chatQ   = Chat::where('wilayah', $user->wilayah)->where('direction', 'inbound');
            $periodQ = PeriodFilter::apply(clone $chatQ, $year, $month);

            // Calculate response time stats for this unit
            $responseTimeStats = $this->calculateUserResponseTimes($user->wilayah, $year, $month);

            return [
                'id'              => $user->id,
                'nama'            => $user->nama,
                'username'        => $user->username,
                'role'            => $user->role,
                'wilayah'         => $user->wilayah,
                'status'          => $user->status,
                'last_login'      => $user->last_login,
                'wa_connected'    => (bool) ($session?->connected),
                'wa_number'       => $session?->wa_number,
                'wa_name'         => $session?->wa_name,
                'messages_period' => (clone $periodQ)->count(),
                'messages_today'  => (clone $chatQ)->where('timestamp', '>=', $todayStart)->where('timestamp', '<', $todayEnd)->count(),
                'unique_contacts' => (clone $periodQ)->distinct('contact_number')->count('contact_number'),
                'auto_replied'    => (clone $periodQ)->where('is_auto_replied', true)->count(),
                'unread'          => Chat::where('wilayah', $user->wilayah)->inbound()->where('status', 'unread')->count(),
                'avg_response_time_seconds' => $responseTimeStats['average_seconds'] ?? 0,
                'avg_response_time_minutes' => $responseTimeStats['average_minutes'] ?? 0,
                'avg_response_time_auto_seconds' => $responseTimeStats['average_auto_seconds'] ?? 0,
                'avg_response_time_manual_seconds' => $responseTimeStats['average_manual_seconds'] ?? 0,
                'total_measured'  => $responseTimeStats['total_measured'] ?? 0,
            ];
        })->values()->all();
    }

    /**
     * Hitung waktu respon untuk suatu wilayah.
     * Menggunakan kolom response_time_seconds yang sudah disimpan di database.
     */
    private function calculateUserResponseTimes(string $wilayah, int $year, ?int $month): array
    {
        $query = Chat::query()
            ->where('wilayah', $wilayah)
            ->where('direction', 'inbound')
            ->whereNotNull('response_time_seconds');

        PeriodFilter::apply($query, $year, $month);

        $result = $query->selectRaw(
            'AVG(response_time_seconds) as avg_all,
             MIN(response_time_seconds) as min_all,
             MAX(response_time_seconds) as max_all,
             COUNT(*) as total_all,
             AVG(CASE WHEN is_auto_replied = 1 THEN response_time_seconds ELSE NULL END) as avg_auto,
             AVG(CASE WHEN is_auto_replied = 0 THEN response_time_seconds ELSE NULL END) as avg_manual'
        )->first();

        if (!$result || !$result->total_all) {
            return [
                'average_seconds' => 0,
                'average_minutes' => 0,
                'fastest_seconds' => 0,
                'fastest_minutes' => 0,
                'slowest_seconds' => 0,
                'slowest_minutes' => 0,
                'average_auto_seconds' => 0,
                'average_manual_seconds' => 0,
                'total_measured'  => 0,
            ];
        }

        $avgSeconds = (int) round($result->avg_all ?? 0);
        $minSeconds = (int) ($result->min_all ?? 0);
        $maxSeconds = (int) ($result->max_all ?? 0);

        $avgAutoSeconds = $result->avg_auto ? (int) round($result->avg_auto) : 0;
        $avgManualSeconds = $result->avg_manual ? (int) round($result->avg_manual) : 0;

        return [
            'average_seconds' => $avgSeconds,
            'average_minutes' => round($avgSeconds / 60, 1),
            'fastest_seconds' => $minSeconds,
            'fastest_minutes' => round($minSeconds / 60, 1),
            'slowest_seconds' => $maxSeconds,
            'slowest_minutes' => round($maxSeconds / 60, 1),
            'average_auto_seconds' => $avgAutoSeconds,
            'average_manual_seconds' => $avgManualSeconds,
            'total_measured'  => (int) $result->total_all,
        ];
    }

    /**
     * Hitung waktu respon rata-rata, tercepat, dan terlama.
     * Response Time = selisih waktu antara pesan inbound dan outbound reply pertama.
     */
    private function calculateResponseTimes($actor, $userIds, int $year, ?int $month, ?string $wilayahFilter = null): array
    {
        $wilayahs = (clone User::query()->whereIn('id', $userIds))->distinct()->pluck('wilayah');
        $query = Chat::query()
            ->when(!$actor->isProvinsi(), fn($q) => $q->where('wilayah', $actor->wilayah))
            ->when($actor->isProvinsi() && $wilayahs->isNotEmpty(), fn($q) => $q->whereIn('wilayah', $wilayahs))
            ->where('direction', 'inbound')
            ->whereNotNull('response_time_seconds');

        PeriodFilter::apply($query, $year, $month);
        $responseTimes = $query->pluck('response_time_seconds')->map(fn ($v) => (int) $v)->all();

        if (empty($responseTimes)) {
            return [
                'summary' => [
                    'average_seconds' => 0,
                    'average_minutes' => 0,
                    'fastest_seconds' => 0,
                    'fastest_minutes' => 0,
                    'slowest_seconds' => 0,
                    'slowest_minutes' => 0,
                    'total_measured'  => 0,
                ],
                'raw_times' => [],
            ];
        }

        $avgSeconds = (int) round(array_sum($responseTimes) / count($responseTimes));
        $minSeconds = min($responseTimes);
        $maxSeconds = max($responseTimes);

        return [
            'summary' => [
                'average_seconds' => $avgSeconds,
                'average_minutes' => round($avgSeconds / 60, 1),
                'fastest_seconds' => $minSeconds,
                'fastest_minutes' => round($minSeconds / 60, 1),
                'slowest_seconds' => $maxSeconds,
                'slowest_minutes' => round($maxSeconds / 60, 1),
                'total_measured'  => count($responseTimes),
            ],
            'raw_times' => $responseTimes,
        ];
    }

    /**
     * Distribusi SLA: < 1 menit, 1-5 menit, > 5 menit.
     */
    private function calculateSlaDistribution(array $responseTimes): array
    {
        if (empty($responseTimes)) {
            return [
                'under_1min' => ['count' => 0, 'percentage' => 0],
                'between_1_5min' => ['count' => 0, 'percentage' => 0],
                'over_5min' => ['count' => 0, 'percentage' => 0],
            ];
        }

        $total = count($responseTimes);
        $under1min = 0;
        $between1_5min = 0;
        $over5min = 0;

        foreach ($responseTimes as $seconds) {
            if ($seconds < 60) {
                $under1min++;
            } elseif ($seconds <= 300) { // 5 minutes = 300 seconds
                $between1_5min++;
            } else {
                $over5min++;
            }
        }

        return [
            'under_1min' => [
                'count' => $under1min,
                'percentage' => round(($under1min / $total) * 100, 1),
            ],
            'between_1_5min' => [
                'count' => $between1_5min,
                'percentage' => round(($between1_5min / $total) * 100, 1),
            ],
            'over_5min' => [
                'count' => $over5min,
                'percentage' => round(($over5min / $total) * 100, 1),
            ],
        ];
    }

    /**
     * Detail handover: log eskalasi ke petugas dengan alasan.
     */
    private function getHandoverDetails($actor, $userIds, int $year, ?int $month, ?string $wilayahFilter = null): array
    {
        $query = HandoverLog::query()
            ->when(!$actor->isProvinsi(), fn($q) => $q->whereHas('chat', fn($cq) => $cq->where('wilayah', $actor->wilayah)))
            ->when($actor->isProvinsi() && $userIds->isNotEmpty(), function ($q) use ($userIds) {
                $wilayahs = User::whereIn('id', $userIds)->distinct()->pluck('wilayah');
                $q->whereHas('chat', fn($cq) => $cq->whereIn('wilayah', $wilayahs));
            })
            ->with(['chat:id,contact_number,contact_name,message']);

        PeriodFilter::apply($query, $year, $month, 'created_at');

        $logs = $query->orderByDesc('created_at')->limit(50)->get();

        // Grouping by reason
        $byReason = [
            'not_recognized' => 0,
            'need_clarification' => 0,
            'user_request' => 0,
            'frustration' => 0,
        ];

        $recentLogs = [];

        foreach ($logs as $log) {
            $byReason[$log->reason] = ($byReason[$log->reason] ?? 0) + 1;

            $recentLogs[] = [
                'id' => $log->id,
                'contact_number' => $log->contact_number,
                'contact_name' => $log->chat?->contact_name ?? null,
                'message_preview' => $log->chat ? mb_substr($log->chat->message, 0, 100) : null,
                'reason' => $log->reason,
                'reason_label' => $this->handoverReasonLabel($log->reason),
                'handled_by' => $log->handled_by,
                'notified' => $log->notified,
                'created_at' => $log->created_at,
            ];
        }

        $total = array_sum($byReason);
        $reasonSummary = [];

        foreach ($byReason as $reason => $count) {
            $reasonSummary[] = [
                'reason' => $reason,
                'label' => $this->handoverReasonLabel($reason),
                'count' => $count,
                'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
            ];
        }

        return [
            'total' => $total,
            'by_reason' => $reasonSummary,
            'recent_logs' => $recentLogs,
        ];
    }

    /**
     * Get detailed response time statistics for monitoring dashboard.
     * Includes breakdown by auto vs manual replies.
     */
    public function responseTimeDetail(Request $request): JsonResponse
    {
        $actor = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $userQuery = User::query()->where('status', 'aktif');
        if (! $actor->isProvinsi()) {
            $userQuery->where('wilayah', $actor->wilayah);
        } elseif ($wilayahFilter && $wilayahFilter !== 'Semua Wilayah') {
            // FIX: Some users might have 'Provinsi Kepulauan Bangka Belitung' instead of 'BPS Provinsi Kepulauan Bangka Belitung'
            if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                $userQuery->where(function($q) use ($wilayahFilter) {
                    $q->where('wilayah', $wilayahFilter)
                      ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                });
            } else {
                $userQuery->where('wilayah', $wilayahFilter);
            }
        }

        $userIds = (clone $userQuery)->pluck('id');

        // Overall response time stats using database fields
        $overallStats = $this->calculateOverallResponseTimes($actor, $userIds, $year, $month, $wilayahFilter);

        // Per-user breakdown
        $users = User::query()
            ->whereIn('id', $userIds)
            ->orderBy('wilayah')
            ->orderBy('nama')
            ->get(['id', 'nama', 'username', 'wilayah', 'role']);

        $userBreakdown = $users->map(function (User $user) use ($year, $month) {
            $stats = $this->calculateUserResponseTimes($user->wilayah, $year, $month);
            return [
                'user_id' => $user->id,
                'nama' => $user->nama,
                'username' => $user->username,
                'wilayah' => $user->wilayah,
                'role' => $user->role,
                'average_seconds' => $stats['average_seconds'] ?? 0,
                'average_minutes' => $stats['average_minutes'] ?? 0,
                'fastest_seconds' => $stats['fastest_seconds'] ?? 0,
                'fastest_minutes' => $stats['fastest_minutes'] ?? 0,
                'slowest_seconds' => $stats['slowest_seconds'] ?? 0,
                'slowest_minutes' => $stats['slowest_minutes'] ?? 0,
                'average_auto_seconds' => $stats['average_auto_seconds'] ?? 0,
                'average_auto_minutes' => round(($stats['average_auto_seconds'] ?? 0) / 60, 1),
                'average_manual_seconds' => $stats['average_manual_seconds'] ?? 0,
                'average_manual_minutes' => round(($stats['average_manual_seconds'] ?? 0) / 60, 1),
                'total_measured' => $stats['total_measured'] ?? 0,
            ];
        })->values()->all();

        // SLA Distribution
        $responseTimeData = $this->calculateResponseTimes($actor, $userIds, $year, $month, $wilayahFilter);
        $slaDistribution = $this->calculateSlaDistribution($responseTimeData['raw_times']);

        // Monthly trend (if month is selected, show daily; if year only, show monthly)
        $trend = $this->calculateResponseTimeTrend($actor, $userIds, $year, $month, $wilayahFilter);

        return response()->json([
            'period' => ['year' => $year, 'month' => $month],
            'overall' => $overallStats,
            'by_user' => $userBreakdown,
            'sla_distribution' => $slaDistribution,
            'trend' => $trend,
        ]);
    }

    /**
     * Calculate overall response time using stored database fields.
     * More efficient than the real-time calculation.
     */
    private function calculateOverallResponseTimes($actor, $userIds, int $year, ?int $month, ?string $wilayahFilter = null): array
    {
        $query = Chat::query()
            ->when(! $actor->isProvinsi(), fn ($q) => $q->where('wilayah', $actor->wilayah))
            ->when($actor->isProvinsi() && $userIds->isNotEmpty(), function ($q) use ($userIds) {
                $wilayahs = User::whereIn('id', $userIds)->distinct()->pluck('wilayah');
                $q->whereIn('wilayah', $wilayahs);
            })
            ->where('direction', 'inbound')
            ->whereNotNull('response_time_seconds');

        PeriodFilter::apply($query, $year, $month);

        $allTimes = $query->pluck('response_time_seconds')->all();
        $autoTimes = (clone $query)->where('is_auto_replied', true)->pluck('response_time_seconds')->all();
        $manualTimes = (clone $query)->where('is_auto_replied', false)->pluck('response_time_seconds')->all();

        if (empty($allTimes)) {
            return [
                'average_seconds' => 0,
                'average_minutes' => 0,
                'fastest_seconds' => 0,
                'fastest_minutes' => 0,
                'slowest_seconds' => 0,
                'slowest_minutes' => 0,
                'average_auto_seconds' => 0,
                'average_auto_minutes' => 0,
                'average_manual_seconds' => 0,
                'average_manual_minutes' => 0,
                'total_measured' => 0,
                'total_auto' => 0,
                'total_manual' => 0,
            ];
        }

        $avgSeconds = (int) round(array_sum($allTimes) / count($allTimes));
        $minSeconds = min($allTimes);
        $maxSeconds = max($allTimes);

        $avgAutoSeconds = empty($autoTimes) ? 0 : (int) round(array_sum($autoTimes) / count($autoTimes));
        $avgManualSeconds = empty($manualTimes) ? 0 : (int) round(array_sum($manualTimes) / count($manualTimes));

        return [
            'average_seconds' => $avgSeconds,
            'average_minutes' => round($avgSeconds / 60, 1),
            'fastest_seconds' => $minSeconds,
            'fastest_minutes' => round($minSeconds / 60, 1),
            'slowest_seconds' => $maxSeconds,
            'slowest_minutes' => round($maxSeconds / 60, 1),
            'average_auto_seconds' => $avgAutoSeconds,
            'average_auto_minutes' => round($avgAutoSeconds / 60, 1),
            'average_manual_seconds' => $avgManualSeconds,
            'average_manual_minutes' => round($avgManualSeconds / 60, 1),
            'total_measured' => count($allTimes),
            'total_auto' => count($autoTimes),
            'total_manual' => count($manualTimes),
        ];
    }

    /**
     * Calculate response time trend over time periods.
     */
    private function calculateResponseTimeTrend($actor, $userIds, int $year, ?int $month, ?string $wilayahFilter = null): array
    {
        $base = Chat::query()
            ->when(! $actor->isProvinsi(), fn ($q) => $q->where('wilayah', $actor->wilayah))
            ->when($actor->isProvinsi() && $userIds->isNotEmpty(), function ($q) use ($userIds) {
                $wilayahs = User::whereIn('id', $userIds)->distinct()->pluck('wilayah');
                $q->whereIn('wilayah', $wilayahs);
            })
            ->where('direction', 'inbound')
            ->whereNotNull('response_time_seconds');

        if ($month) {
            $start = Carbon::create($year, $month, 1)->startOfDay();
            $end = $start->copy()->addMonth();
            $truncate = 'DATE(replied_at)';
            $format = 'Y-m-d';
            $labelFormat = 'd M';

            $trendData = (clone $base)
                ->where('replied_at', '>=', $start)
                ->where('replied_at', '<', $end)
                ->selectRaw('DATE(replied_at) as date, AVG(response_time_seconds) as avg, COUNT(*) as count')
                ->groupBy(DB::raw('DATE(replied_at)'))
                ->get()
                ->keyBy('date');

            $trend = [];
            $daysInMonth = $start->daysInMonth;
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $d = Carbon::create($year, $month, $day);
                $key = $d->toDateString();
                $row = $trendData->get($key);
                $avg = $row ? (int) round($row->avg) : 0;
                $trend[] = [
                    'date' => $key,
                    'label' => $d->format($labelFormat),
                    'average_seconds' => $avg,
                    'average_minutes' => round($avg / 60, 1),
                    'count' => $row ? (int) $row->count : 0,
                ];
            }
        } else {
            $trendData = (clone $base)
                ->whereYear('replied_at', $year)
                ->selectRaw('MONTH(replied_at) as month, AVG(response_time_seconds) as avg, COUNT(*) as count')
                ->groupBy(DB::raw('MONTH(replied_at)'))
                ->get()
                ->keyBy('month');

            $trend = [];
            for ($m = 1; $m <= 12; $m++) {
                $d = Carbon::create($year, $m, 1);
                $row = $trendData->get($m);
                $avg = $row ? (int) round($row->avg) : 0;
                $trend[] = [
                    'date' => $d->format('Y-m'),
                    'label' => $d->format('M Y'),
                    'average_seconds' => $avg,
                    'average_minutes' => round($avg / 60, 1),
                    'count' => $row ? (int) $row->count : 0,
                ];
            }
        }

        return $trend;
    }

    /**
     * Get the human-readable label for a handover reason.
     */
    private function handoverReasonLabel(string $reason): string
    {
        return match ($reason) {
            'not_recognized'    => 'Nomor Tidak Dikenal',
            'need_clarification'=> 'Butuh Klarifikasi',
            'user_request'      => 'Permintaan User',
            'frustration'       => 'Pelanggan Frustrasi',
            default             => ucfirst(str_replace('_', ' ', $reason)),
        };
    }

    private function extractTopic(string $question, string $answer): string
    {
        $lower = mb_strtolower(trim($question . ' ' . $answer));

        $topics = [
            'Data Kemiskinan'      => ['penduduk miskin', 'miskin', 'kemiskinan', 'fakir', 'pendapatan', 'pengeluaran', 'gaji', 'upah', 'sosial', 'bantuan sosial', 'bansos', 'pkh', 'subsidi', 'gakin', 'rumah tangga miskin'],
            'Data Kependudukan'    => ['penduduk', 'kk', 'ktp', 'keluarga', 'kependudukan', 'kelahiran', 'kematian', 'usia', 'umur', 'laki-laki', 'perempuan', 'jenis kelamin', 'kepadatan', 'populasi', 'warga', 'rakyat', 'jiwa'],
            'Data Pertanian'       => ['panen', 'pertanian', 'padi', 'gabah', 'tanam', 'lahan', 'sawah', 'kebun', 'perkebunan', 'holtikultura', 'sayur', 'buah', 'palawija', 'produksi pangan', 'ketahanan pangan'],
            'Data Ekonomi & Bisnis' => ['pdrb', 'ekonomi', 'bisnis', 'usaha', 'perusahaan', 'industri', 'manufaktur', 'perdagangan', 'ekspor', 'impor', 'neraca', 'inflasi', 'harga', 'indeks', 'konsumsi', 'investasi', 'umkm'],
            'Data Pendidikan'      => ['pendidikan', 'sekolah', 'siswa', 'guru', 'universitas', 'mahasiswa', 'perguruan tinggi', 'kampus', 'sekolah dasar', 'putus sekolah', 'melek huruf', 'angkatan sekolah'],
            'Data Kesehatan'       => ['kesehatan', 'rumah sakit', 'puskesmas', 'dokter', 'pasien', 'imunisasi', 'gizi', 'stunting', 'balita', 'keluarga berencana', 'penyakit', 'bpjs', 'jaminan kesehatan'],
            'Data Infrastruktur'   => ['infrastruktur', 'jalan', 'jembatan', 'listrik', 'air', 'sanitasi', 'perumahan', 'bangunan', 'konstruksi', 'rumah', 'hunian', 'jalan raya', 'transportasi'],
            'Data Tenaga Kerja'    => ['tenaga kerja', 'pekerja', 'pengangguran', 'penganggur', 'lapangan kerja', 'lowongan', 'buruh', 'karyawan', 'tpt', 'tpak', 'upah minimum', 'umr'],
            'Data Pariwisata'      => ['pariwisata', 'wisata', 'wisatawan', 'hotel', 'restoran', 'penginapan', 'destinasi', 'turis', 'mancanegara', 'wisman', 'kunjungan'],
            'Data Publikasi'       => ['publikasi', 'buku', 'laporan', 'statistik daerah', 'kecamatan dalam angka', 'kota dalam angka', 'provinsi dalam angka', 'susenas', 'sakernas', 'survei', 'seruti'],
            'Layanan & Informasi'  => ['jam', 'buka', 'tutup', 'layanan', 'informasi', 'alamat', 'lokasi', 'kantor', 'telepon', 'fax', 'email', 'website', 'pengaduan', 'komplain', 'keluhan', 'daftar', 'registrasi', 'pendaftaran', 'cara'],
            'Permintaan Data/BPS'  => ['rilis', 'berita resmi', 'brs'],
        ];

        foreach ($topics as $topic => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($lower, $keyword)) {
                    return $topic;
                }
            }
        }

        return 'Permintaan Lainnya';
    }

    private function findCoreAnswer($items, string $topic): string
    {
        $allAnswers = $items->pluck('answer')->filter(fn($a) => !$this->isGreetingOrSpam($a));

        if ($allAnswers->isEmpty()) {
            return $items->first()['answer'];
        }

        $boilerplate = ['survei kepuasan', 'bintang', 'skm', 'puas', 'responden', 's.bps',
                        'terima kasih telah menghubungi', 'mohon maaf', 'anda terhubung ke petugas'];

        $scored = $allAnswers->map(function ($answer) use ($boilerplate, $topic) {
            $score = 0;
            $lower = mb_strtolower($answer);

            // Penalty untuk boilerplate / auto-reply
            foreach ($boilerplate as $word) {
                if (str_contains($lower, $word)) {
                    $score -= 3;
                }
            }

            // Bonus untuk jawaban yang mengandung data aktual
            if (preg_match('/(https?:\/\/|www\.)/i', $lower)) {
                $score += 5; // Ada link/URL
            }
            if (preg_match('/berikut\s+(link|data|tabel|informasi|hasil|rincian|penjelasan)/iu', $lower)) {
                $score += 4; // "Berikut link/data/tabel..."
            }
            if (preg_match('/\b\d{1,3}(?:[.,]\d{3})*(?:[.,]\d+)?\b/', $lower)) {
                $score += 3; // Ada angka/numerik
            }
            if (preg_match('/(tabel|grafik|diagram|data|angka)\b/i', $lower)) {
                $score += 2; // Menyajikan data
            }

            // Bonus jika jawaban mengandung kata kunci dari topik pertanyaan
            if ($topic && $topic !== 'Permintaan Lainnya') {
                $topicLower = mb_strtolower($topic);
                $topicKeywords = explode(' ', $topicLower);
                foreach ($topicKeywords as $kw) {
                    if (mb_strlen($kw) >= 4 && str_contains($lower, $kw)) {
                        $score += 2;
                    }
                }
            }

            // Bonus panjang jawaban (jawaban informatif lebih panjang)
            $score += mb_strlen($answer) > 100 ? 3 : (mb_strlen($answer) > 50 ? 1 : -1);

            return ['answer' => $answer, 'score' => $score];
        })->sortByDesc('score');

        return $scored->first()['answer'];
    }

    private function isFormatRequest(string $text): bool
    {
        $lower = mb_strtolower(trim($text));

        $formatFields = [
            'nama', 'jenis kelamin', 'email', 'instansi',
            'data/layanan', 'data yg dibutuhkan', 'data yang dibutuhkan',
            'keperluan', 'alamat', 'no telepon', 'no. telepon',
            'nomor wa', 'nomor whatsapp', 'nik', 'pekerjaan',
            'universitas', 'sekolah', 'jurusan', 'program studi',
        ];

        $fieldCount = 0;
        foreach ($formatFields as $field) {
            if (str_contains($lower, $field)) {
                $fieldCount++;
            }
        }

        $formatIndicators = ['lengkapi', 'format', 'data diri', 'identitas', 'bio data', 'biodata'];

        $hasIndicator = false;
        foreach ($formatIndicators as $keyword) {
            if (str_contains($lower, $keyword)) {
                $hasIndicator = true;
                break;
            }
        }

        return ($hasIndicator && $fieldCount >= 2) || $fieldCount >= 3;
    }

    private function isFormatResponse(string $text): bool
    {
        $lower = mb_strtolower(trim($text));

        $formatFields = ['nama', 'jenis kelamin', 'email', 'instansi', 'alamat', 'no telepon', 'nomor wa'];

        $fieldCount = 0;
        foreach ($formatFields as $field) {
            if (str_contains($lower, $field)) {
                $fieldCount++;
            }
        }

        return $fieldCount >= 2;
    }

    private function extractDataKeywords(string $text): array
    {
        $lower = mb_strtolower($text);

        // Coba extract nilai dari field Data/Layanan atau sejenisnya
        $patterns = [
            '/data\/layanan\s*:\s*([^\n]+)/i',
            '/data\s+(yg|yang)\s+dibutuhkan\s*:\s*([^\n]+)/i',
            '/data\s+(yg|yang)\s+diperlukan\s*:\s*([^\n]+)/i',
            '/keperluan\s*:\s*([^\n]+)/i',
            '/layanan\s+(yg|yang)\s+dibutuhkan\s*:\s*([^\n]+)/i',
        ];

        $dataText = '';
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $lower, $m)) {
                $dataText = end($m);
                break;
            }
        }

        if ($dataText === '') {
            return [];
        }

        return \App\Helpers\KeywordHelper::extractKeywords($dataText);
    }

    private function isGreetingOrSpam(string $text): bool
    {
        $lower = mb_strtolower(trim($text));

        if ($lower === '') {
            return true;
        }

        $greetings = [
            'halo', 'hai', 'hallo', 'helo', 'hello', 'hey', 'hii', 'hi',
            'pagi', 'siang', 'sore', 'malam',
            'selamat pagi', 'selamat siang', 'selamat sore', 'selamat malam',
            'slmt pagi', 'slmt siang', 'slmt sore', 'slmt malam',
            'slamat pagi', 'slamat siang', 'slamat sore', 'slamat malam',
            'assalamualaikum', 'assalamu\'alaikum', 'ass', 'wr wb',
            'permisi', 'misi', 'maaf',
            'test', 'tes', 'coba', 'testing', '123', 'coba2',
            'ya', 'iya', 'yoi', 'y', 'iyaa', 'iy',
            'ok', 'oke', 'okay', 'okelah', 'okedeh', 'ok', 'okee',
            'siap', 'baik', 'sip', 'mantap', 'mantab', 'baiklah',
            'oh', 'ohh', 'oh gitu', 'oh begitu', 'owh', 'owalah',
            'terima kasih', 'makasih', 'mksh', 'thanks', 'thank you',
            'thx', 'tq', 'thankyou', 'makasi', 'mksih',
            'kak', 'mas', 'mbak', 'bang', 'pak', 'buk', 'boss',
            'info', 'infokan',
            'iya siap', 'siap pak', 'siap kak', 'baik pak', 'baik kak',
            'ok siap', 'oke siap',
        ];

        if (in_array($lower, $greetings, true)) {
            return true;
        }

        if (mb_strlen($lower) < 4 && !preg_match('/\p{L}{2,}/u', $lower)) {
            return true;
        }

        // Selamat pagi/siang/sore/malam with optional punctuation
        if (preg_match('/^(selamat|slmt|slamat)\s+(pagi|siang|sore|malam)[\s\p{P}\p{S}]*$/iu', $lower)) {
            return true;
        }

        if (preg_match('/^(halo|pagi|siang|sore|malam|permisi|maaf|test|tes|coba)[\s\p{P}\p{S}]*$/iu', $lower)) {
            return true;
        }

        // assalamualaikum with optional full Islamic greeting
        if (preg_match('/^assalamualaikum[\s\p{P}\p{S}]*(warahmatullahi[\s\p{P}\p{S}]*wabarakatuh|wr[\s\p{P}\p{S}]*wb)?[\s\p{P}\p{S}]*$/iu', $lower)) {
            return true;
        }
        if (preg_match('/^ass[\s\p{P}\p{S}]*(wr[\s\p{P}\p{S}]*wb)?[\s\p{P}\p{S}]*$/iu', $lower)) {
            return true;
        }

        if (preg_match('/^(iya|ya|ok|oke|siap|baik|sip)[\s\.,!]*$/iu', $lower)) {
            return true;
        }

        if (preg_match('/^(terima kasih|makasih|thanks|thx)\s*(kak|mas|mbak|pak|buk)?[\s\.,!]*$/iu', $lower)) {
            return true;
        }

        // Auto-reply / template answers — "terima kasih telah menghubungi..."
        if (preg_match('/^terima\s*kasih\s*(telah|sudah|atas|untuk|banyak)/iu', $lower)) {
            return true;
        }

        // "baik (pak/kak/buk) akan kami..."
        if (preg_match('/^baik\s*(pak|kak|buk|mas)?\s*(akan|nanti|saya|kami)/iu', $lower)) {
            return true;
        }

        // "siap (pak/kak) akan..."
        if (preg_match('/^siap\s*(pak|kak|buk|mas)?\s*(akan|nanti|saya|kami)/iu', $lower)) {
            return true;
        }

        return false;
    }
}

