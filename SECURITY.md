# Kebijakan Keamanan — SIMPAN WA

## Melaporkan Kerentanan

Jangan buka issue publik untuk kerentanan aktif, detail eksploitasi, token, atau kredensial.
Laporkan lewat GitHub Security Advisory atau kontak maintainer repositori secara privat.

## Cakupan Keamanan

Yang sudah diterapkan:

- Autentikasi web dengan rate limiting (`RATE_LIMIT_LOGIN`, bawaan 10 percobaan/menit)
- Rate limiting endpoint API (`RATE_LIMIT_API`, bawaan 120/menit) dan endpoint kirim WhatsApp (`RATE_LIMIT_WA_SEND`, bawaan 30/menit)
- Endpoint AI dengan rate limiting tambahan
- Webhook WhatsApp dilindungi header `X-WA-Secret`; `WA_SECRET` wajib diisi melalui `.env` (tidak ada default hardcoded)
- Role-based access control dan pembatasan data berdasarkan wilayah
- Security headers pada respons web/API: CSP, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, serta HSTS saat HTTPS
- `SEED_ADMIN_PASSWORD` minimal 12 karakter saat seeding
- Deduplikasi pesan webhook (`wa_message_id` dan `dedup_hash`) untuk mencegah data ganda

## Batasan yang Perlu Diketahui

- Data percakapan (PII) disimpan di database tanpa enkripsi tingkat aplikasi; sidecar WhatsApp mengakses database yang sama
- Belum ada verifikasi email, reset password mandiri, atau 2FA
- Audit log aktivitas admin tersedia melalui model `ActivityLog`, namun belum mencakup seluruh aksi sensitif
- Fitur AI mengirim data ke provider eksternal (Groq, Gemini, OpenRouter, DeepSeek, dst.); aktifkan hanya jika diperlukan

## Sebelum Deploy Produksi

1. Salin `.env.example` ke `.env`, isi semua variabel wajib
2. Atur `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_KEY` acak
3. Ganti `WA_SECRET` dengan nilai acak minimal 32 karakter; samakan di `wa-sidecar/.env`
4. Ganti `SEED_ADMIN_PASSWORD` dengan password kuat; hapus akun default setelah provisioning
5. Aktifkan HTTPS di belakang reverse proxy (CSP & HSTS akan menyesuaikan)
6. Batasi origin yang diizinkan pada konfigurasi CORS/sidecar
7. Aktifkan Redis untuk cache dan queue
8. Atur backup database harian secara terenkripsi
9. Uji `php artisan chats:prune --dry-run` sebelum mengaktifkan retensi otomatis
10. Jangan pernah commit `.env`, `auth.json`, kunci API, atau dump database
