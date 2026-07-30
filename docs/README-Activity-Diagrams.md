# Activity Diagrams - Cortex PST

Dokumen ini berisi 10 Activity Diagram yang menggambarkan alur proses bisnis sistem Cortex PST dalam format PlantUML.

## Daftar Activity Diagram

1. **Activity Diagram Login** - Alur autentikasi pengguna
2. **Activity Diagram Kelola Percakapan Chat** - Alur pengelolaan riwayat percakapan
3. **Activity Diagram Transkripsi Audio** - Alur konversi pesan suara menjadi teks
4. **Activity Diagram AI Chat Interaktif** - Alur interaksi dengan fitur AI Chat
5. **Activity Diagram Text-to-Speech** - Alur konversi teks menjadi audio
6. **Activity Diagram Analisis Pertanyaan Berulang** - Alur identifikasi FAQ
7. **Activity Diagram Dashboard Analitik** - Alur monitoring statistik
8. **Activity Diagram Manajemen Pengguna** - Alur pengelolaan akun pengguna
9. **Activity Diagram Koneksi WhatsApp** - Alur integrasi dengan WhatsApp
10. **Activity Diagram Monitoring** - Alur pemantauan sistem

## Cara Menggunakan

### 1. Menggunakan PlantUML Online

Buka [PlantUML Online Editor](http://www.plantuml.com/plantuml/uml/) dan copy-paste kode diagram yang ingin Anda lihat.

### 2. Menggunakan VS Code

Install extension **PlantUML** di VS Code:
1. Buka VS Code
2. Go to Extensions (Ctrl+Shift+X)
3. Cari "PlantUML"
4. Install extension oleh jebbs
5. Buka file `activity-diagrams.puml`
6. Tekan `Alt+D` untuk preview diagram

### 3. Menggunakan IntelliJ IDEA / PhpStorm

Install plugin **PlantUML integration**:
1. File → Settings → Plugins
2. Cari "PlantUML integration"
3. Install dan restart IDE
4. Buka file `activity-diagrams.puml`
5. Klik kanan → Show PlantUML Diagram

### 4. Generate Image Files

Untuk menghasilkan file gambar (PNG/SVG):

```bash
# Install PlantUML (memerlukan Java)
# Windows (menggunakan chocolatey):
choco install plantuml

# Generate PNG
java -jar plantuml.jar activity-diagrams.puml

# Generate SVG
java -jar plantuml.jar -tsvg activity-diagrams.puml
```

## Struktur Diagram

Setiap Activity Diagram mengikuti notasi UML 2.5 standar dengan elemen:

- **Initial Node (●)** - Titik awal proses
- **Activity Final Node (◉)** - Titik akhir proses
- **Activity** - Aktivitas/tindakan yang dilakukan
- **Action** - Aksi spesifik dalam sistem
- **Decision Node (◇)** - Percabangan keputusan
- **Fork Node (▬)** - Pemisahan alur paralel
- **Swimlanes** - Pemisah aktor (Pengguna, Sistem, Admin, dll)

## Keterangan Warna

- **Biru** (#E3F2FD) - Login & Autentikasi
- **Hijau** (#E8F5E9) - Manajemen Chat & WhatsApp
- **Orange** (#FFF3E0) - Proses AI (Transkripsi, TTS)
- **Ungu** (#F3E5F5) - AI Chat Interaktif
- **Cyan** (#E1F5FE) - Text-to-Speech
- **Pink** (#FCE4EC) - Analisis & FAQ
- **Indigo** (#E8EAF6) - Dashboard & Reporting
- **Teal** (#E0F2F1) - Manajemen Pengguna
- **Kuning** (#FFF9C4) - Monitoring & System Health

## Catatan Implementasi

Diagram-diagram ini dibuat berdasarkan:
- Struktur kode di `app/Http/Controllers/`
- Routes yang didefinisikan di `routes/web.php`
- Model dan relasi di `app/Models/`
- Business logic di `app/Services/`

### Mapping ke Kode:

1. **Login** → `LoginController.php`
2. **Chat** → `ChatController.php`, `PageController@chat()`
3. **AI Chat** → `AIChatController.php`, `AiChatService.php`
4. **TTS** → `TtsController.php`
5. **Analisis** → `AnalisisController.php`, `FaqController.php`
6. **Dashboard** → `DashboardController.php`
7. **User Management** → `UserController.php`
8. **WhatsApp** → `WhatsAppController.php`
9. **Monitoring** → `MonitoringController.php`, `HealthController.php`

## Validasi Diagram

Semua diagram telah divalidasi berdasarkan:
- ✅ Alur bisnis yang sesuai dengan requirement
- ✅ Konsistensi dengan implementasi kode
- ✅ Standar notasi UML 2.5
- ✅ Best practices PlantUML

## Referensi

- [PlantUML Activity Diagram Syntax](https://plantuml.com/activity-diagram-beta)
- [UML 2.5 Specification](https://www.omg.org/spec/UML/2.5/)
- [PlantUML Online Server](http://www.plantuml.com/plantuml/)

---

**Versi:** 1.0  
**Tanggal:** 26 Juli 2026  
**Dibuat oleh:** Kiro AI Assistant  
**Format:** PlantUML 3.2.2
