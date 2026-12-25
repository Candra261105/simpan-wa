# Cortex PST BPS Kepulauan Bangka Belitung

Aplikasi Laravel untuk pengelolaan percakapan WhatsApp Pelayanan Statistik Terpadu (PST) BPS Provinsi Kepulauan Bangka Belitung, dengan sidecar WhatsApp dan dukungan AI opsional.

## Fitur utama
- Dashboard, chat WA, FAQ/analisis, laporan, monitoring, dan manajemen pengguna.
- Sidecar WhatsApp (`wa-sidecar/`) berbasis Node.js.
- Integrasi AI/provider opsional (Groq/Gemini/OpenRouter/DeepSeek/Ollama) sesuai konfigurasi.

## Kebutuhan
- PHP 8.3+, Composer
- Node.js 18+ (untuk sidecar/Vite)
- MySQL/MariaDB

## Menjalankan
```bash
cp .env.example .env
composer install
php artisan key:generate
# isi DB_* dan WA_SECRET di .env
php artisan migrate
# isi SEED_ADMIN_PASSWORD lalu:
php artisan db:seed
php artisan serve
```

Sidecar WA:
```bash
cd wa-sidecar
cp .env.example .env
npm install
npm run start
```

## Keamanan
- Ganti `WA_SECRET` dengan nilai acak kuat (sama di Laravel dan sidecar).
- Jangan pakai password admin default; seeder menolak password kosong.
- Jangan commit `.env`, log, session WA, atau data percakapan.

## Lisensi
MIT. Lihat [LICENSE](LICENSE).
