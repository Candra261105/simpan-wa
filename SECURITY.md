# Kebijakan Keamanan — SIMPAN WA

Laporkan kerentanan secara privat melalui GitHub Security Advisory/maintainer.
Jangan mengirim kredensial, dump, session WhatsApp atau percakapan nyata dalam issue publik.

## Kontrol yang diterapkan

- Laravel 12/PHP 8.4, audit dependency Composer/npm sebagai gate CI tanpa `|| true`.
- Login/API/webhook/kirim pesan dibatasi rate limit; API berbasis sesi dilindungi CSRF.
- Header keamanan, HTTPS opsional wajib diaktifkan di produksi, proxy tepercaya eksplisit.
- Header secret sidecar, rotasi secret lama/baru, allowlist IP opsional, dan CORS origin exact.
- Nomor kontak terenkripsi deterministik terautentikasi; nama/teks menggunakan Laravel Encryption.
- Blind index token untuk pencarian, audit akses, otorisasi wilayah dan lampiran privat.
- Soft delete untuk operasi biasa, pemusnahan permanen sesuai jadwal retensi.
- Queue webhook terenkripsi; hasil ekspor PDF terenkripsi sementara dan hanya pemilik yang dapat mengunduh.
- Backup AES-CBC + HMAC, verifikasi sebelum dekripsi, dukungan disk S3/MinIO.
- Review FAQ/template sebelum aktif dan fallback ke petugas untuk knowledge yang belum terpercaya.

## Sebelum produksi

1. `APP_ENV=production`, `APP_DEBUG=false`, `FORCE_HTTPS=true`, `SESSION_SECURE_COOKIE=true`.
2. Generate secret unik, tidak menggunakan placeholder contoh. Simpan `APP_KEY` dan kunci backup terpisah.
3. Atur `TRUSTED_PROXIES` hanya untuk reverse proxy sah, serta `WA_ALLOWED_IPS` jika IP sidecar tetap.
4. Gunakan user MySQL non-root dan Redis di jaringan privat; jangan membuka port DB/Redis/sidecar ke internet.
5. Aktifkan cache/queue Redis, Horizon, scheduler; batasi `/horizon` ke admin provinsi.
6. Jalankan backfill PII dan indeks saat maintenance, setelah backup teruji. Jangan mencampur data legacy/enkripsi pada operasi normal.
7. Jangan expose `public/storage` langsung: konfigurasi Nginx di repo memaksa `/storage/*` melewati otorisasi Laravel.
8. Uji kirim/terima, dedup, reconnect, failover, scoping, retensi dan restore pada staging terisolasi.
9. Sediakan monitoring eksternal; scheduler lokal tidak dapat memberi alert saat seluruh host mati.
10. Tetapkan pengendali data, kebijakan AI/provider, retensi, hak subjek data dan SOP insiden.

## Batasan penting

- Enkripsi deterministik/blind index mengungkap kesamaan/frekuensi data. Ini bukan anonimisasi.
- Lampiran biner perlu enkripsi disk/volume dan backup. Database selain kolom PII chat masih menyimpan metadata; FAQ draf harus disunting agar bebas PII sebelum terbit.
- Laravel/Node mengakses plaintext saat proses berjalan. Kompromi aplikasi beserta kuncinya tetap berbahaya.
- Tidak ada jaminan exactly-once di jaringan WhatsApp setelah timeout ambigu. Kirim otomatis tidak diulang membabi buta.
- Teks tombol adalah fallback bernomor, bukan tombol native WhatsApp Business API.
- Belum mencakup 2FA, verifikasi email, reset password mandiri atau pentest independen.
- whatsapp-web.js menggunakan WhatsApp Web tidak resmi; risiko perubahan protokol/pembatasan akun tetap ada.
- Kepatuhan UU PDP tidak bisa dinyatakan hanya dari implementasi teknis.

Lihat `docs/PRIVASI.md` dan `docs/DEPLOYMENT.md`.
