# SIMPAN WA — Sistem Informasi Percakapan dan Ringkasan WhatsApp

[![CI](https://github.com/Candra261105/simpan-wa/actions/workflows/ci.yml/badge.svg)](https://github.com/Candra261105/simpan-wa/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Aplikasi web Laravel untuk pengelolaan percakapan WhatsApp Pelayanan Statistik Terpadu (PST) BPS Provinsi Kepulauan Bangka Belitung. Aplikasi ini membantu admin, koordinator, dan petugas memantau chat masuk, membalas pesan, mengelola template balasan dan basis pengetahuan FAQ, serta menjalankan sidecar WhatsApp.

> ⚠️ Aplikasi ini memproses data percakapan dan data petugas (PII). Gunakan hanya pada lingkungan yang aman, dengan HTTPS, secret kuat, dan pembatasan akses yang benar.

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
