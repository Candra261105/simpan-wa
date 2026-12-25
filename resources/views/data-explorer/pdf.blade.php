<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Explorer PST {{ $period }}</title>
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
        table.data { width: 100%; border-collapse: collapse; font-size: 9px; margin-top: 8px; }
        table.data th { background: #eef3ff; color: #003087; padding: 6px 7px; text-align: left; }
        table.data td { padding: 5px 7px; border-bottom: 1px solid #eef1f9; }
        table.data tr:nth-child(even) td { background: #f8faff; }
        .footer { margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2eaf8; font-size: 10px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Laporan Data Explorer</h1>
    <p>Periode: {{ $period }} | Dicetak oleh: {{ $user->nama }} ({{ $user->wilayah }}) | {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
</div>

<div class="content">

    {{-- Big Numbers --}}
    <div class="section-title">Ringkasan Data</div>
    <table class="stats-grid">
        <tr>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($total_chats) }}</div><div class="stat-lbl">Total Chat</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($intents->sum()) }}</div><div class="stat-lbl">Dengan Intent</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($urgencies->sum()) }}</div><div class="stat-lbl">Dengan Urgensi</div></div></td>
            <td><div class="stat-box"><div class="stat-num">{{ number_format($sentiments->sum()) }}</div><div class="stat-lbl">Dengan Sentimen</div></div></td>
        </tr>
    </table>

    {{-- Per Intent --}}
    @if($intents->count() > 0)
    <div class="section-title">Distribusi Intent</div>
    <table class="data">
        <thead><tr><th>Intent</th><th width="80">Jumlah</th></tr></thead>
        <tbody>
        @foreach($intents as $intent => $count)
            @if($intent !== 'lainnya')
            <tr>
                <td>{{ str_replace('_', ' ', $intent) }}</td>
                <td style="text-align:center;font-weight:bold;">{{ number_format($count) }}</td>
            </tr>
            @endif
        @endforeach
        </tbody>
    </table>
    @endif

    {{-- Per Sentimen --}}
    @if($sentiments->count() > 0)
    <div class="section-title">Distribusi Sentimen</div>
    <table class="data">
        <thead><tr><th>Sentimen</th><th width="80">Jumlah</th></tr></thead>
        <tbody>
        @foreach($sentiments as $sentiment => $count)
            <tr>
                <td>{{ ucfirst($sentiment) }}</td>
                <td style="text-align:center;font-weight:bold;">{{ number_format($count) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    {{-- Per Urgensi --}}
    @if($urgencies->count() > 0)
    <div class="section-title">Distribusi Urgensi</div>
    <table class="data">
        <thead><tr><th>Urgensi</th><th width="80">Jumlah</th></tr></thead>
        <tbody>
        @foreach($urgencies as $urg => $count)
            <tr>
                <td>{{ ucfirst($urg) }}</td>
                <td style="text-align:center;font-weight:bold;">{{ number_format($count) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    {{-- Per Wilayah --}}
    @if($by_wilayah->count() > 0)
    <div class="section-title">Distribusi per Wilayah</div>
    <table class="data">
        <thead><tr><th>Wilayah</th><th width="80">Jumlah Chat</th></tr></thead>
        <tbody>
        @foreach($by_wilayah as $wilayah => $count)
            <tr>
                <td>{{ $wilayah }}</td>
                <td style="text-align:center;font-weight:bold;">{{ number_format($count) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif

    {{-- Top Tags per Intent --}}
    @if($top_tags_by_intent->count() > 0)
    <div class="section-title">Topik Terpopuler per Intent</div>
    @php
        $grouped = $top_tags_by_intent->groupBy('intent_category');
    @endphp
    @foreach($grouped as $intent => $rows)
        @if($intent !== 'lainnya')
        <div style="margin-bottom: 8px;">
            <h4 style="font-size: 10px; font-weight: bold; color: #003087; margin: 8px 0 4px;">{{ str_replace('_', ' ', $intent) }}</h4>
            <div style="font-size: 9px;">
                @foreach($rows as $r)
                    <span style="display: inline-block; margin: 1px 2px; padding: 1px 6px; background: #f0f4fb; border: 1px solid #dce8fb; border-radius: 10px; font-size: 9px;">
                        {{ $r->tag_value }} <strong>({{ $r->count }})</strong>
                    </span>
                @endforeach
            </div>
        </div>
        @endif
    @endforeach
    @endif

    <div class="footer">
        Cortex PST — BPS Provinsi Kepulauan Bangka Belitung | © 2026
    </div>
</div>

</body>
</html>
