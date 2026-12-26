<?php

namespace App\Http\Controllers\Api;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use App\Exports\PengawasanExport;
use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\User;
use App\Support\ChatSearchIndex;
use App\Support\PhoneNumber;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PengawasanController extends Controller
{
    private const SERVICE_START = 8;

    private const SERVICE_END = 17;

    private const PENDING_RANGES = [
        '1' => [1, 2],
        '2' => [2, 3],
        '3' => [3, 4],
        '4' => [4, 5],
        '5' => [5, 6],
        'more' => [6, null],
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
            'wilayah' => 'nullable|string|max:100',
            'pending_filter' => 'nullable|string|in:'.implode(',', array_keys(self::PENDING_RANGES)),
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:10|max:200',
        ]);

        $user = Auth::user();
        $startDate = $request->input('start_date', now()->subDays(30)->format('Y-m-d'));
        $endDate = $request->input('end_date', now()->format('Y-m-d'));
        $search = $request->input('search', '');
        $wilayah = $request->input('wilayah', '');
        $pending = $request->input('pending_filter', '');
        $perPage = (int) $request->input('per_page', 50);
        $page = max(1, (int) $request->input('page', 1));

        $conditions = ['deleted_at IS NULL', 'DATE(timestamp) BETWEEN ? AND ?'];
        $bindings = [$startDate, $endDate];

        if ($search) {
            $this->appendSearchCondition($conditions, $bindings, $search);
        }

        $wilayah = $user->isProvinsi() ? $wilayah : $user->wilayah;
        if ($wilayah) {
            $conditions[] = 'wilayah = ?';
            $bindings[] = $wilayah;
        } elseif (! $user->isProvinsi()) {
            $conditions[] = 'wilayah = ?';
            $bindings[] = $user->wilayah;
        }

        if ($pending && isset(self::PENDING_RANGES[$pending])) {
            [$minDays, $maxDays] = self::PENDING_RANGES[$pending];
            $conditions[] = "direction = 'inbound'";
            $conditions[] = "status != 'replied'";
            $conditions[] = 'timestamp <= DATE_SUB(NOW(), INTERVAL ? DAY)';
            $bindings[] = $minDays;
            if ($maxDays !== null) {
                $conditions[] = 'timestamp > DATE_SUB(NOW(), INTERVAL ? DAY)';
                $bindings[] = $maxDays;
            }
        }

        $whereSql = 'WHERE '.implode(' AND ', $conditions);

        $countSql = "SELECT COUNT(*) as total FROM (
            SELECT contact_number FROM chats {$whereSql} GROUP BY contact_number
       ) sub";

        $total = (int) (DB::select($countSql, $bindings)[0]->total ?? 0);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $dataSql = "SELECT c.id, c.contact_number, c.contact_name, c.wilayah,
                    c.message, c.timestamp, c.user_id, c.direction, c.status,
                    c.response_time_seconds, c.replied_at
            FROM chats c
            INNER JOIN (
                SELECT wilayah, contact_number, MAX(timestamp) as max_ts
                FROM chats {$whereSql}
                GROUP BY wilayah, contact_number
            ) latest ON c.wilayah = latest.wilayah AND c.contact_number = latest.contact_number AND c.timestamp = latest.max_ts
            WHERE c.deleted_at IS NULL
            ORDER BY c.timestamp DESC
            LIMIT ? OFFSET ?";

        $dataBindings = array_merge($bindings, [$perPage, $offset]);
        $chats = DB::select($dataSql, $dataBindings);

        $operatorIds = collect($chats)->pluck('user_id')->filter()->unique();
        $operators = User::whereIn('id', $operatorIds)->pluck('nama', 'id');

        $results = collect($chats)->map(function ($chat) use ($operators) {
            $chat = $this->decryptChatRow($chat);
            $ts = Carbon::parse($chat->timestamp);
            $dayOfWeek = $ts->dayOfWeek;
            $isWeekend = in_array($dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true);
            $hour = $ts->hour;
            $isAfterHours = $hour < self::SERVICE_START || $hour >= self::SERVICE_END;
            $isOffHours = $isWeekend || $isAfterHours;

            $durasiLabel = '-';
            $durasiJam = 0;
            if ($chat->direction === 'inbound' && $chat->status !== 'replied') {
                $pending = $ts->diffInSeconds(now());
                $durasiLabel = $this->formatDuration($pending);
                $durasiJam = round($pending / 3600, 1);
            } elseif ($chat->direction === 'inbound' && $chat->replied_at) {
                $responded = Carbon::parse($chat->replied_at);
                $durasi = $ts->diffInSeconds($responded);
                $durasiLabel = $this->formatDuration($durasi);
                $durasiJam = round($durasi / 3600, 1);
            }

            return [
                'id' => $chat->id,
                'contact_number' => $chat->contact_number,
                'contact_name' => $chat->contact_name ?: '-',
                'message' => $chat->message,
                'timestamp' => $ts->format('Y-m-d H:i:s'),
                'hari' => $this->dayName($dayOfWeek),
                'jam' => sprintf('%02d:00', $hour),
                'direction' => $chat->direction,
                'status' => $chat->status,
                'operator' => $operators->get($chat->user_id) ?: '-',
                'durasi_label' => $durasiLabel,
                'durasi_jam' => $durasiJam,
                'is_off_hours' => $isOffHours,
                'is_weekend' => $isWeekend,
                'is_after_hours' => $isAfterHours,
            ];
        });

        $offHoursCount = $results->filter(fn ($r) => $r['is_off_hours'])->count();
        $pendingCount = $results->filter(fn ($r) => $r['durasi_jam'] > 0)->count();

        return response()->json([
            'success' => true,
            'data' => $results->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'summary' => [
                    'total' => $total,
                    'off_hours_count' => $offHoursCount,
                    'pending_count' => $pendingCount,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
            ],
        ]);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0 jam';
        }
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $mins = floor(($seconds % 3600) / 60);
        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days} hari";
        }
        if ($hours > 0 || $days > 0) {
            $parts[] = "{$hours} jam";
        }
        if ($mins > 0 && $days == 0 && $hours == 0) {
            $parts[] = "{$mins} menit";
        }

        return implode(' ', $parts);
    }

    private function dayName(int $dayOfWeek): string
    {
        return match ($dayOfWeek) {
            Carbon::SUNDAY => 'Minggu',
            Carbon::MONDAY => 'Senin',
            Carbon::TUESDAY => 'Selasa',
            Carbon::WEDNESDAY => 'Rabu',
            Carbon::THURSDAY => 'Kamis',
            Carbon::FRIDAY => 'Jumat',
            Carbon::SATURDAY => 'Sabtu',
            default => '-',
        };
    }

    // ── Daftar Konsultasi — Warning Sasaran Mutu ISO ──────────────────────────
    public function konsultasiWarning(Request $request): JsonResponse
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
            'wilayah' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:10|max:200',
        ]);

        $user = Auth::user();
        $startDate = $request->input('start_date', '2026-01-01');
        $endDate = $request->input('end_date', '2026-12-31');
        $search = $request->input('search', '');
        $wilayah = $request->input('wilayah', '');
        $perPage = (int) $request->input('per_page', 50);
        $page = max(1, (int) $request->input('page', 1));

        // ── Kondisi ──
        $subConditions = ['deleted_at IS NULL', "direction = 'inbound'", "status != 'replied'", 'DATE(timestamp) BETWEEN ? AND ?'];
        $bindings = [$startDate, $endDate];

        if ($search) {
            $this->appendSearchCondition($subConditions, $bindings, $search);
        }

        $wilayah = $user->isProvinsi() ? $wilayah : $user->wilayah;
        if ($wilayah) {
            $subConditions[] = 'wilayah = ?';
            $bindings[] = $wilayah;
        } elseif (! $user->isProvinsi()) {
            $subConditions[] = 'wilayah = ?';
            $bindings[] = $user->wilayah;
        }

        $subWhere = 'WHERE '.implode(' AND ', $subConditions);

        $countSql = "SELECT COUNT(*) as total FROM (
            SELECT contact_number FROM chats {$subWhere} GROUP BY contact_number
        ) sub";
        $total = (int) (DB::select($countSql, $bindings)[0]->total ?? 0);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $dataSql = "SELECT id, contact_number, contact_name, wilayah,
                    message, timestamp, user_id, direction, status,
                    response_time_seconds, replied_at
            FROM (
                SELECT c.id, c.contact_number, c.contact_name, c.wilayah,
                       c.message, c.timestamp, c.user_id, c.direction, c.status,
                       c.response_time_seconds, c.replied_at,
                       ROW_NUMBER() OVER (PARTITION BY c.contact_number ORDER BY c.timestamp DESC, c.id DESC) as rn
                FROM chats c
                {$subWhere}
            ) ranked
            WHERE rn = 1";

        $dataBindings = array_merge($bindings, [$perPage, $offset]);
        $chats = DB::select($dataSql.' ORDER BY timestamp DESC LIMIT ? OFFSET ?', $dataBindings);

        $operatorIds = collect($chats)->pluck('user_id')->filter()->unique();
        $operators = User::whereIn('id', $operatorIds)->pluck('nama', 'id');

        $results = collect($chats)->map(function ($chat) use ($operators) {
            $chat = $this->decryptChatRow($chat);
            $ts = Carbon::parse($chat->timestamp);
            $pending = $ts->diffInSeconds(now());
            $durasiLabel = $this->formatDuration($pending);
            $durasiJam = round($pending / 3600, 1);

            return [
                'id_transaksi' => $chat->id,
                'durasi_layanan' => $durasiLabel,
                'durasi_jam' => $durasiJam,
                'operator' => $operators->get($chat->user_id) ?: '-',
                'judul_konsultasi' => $chat->message ? substr($chat->message, 0, 100) : '-',
                'tanggal_transaksi' => $ts->format('Y-m-d H:i:s'),
                'jenis_konsumen' => $chat->contact_name ?: $chat->contact_number,
                'contact_number' => $chat->contact_number,
                'contact_url' => url('/chat').'?contact='.urlencode($chat->contact_number),
                'waktu_delegasi_terakhir' => $chat->replied_at ? Carbon::parse($chat->replied_at)->format('Y-m-d H:i:s') : '-',
                'waktu_respon' => $chat->response_time_seconds ? $this->formatDuration((int) $chat->response_time_seconds) : '-',
            ];
        });

        // Total kontak unik untuk periode penuh
        $totalAll = $this->totalInboundContacts($user, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'data' => $results->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'total_all' => $totalAll,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'label' => 'Warning Sasaran Mutu ISO',
            ],
        ]);
    }

    // ── Daftar Konsultasi — Monitoring Sasaran Mutu (Status Selesai) ──────────
    public function konsultasiSelesai(Request $request): JsonResponse
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'search' => 'nullable|string|max:100',
            'wilayah' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:10|max:200',
        ]);

        $user = Auth::user();
        $startDate = $request->input('start_date', '2026-01-01');
        $endDate = $request->input('end_date', '2026-12-31');
        $search = $request->input('search', '');
        $wilayah = $request->input('wilayah', '');
        $perPage = (int) $request->input('per_page', 50);
        $page = max(1, (int) $request->input('page', 1));

        // ── Kondisi ──
        $subConditions = ['deleted_at IS NULL', "direction = 'inbound'", "status = 'replied'", 'DATE(timestamp) BETWEEN ? AND ?'];
        $bindings = [$startDate, $endDate];

        if ($search) {
            $this->appendSearchCondition($subConditions, $bindings, $search);
        }

        $wilayah = $user->isProvinsi() ? $wilayah : $user->wilayah;
        if ($wilayah) {
            $subConditions[] = 'wilayah = ?';
            $bindings[] = $wilayah;
        } elseif (! $user->isProvinsi()) {
            $subConditions[] = 'wilayah = ?';
            $bindings[] = $user->wilayah;
        }

        $subWhere = 'WHERE '.implode(' AND ', $subConditions);

        $countSql = "SELECT COUNT(*) as total FROM (
            SELECT contact_number FROM chats {$subWhere} GROUP BY contact_number
        ) sub";
        $total = (int) (DB::select($countSql, $bindings)[0]->total ?? 0);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $dataSql = "SELECT id, contact_number, contact_name, wilayah,
                    message, timestamp, user_id, direction, status,
                    response_time_seconds, replied_at
            FROM (
                SELECT c.id, c.contact_number, c.contact_name, c.wilayah,
                       c.message, c.timestamp, c.user_id, c.direction, c.status,
                       c.response_time_seconds, c.replied_at,
                       ROW_NUMBER() OVER (PARTITION BY c.contact_number ORDER BY c.timestamp DESC, c.id DESC) as rn
                FROM chats c
                {$subWhere}
            ) ranked
            WHERE rn = 1";

        $dataBindings = array_merge($bindings, [$perPage, $offset]);
        $chats = DB::select($dataSql.' ORDER BY timestamp DESC LIMIT ? OFFSET ?', $dataBindings);

        $operatorIds = collect($chats)->pluck('user_id')->filter()->unique();
        $operators = User::whereIn('id', $operatorIds)->pluck('nama', 'id');

        $results = collect($chats)->map(function ($chat) use ($operators) {
            $chat = $this->decryptChatRow($chat);
            $ts = Carbon::parse($chat->timestamp);

            $durasiLabel = '-';
            $durasiJam = 0;
            if ($chat->replied_at) {
                $responded = Carbon::parse($chat->replied_at);
                $durasi = $ts->diffInSeconds($responded);
                $durasiLabel = $this->formatDuration($durasi);
                $durasiJam = round($durasi / 3600, 1);
            }

            return [
                'id_transaksi' => $chat->id,
                'durasi_layanan' => $durasiLabel,
                'durasi_jam' => $durasiJam,
                'operator' => $operators->get($chat->user_id) ?: '-',
                'judul_konsultasi' => $chat->message ? substr($chat->message, 0, 100) : '-',
                'tanggal_transaksi' => $ts->format('Y-m-d H:i:s'),
                'jenis_konsumen' => $chat->contact_name ?: $chat->contact_number,
                'contact_number' => $chat->contact_number,
                'contact_url' => url('/chat').'?contact='.urlencode($chat->contact_number),
                'waktu_delegasi_terakhir' => $chat->replied_at ? Carbon::parse($chat->replied_at)->format('Y-m-d H:i:s') : '-',
                'waktu_respon' => $chat->response_time_seconds ? $this->formatDuration((int) $chat->response_time_seconds) : '-',
            ];
        });

        // Total kontak unik untuk periode penuh
        $totalAll = $this->totalInboundContacts($user, $startDate, $endDate);

        return response()->json([
            'success' => true,
            'data' => $results->values(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'total_all' => $totalAll,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'label' => 'Monitoring Sasaran Mutu (Status Selesai)',
            ],
        ]);
    }

    // ── Download PDF ──────────────────────────────────────────────────────────
    public function downloadPdf(Request $request): Response
    {
        $user = Auth::user();
        $startDate = $request->input('start_date', '2026-01-01');
        $endDate = $request->input('end_date', '2026-12-31');
        $type = $request->input('type', 'warning'); // warning | selesai

        $data = $this->gatherExportData($user, $startDate, $endDate, $type);

        $label = $type === 'selesai'
            ? 'Monitoring Sasaran Mutu (Status Selesai)'
            : 'Warning Sasaran Mutu ISO';

        $pdf = Pdf::loadView('monitoring.pengawasan-pdf', [
            'rows' => $data['rows'],
            'total' => $data['total'],
            'totalAll' => $data['total_all'],
            'startDate' => $startDate,
            'endDate' => $endDate,
            'label' => $label,
            'user' => $user,
            'type' => $type,
        ]);
        $pdf->setPaper('a4', 'landscape');

        $filename = "pengawasan-{$type}-{$startDate}-{$endDate}.pdf";

        return $pdf->download($filename);
    }

    // ── Download CSV ──────────────────────────────────────────────────────────
    public function downloadCsv(Request $request): Response
    {
        $user = Auth::user();
        $startDate = $request->input('start_date', '2026-01-01');
        $endDate = $request->input('end_date', '2026-12-31');
        $type = $request->input('type', 'warning');

        $data = $this->gatherExportData($user, $startDate, $endDate, $type);

        $headers = [
            'ID Transaksi', 'Durasi Layanan', 'Durasi (Jam)', 'Operator',
            'Judul Konsultasi', 'Tanggal Transaksi', 'Jenis Konsumen',
            'Waktu Delegasi Terakhir', 'Waktu Respon',
        ];

        $lines = [];
        $lines[] = implode(',', array_map(fn ($h) => $this->csvEscape($h), $headers));
        foreach ($data['rows'] as $row) {
            $lines[] = implode(',', [
                $this->csvEscape($row['id_transaksi']),
                $this->csvEscape($row['durasi_layanan']),
                $this->csvEscape((string) $row['durasi_jam']),
                $this->csvEscape($row['operator']),
                $this->csvEscape($row['judul_konsultasi']),
                $this->csvEscape($row['tanggal_transaksi']),
                $this->csvEscape($row['jenis_konsumen']),
                $this->csvEscape($row['waktu_delegasi_terakhir']),
                $this->csvEscape($row['waktu_respon']),
            ]);
        }

        $content = implode("\n", $lines);
        $filename = "pengawasan-{$type}-{$startDate}-{$endDate}.csv";

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // ── Download Excel ────────────────────────────────────────────────────────
    public function downloadExcel(Request $request): BinaryFileResponse
    {
        $user = Auth::user();
        $startDate = $request->input('start_date', '2026-01-01');
        $endDate = $request->input('end_date', '2026-12-31');
        $type = $request->input('type', 'warning');

        $data = $this->gatherExportData($user, $startDate, $endDate, $type);

        $filename = "pengawasan-{$type}-{$startDate}-{$endDate}.xlsx";

        return Excel::download(
            new PengawasanExport($data['rows'], $type, $startDate, $endDate),
            $filename
        );
    }

    // ── Shared export data ────────────────────────────────────────────────────
    private function gatherExportData($user, string $startDate, string $endDate, string $type): array
    {
        $isSelesai = $type === 'selesai';
        $statusOp = $isSelesai ? '=' : '!=';

        $subConditions = ['deleted_at IS NULL', "direction = 'inbound'", "status {$statusOp} 'replied'", 'DATE(timestamp) BETWEEN ? AND ?'];
        $bindings = [$startDate, $endDate];

        if (! $user->isProvinsi()) {
            $subConditions[] = 'wilayah = ?';
            $bindings[] = $user->wilayah;
        }

        $subWhere = 'WHERE '.implode(' AND ', $subConditions);

        $dataSql = "SELECT id, contact_number, contact_name, wilayah,
                    message, timestamp, user_id, direction, status,
                    response_time_seconds, replied_at
            FROM (
                SELECT c.id, c.contact_number, c.contact_name, c.wilayah,
                       c.message, c.timestamp, c.user_id, c.direction, c.status,
                       c.response_time_seconds, c.replied_at,
                       ROW_NUMBER() OVER (PARTITION BY c.contact_number ORDER BY c.timestamp DESC, c.id DESC) as rn
                FROM chats c
                {$subWhere}
            ) ranked
            WHERE rn = 1
            ORDER BY timestamp DESC
            LIMIT 5000";

        $chats = DB::select($dataSql, $bindings);

        $operatorIds = collect($chats)->pluck('user_id')->filter()->unique();
        $operators = User::whereIn('id', $operatorIds)->pluck('nama', 'id');

        $rows = collect($chats)->map(function ($chat) use ($operators, $isSelesai) {
            $chat = $this->decryptChatRow($chat);
            $ts = Carbon::parse($chat->timestamp);

            $durasiLabel = '-';
            $durasiJam = 0;
            if ($isSelesai && $chat->replied_at) {
                $durasi = $ts->diffInSeconds(Carbon::parse($chat->replied_at));
                $durasiLabel = $this->formatDuration($durasi);
                $durasiJam = round($durasi / 3600, 1);
            } elseif (! $isSelesai) {
                $pending = $ts->diffInSeconds(now());
                $durasiLabel = $this->formatDuration($pending);
                $durasiJam = round($pending / 3600, 1);
            }

            return [
                'id_transaksi' => $chat->id,
                'durasi_layanan' => $durasiLabel,
                'durasi_jam' => $durasiJam,
                'operator' => $operators->get($chat->user_id) ?: '-',
                'judul_konsultasi' => $chat->message ? substr($chat->message, 0, 100) : '-',
                'tanggal_transaksi' => $ts->format('Y-m-d H:i:s'),
                'jenis_konsumen' => $chat->contact_name ?: $chat->contact_number,
                'contact_number' => $chat->contact_number,
                'contact_url' => url('/chat').'?contact='.urlencode($chat->contact_number),
                'waktu_delegasi_terakhir' => $chat->replied_at ? Carbon::parse($chat->replied_at)->format('Y-m-d H:i:s') : '-',
                'waktu_respon' => $chat->response_time_seconds ? $this->formatDuration((int) $chat->response_time_seconds) : '-',
            ];
        })->values()->all();

        $totalAll = $this->totalInboundContacts($user, $startDate, $endDate);

        return [
            'rows' => $rows,
            'total' => count($rows),
            'total_all' => $totalAll,
        ];
    }

    /**
     * A2 — kondisi pencarian kolom PII terenkripsi pada query SQL mentah,
     * memakai blind index chat_search_tokens (+ nomor penuh deterministik).
     */
    private function appendSearchCondition(array &$conditions, array &$bindings, string $search): void
    {
        $tokens = ChatSearchIndex::tokensForQuery($search);
        $parts = [];

        if ($tokens !== []) {
            $placeholders = implode(',', array_fill(0, count($tokens), '?'));
            $parts[] = "id IN (SELECT chat_id FROM chat_search_tokens WHERE token IN ({$placeholders}) GROUP BY chat_id HAVING COUNT(DISTINCT token) >= ?)";
            foreach ($tokens as $token) {
                $bindings[] = $token;
            }
            $bindings[] = count($tokens);
        }

        $normalized = PhoneNumber::normalize($search);
        if (PhoneNumber::isValidMobile($normalized)) {
            $parts[] = 'contact_number = ?';
            $bindings[] = DeterministicEncrypted::encryptValue($normalized);
        }

        $conditions[] = $parts === [] ? '1 = 0' : '('.implode(' OR ', $parts).')';
    }

    private function decryptChatRow(object $chat): object
    {
        $chat->contact_number = DeterministicEncrypted::decryptValue($chat->contact_number ?? null);
        $chat->contact_name = EncryptedPii::decryptValue($chat->contact_name ?? null);
        $chat->message = EncryptedPii::decryptValue($chat->message ?? null);

        return $chat;
    }

    private function csvEscape(string $value): string
    {
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")) {
            return '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    private function totalInboundContacts(User $user, string $startDate, string $endDate): int
    {
        return Chat::forUser($user)->inbound()
            ->whereDate('timestamp', '>=', $startDate)->whereDate('timestamp', '<=', $endDate)
            ->distinct()->count('contact_number');
    }
}
