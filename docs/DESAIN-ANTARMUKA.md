# Desain Antarmuka — Ruang Kerja PST

## Arah yang dipilih

**Pilihan E: identitas BPS Babel + pendekatan layanan PST + inbox kerja bersih.**
Desain ini menggunakan prinsip penyajian layanan instansi, bukan salinan
halaman publik, aset dekoratif, atau sistem desain resmi yang diklaim disahkan BPS.
Logo asli dan identitas BPS Provinsi Kepulauan Bangka Belitung dipertahankan.

Empat referensi yang dipilih:

| Referensi | Prinsip yang diambil |
|---|---|
| [BPS Babel](https://babel.bps.go.id/) | Identitas instansi dan keterbacaan informasi resmi |
| [PST pusat](https://pst.bps.go.id/) | Pengelompokan layanan dan bahasa yang membantu pengguna |
| [Datapedia Babel](https://datapedia.web.bps.go.id/) | Konteks pelayanan statistik di wilayah yang sama |
| [SILASTIK](https://silastik.bps.go.id/) | Kejelasan proses penanganan dan status layanan |

## Keputusan visual

- Biru utama `#075985`, bidang putih/abu-abu, garis batas tipis.
- Hijau, merah, dan kuning dipakai untuk status, bukan dekorasi setiap panel.
- Font sistem lokal: tidak perlu mengunduh font pihak ketiga.
- Judul dan label normal; kurangi huruf kapital, jarak huruf berlebihan,
  emoji dekoratif, bayangan, gradasi, dan animasi yang tidak membantu pekerjaan.
- Komponen bersama menggunakan token warna, ukuran, tombol, tabel, dan input
  yang sama. Tema gelap tetap disediakan.
- Fokus keyboard terlihat, kontrol memiliki nama yang jelas, dan tersedia
  tautan **Lewati navigasi** serta preferensi gerakan berkurang.

## Cakupan

| Area | Perubahan |
|---|---|
| Halaman masuk | Identitas instansi, penjelasan singkat layanan, formulir yang jelas, petunjuk akses administrator |
| Navigasi | Kelompok Pelayanan / Pemantauan / Administrasi; peran dan rute tetap |
| Header/footer | Judul halaman konsisten, pengalih tema berikon, tautan panduan/PST yang berfungsi |
| Inbox | Daftar kontak berbasis tombol, filter berlabel, gelembung pesan tenang, tindakan penanganan terkelompok |
| Ponsel/tablet | Daftar lalu percakapan pada lebar <1024 pixel; menu overlay pada lebar <768 pixel |
| Navigasi ponsel | Tombol tutup, klik backdrop, Escape, fokus awal/kembali dan pembatasan Tab |
| Ringkasan/catatan/template inbox | Panel dapat dibuka; area alat bergulir agar kolom balasan tetap dapat diakses |
| FAQ | Filter berlabel, toolbar responsif, status versi terbaca |
| Template | Daftar responsif, dialog di atas sidebar, tema gelap, fokus awal/Tab/Escape/kembali |
| Dashboard | Komponen bersama dan bahasa operasional yang lebih sederhana |
| Analisis | Tab responsif, tidak menimpa token global, warna mengikuti tema |
| Asisten AI | Header dan permukaan selaras dengan ruang kerja; dekorasi ungu dikurangi |
| Pengaturan AI | Panel penyedia lebih sederhana; urutan fallback menangani format peta prioritas |
| WhatsApp | Pemberitahuan mudah dipahami, detail teknis dapat dibuka, teks panjang tidak merusak lebar ponsel |
| Laporan, TTS, pemantauan, pengawasan, penelusuran data, pengguna | Mengikuti komponen/navigasi bersama; diperiksa pada desktop dan ponsel |

Tampilan ulang ini **tidak menambah fitur backend**, mengganti aturan wilayah,
menghapus menu, mengubah database produksi, atau melakukan deployment ke hosting.
Sejumlah inisialisasi Alpine ganda pada halaman yang disunting juga dirapikan
agar `init()` tidak dipanggil dua kali.

## Pengujian

- **31 tes PHP, 215 assertions** pada pemeriksaan lokal.
- Render Blade mencakup **14 halaman utama**.
- Smoke test Chromium: **14 halaman × 2 lebar layar**, 1440 dan 390 pixel.
- Inbox diperiksa pada **320 / 390 / 768 / 1024 / 1440 pixel**.
- Login dan pengalih visibilitas kata sandi; tema terang/gelap.
- Fokus navigasi ponsel, Escape, pembatasan Tab dan fokus kembali.
- Fokus dialog template, Tab berputar di dalam dialog, Escape dan fokus kembali.
- Pengambilan galeri memeriksa pencarian, filter Perlu Petugas, ringkasan,
  catatan, formulir template tanpa penyimpanan, dan filter status FAQ.
- Hasil akhir kedua pemeriksaan browser: **0 exception JavaScript dan
  0 respons HTTP lokal ≥400**. Tidak ada halaman melebar ke samping pada
  matriks ukuran yang diuji. Tabel lebar bergulir di dalam panel.

Laporan: [galeri](screenshots/browser-checks.json) dan
[smoke test ruang kerja](screenshots/service-desk-checks.json).

### Mengulang smoke test

Skrip: [`tests/Browser/service_desk.py`](../tests/Browser/service_desk.py).
Gunakan Python Playwright dan Chromium yang sudah disiapkan pada lingkungan
pengujian. Instalasi paket bukan bagian otomatis dari skrip.

Sebelum menjalankan:

1. Jalankan aplikasi pada **loopback lokal**, dengan database fixture sintetis
   terpisah dan aset hasil `npm run build`.
2. Siapkan akun admin pengujian dan sedikitnya satu kontak yang berisi pesan.
   Skrip tidak membuat atau mengubah fixture.
3. Isi environment `SIMPAN_UI_URL`, `SIMPAN_UI_USERNAME`, `SIMPAN_UI_PASSWORD`,
   dan `SIMPAN_UI_CONTACT`. Jangan menulis kredensial operasional ke repositori.
4. Jalankan `python tests/Browser/service_desk.py` dari virtual environment
   yang memiliki Playwright. Bila browser berada di folder khusus, isi
   `PLAYWRIGHT_BROWSERS_PATH`.

Laporan ditulis ke `/tmp/opencode/simpan-ui-test/report.json`; lokasi dapat
diganti dengan `SIMPAN_UI_OUTPUT`. Skrip menolak URL non-loopback. Walaupun tidak
menekan tombol kirim atau menyimpan formulir, login dan pemuatan halaman tetap
dapat menulis log, cache, atau memulai proses bawaan halaman. **Jangan gunakan
database/sesi operasional untuk pengujian ini.**

## Batas validasi

Galeri memakai SQLite sintetis dengan penyesuaian khusus fixture, bukan bukti
kompatibilitas seluruh migrasi SQLite. Migrasi produksi tetap ditujukan ke MySQL.
Tidak ada scan QR, pengiriman WhatsApp nyata, panggilan provider AI eksternal,
pengubahan kunci API, uji beban, atau sertifikasi aksesibilitas dalam pengujian ini.

Status **AI: tersedia** adalah hasil endpoint pemeriksaan provider, bukan bukti
bahwa setiap permintaan akan berhasil. **WhatsApp: belum diperiksa** dibedakan
dari **terputus** bila halaman tidak melakukan pemeriksaan sesi.

UAT dengan petugas, data sintetis representatif, database MySQL staging, dan
nomor WA uji tetap diperlukan sebelum produksi.
