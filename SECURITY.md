# Kebijakan Keamanan

## Melaporkan kerentanan
Jangan buka issue publik untuk kerentanan aktif. Laporkan lewat GitHub Security Advisory atau kontak maintainer repo secara privat.

## Catatan keamanan penting
- Jangan commit `.env`, kunci API, token WA, dump database, atau log percakapan.
- `WA_SECRET` wajib nilai acak yang kuat dan sama antara Laravel dan `wa-sidecar/.env`.
- `SEED_ADMIN_PASSWORD` wajib diisi saat seeding; jangan pakai password default lemah.
- Endpoint webhook WA (`/api/wa/incoming`, `/api/wa/heartbeat`, `/api/wa/log-audit`) memerlukan header `X-WA-Secret`.
- Aplikasi memproses data percakapan/PII; batasi akses per peran dan wilayah, gunakan HTTPS di produksi, dan putar kunci bila bocor.
