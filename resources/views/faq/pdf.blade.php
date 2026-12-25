<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Analisis PST {{ $period }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1a2340; line-height: 1.5; }
        .header { background: #003087; color: #fff; padding: 25px 30px; }
        .header h1 { font-size: 20px; font-weight: bold; margin-bottom: 5px; }
        .header p  { font-size: 11px; opacity: 0.9; }
        .content   { padding: 25px 30px; }
        .section-title { font-size: 14px; font-weight: bold; color: #003087; border-bottom: 2px solid #003087; padding-bottom: 8px; margin: 25px 0 15px; text-transform: uppercase; }
        
        .stat-grid { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .stat-box { border: 1px solid #e2e8f0; padding: 15px; text-align: center; }
        .stat-num { font-size: 18px; font-weight: bold; color: #003087; }
        .stat-label { font-size: 10px; color: #64748b; }

        .sentiment-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .sentiment-table th { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px; text-align: left; font-size: 10px; }
        .sentiment-table td { border: 1px solid #e2e8f0; padding: 10px; font-size: 10px; }
        .bg-positif { color: #16a34a; font-weight: bold; }
        .bg-netral { color: #64748b; font-weight: bold; }
        .bg-negatif { color: #dc2626; font-weight: bold; }

        .faq-item { margin-bottom: 25px; border-left: 3px solid #003087; padding-left: 15px; }
        .faq-question { font-size: 12px; font-weight: bold; color: #000000; margin-bottom: 5px; }
        .faq-meta { font-size: 9px; color: #334155; margin-bottom: 8px; font-style: italic; }
        .faq-answer { background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0; font-size: 10px; color: #000000; overflow: hidden; }
        .faq-variations { margin-top: 8px; font-size: 9px; color: #64748b; }
        .faq-variations li { margin-bottom: 2px; }

        .cluster-box { background: #f1f5f9; border-radius: 8px; padding: 15px; margin-bottom: 15px; }
        .cluster-header { font-weight: bold; font-size: 12px; color: #0f172a; margin-bottom: 10px; border-bottom: 1px solid #cbd5e1; padding-bottom: 5px; }
        .cluster-samples { list-style: none; padding-left: 0; }
        .cluster-samples li { padding: 4px 0; border-bottom: 1px dashed #e2e8f0; font-size: 10px; overflow: hidden; }
        .cluster-samples li:last-child { border-bottom: none; }

        .footer { margin-top: 40px; padding-top: 15px; border-top: 1px solid #e2eaf8; font-size: 10px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>

<div class="header">
    <h1>Sistem Informasi Cortex PST</h1>
    <p>Laporan Analisis Sentimen & Topik Percakapan (PST)</p>
    <p>Periode: {{ $period }} | Wilayah: {{ $wilayah_filter ?: ($user->wilayah ?? 'Provinsi Babel') }} | Dicetak: {{ $exportDate }}</p>
</div>

<div class="content">

    @if(in_array('sentiment', $sections) && isset($sentiment))
        <div class="section-title">📊 Analisis Sentimen</div>
        <table class="sentiment-table">
            <thead>
                <tr>
                    <th>Kategori Sentimen</th>
                    <th>Jumlah Pesan</th>
                    <th>Persentase</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $totalSent = array_sum($sentiment);
                @endphp
                <tr>
                    <td class="bg-positif">Positif</td>
                    <td>{{ $sentiment['positif'] ?? 0 }}</td>
                    <td>{{ $totalSent > 0 ? round((($sentiment['positif'] ?? 0) / $totalSent) * 100, 1) : 0 }}%</td>
                </tr>
                <tr>
                    <td class="bg-netral">Netral</td>
                    <td>{{ $sentiment['netral'] ?? 0 }}</td>
                    <td>{{ $totalSent > 0 ? round((($sentiment['netral'] ?? 0) / $totalSent) * 100, 1) : 0 }}%</td>
                </tr>
                <tr>
                    <td class="bg-negatif">Negatif</td>
                    <td>{{ $sentiment['negatif'] ?? 0 }}</td>
                    <td>{{ $totalSent > 0 ? round((($sentiment['negatif'] ?? 0) / $totalSent) * 100, 1) : 0 }}%</td>
                </tr>
                <tr style="background: #f1f5f9; font-weight: bold;">
                    <td>Total</td>
                    <td>{{ $totalSent }}</td>
                    <td>100%</td>
                </tr>
            </tbody>
        </table>
    @endif

    @if(in_array('faq', $sections) && isset($items) && $items->count() > 0)
        <div class="section-title">🔁 Pertanyaan Berulang</div>
        @foreach($items as $idx => $item)
            <div class="faq-item">
                <div class="faq-question">#{{ $idx + 1 }}. {{ Str::limit($item['question'], 200) }}</div>
                <div class="faq-meta">
                    Kategori: {{ $item['category'] ?? 'Umum' }} | 
                    Frekuensi: {{ $item['frequency'] ?? 0 }}x | 
                    Sumber: {{ ucfirst($item['source'] ?? 'database') }}
                </div>
                <div class="faq-answer">
                    <strong>Jawaban:</strong><br>
                    {!! nl2br(e(Str::limit($item['answer'] ?? '—', 300))) !!}
                </div>
                @if(!empty($item['samples']))
                    <div class="faq-variations">
                        <strong>Variasi Pertanyaan ({{ count($item['samples']) }}):</strong>
                        <ul style="padding-left: 15px; margin-top: 5px;">
                            @foreach(array_slice($item['samples'], 0, 10) as $s)
                                <li>• {{ Str::limit($s, 200) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endforeach
    @endif

    @if(in_array('clusters', $sections) && isset($clusters) && $clusters->count() > 0)
        <div class="section-title">🤖 Cluster Topik FAQ (AI Agent)</div>
        @foreach($clusters as $cluster)
            <div class="cluster-box">
                <div class="cluster-header">
                    {{ $cluster->question_cluster }} 
                    <span style="font-weight: normal; color: #64748b; font-size: 10px;">({{ $cluster->frequency }} kejadian)</span>
                </div>
                @if(!empty($cluster->sample_questions))
                    <ul class="cluster-samples">
                        @foreach($cluster->sample_questions as $sample)
                            <li>• {{ Str::limit($sample, 200) }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    @endif

    <div class="footer">
        BPS Provinsi Kepulauan Bangka Belitung | Cortex PST | © 2026
    </div>
</div>

</body>
</html>
