<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PengawasanController extends Controller
{
    private const SERVICE_START = 8;
    private const SERVICE_END = 17;

    private const PENDING_RANGES = [
        '1'    => [1, 2],
        '2'    => [2, 3],
        '3'    => [3, 4],
        '4'    => [4, 5],
        '5'    => [5, 6],
        'more' => [6, null],
    ];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'start_date'     => 'nullable|date',
            'end_date'       => 'nullable|date|after_or_equal:start_date',
            'search'         => 'nullable|string|max:100',
            'wilayah'        => 'nullable|string|max:100',
            'pending_filter' => 'nullable|string|in:' . implode(',', array_keys(self::PENDING_RANGES)),
            'page'           => 'nullable|integer|min:1',
            'per_page'       => 'nullable|integer|min:10|max:200',
        ]);

        $user = Auth::user();
        $startDate = $request->input('start_date', now()->subDays(30)->format('Y-m-d'));
        $endDate   = $request->input('end_date', now()->format('Y-m-d'));
        $search    = $request->input('search', '');
        $wilayah   = $request->input('wilayah', '');
        $pending   = $request->input('pending_filter', '');
        $perPage   = (int) $request->input('per_page', 50);
        $page      = max(1, (int) $request->input('page', 1));

        $conditions = ["DATE(timestamp) BETWEEN ? AND ?"];
        $bindings = [$startDate, $endDate];

        if ($search) {
            $conditions[] = "(contact_number LIKE ? OR contact_name LIKE ? OR message LIKE ?)";
            $s = "%{$search}%";
            $bindings[] = $s;
            $bindings[] = $s;
            $bindings[] = $s;
        }

        if ($wilayah) {
            $conditions[] = "wilayah = ?";
            $bindings[] = $wilayah;
        } elseif (!$user->isProvinsi()) {
            $conditions[] = "wilayah = ?";
            $bindings[] = $user->wilayah;
        }

        if ($pending && isset(self::PENDING_RANGES[$pending])) {
            [$minDays, $maxDays] = self::PENDING_RANGES[$pending];
            $conditions[] = "direction = 'inbound'";
            $conditions[] = "status != 'replied'";
            $conditions[] = "timestamp <= DATE_SUB(NOW(), INTERVAL ? DAY)";
            $bindings[] = $minDays;
            if ($maxDays !== null) {
                $conditions[] = "timestamp > DATE_SUB(NOW(), INTERVAL ? DAY)";
                $bindings[] = $maxDays;
            }
        }

        $whereSql = 'WHERE ' . implode(' AND ', $conditions);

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
                SELECT contact_number, MAX(timestamp) as max_ts
                FROM chats {$whereSql}
                GROUP BY contact_number
            ) latest ON c.contact_number = latest.contact_number AND c.timestamp = latest.max_ts
            ORDER BY c.timestamp DESC
            LIMIT ? OFFSET ?";

        $dataBindings = array_merge($bindings, [$perPage, $offset]);
        $chats = DB::select($dataSql, $dataBindings);

        $operatorIds = collect($chats)->pluck('user_id')->filter()->unique();
        $operators = User::whereIn('id', $operatorIds)->pluck('nama', 'id');

        $results = collect($chats)->map(function ($chat) use ($operators) {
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
                'id'             => $chat->id,
                'contact_number' => $chat->contact_number,
                'contact_name'   => $chat->contact_name ?: '-',
                'message'        => $chat->message,
                'timestamp'      => $ts->format('Y-m-d H:i:s'),
                'hari'           => $this->dayName($dayOfWeek),
                'jam'            => sprintf('%02d:00', $hour),
                'direction'      => $chat->direction,
                'status'         => $chat->status,
                'operator'       => $operators->get($chat->user_id) ?: '-',
                'durasi_label'   => $durasiLabel,
                'durasi_jam'     => $durasiJam,
                'is_off_hours'   => $isOffHours,
                'is_weekend'     => $isWeekend,
                'is_after_hours' => $isAfterHours,
            ];
        });

        $offHoursCount = $results->filter(fn($r) => $r['is_off_hours'])->count();
        $pendingCount = $results->filter(fn($r) => $r['durasi_jam'] > 0)->count();

        return response()->json([
            'success' => true,
            'data'    => $results->values(),
            'meta'    => [
                'current_page' => $page,
                'last_page'    => $lastPage,
                'per_page'     => $perPage,
                'total'        => $total,
                'summary'      => [
                    'total'           => $total,
                    'off_hours_count' => $offHoursCount,
                    'pending_count'   => $pendingCount,
                    'start_date'      => $startDate,
                    'end_date'        => $endDate,
                ],
            ],
        ]);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) return '0 jam';
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $mins = floor(($seconds % 3600) / 60);
        $parts = [];
        if ($days > 0) $parts[] = "{$days} hari";
        if ($hours > 0 || $days > 0) $parts[] = "{$hours} jam";
        if ($mins > 0 && $days == 0 && $hours == 0) $parts[] = "{$mins} menit";
        return implode(' ', $parts);
    }

    private function dayName(int $dayOfWeek): string
    {
        return match ($dayOfWeek) {
            Carbon::SUNDAY    => 'Minggu',
            Carbon::MONDAY    => 'Senin',
            Carbon::TUESDAY   => 'Selasa',
            Carbon::WEDNESDAY => 'Rabu',
            Carbon::THURSDAY  => 'Kamis',
            Carbon::FRIDAY    => 'Jumat',
            Carbon::SATURDAY  => 'Sabtu',
            default           => '-',
        };
    }
}
