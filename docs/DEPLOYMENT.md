# Deployment dan Staging SIMPAN WA

## Pemisahan lingkungan

Gunakan database, Redis, storage, secret, akun provider dan nomor WhatsApp yang
berbeda untuk staging/produksi. Gunakan data sintetis, bukan salinan database sekolah.
Tetapkan `COMPOSE_PROJECT_NAME` berbeda. Tidak ada deployment otomatis ke hosting.

## Konfigurasi tambahan

File environment merupakan konfigurasi privat administrator. Variabel berikut
melengkapi contoh dasar di repo; isi melalui secret manager/platform deployment.

| Variabel | Penggunaan |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` untuk produksi |
| `FORCE_HTTPS`, `SESSION_SECURE_COOKIE` | `true` untuk produksi HTTPS |
| `TRUSTED_PROXIES` | Daftar IP/CIDR proxy sah, pisahkan koma; jangan `*` |
| `CACHE_STORE`, `QUEUE_CONNECTION` | `redis` untuk produksi |
| `REDIS_HOST/PORT/PASSWORD/DB` | Redis privat; prefix key Laravel terpisah dari kanal sidecar |
| `WA_SECRET`, `WA_SECRET_PREVIOUS` | Secret aktif dan lama saat rotasi, minimal 32 karakter acak |
| `WA_ALLOWED_IPS` | Allowlist IP sumber sidecar, opsional, koma |
| `SIDECAR_REDIS_ENABLED` | `true` di kedua layanan untuk pub/sub status/typing |
| `SIDECAR_REDIS_COMMAND_CHANNEL/EVENT_CHANNEL` | Bawaan `simpan-wa:commands` / `simpan-wa:events` |
| `AUTO_REPLY_ENABLED` | Bawaan false; aktifkan setelah knowledge direview |
| `FAQ_CONFIDENCE_THRESHOLD`, `FAQ_AUTO_TEMPLATE` | Bawaan `0.75`, `true`; template otomatis tetap draf |
| `WA_MIN_SEND_INTERVAL_MS` | Sidecar: bawaan 5000 per kontak |
| `CHAT_RETENTION_DAYS` | Contoh 180; 0 menonaktifkan retensi |
| `ALERT_WEBHOOK_URL`, `ALERT_COOLDOWN_MIN` | Webhook JSON privat, cooldown bawaan 30 menit |
| `LOG_CHANNEL` | `stderr` untuk JSON log di container |
| `BACKUP_DISK`, `BACKUP_KEEP_DAYS` | `local` atau `s3`, bawaan 14 hari |
| `BACKUP_ENCRYPTION_KEY` | Kunci base64 32-byte, terpisah dari backup |
| `AWS_ACCESS_KEY_ID/SECRET_ACCESS_KEY/DEFAULT_REGION/BUCKET` | Disk S3; kredensial least privilege |
| `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | MinIO/penyimpanan kompatibel S3 |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Password unik untuk Compose, wajib diisi |
| `HOST` | Sidecar lokal `127.0.0.1`; Compose mengatur `0.0.0.0` di jaringan privat |
| `PUPPETEER_EXECUTABLE_PATH` | Linux `/usr/bin/chromium`; Compose sudah mengaturnya |

Generate secret dengan `openssl rand -hex 32`; jangan menyalin secret CI atau placeholder.
`APP_KEY` dapat dibuat dengan `php artisan key:generate` sebelum aktivasi produksi.
Jangan mengganti kunci aplikasi yang sudah mengenkripsi data.

## Compose

Setelah administrator menyiapkan file konfigurasi privat:

```bash
docker compose config --quiet
docker compose build
docker compose up -d db redis app web
docker compose exec app php artisan migrate --force
docker compose exec app php artisan chats:encrypt-pii --dry-run
# Setelah backup dan maintenance disetujui:
docker compose exec app php artisan chats:encrypt-pii
docker compose exec app php artisan chats:reindex-search
docker compose up -d worker scheduler wa-sidecar
```

Jangan mulai queue/sidecar selama backfill PII. Untuk pub/sub:
`docker compose --profile realtime up -d events`.
Jika Laravel memaksa HTTPS, koneksi internal sidecar harus melalui endpoint HTTPS
yang dipercaya atau trusted reverse proxy; jangan menonaktifkan verifikasi TLS.
Gunakan reverse proxy luar untuk TLS menuju port loopback 8000.

Jangan menjalankan `storage:link` untuk mengekspos lampiran. Nginx di repo mengarahkan
akses lampiran melalui middleware autentikasi dan pembatasan wilayah.

## Proses yang harus selalu berjalan

- PHP-FPM dan Nginx.
- Horizon (`php artisan horizon`), scheduler (`schedule:work` atau cron `schedule:run`).
- Node sidecar. Pub/sub listener tambahan jika fitur diaktifkan.
- Monitoring eksternal dari host lain menuju `/api/health` setiap 5 menit.
  `/api/health/ping` hanya liveness; health terperinci dapat mengembalikan 503 saat degraded.

Manual reply tetap mengonfirmasi pengiriman lewat HTTP; webhook, balasan bot,
analisis/sentimen dan PDF berjalan di queue. Pub/sub bukan antrean durable.

## Gate penerimaan sebelum aktivasi

1. CI hijau: migrasi MySQL 8, tes, style, Blade/Vite, audit dependency, image dan Chromium.
2. Akun WA uji: scan QR, kirim/terima teks/media, duplikasi/retry, disconnect/reconnect.
3. Dua akun berbeda wilayah: akses chat, lampiran, template dan ekspor tidak bocor.
4. Dua petugas satu kontak: collision lease dan assignment bekerja.
5. Provider AI gagal: fallback berjalan dan pesan tak pasti dieskalasi.
6. Restore backup ke database pemulihan terpisah, kemudian cek hasil dan kunci PII.
7. Uji beban sesuai volume instansi; atur worker, disk dan retensi.
8. Persetujuan pemilik sistem/pengelola data. Jangan menganggap CI menggantikan UAT.
