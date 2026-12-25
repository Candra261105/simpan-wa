# Cortex PST BPS Kepulauan Bangka Belitung

[![CI](https://github.com/Candra261105/cortex-pst/actions/workflows/ci.yml/badge.svg)](https://github.com/Candra261105/cortex-pst/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Aplikasi web Laravel untuk pengelolaan percakapan WhatsApp Pelayanan Statistik Terpadu (PST) BPS Provinsi Kepulauan Bangka Belitung. Sistem ini membantu admin/koordinator/petugas memantau chat masuk, membalas pesan, melihat FAQ/analisis, mengelola pengguna per wilayah, dan menjalankan sidecar WhatsApp.

> Aplikasi ini memproses data percakapan dan data petugas. Gunakan hanya pada lingkungan yang aman, dengan HTTPS, secret kuat, dan pembatasan akses yang benar.

## Fitur

- **Autentikasi & peran** — login web dengan pembatasan percobaan (`throttle`), peran admin/koordinator/petugas tingkat provinsi dan kabupaten/kota, serta pembatasan akses data berdasarkan wilayah.
- **Dashboard & monitoring** — ringkasan chat, statistik, pengawasan, dan laporan PDF/Excel.
- **Chat WhatsApp** — penerimaan webhook dari sidecar WA, daftar percakapan, balasan teks/suara, dokumentasi percakapan, dan template.
- **FAQ & analisis** — pertanyaan berulang, clustering FAQ, handover log, dan analisis sentimen.
- **Manajemen pengguna** — CRUD user, status aktif/nonaktif, log aktivitas, dan log login.
- **AI opsional** — integrasi provider AI (Groq/Gemini/OpenRouter/DeepSeek/Ollama/Anthropic) sesuai konfigurasi `.env`; fitur AI tidak wajib untuk menjalankan aplikasi dasar.
- **Sidecar WhatsApp** — layanan Node.js (`wa-sidecar/`) untuk koneksi WhatsApp Web, QR, pengiriman/penerimaan pesan, dan transkripsi suara.

## Struktur repositori

```text
.
├── app/                  # Kode aplikasi Laravel (controller, service, model, job)
├── config/               # Konfigurasi aplikasi
├── database/             # Migration, seeder, factory
├── public/               # Entry point web dan aset publik (logo)
├── resources/            # Blade view, CSS, JS
├── routes/               # Route web/API/console
├── tests/                # Tes PHPUnit
├── wa-sidecar/           # Sidecar WhatsApp Node.js
├── .github/workflows/    # CI GitHub Actions
├── .env.example          # Contoh konfigurasi Laravel
├── SECURITY.md           # Kebijakan keamanan
└── LICENSE               # MIT
```

## Menjalankan secara lokal

Prasyarat yang diuji: PHP 8.4+ (sesuai lockfile; ekstensi `mbstring`, `pdo_mysql`/`pdo_sqlite`, `xml`, `curl`, `zip`), Composer 2, Node.js 18+ (untuk sidecar/Vite), dan MySQL/MariaDB.

### 1. Aplikasi Laravel

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Atur `.env` minimal:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cortex_pst
DB_USERNAME=root
DB_PASSWORD=

WA_SIDECAR_URL=http://127.0.0.1:3001
WA_SECRET=isi_nilai_acak_panjang
SEED_ADMIN_PASSWORD=isi_password_kuat_min_12_karakter
```

Lalu jalankan:

```bash
php artisan migrate
php artisan db:seed
php artisan serve
```

Seeder membuat akun admin/koordinator per wilayah dari `SEED_ADMIN_PASSWORD`. Jangan gunakan password lemah atau default.

### 2. Sidecar WhatsApp

```bash
cd wa-sidecar
cp .env.example .env
npm install
npm run start
```

Pastikan `WA_SECRET` di `wa-sidecar/.env` **sama persis** dengan `WA_SECRET` di `.env` Laravel.

## Pengujian

```bash
php artisan test
```

Tes saat ini mencakup pemeriksaan health endpoint dasar (1 tes). CI GitHub Actions menjalankan instalasi Composer dan `php artisan test` pada PHP 8.4.

## Keamanan dan batasan

- `WA_SECRET` wajib nilai acak kuat; endpoint webhook WA menolak request tanpa secret yang benar.
- Jangan commit `.env`, kunci API, token, session WA, log percakapan, atau dump database.
- Password admin tidak boleh default; seeder menolak password kosong/pendek.
- Endpoint `/api/transcription-key` dilindungi secret sidecar dan hanya untuk integrasi sidecar; tinjau ulang sebelum produksi.
- Aplikasi memuat data PII/percakapan. Gunakan HTTPS, batasi akses jaringan, aktifkan backup terenkripsi, dan rotasi secret bila bocor.
- Fitur AI bersifat opsional dan bergantung pada provider/kunci yang dikonfigurasi; jangan kirim data sensitif ke provider tanpa kebijakan yang sesuai.

Lihat [SECURITY.md](SECURITY.md) untuk detail pelaporan kerentanan.

## Kontributor

- **Candra261105** — pengembang dan maintainer repositori.
- **Arnzl** — meminjamkan komputer dan akun untuk pengerjaan awal (bukan kontributor kode).

## Lisensi dan identitas

Kode proyek ini dilisensikan di bawah [MIT License](LICENSE) © 2026 Arnzl dan Candra261105.

Logo dan identitas **BPS Provinsi Kepulauan Bangka Belitung / Pelayanan Statistik Terpadu (PST)** adalah milik instansi terkait. Penggunaan nama/logo mengikuti kebutuhan internal proyek dan bukan izin penggunaan ulang merek oleh pihak lain.
