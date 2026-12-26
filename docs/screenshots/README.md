# Sumber Gambar README

Delapan file WebP di folder ini adalah tangkapan layar **UI SIMPAN WA yang berjalan**,
bukan gambar generatif atau rancangan ulang.

## Lingkungan dan metode

- Tanggal pengambilan: **26 Desember 2026**.
- Basis kode: `daed1245ef7c64a7e347e7884295594acdf996df`, ditambah perbaikan
  elemen label tombol Simpan/Menyimpan pada formulir template.
- Browser: Chromium headless melalui **Python Playwright 1.66.1**.
- Viewport: **1600 × 1100 CSS pixel**, device scale factor **2**.
- Halaman dan endpoint aplikasi Laravel dijalankan pada loopback lokal.
- Data memakai **fixture SQLite sementara yang terpisah**, dengan penyesuaian
  skema untuk uji tampilan; bukan pengujian migrasi produksi MySQL.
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

Nama pemohon, nomor kontak, isi percakapan, ringkasan, FAQ dan skor merupakan
data sintetis. Akun yang terlihat adalah **Admin Dokumentasi**, bukan akun
operasional. Fixture, database, kata sandi dan cookie sesi tidak disertakan.

## Hasil dan batas uji

Lihat [browser-checks.json](browser-checks.json). Pengambilan ulang setelah
perbaikan label tombol menghasilkan **0 exception JavaScript** dan
**0 respons HTTP lokal dengan status ≥ 400**.

Status AI yang terlihat pada navigasi adalah indikator UI aplikasi dan **tidak
membuktikan provider AI benar-benar dihubungi atau menghasilkan jawaban**.
Tidak ada pengiriman WhatsApp, scan QR, panggilan provider AI, atau UAT layanan
produksi dalam kegiatan pengambilan gambar ini.

Logo/identitas instansi mengikuti aset asli di repositori dan kepemilikannya
tetap pada instansi terkait.
