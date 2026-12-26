# Sumber Gambar README

Tiga belas file WebP di folder ini adalah tangkapan layar **UI SIMPAN WA yang berjalan**,
bukan gambar generatif atau rancangan ulang.

## Lingkungan dan metode

- Tanggal pengambilan: **26 Desember 2026**.
- Basis sebelum pembaruan: `306c92f`, ditambah pembaruan antarmuka
  [ruang kerja PST, pilihan E](../DESAIN-ANTARMUKA.md) dalam commit yang memuat galeri ini.
- Browser: Chromium headless melalui **Python Playwright 1.66.1**.
- Viewport: **1600 × 1100 CSS pixel** (desktop), **390 × 844** (ponsel),
  device scale factor **2**.
- Halaman dan endpoint aplikasi Laravel dijalankan pada loopback lokal.
- Data memakai **fixture SQLite sementara yang terpisah**, dengan penyesuaian
  skema untuk uji tampilan dan fungsi tanggal khusus fixture (`DAY`, `MONTH`,
  `YEAR`, `HOUR`, `WEEKDAY`). Penyesuaian hanya ada di folder sementara, tidak
  dipasang ke aplikasi. Ini bukan pengujian migrasi produksi MySQL.
- Tidak memakai database sekolah/hosting, percakapan nyata, token provider, atau
  sesi WhatsApp pengguna.
- Gambar PNG asli diperkecil proporsional menjadi lebar maksimal **2400 pixel**
  dan dikonversi memakai **Pillow ke WebP**. Tidak ditambahkan angka, badge,
  percakapan, atau status koneksi melalui penyuntingan gambar.
- [Manifest gambar](manifest.json) mencatat ukuran file, dimensi dan SHA-256.

## Daftar gambar

| File | Halaman/keadaan |
|---|---|
| `01-login.webp` | Halaman masuk, kolom kredensial kosong |
| `02-inbox.webp` | Inbox dan thread percakapan dari data contoh |
| `03-ringkasan-catatan.webp` | Panel ringkasan dan catatan internal dibuka |
| `04-template.webp` | Daftar template aktif dan draf |
| `05-form-template.webp` | Formulir contoh dengan variabel dan pilihan bernomor |
| `06-review-faq.webp` | Versi FAQ contoh: published, review dan draft |
| `07-status-whatsapp.webp` | Sesi wilayah tidak terhubung; sidecar sengaja tidak berjalan |
| `08-tema-gelap.webp` | Inbox yang sama setelah tombol tema digunakan |
| `09-mobile-inbox.webp` | Daftar kontak pada ponsel |
| `10-mobile-percakapan.webp` | Percakapan ponsel dan tombol kembali |
| `11-mobile-navigasi.webp` | Navigasi overlay ponsel |
| `12-mobile-template.webp` | Daftar template ponsel |
| `13-mobile-faq.webp` | Daftar FAQ ponsel |

Nama pemohon, nomor kontak, isi percakapan, ringkasan, FAQ dan skor merupakan
data sintetis. Akun yang terlihat adalah **Admin Dokumentasi**, bukan akun
operasional. Fixture, database, kata sandi dan cookie sesi tidak disertakan.

## Hasil dan batas uji

Lihat [browser-checks.json](browser-checks.json). Pengambilan ulang setelah
pembaruan ruang kerja PST menghasilkan **0 exception JavaScript** dan
**0 respons HTTP lokal dengan status ≥ 400**.

[service-desk-checks.json](service-desk-checks.json) mencatat uji 14 halaman
pada lebar 1440 dan 390 pixel, inbox pada lima lebar layar, pengalihan tema,
serta keyboard/fokus pada navigasi dan dialog. Tabel lebar boleh bergulir
secara horizontal di panelnya; halaman tidak melebar ke samping.

Status AI yang terlihat pada navigasi adalah indikator UI aplikasi dan **tidak
membuktikan provider AI benar-benar dihubungi atau menghasilkan jawaban**.
Tidak ada pengiriman WhatsApp, scan QR, panggilan provider AI, atau UAT layanan
produksi dalam kegiatan pengambilan gambar ini.

Logo/identitas instansi mengikuti aset asli di repositori dan kepemilikannya
tetap pada instansi terkait.
