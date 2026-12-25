<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Monitoring PST {{ $period }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1a2340; }
        .header { background: #003087; color: #fff; padding: 20px 24px; }
        .header h1 { font-size: 18px; font-weight: bold; margin-bottom: 4px; }
        .header p  { font-size: 11px; opacity: 0.85; }
        .content   { padding: 20px 24px; }
        .section-title { font-size: 13px; font-weight: bold; color: #003087; border-bottom: 2px solid #003087; padding-bottom: 6px; margin: 16px 0 10px; }
        .stats-grid { width: 100%; margin-bottom: 16px; }
        .stats-grid td { width: 25%; padding: 4px; vertical-align: top; }
        .stat-box  { background: #f0f4fb; border: 1px solid #dce8fb; border-radius: 8px; padding: 10px; text-align: center; }
        .stat-num  { font-size: 18px; font-weight: bold; color: #003087; }
        .stat-lbl  { font-size: 9px; color: #64748b; margin-top: 3px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 9px; margin-top: 8px; table-layout: fixed; }
        table.data th { background: #eef3ff; color: #003087; padding: 6px 7px; text-align: left; }
        table.data td { padding: 5px 7px; border-bottom: 1px solid #eef1f9; word-break: break-word; overflow-wrap: break-word; }
        table.data tr:nth-child(even) td { background: #f8faff; }
        .badge-ok { color: #15803d; font-weight: bold; }
        .badge-off { color: #dc2626; font-weight: bold; }
        .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2eaf8; font-size: 10px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Laporan Monitoring Operasional PST</h1>
    <p>Periode: {{ $period }} | Dicetak oleh: {{ $user->nama }} ({{ $user->wilayah }}) | {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
</div>

<div class="content">

    @php
        $sections = $sections ?? ['summary', 'units', 'top_contacts', 'recent_logins', 'busiest_wilayah'];
        $ov = $overview ?? [];
    @endphp

    @if(in_array('summary', $sections, true))
    <div class="section-title">Ringkasan Operasional</div>
    <table class="stats-grid">
        <tr>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['chats_period'] ?? 0) }}</div><div class="stat-lbl">Pesan Masuk (periode)</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['unique_contacts'] ?? 0) }}</div><div class="stat-lbl">Kontak Unik</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['chats_today'] ?? 0) }}</div><div class="stat-lbl">Pesan Hari Ini</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['active_users'] ?? 0) }}</div><div class="stat-lbl">User Aktif</div></div></td>
        </tr>
        <tr>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['wa_connected'] ?? 0) }}</div><div class="stat-lbl">WA Terhubung</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['wa_disconnected'] ?? 0) }}</div><div class="stat-lbl">WA Terputus</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($ov['pending_reply'] ?? 0) }}</div><div class="stat-lbl">Belum Dibalas</div></div></td>
            <td></td>
        </tr>
    </table>
    @endif

    @if(in_array('top_messages', $sections, true) && count($topMessages) > 0)
    <div class="section-title">Riwayat Pesan</div>
    <table class="data">
        <thead>
            <tr>
                <th>Nomor WA</th>
                <th>Wilayah</th>
                <th>Pertanyaan</th>
                <th>Jawaban</th>
            </tr>
        </thead>
        <tbody>
        @foreach($topMessages as $i => $m)
            <tr>
                <td style="font-family:monospace;">{{ $m['contact_number'] }}</td>
                <td>{{ $m['wilayah'] ?: 'Tidak Diketahui' }}</td>
                <td style="font-style:italic;">"{{ $m['message'] }}"</td>
                <td>{{ $m['answer'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if(($recommendations ?? collect())->count() > 0)
    <div class="section-title">Rekomendasi Tindakan</div>
    <table class="data">
        <thead><tr><th>Prioritas</th><th>Rekomendasi</th><th>Detail</th></tr></thead>
        <tbody>
        @foreach($recommendations as $r)
            <tr><td>{{ strtoupper($r['level']) }}</td><td><strong>{{ $r['title'] }}</strong></td><td>{{ $r['detail'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if(in_array('response_time', $sections, true))
    <div class="section-title">Monitoring Waktu Respon</div>
    <table class="stats-grid">
        <tr>
            <td><div class="stat-box"><div class="stat-num">{{ $responseTime['average_minutes'] }} m</div><div class="stat-lbl">Rata-rata</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ $responseTime['fastest_minutes'] }} m</div><div class="stat-lbl">Tercepat</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ $responseTime['slowest_minutes'] }} m</div><div class="stat-lbl">Terlama</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($responseTime['total_measured']) }}</div><div class="stat-lbl">Total Terukur</div></div></td>
        </tr>
    </table>
    @endif

    @if(in_array('sla_distribution', $sections, true))
    <div class="section-title">Distribusi SLA</div>
    <table class="data">
        <thead>
            <tr>
                <th>Kategori Waktu</th>
                <th>Jumlah Pesan</th>
                <th>Persentase</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>&lt; 1 Menit</td>
                <td>{{ $slaDistribution['under_1min']['count'] }}</td>
                <td>{{ $slaDistribution['under_1min']['percentage'] }}%</td>
            </tr>
            <tr>
                <td>1 - 5 Menit</td>
                <td>{{ $slaDistribution['between_1_5min']['count'] }}</td>
                <td>{{ $slaDistribution['between_1_5min']['percentage'] }}%</td>
            </tr>
            <tr>
                <td>&gt; 5 Menit</td>
                <td>{{ $slaDistribution['over_5min']['count'] }}</td>
                <td>{{ $slaDistribution['over_5min']['percentage'] }}%</td>
            </tr>
        </tbody>
    </table>
    @endif

    @if(in_array('busiest_wilayah', $sections, true) && $busiestWilayah->count() > 0)
    <div class="section-title">Wilayah Tersibuk</div>
    <table class="data">
        <thead><tr><th width="24">No</th><th>Wilayah</th><th width="80">Pesan</th></tr></thead>
        <tbody>
        @foreach($busiestWilayah as $i => $w)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $w['wilayah'] }}</td>
                <td style="text-align:center;font-weight:bold;">{{ $w['total'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if(in_array('units', $sections, true) && $units->count() > 0)
    <div class="section-title">Detail per User / Unit</div>
    <table class="data">
        <thead>
            <tr>
                <th>Wilayah / Petugas</th>
                <th>WA</th>
                <th width="45">Periode</th>
                <th width="40">Hari ini</th>
                <th width="45">Kontak</th>
                <th width="40">Unread</th>
                <th>Login Terakhir</th>
            </tr>
        </thead>
        <tbody>
        @foreach($units as $u)
            <tr>
                <td>
                    <strong>{{ $u['wilayah'] }}</strong><br>
                    {{ $u['nama'] }}<br>
                    <span style="color:#64748b;">{{ str_replace('_', ' ', $u['role']) }}</span>
                </td>
                <td class="{{ !empty($u['wa_connected']) ? 'badge-ok' : 'badge-off' }}">
                    {{ !empty($u['wa_connected']) ? 'Online' : 'Offline' }}<br>
                    <span style="font-family:monospace;font-size:8px;">{{ $u['wa_number'] ?? '—' }}</span>
                </td>
                <td style="text-align:center;">{{ $u['messages_period'] }}</td>
                <td style="text-align:center;">{{ $u['messages_today'] }}</td>
                <td style="text-align:center;">{{ $u['unique_contacts'] }}</td>
                <td style="text-align:center;">{{ $u['unread'] }}</td>
                <td>{{ $u['last_login'] ? \Carbon\Carbon::parse($u['last_login'])->format('d/m/Y H:i') : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if(in_array('top_contacts', $sections, true) && $topContacts->count() > 0)
    <div class="section-title">Kontak Paling Aktif</div>
    <table class="data">
        <thead><tr><th width="24">No</th><th>Nama</th><th>Nomor</th><th width="60">Pesan</th></tr></thead>
        <tbody>
        @foreach($topContacts as $i => $c)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $c['contact_name'] ?: '—' }}</td>
                <td style="font-family:monospace;">{{ $c['contact_number'] }}</td>
                <td style="text-align:center;font-weight:bold;">{{ $c['message_count'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if(in_array('recent_logins', $sections, true) && $recentLogins->count() > 0)
    <div class="section-title">Riwayat Login Terbaru</div>
    <table class="data">
        <thead><tr><th>Waktu</th><th>User</th><th>Wilayah</th><th>IP</th></tr></thead>
        <tbody>
        @foreach($recentLogins as $log)
            <tr>
                <td>{{ $log['created_at']?->format('d/m/Y H:i') }}</td>
                <td>{{ $log['nama'] }} ({{ $log['username'] }})</td>
                <td>{{ $log['wilayah'] }}</td>
                <td style="font-family:monospace;">{{ $log['ip_address'] ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    <div class="footer">
        Cortex PST — BPS Provinsi Kepulauan Bangka Belitung | © 2026
    </div>
</div>

</body>
</html>
