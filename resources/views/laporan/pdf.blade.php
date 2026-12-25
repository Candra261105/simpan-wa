<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan PST {{ $period }}</title>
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
        .stat-box  { background: #f0f4fb; border: 1px solid #dce8fb; border-radius: 8px; padding: 12px; text-align: center; }
        .stat-num  { font-size: 20px; font-weight: bold; color: #003087; }
        .stat-lbl  { font-size: 10px; color: #64748b; margin-top: 3px; }
        table.data { width: 100%; border-collapse: collapse; font-size: 10px; margin-top: 8px; }
        table.data th { background: #eef3ff; color: #003087; padding: 7px 8px; text-align: left; }
        table.data td { padding: 6px 8px; border-bottom: 1px solid #eef1f9; }
        table.data tr:nth-child(even) td { background: #f8faff; }
        .sentiment-row { width: 100%; margin-bottom: 12px; }
        .sentiment-row td { width: 33%; padding: 4px; }
        .sent-box { padding: 10px; border-radius: 8px; text-align: center; }
        .sent-num { font-size: 18px; font-weight: bold; }
        .bar-row { margin-bottom: 6px; }
        .bar-label { font-size: 10px; margin-bottom: 2px; }
        .bar-track { background: #e2eaf8; height: 10px; border-radius: 4px; overflow: hidden; }
        .bar-fill { background: #003087; height: 10px; }
        .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2eaf8; font-size: 10px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Laporan Layanan PST BPS</h1>
    <p>Periode: {{ $period }} | Wilayah: {{ $user->wilayah }} | Dicetak: {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
</div>

<div class="content">

    @php
        $sections = $sections ?? ['summary', 'sentiment', 'contacts', 'volume'];
        $totalMsg = (int) ($summary['total_messages'] ?? $summary->total_messages ?? 0);
        $autoRep = (int) ($summary['auto_replied'] ?? $summary->auto_replied ?? 0);
    @endphp

    @if(in_array('summary', $sections, true))
    <div class="section-title">Ringkasan Statistik</div>
    <table class="stats-grid">
        <tr>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($totalMsg) }}</div><div class="stat-lbl">Pesan Masuk</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($summary['total_contacts'] ?? 0) }}</div><div class="stat-lbl">Kontak Unik</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($autoRep) }}</div><div class="stat-lbl">Auto Reply</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ $totalMsg > 0 ? round($autoRep / $totalMsg * 100) : 0 }}%</div><div class="stat-lbl">Tingkat Auto Reply</div></div></td>
        </tr>
    </table>
    @endif

    @if(in_array('sentiment', $sections, true))
    <div class="section-title">Distribusi Sentimen</div>
    <table class="sentiment-row">
        <tr>
            <td><div class="sent-box" style="background:#dcfce7;"><div class="sent-num" style="color:#15803d;">{{ number_format($summary['positif'] ?? 0) }}</div><div style="font-size:10px;">Positif</div></div></td>
            <td><div class="sent-box" style="background:#f1f5f9;"><div class="sent-num" style="color:#475569;">{{ number_format($summary['netral'] ?? 0) }}</div><div style="font-size:10px;">Netral</div></div></td>
            <td><div class="sent-box" style="background:#fee2e2;"><div class="sent-num" style="color:#dc2626;">{{ number_format($summary['negatif'] ?? 0) }}</div><div style="font-size:10px;">Negatif</div></div></td>
        </tr>
    </table>
    @endif

    @if(in_array('volume', $sections, true) && !empty($series))
    <div class="section-title">Volume Pesan</div>
    @php $maxVol = max(1, max(array_column($series, 'count'))); @endphp
    @foreach($series as $row)
        <div class="bar-row">
            <div class="bar-label">{{ $row['period'] }} — {{ $row['count'] }} pesan</div>
            <div class="bar-track"><div class="bar-fill" style="width: {{ round($row['count'] / $maxVol * 100) }}%;"></div></div>
        </div>
    @endforeach
    @endif

    @if(in_array('contacts', $sections, true) && $topContacts->count() > 0)
    <div class="section-title">Top Kontak</div>
    <table class="data">
        <thead><tr><th width="24">No</th><th>Nama</th><th>Nomor</th><th width="60">Pesan</th></tr></thead>
        <tbody>
        @foreach($topContacts as $i => $c)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $c->contact_name ?: '—' }}</td>
                <td style="font-family:monospace;">{{ $c->contact_number }}</td>
                <td style="text-align:center;font-weight:bold;">{{ $c->count }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if($messageRows->count() > 0)
    <div class="section-title">Daftar Pesan Masuk ({{ $messageRows->count() }})</div>
    <table class="data">
        <thead><tr><th>Waktu</th><th>Kontak</th><th>Pesan</th><th>Sentimen</th></tr></thead>
        <tbody>
        @foreach($messageRows as $m)
            <tr>
                <td>{{ $m->timestamp?->format('d/m/Y H:i') }}</td>
                <td>{{ $m->contact_name ?: $m->contact_number }}</td>
                <td>{{ \Illuminate\Support\Str::limit($m->message, 80) }}</td>
                <td>{{ $m->sentiment }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    @if($contactRows->count() > 0)
    <div class="section-title">Daftar Kontak ({{ $contactRows->count() }})</div>
    <table class="data">
        <thead><tr><th>Nama</th><th>Nomor</th><th width="60">Pesan</th><th>Terakhir</th></tr></thead>
        <tbody>
        @foreach($contactRows as $c)
            <tr>
                <td>{{ $c->contact_name ?: '—' }}</td>
                <td style="font-family:monospace;">{{ $c->contact_number }}</td>
                <td style="text-align:center;">{{ $c->count }}</td>
                <td>{{ \Carbon\Carbon::parse($c->last_at)->format('d/m/Y H:i') }}</td>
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
