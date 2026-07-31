<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengawasan {{ $label }} {{ $startDate }} s.d {{ $endDate }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1a2340; }
        .header { background: #003087; color: #fff; padding: 16px 20px; }
        .header h1 { font-size: 16px; font-weight: bold; margin-bottom: 3px; }
        .header p  { font-size: 10px; opacity: 0.85; }
        .content   { padding: 16px 20px; }
        .section-title { font-size: 12px; font-weight: bold; color: #003087; border-bottom: 2px solid #003087; padding-bottom: 5px; margin: 12px 0 8px; }
        .info-row { font-size: 10px; margin-bottom: 10px; color: #475569; }
        table.data { width: 100%; border-collapse: collapse; font-size: 8px; margin-top: 6px; }
        table.data th { background: #eef3ff; color: #003087; padding: 5px 6px; text-align: left; font-size: 7.5px; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #eef1f9; word-break: break-word; }
        table.data tr:nth-child(even) td { background: #f8faff; }
        .footer { margin-top: 20px; padding-top: 10px; border-top: 1px solid #e2eaf8; font-size: 9px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Daftar Konsultasi — {{ $label }}</h1>
    <p>Periode: {{ $startDate }} s.d {{ $endDate }} | Dicetak oleh: {{ $user->nama }} ({{ $user->wilayah }}) | {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
</div>

<div class="content">
    @php
        $totalAll = $totalAll ?? 0;
        $total = $total ?? count($rows);
    @endphp

    <div class="info-row">
        Jumlah seluruh transaksi (k) {{ number_format($totalAll) }} dari rentang tgl permintaan {{ $startDate }} dan {{ $endDate }} = {{ number_format($total) }}
    </div>

    <div class="section-title">Daftar Konsultasi — {{ $label }}</div>
    <table class="data">
        <thead>
            <tr>
                <th>ID Transaksi</th>
                <th>Durasi Layanan</th>
                <th>Durasi (Jam)</th>
                <th>Operator</th>
                <th>Judul Konsultasi</th>
                <th>Tanggal Transaksi</th>
                <th>Jenis Konsumen</th>
                <th>Waktu Delegasi Terakhir</th>
                <th>Waktu Respon</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
            <tr>
                <td style="font-family: monospace;">{{ substr($row['id_transaksi'], 0, 8) }}...</td>
                <td>{{ $row['durasi_layanan'] }}</td>
                <td style="text-align: right;">{{ $row['durasi_jam'] }}</td>
                <td>{{ $row['operator'] }}</td>
                <td>{{ $row['judul_konsultasi'] }}</td>
                <td>{{ $row['tanggal_transaksi'] }}</td>
                <td>{{ $row['jenis_konsumen'] }}</td>
                <td>{{ $row['waktu_delegasi_terakhir'] }}</td>
                <td>{{ $row['waktu_respon'] }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="9" style="text-align: center; padding: 20px; color: #94a3b8;">Tidak ada data untuk periode ini</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="footer">
    Laporan ini digenerate otomatis oleh Sistem Cortex PST — {{ now()->translatedFormat('d F Y H:i') }} WIB
</div>

</body>
</html>
