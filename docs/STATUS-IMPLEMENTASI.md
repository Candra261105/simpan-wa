# Cakupan Implementasi Master Plan

Status ini membedakan implementasi kode dengan penerimaan operasional. Identitas
aplikasi SIMPAN WA dan logo BPS Provinsi Kepulauan Bangka Belitung tetap dipertahankan.

| Domain | Implementasi kode |
|---|---|
| A1–A8 | Secret melalui konfigurasi, enkripsi PII, audit, retensi, rate limit, header keamanan, dedup dan HTTPS/allowlist |
| B1–B2 | Redis/Horizon, webhook/bot/analisis/PDF queue, cache knowledge/template dan invalidasi |
| B3–B5 | Cursor endpoint chat, pagination kontak di SQL, eager loading, indeks, soft-delete; endpoint lama lain masih perlu profil beban sesuai skala |
| B6–B8 | AI failover/circuit breaker, health, batas media/MIME, lampiran terautentikasi |
| C1–C7 | Pub/sub status/typing opsional, ACK async, interval kirim, reconnect/backoff, QR refresh, dedup |
| D1–D6 | TF-IDF/cosine lokal, jadwal harian, confidence, template draf, fuzzy/token search, versi/review FAQ dan halaman pengelolaan |
| E1–E5 | Variabel/kategori, preview, pilihan bernomor, template dari cluster, riwayat tersamarkan |
| F1–F6 | Multi-provider, konteks admin dibatasi 10 pesan, eskalasi keyword/sentimen, bot reviewed-knowledge, summary selesai/stale |
| G konkret | Inbox, navigasi, prioritas/sentimen, assign, eskalasi, catatan, template, lease antartim, dark mode |
| H1–H6 | Gate CI, image FPM/Nginx/Chromium, log/request-id, alert webhook, backup/dekripsi, panduan staging terpisah |
| I1–I3 | SOP data pribadi, UI utama Indonesia, format nomor Indonesia; bukan sertifikasi UU PDP |

## Batasan yang tidak disamarkan sebagai selesai

- Belum melakukan rollout, scan QR, pengiriman WA nyata, uji beban institusi atau
  restore database instansi. Dibutuhkan konfigurasi privat dan UAT administrator.
- Fuzzy search lokal dibatasi kandidat; bukan indeks Meilisearch/Algolia untuk
  puluhan juta knowledge item. Cursor belum mengganti semua endpoint lama.
- Tombol bernomor bukan interactive button native Business API.
- Lease membantu mencegah collision; bukan jaminan exactly-once pada timeout jaringan.
- Inspirasi tambahan (booking meeting, flow builder visual, public widget,
  rating after-chat dan mention/notifikasi @petugas) bukan modul yang sudah tersedia.
- Alert berupa webhook generik; email/WhatsApp memerlukan penyedia notifikasi
  dan konfigurasi tambahan. Monitoring host mati harus dari luar host.
- Komponen bot Pepesan lama tidak dipakai di jalur runtime yang didukung; pemrosesan
  bot resmi ada di job Laravel dengan review knowledge. Dependency Pepesan dilepas.
- Kunci, database, volume staging/produksi dan kebijakan provider ditetapkan
  administrator; tidak diubah otomatis oleh pekerjaan ini.

Lulus CI berarti kandidat rilis teruji otomatis, bukan izin untuk langsung
memproses data produksi tanpa gate pada `DEPLOYMENT.md`.
