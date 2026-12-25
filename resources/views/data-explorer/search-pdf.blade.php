<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Explorer - Hasil Pencarian</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1a2340; }
        .header { background: #003087; color: #fff; padding: 16px 20px; }
        .header h1 { font-size: 16px; font-weight: bold; margin-bottom: 4px; }
        .header p  { font-size: 10px; opacity: 0.85; }
        .content   { padding: 16px 20px; }
        .section-title { font-size: 12px; font-weight: bold; color: #003087; border-bottom: 2px solid #003087; padding-bottom: 5px; margin: 12px 0 8px; }
        .filter-bar { background: #f0f4fb; border: 1px solid #dce8fb; border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 9px; }
        .filter-bar strong { color: #003087; }
        table.data { width: 100%; border-collapse: collapse; font-size: 8px; margin-top: 6px; }
        table.data th { background: #eef3ff; color: #003087; padding: 5px 6px; text-align: left; font-size: 8px; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #eef1f9; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f8faff; }
        .badge { display: inline-block; padding: 1px 5px; border-radius: 3px; font-size: 7px; font-weight: bold; }
        .badge-positif { background: #dcfce7; color: #15803d; }
        .badge-netral  { background: #f1f5f9; color: #475569; }
        .badge-negatif { background: #fee2e2; color: #dc2626; }
        .badge-tinggi  { background: #fef2f2; color: #b91c1c; }
        .badge-sedang  { background: #fffbeb; color: #b45309; }
        .badge-rendah  { background: #f0fdf4; color: #166534; }
        .footer { margin-top: 16px; padding-top: 10px; border-top: 1px solid #e2eaf8; font-size: 9px; color: #94a3b8; text-align: center; }
        .msg-cell { max-width: 250px; word-wrap: break-word; }
    </style>
</head>
<body>

<div class="header">
    <h1>Data Explorer — Hasil Pencarian</h1>
    <p>Dicetak oleh: {{ $user->nama }} ({{ $user->wilayah }}) | {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
</div>

<div class="content">

    @if(!empty($filterLabels))
    <div class="section-title">Filter yang Digunakan</div>
    <div class="filter-bar">
        @foreach($filterLabels as $label => $value)
            <strong>{{ $label }}:</strong> {{ $value }}&nbsp;&nbsp;
        @endforeach
    </div>
    @endif

    <div class="section-title">Hasil Pencarian ({{ $total }} data)</div>

    @if($chats->count() > 0)
    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Kontak</th>
                <th>Pesan</th>
                <th>Intent</th>
                <th>Sentimen</th>
                <th>Urgensi</th>
                <th>Wilayah</th>
                <th>Waktu</th>
            </tr>
        </thead>
        <tbody>
        @foreach($chats as $i => $c)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td style="font-family:monospace;white-space:nowrap;">
                    {{ $c->contact_number }}<br>
                    <span style="font-size:7px;color:#64748b;">{{ $c->contact_name ?: '—' }}</span>
                </td>
                <td class="msg-cell">{{ Str::limit($c->transcription ?? $c->message, 120) }}</td>
                <td style="white-space:nowrap;">{{ $c->intent_category ? str_replace('_', ' ', $c->intent_category) : '—' }}</td>
                <td>
                    @if($c->sentiment)
                        <span class="badge badge-{{ $c->sentiment }}">{{ $c->sentiment }}</span>
                    @else
                        —
                    @endif
                </td>
                <td>
                    @if($c->urgency_level)
                        <span class="badge badge-{{ $c->urgency_level }}">{{ $c->urgency_level }}</span>
                    @else
                        —
                    @endif
                </td>
                <td style="white-space:nowrap;">{{ $c->wilayah ?: '—' }}</td>
                <td style="white-space:nowrap;font-size:7px;">{{ $c->timestamp ? \Carbon\Carbon::parse($c->timestamp)->format('d/m/Y H:i') : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @else
        <p style="color:#94a3b8;text-align:center;padding:24px;">Tidak ada data yang ditemukan</p>
    @endif

    <div class="footer">
        Cortex PST — BPS Provinsi Kepulauan Bangka Belitung | © 2026
    </div>
</div>

</body>
</html>
