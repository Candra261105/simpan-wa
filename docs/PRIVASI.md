# Pengelolaan Data Pribadi dan SOP Pemulihan

Dokumen teknis ini mendukung, bukan menyatakan sertifikasi kepatuhan UU No. 27
Tahun 2022 tentang Pelindungan Data Pribadi. Pengelola menetapkan dasar pemrosesan,
tujuan, pemberitahuan privasi, hak subjek data dan penanganan insiden.

## Data dan akses

- Nomor/nama kontak, pesan, transkripsi dan ringkasan chat dienkripsi di aplikasi.
- Catatan internal dan ringkasan percakapan juga terenkripsi.
- Isi variabel template usage terenkripsi; riwayat hanya memperlihatkan nama variabel/nomor tersamarkan.
- FAQ/template draf dapat berasal dari percakapan: reviewer wajib menghapus PII
  dan memastikan jawaban benar sebelum diterbitkan.
- Lampiran hanya diakses petugas yang berhak, dicatat melalui audit. Gunakan
  enkripsi volume, TLS dan backup terenkripsi untuk file biner.
- Jangan menyalin kunci/session/log/data asli ke repositori, issue atau staging.

## Retensi dan penghapusan

`chats:prune --dry-run --days=180` memperlihatkan cakupan tanpa menghapus.
`chats:prune --days=180` memusnahkan chat lama termasuk soft-deleted, indeks
pencarian, relasi terkait, lampiran dan ringkasan kontak yang tidak tersisa.
Tombol hapus UI hanya soft-delete. Sesuaikan retensi audit, FAQ draf, ekspor,
backup dan data turunan lain menurut keputusan pengelola; retensi chat saja
tidak otomatis menghapus semua salinan data turunan.

## AI dan pihak ketiga

Persetujuan instansi diperlukan sebelum mengirim teks ke provider eksternal.
Batasi data konteks, kontrak pemrosesan, lokasi pemrosesan, retensi provider,
dan akses kunci API. Model AI bukan sumber kebenaran dan confidence bukan
jaminan. Gunakan knowledge yang sudah direview atau petugas manusia.

## Backup dan uji pemulihan

1. Jadwalkan `backup:database` (bawaan 01:30), pantau exit status dan kapasitas.
2. Simpan salinan terenkripsi off-host/S3 dengan kredensial terbatas dan retensi.
3. Simpan `APP_KEY` serta `BACKUP_ENCRYPTION_KEY` terpisah dan terbatas.
4. Unduh satu backup ke mesin pemulihan terisolasi.
5. `php artisan backup:decrypt backup.sql.gz.enc restore.sql`
   memverifikasi integritas dan menulis SQL baru, **tanpa mengakses database**.
6. Administrator mengimpor SQL hanya ke database pemulihan baru. Jangan memakai
   hosting/database sekolah sebagai target uji.
7. Verifikasi jumlah/relasi data serta dekripsi contoh sintetis, dokumentasikan
   waktu pemulihan dan hasilnya. Hapus SQL plaintext setelah uji sesuai SOP.

Rotasi secret sidecar: pasang secret baru, terima secret lama melalui
`WA_SECRET_PREVIOUS` sementara, restart kedua layanan, verifikasi, lalu hapus
secret lama. Rotasi `APP_KEY` memerlukan migrasi data; jangan sekadar mengganti nilai.
