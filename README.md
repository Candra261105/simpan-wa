# SIMPAN WA — Sistem Informasi Percakapan dan Ringkasan WhatsApp

<p align="center">
  <img src="public/logo.png" alt="Logo aplikasi SIMPAN WA — PST BPS Bangka Belitung" width="88">
</p>

[![CI](https://github.com/Candra261105/simpan-wa/actions/workflows/ci.yml/badge.svg)](https://github.com/Candra261105/simpan-wa/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Aplikasi web Laravel untuk pengelolaan percakapan WhatsApp Pelayanan Statistik Terpadu (PST) BPS Provinsi Kepulauan Bangka Belitung. Aplikasi ini membantu admin, koordinator, dan petugas memantau chat masuk, membalas pesan, mengelola template balasan dan basis pengetahuan FAQ, serta menjalankan sidecar WhatsApp.

> ⚠️ Aplikasi ini memproses data percakapan dan data petugas (PII). Gunakan hanya pada lingkungan yang aman, dengan HTTPS, secret kuat, dan pembatasan akses yang benar.

## Mengenal SIMPAN WA

**SIMPAN WA membantu petugas mengelola layanan WhatsApp dalam satu tempat.** Percakapan dapat dibaca kembali, dipilah menurut kebutuhan penanganan, dibalas dengan template, diberi catatan internal, dan diekspor sebagai dokumentasi.

| Kebutuhan | Bagian aplikasi yang digunakan |
|---|---|
| Membaca dan menindaklanjuti pesan masyarakat | **Inbox WhatsApp** |
| Menemukan percakapan yang perlu bantuan manusia | Filter **Perlu Petugas**, prioritas, dan sentimen |
| Menyiapkan jawaban yang sering digunakan | **Template Balasan** |
| Memeriksa jawaban sebelum dijadikan pengetahuan resmi | **Basis Pengetahuan / FAQ** |
| Memahami percakapan tanpa membaca ulang seluruh pesan | **Ringkasan Percakapan** |
| Mencatat informasi untuk sesama petugas | **Catatan Internal** |
| Memeriksa atau menautkan sesi WhatsApp wilayah | **WhatsApp** |

Menu yang tersedia mengikuti peran pengguna. Gambar di bawah memakai **akun admin dokumentasi**, sehingga menampilkan lebih banyak menu daripada akun petugas biasa.

**Tampilan ruang kerja PST:** identitas BPS Babel, warna biru yang tenang, navigasi **Pelayanan / Pemantauan / Administrasi**, serta inbox yang menyesuaikan desktop, tablet, dan ponsel. Lihat [arah desain dan cakupan perubahan](docs/DESAIN-ANTARMUKA.md).

### Daftar Isi

- [Alur penggunaan singkat](#alur-penggunaan-singkat)
- [Galeri hasil uji tampilan](#galeri-hasil-uji-tampilan)
- [Fitur utama](#fitur-utama)
- [Menjalankan secara lokal](#menjalankan-secara-lokal)
- [Pengujian](#pengujian)
- [Keamanan dan batasan](#keamanan-dan-batasan)
- [Panduan operasional](#panduan-operasional)
- [Kontributor](#kontributor)

## Alur Penggunaan Singkat

1. **Masuk dengan akun terdaftar.** Hak akses dan wilayah menentukan data yang boleh dilihat.
2. **Periksa koneksi WhatsApp.** Administrator menautkan nomor wilayah jika belum terhubung.
3. **Buka Inbox WhatsApp.** Pilih kontak, baca percakapan, lalu gunakan filter bila antrean pesan banyak.
4. **Tentukan penanganan.** Gunakan **Tugaskan ke saya**, ubah prioritas, atau **Eskalasi** bila perlu bantuan petugas.
5. **Siapkan balasan.** Ketik pesan atau pilih template, isi variabelnya, periksa isinya, lalu kirim saat WhatsApp terhubung.
6. **Lengkapi dokumentasi.** Tambahkan catatan internal, baca ringkasan yang tersedia, atau unduh arsip percakapan.

> **Bedakan tiga hal:** balasan dikirim kepada pemohon; catatan internal hanya untuk petugas; FAQ/template draf perlu diperiksa sebelum diterbitkan.

## Galeri Hasil Uji Tampilan

Berikut **13 tangkapan layar aplikasi yang benar-benar dijalankan melalui browser**, bukan gambar rancangan atau mockup. Pengambilan dilakukan pada **26 Desember 2026**, setelah pembaruan desain ruang kerja PST, dengan data sintetis di lingkungan dokumentasi lokal yang terpisah.

- Nama **Pemohon Demo**, nomor kontak, percakapan, ringkasan, dan skor keyakinan adalah **contoh**, bukan data pelayanan nyata.
- Tidak ada pesan yang dikirim ke WhatsApp dan tidak ada provider AI eksternal yang dipanggil untuk membuat gambar ini.
- Status **Tidak Terhubung** pada halaman WhatsApp sengaja dipertahankan. Indikator AI di navigasi **bukan bukti panggilan AI nyata berhasil**.
- Klik gambar untuk membuka ukuran yang lebih besar. [Catatan pengambilan dan hasil pemeriksaan browser](docs/screenshots/README.md).

### 1. Halaman Masuk

[![Halaman masuk SIMPAN WA dengan kolom username dan kata sandi](docs/screenshots/01-login.webp)](docs/screenshots/01-login.webp)

**Fungsi:** pintu masuk bagi admin, koordinator, dan petugas yang akunnya sudah terdaftar.

- Isi **Username** dan **Kata sandi**, lalu tekan **Masuk**.
- Identitas SIMPAN WA dan BPS Bangka Belitung tetap ditampilkan.
- Gambar diambil saat kolom masih kosong; tidak menampilkan kredensial.

### 2. Inbox WhatsApp dan Percakapan

[![Inbox WhatsApp dengan daftar empat pemohon contoh, filter, dan isi percakapan](docs/screenshots/02-inbox.webp)](docs/screenshots/02-inbox.webp)

**Cara membaca tampilan:**

| Bagian | Keterangan |
|---|---|
| Navigasi paling kiri | Berpindah ke inbox, knowledge base, laporan, WhatsApp, atau pengaturan |
| Panel daftar kontak | Menampilkan nama, cuplikan pesan masuk, waktu, dan badge penanganan |
| Filter di atas daftar | Memilih tahun, bulan, sentimen, prioritas, **Perlu Petugas**, atau **Tugas Saya** |
| Panel percakapan | Menampilkan pesan masuk dan keluar dari kontak yang dipilih |
| Tombol pada header percakapan | **Tugaskan ke saya**, prioritas, **Eskalasi**, **Ekspor**, dan **Unduh PDF** |
| Area bagian bawah | Ringkasan, catatan internal, template, dan kolom balasan |

Pada contoh, **Pemohon Demo B** memiliki badge **Negatif**, **Perlu Petugas**, dan prioritas **Tinggi**. Badge tersebut membantu menentukan mana yang perlu ditangani terlebih dahulu.

Angka pesan pada daftar kontak merangkum pesan masuk yang sesuai filter. Panel kanan menampilkan percakapan masuk **dan** keluar, sehingga jumlah gelembung pesannya dapat berbeda.

### 3. Ringkasan dan Catatan Internal

[![Panel ringkasan percakapan dan catatan internal petugas yang dibuka dari inbox](docs/screenshots/03-ringkasan-catatan.webp)](docs/screenshots/03-ringkasan-catatan.webp)

**Fungsi:** membantu petugas melanjutkan penanganan tanpa kehilangan konteks.

- **Ringkasan Percakapan** menampilkan inti kebutuhan pemohon, tanggapan, dan keadaan percakapan.
- **Catatan Internal** menyimpan informasi kerja untuk petugas; **tidak dikirim kepada pemohon**.
- Catatan menampilkan nama pembuat dan waktu pencatatan.

Teks ringkasan pada gambar merupakan isi contoh yang dimasukkan ke fixture pengujian, **bukan hasil panggilan AI saat pengambilan layar**.

### 4. Daftar Template Balasan

[![Daftar template balasan berisi sapaan, panduan publikasi, pilihan layanan, dan draf FAQ](docs/screenshots/04-template.webp)](docs/screenshots/04-template.webp)

**Fungsi:** menyimpan jawaban berulang agar petugas tidak mengetik dari awal.

- Cari berdasarkan judul/isi, atau pilih **Kategori**.
- Setiap kartu berisi judul, isi jawaban, kategori, dan kata kunci.
- Ikon sunting/hapus digunakan untuk mengelola template.
- Tombol **Review & Terbitkan** menandai template yang masih perlu diperiksa sebelum diaktifkan.

Contoh **Sapaan Awal** memakai variabel `{{nama}}`. Nilainya dapat diisi ketika template digunakan.

### 5. Membuat Template dengan Variabel dan Pilihan

[![Formulir template dengan variabel nama dan wilayah serta tiga pilihan bernomor](docs/screenshots/05-form-template.webp)](docs/screenshots/05-form-template.webp)

**Langkah pengisian:**

1. Tekan **Tambah Template**.
2. Isi judul, kategori, dan kata kunci yang mudah dikenali.
3. Tulis konten. Gunakan variabel seperti `{{nama}}` atau `{{wilayah}}` bila diperlukan.
4. Pilih **Teks biasa**, **Pilihan bernomor (tombol)**, atau **Balasan cepat**.
5. Untuk pilihan bernomor, isi maksimal tiga pilihan, satu per baris; periksa lalu **Simpan**.

**Penting:** pilihan ditampilkan sebagai **teks bernomor**, bukan tombol interaktif native WhatsApp Business API. Gambar memperlihatkan formulir contoh yang diisi saat uji browser, belum dikirim ke WhatsApp.

### 6. Knowledge Base dan Review FAQ

[![Halaman review FAQ dengan contoh status diterbitkan, review, dan draf](docs/screenshots/06-review-faq.webp)](docs/screenshots/06-review-faq.webp)

**Fungsi:** menjaga agar jawaban yang dijadikan basis pengetahuan melewati pemeriksaan.

```text
Draf → Ajukan Review → Setujui & Terbitkan → Arsipkan bila tidak berlaku lagi
```

- **Draf:** isi masih dapat disunting.
- **Review:** jawaban sedang menunggu pemeriksaan.
- **Diterbitkan:** versi telah disetujui dan disinkronkan ke knowledge base.
- **Diarsipkan:** versi tidak lagi digunakan sebagai jawaban aktif.

Periksa isi jawaban dan hapus data pribadi sebelum publikasi. Nilai keyakinan pada gambar adalah **data contoh**, bukan angka akurasi hasil penelitian. Untuk balasan bot otomatis, item juga harus aktif, terverifikasi, dan memenuhi ambang keyakinan yang dikonfigurasi.

### 7. Status Koneksi WhatsApp Wilayah

[![Halaman sesi WhatsApp wilayah dalam kondisi tidak terhubung beserta petunjuk penautan](docs/screenshots/07-status-whatsapp.webp)](docs/screenshots/07-status-whatsapp.webp)

**Fungsi:** memeriksa sesi WhatsApp bersama untuk suatu wilayah.

- **Hubungkan WhatsApp Wilayah** memulai proses penautan ketika sidecar tersedia.
- Petunjuk penautan ditampilkan langsung di halaman.
- **Reset Session** dipakai administrator bila data sesi bermasalah; bukan langkah rutin setiap masuk aplikasi.

Dalam uji dokumentasi, sidecar **sengaja tidak dijalankan**. Karena itu gambar menampilkan **Tidak Terhubung** dan pemberitahuan koneksi gagal. Ini **bukan** tangkapan layar scan QR atau bukti pengiriman WhatsApp nyata berhasil.

### 8. Tema Gelap

[![Inbox WhatsApp yang sama setelah tema gelap diaktifkan](docs/screenshots/08-tema-gelap.webp)](docs/screenshots/08-tema-gelap.webp)

Tekan **Tema** di bagian atas untuk berpindah antara tampilan terang dan gelap. Fungsi inbox tetap sama; yang berubah adalah warna permukaan, teks, dan batas panel. Gambar ini diambil setelah tombol tema benar-benar digunakan di browser.

### Apa Saja yang Diperiksa Saat Mengambil Gambar?

| Pemeriksaan browser | Hasil |
|---|---|
| Masuk memakai akun fixture dan membuka percakapan | Berhasil |
| Memuat ringkasan dan catatan melalui API aplikasi | Berhasil |
| Memfilter percakapan **Perlu Petugas** | Berhasil |
| Membuka template aktif/draf dan mengisi formulir contoh | Berhasil |
| Memuat FAQ dengan status draf, review, dan diterbitkan | Berhasil |
| Membuka halaman WhatsApp dalam kondisi offline yang disengaja | Berhasil |
| Mengganti tema terang ke gelap | Berhasil |
| Exception JavaScript / respons HTTP lokal ≥ 400 pada pengambilan ulang galeri | **0 / 0** |

Hasil ini adalah **uji tampilan dan alur browser terbatas**, bukan pengganti UAT, uji beban, pengujian AI eksternal, atau pengiriman WhatsApp nyata. Detail tersedia di [laporan browser](docs/screenshots/browser-checks.json).

### 9. Tampilan Ponsel dan Tablet

Pada layar kecil, daftar kontak dan isi percakapan ditampilkan **bergantian**, bukan dipaksakan berdampingan. Buka kontak, lalu gunakan **Daftar percakapan** untuk kembali. Navigasi dibuka melalui tombol menu dan dapat ditutup dengan tombol tutup, area di luar menu, atau tombol Escape pada keyboard.

<p>
  <a href="docs/screenshots/09-mobile-inbox.webp"><img src="docs/screenshots/09-mobile-inbox.webp" alt="Daftar percakapan pada ponsel" width="220"></a>
  <a href="docs/screenshots/10-mobile-percakapan.webp"><img src="docs/screenshots/10-mobile-percakapan.webp" alt="Isi percakapan pada ponsel dengan tombol kembali" width="220"></a>
  <a href="docs/screenshots/11-mobile-navigasi.webp"><img src="docs/screenshots/11-mobile-navigasi.webp" alt="Navigasi ponsel terbuka sebagai overlay" width="220"></a>
</p>

Halaman template dan FAQ juga menyesuaikan lebar layar:

<p>
  <a href="docs/screenshots/12-mobile-template.webp"><img src="docs/screenshots/12-mobile-template.webp" alt="Template balasan pada ponsel" width="220"></a>
  <a href="docs/screenshots/13-mobile-faq.webp"><img src="docs/screenshots/13-mobile-faq.webp" alt="Basis pengetahuan dan FAQ pada ponsel" width="220"></a>
</p>

Uji tambahan mencakup **14 halaman × 2 ukuran layar**, inbox pada lebar **320, 390, 768, 1024, dan 1440 piksel**, navigasi keyboard, serta fokus dialog template. Hasil terakhir: **0 exception JavaScript, 0 respons HTTP lokal ≥ 400**, tanpa halaman melebar ke samping pada ukuran yang diuji. Tabel lebar tetap dapat digeser di dalam panelnya. [Laporan uji ruang kerja](docs/screenshots/service-desk-checks.json).

## Fitur Utama

### Keamanan
- Laravel 12 dan PHP 8.4; dependensi diperbarui dari basis Laravel 11 agar audit keamanan tidak diabaikan.
- Enkripsi PII chat, catatan internal, ringkasan, serta variabel riwayat template; pencarian melalui indeks token HMAC.
- Audit akses PII, lampiran terautentikasi/per wilayah, dan rotasi secret sidecar.
- Login web dengan rate limiting terkonfigurasi (`RATE_LIMIT_LOGIN`, bawaan 10 percobaan/menit)
- Seluruh endpoint API terautentikasi dibatasi rate limit (`RATE_LIMIT_API`, bawaan 120/menit)
- Endpoint balasan WhatsApp dibatasi rate limit (`RATE_LIMIT_WA_SEND`, bawaan 30/menit)
- Webhook WhatsApp dilindungi header `X-WA-Secret`; `WA_SECRET` wajib diisi (tidak ada default hardcoded)
- Security headers pada setiap respons web/API: `Content-Security-Policy`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, dan `Strict-Transport-Security` saat HTTPS
- Role-based access control (`admin_provinsi`, `koordinator_provinsi`, `admin_kabkota`, `koordinator_kabkota`, `petugas`) dan pembatasan data per wilayah
- Seeder admin menolak password lemah: `SEED_ADMIN_PASSWORD` minimal 12 karakter

### Percakapan WhatsApp
- Webhook penerimaan pesan dari sidecar WA dengan deduplikasi (`wa_message_id` + `dedup_hash`)
- Filter pesan grup/channel agar tidak masuk antrean pelayanan
- Daftar percakapan, balasan teks/suara, dokumentasi percakapan, dan notifikasi real-time
- Transkripsi pesan suara, balasan TTS, dan pengayaan otomatis pesan masuk

### FAQ, Knowledge Base, dan Template
- Clustering pertanyaan berulang otomatis harian (`RunAllFaqClusteringJob`, manual via `php artisan faq:cluster`)
- Basis pengetahuan (Knowledge Base) dengan cache pencarian dan invalidasi otomatis saat data berubah
- Template / canned response (`chat_templates`): kategori, kata kunci, urutan, dan variabel dinamis `{{nama}}`, `{{wilayah}}`, dst.
- Review versi FAQ di `/knowledge`: draf → review → diterbitkan → arsip. Template hasil clustering tidak langsung aktif.
- Clustering TF-IDF/cosine lokal, confidence score, dan pencarian berbasis token/kemiripan teks.
- Render preview template melalui `POST /api/templates/{id}/render` sebelum dikirim

### AI Chat (Opsional)
- Multi-provider AI: Groq, Gemini, OpenRouter, DeepSeek, dan Ollama
- Fallback otomatis antar provider yang aktif di `AIProviderManager`
- Utilitas `AIFailoverService` dengan circuit breaker per provider untuk menghindari provider yang sedang gagal
- Analisis sentimen pesan dan ringkasan percakapan
- Bot otomatis hanya menggunakan knowledge terverifikasi dan confidence memadai; jawaban tak pasti diarahkan ke petugas.

### Operasional
- Health check: `/api/health` (database, cache, sidecar, storage, queue), `/api/health/ping`, `/api/health/stats`
- Retensi data percakapan: `php artisan chats:prune` (atur `CHAT_RETENTION_DAYS`, `0` = nonaktif); pemusnahan permanen termasuk soft-deleted/lampiran terkait.
- Log terstruktur dan rotasi log
- Dockerfile + `docker-compose.yml` untuk pengembangan/staging
- CI GitHub Actions: PHP 8.4, migrasi MySQL 8, PHPUnit, Pint pada perubahan, Composer/npm audit, kompilasi Blade/Tailwind, serta smoke test kontainer/Chromium.
- Horizon, scheduler, backup terenkripsi lokal/S3, ekspor PDF asinkron, dan notifikasi gangguan melalui webhook.
- Inbox: penugasan petugas, eskalasi, prioritas, catatan internal, ringkasan, lease antartim, dan tema gelap.

### Sidecar WhatsApp
- Layanan Node.js (`wa-sidecar/`) untuk koneksi WhatsApp Web
- Deduplikasi pesan, manajemen sesi, dan auto-reconnect
- Transkripsi suara (Groq Whisper / OpenAI Whisper) dan TTS balasan suara

## Struktur Repositori

```text
.
├── app/                  # Kode aplikasi Laravel (controller, service, model, job, command)
├── bootstrap/            # Konfigurasi aplikasi & middleware
├── config/               # Konfigurasi aplikasi
├── database/             # Migration, seeder, factory
├── public/               # Entry point web dan aset publik (logo)
├── resources/            # Blade view, CSS, JS
├── routes/               # Route web/API/console
├── tests/                # Tes PHPUnit
├── wa-sidecar/           # Sidecar WhatsApp Node.js
├── docker-compose.yml    # Orkestrasi kontainer (pengembangan/staging)
├── Dockerfile            # Image aplikasi Laravel
├── .github/workflows/    # CI GitHub Actions
├── .env.example          # Contoh konfigurasi Laravel
├── SECURITY.md           # Kebijakan keamanan
└── LICENSE               # MIT
```

## Menjalankan Secara Lokal

Prasyarat: PHP 8.4+, Composer 2, Node.js 22+, MySQL 8, Redis untuk produksi, Chromium untuk sidecar.

### 1. Aplikasi Laravel

```bash
git clone https://github.com/Candra261105/simpan-wa.git
cd simpan-wa

composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env` dan isi minimal:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=simpan_wa
DB_USERNAME=root
DB_PASSWORD=

WA_SECRET=isi_nilai_acak_min_32_karakter
SEED_ADMIN_PASSWORD=isi_password_kuat_min_12_karakter
```

Lalu jalankan:

```bash
php artisan migrate
php artisan db:seed
npm ci --ignore-scripts
npm run build
php artisan serve
```

Untuk produksi, gunakan Redis untuk cache/queue (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`) dan jalankan scheduler serta queue worker:

```bash
php artisan schedule:work
php artisan queue:work
```

Untuk Redis/Horizon gunakan `php artisan horizon` sebagai pengganti `queue:work`.
Jangan menjalankan dua worker tanpa perencanaan kapasitas. Lihat [panduan deployment](docs/DEPLOYMENT.md).

### 2. Sidecar WhatsApp

```bash
cd wa-sidecar
cp .env.example .env
npm ci --ignore-scripts
npm run start
```

Pastikan `WA_SECRET` di `wa-sidecar/.env` **sama persis** dengan `.env` Laravel.

### 3. Dengan Docker (Pengembangan / Staging)

```bash
cp .env.example .env
cp wa-sidecar/.env.example wa-sidecar/.env
# isi APP_KEY dan WA_SECRET di .env, lalu samakan WA_SECRET di wa-sidecar/.env

docker compose up -d --build
docker compose exec app php artisan migrate --force
```

Compose memakai Nginx + PHP-FPM, Horizon, scheduler, Redis, MySQL, dan Chromium sidecar. Port web hanya di loopback. Terminasi HTTPS dilakukan oleh reverse proxy luar. Isi `DB_PASSWORD` dan `DB_ROOT_PASSWORD` unik; tidak ada password fallback.

## Retensi Data

`php artisan chats:prune` menghapus percakapan yang lebih tua dari `CHAT_RETENTION_DAYS` (bawaan contoh `.env`: 180 hari; `0` = nonaktif). Command ini dijadwalkan harian di `routes/console.php`, mendukung `--days=N` dan `--dry-run`. Uji dulu dengan `--dry-run` sebelum mengaktifkan di data produksi.

## Pengujian

```bash
php artisan test
```

CI GitHub Actions menjalankan PHP 8.4, instalasi Composer, cek route, migrasi, dan `php artisan test` pada setiap push.

Pengujian antarmuka tambahan menggunakan Python Playwright tersedia di [`tests/Browser/service_desk.py`](tests/Browser/service_desk.py). Jalankan hanya terhadap fixture lokal sintetis; [prasyarat dan batas uji](docs/DESAIN-ANTARMUKA.md#pengujian).

## Keamanan dan Batasan

- `WA_SECRET` wajib diisi dengan nilai acak kuat; sama di Laravel dan sidecar
- `SEED_ADMIN_PASSWORD` minimal 12 karakter; seeder menolak password lemah
- Jangan commit `.env`, kunci API, token, session WA, log percakapan, atau dump database
- Endpoint webhook WA menolak request tanpa `X-WA-Secret` yang benar
- PII chat dienkripsi oleh aplikasi; data legacy wajib dibackfill melalui `chats:encrypt-pii`, lalu `chats:reindex-search`, saat maintenance. Jangan mengganti `APP_KEY` tanpa rencana migrasi.
- Belum tersedia 2FA, verifikasi email, dan reset password mandiri
- Fitur AI bersifat opsional; jangan kirim data sensitif ke provider eksternal tanpa kebijakan yang sesuai

Lihat [SECURITY.md](SECURITY.md) untuk detail pelaporan kerentanan dan checklist sebelum deploy.

## Panduan Operasional

- [Deployment, konfigurasi tambahan, dan staging](docs/DEPLOYMENT.md)
- [Pengelolaan data pribadi dan SOP pemulihan](docs/PRIVASI.md)
- [Cakupan implementasi master plan dan batasan](docs/STATUS-IMPLEMENTASI.md)

**Kode dan CI bukan sertifikasi keamanan atau kepatuhan hukum.** Aktivasi produksi tetap memerlukan UAT dengan nomor WA uji, konfigurasi HTTPS, persetujuan penggunaan AI, dan uji pemulihan oleh pengelola.

## Kontributor

- **Candra261105** — pengembang dan maintainer repositori.
- **Arnzl** — meminjamkan komputer dan akun untuk pengerjaan awal (bukan kontributor kode).

## Lisensi

Kode proyek ini dilisensikan di bawah [MIT License](LICENSE) © 2026 Candra261105.

Logo dan identitas **BPS Provinsi Kepulauan Bangka Belitung / Pelayanan Statistik Terpadu (PST)** adalah milik instansi terkait.
