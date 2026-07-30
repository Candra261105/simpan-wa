<?php

/**
 * CREATE SAMPLE KNOWLEDGE BASE DATA
 * Run: php create-sample-knowledge.php
 */

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "\n===========================================\n";
echo "CREATE SAMPLE KNOWLEDGE BASE\n";
echo "===========================================\n\n";

$samples = [
    [
        'question' => 'Bagaimana cara mengakses data inflasi terbaru?',
        'answer' => 'Data inflasi terbaru dapat diakses melalui website BPS di babel.bps.go.id pada menu Statistik > Inflasi. Data diperbarui setiap bulan dan tersedia dalam format tabel dan grafik. Anda juga dapat mengunduh publikasi Berita Resmi Statistik (BRS) Inflasi setiap bulannya.',
        'category' => 'Data Inflasi',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['inflasi', 'harga', 'IHK', 'data']]),
    ],
    [
        'question' => 'Bagaimana cara mendaftar sensus online?',
        'answer' => 'Untuk pendaftaran sensus online, Anda dapat mengunjungi website sensus.bps.go.id. Pilih menu Daftar, lalu isi formulir dengan data yang diminta seperti NIK, nama, alamat, dan data keluarga. Setelah mendaftar, Anda akan mendapat email konfirmasi. Jika ada kendala, hubungi petugas BPS wilayah Anda.',
        'category' => 'Sensus Penduduk',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['sensus', 'pendaftaran', 'online', 'daftar']]),
    ],
    [
        'question' => 'Dimana bisa mengunduh publikasi statistik BPS?',
        'answer' => 'Publikasi statistik BPS dapat diunduh secara gratis di babel.bps.go.id pada menu Publikasi. Tersedia berbagai publikasi seperti Babel Dalam Angka, Statistik Daerah, Indikator Ekonomi, dan publikasi tematik lainnya dalam format PDF. Semua publikasi dapat diakses tanpa perlu registrasi.',
        'category' => 'Publikasi',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['publikasi', 'unduh', 'download', 'statistik', 'buku']]),
    ],
    [
        'question' => 'Apa itu PDRB dan bagaimana cara mengaksesnya?',
        'answer' => 'PDRB (Produk Domestik Regional Bruto) adalah nilai tambah bruto yang dihasilkan oleh seluruh unit usaha di suatu wilayah. Data PDRB Bangka Belitung tersedia di website babel.bps.go.id menu Statistik > Ekonomi > PDRB. Tersedia data PDRB menurut lapangan usaha dan pengeluaran, baik atas dasar harga berlaku maupun harga konstan.',
        'category' => 'PDRB',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['PDRB', 'ekonomi', 'pertumbuhan', 'regional']]),
    ],
    [
        'question' => 'Bagaimana cara mengajukan permintaan data khusus?',
        'answer' => 'Untuk mengajukan permintaan data khusus, Anda dapat datang langsung ke kantor BPS Provinsi Kepulauan Bangka Belitung di Jl. Jend. Sudirman No. 1 Pangkalpinang, atau mengirim surat resmi via email ke bps7100@bps.go.id. Sebutkan data yang dibutuhkan secara spesifik dan tujuan penggunaan data. Permintaan akan diproses sesuai ketentuan yang berlaku.',
        'category' => 'Permintaan Data',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['permintaan', 'data', 'khusus', 'request']]),
    ],
    [
        'question' => 'Jam operasional layanan BPS Bangka Belitung?',
        'answer' => 'Layanan BPS Provinsi Kepulauan Bangka Belitung buka Senin - Jumat pukul 08:00 - 16:00 WIB (istirahat 12:00-13:00). Untuk layanan konsultasi data dan perpustakaan, disarankan membuat janji terlebih dahulu melalui WhatsApp PST atau telepon (0717) 421595. Hari Sabtu, Minggu, dan hari libur nasional tutup.',
        'category' => 'Informasi Umum',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['jam', 'buka', 'operasional', 'layanan']]),
    ],
    [
        'question' => 'Bagaimana cara mengakses data kemiskinan?',
        'answer' => 'Data kemiskinan Bangka Belitung dapat diakses di babel.bps.go.id menu Statistik > Sosial > Kemiskinan. Tersedia data jumlah dan persentase penduduk miskin, garis kemiskinan, serta indikator kemiskinan lainnya. Data diperbarui setiap 6 bulan (Maret dan September). Publikasi Profil Kemiskinan juga tersedia untuk diunduh.',
        'category' => 'Kemiskinan',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['kemiskinan', 'garis kemiskinan', 'miskin', 'sosial']]),
    ],
    [
        'question' => 'Apa itu Indeks Pembangunan Manusia (IPM)?',
        'answer' => 'IPM (Indeks Pembangunan Manusia) adalah indikator komposit yang mengukur capaian pembangunan manusia di suatu wilayah berdasarkan 3 dimensi: kesehatan (umur panjang), pendidikan (pengetahuan), dan standar hidup layak. Data IPM Bangka Belitung tersedia di website BPS menu Statistik > Sosial > IPM. Nilai IPM berkisar 0-100, semakin tinggi semakin baik.',
        'category' => 'IPM',
        'wilayah' => 'BPS Provinsi Kepulauan Bangka Belitung',
        'metadata' => json_encode(['keywords' => ['IPM', 'pembangunan', 'manusia', 'indeks', 'HDI']]),
    ],
];

$created = 0;
$skipped = 0;

foreach ($samples as $data) {
    // Check if already exists
    $exists = DB::table('knowledge_items')
        ->where('question', $data['question'])
        ->where('wilayah', $data['wilayah'])
        ->exists();
    
    if ($exists) {
        echo "⚠️  Skip (already exists): " . substr($data['question'], 0, 50) . "...\n";
        $skipped++;
        continue;
    }
    
    DB::table('knowledge_items')->insert([
        'id' => (string) Illuminate\Support\Str::uuid(),
        'question' => $data['question'],
        'answer' => $data['answer'],
        'category' => $data['category'],
        'wilayah' => $data['wilayah'],
        'metadata' => $data['metadata'],
        'frequency' => 1,
        'ai_generated' => false,
        'verified' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    
    echo "✅ Created: " . substr($data['question'], 0, 50) . "...\n";
    $created++;
}

echo "\n===========================================\n";
echo "SUMMARY:\n";
echo "✅ Created: {$created} items\n";
echo "⚠️  Skipped: {$skipped} items (already exists)\n";
echo "===========================================\n\n";

if ($created > 0) {
    echo "🎉 Sample knowledge base created successfully!\n";
    echo "Test sekarang:\n";
    echo "1. php debug-ai-suggestion.php\n";
    echo "2. Buka http://localhost:8000/chat → Saran AI\n\n";
}
