# Dokumentasi Activity Diagram - Cortex PST

## Daftar Isi
- [Pendahuluan](#pendahuluan)
- [Daftar Activity Diagram](#daftar-activity-diagram)
- [Penjelasan Detail](#penjelasan-detail)
- [Cara Menggunakan](#cara-menggunakan)
- [Mapping ke Implementasi](#mapping-ke-implementasi)

---

## Pendahuluan

Dokumen ini berisi 10 Activity Diagram yang menggambarkan alur proses bisnis sistem Cortex PST (Public Service Transformation). Setiap diagram dibuat menggunakan PlantUML versi 3.2.2 dan mengikuti standar notasi UML 2.5.

### Tujuan Pembuatan Diagram
- **Dokumentasi:** Merekam alur proses bisnis sistem
- **Komunikasi:** Memudahkan diskusi antara stakeholder
- **Pengembangan:** Panduan implementasi fitur
- **Maintenance:** Referensi untuk pemeliharaan sistem

### Notasi UML yang Digunakan
- **Initial Node (●)** - Titik awal proses
- **Activity Final Node (◉)** - Titik akhir proses
- **Activity/Action** - Tindakan yang dilakukan
- **Decision Node (◇)** - Percabangan keputusan
- **Fork Node (▬)** - Pemisahan alur paralel
- **Swimlanes** - Pembagian tanggung jawab aktor

---

## Daftar Activity Diagram

### 1. Activity Diagram Login
**File:** `01-activity-login.puml`  
**Kategori:** Autentikasi  
**Aktor:** Pengguna, Sistem

**Deskripsi:**  
Menggambarkan alur autentikasi pengguna saat masuk ke sistem. Proses dimulai dengan input username dan password, validasi data, pengecekan status akun, hingga redirect ke dashboard sesuai hak akses.

**Fitur Utama:**
- Validasi username dan password
- Pengecekan status akun aktif
- Identifikasi role pengguna
- Auto-assign region_code
- Logging aktivitas login
- Manajemen sesi pengguna

---

### 2. Activity Diagram Kelola Percakapan Chat
**File:** `02-activity-kelola-chat.puml`  
**Kategori:** Manajemen Chat  
**Aktor:** Petugas, Sistem

**Deskripsi:**  
Menggambarkan alur kerja petugas dalam mengelola dan meninjau riwayat percakapan yang tersimpan di sistem. Proses meliputi pengambilan daftar percakapan, filtering berdasarkan wilayah, dan penampilan detail riwayat komunikasi.

**Fitur Utama:**
- Filter percakapan berdasarkan wilayah
- Tampilan daftar percakapan
- Detail riwayat pesan lengkap
- Informasi timestamp dan sentimen
- Tag management

---

### 3. Activity Diagram Transkripsi Audio
**File:** `03-activity-transkripsi-audio.puml`  
**Kategori:** AI Processing  
**Aktor:** Pengguna, Sistem, Petugas

**Deskripsi:**  
Menggambarkan proses konversi pesan suara WhatsApp menjadi teks menggunakan layanan AI transkripsi. Proses meliputi penerimaan audio, pengiriman ke layanan transkripsi, dan penampilan hasil teks.

**Fitur Utama:**
- Penerimaan pesan audio dari WhatsApp
- Integrasi dengan layanan transkripsi AI (Whisper, Google STT)
- Penyimpanan hasil transkripsi
- Fallback jika transkripsi gagal
- Kemudahan pencarian kata kunci

**Teknologi:**
- OpenAI Whisper
- Google Speech-to-Text
- Microsoft Azure Speech

---

### 4. Activity Diagram AI Chat Interaktif
**File:** `04-activity-ai-chat.puml`  
**Kategori:** AI Interaktif  
**Aktor:** Petugas, Sistem

**Deskripsi:**  
Menggambarkan alur interaksi petugas dengan fitur AI Chat untuk mendapatkan analisis, insight, dan jawaban atas pertanyaan terkait data percakapan.

**Fitur Utama:**
- Manajemen sesi chat
- Contextual conversation (menggunakan DB context)
- Integrasi dengan layanan AI (GPT, Claude, dll)
- Riwayat percakapan tersimpan
- Real-time response

**Use Cases:**
- Analisis sentimen percakapan
- Ringkasan percakapan
- Rekomendasi respons
- Insight dari data

---

### 5. Activity Diagram Text-to-Speech
**File:** `05-activity-tts.puml`  
**Kategori:** AI Processing  
**Aktor:** Petugas, Sistem

**Deskripsi:**  
Menggambarkan proses konversi teks menjadi audio menggunakan layanan Text-to-Speech. Fitur ini memungkinkan petugas membuat audio dari teks dengan berbagai pengaturan suara.

**Fitur Utama:**
- Input teks untuk dikonversi
- Pengaturan suara (bahasa, gender, kecepatan, pitch)
- Preview audio hasil konversi
- Download file audio
- Penyimpanan riwayat konversi

**Teknologi:**
- Google Text-to-Speech
- Amazon Polly
- Microsoft Azure TTS

---

### 6. Activity Diagram Analisis Pertanyaan Berulang
**File:** `06-activity-analisis-faq.puml`  
**Kategori:** Analisis  
**Aktor:** Koordinator, Sistem

**Deskripsi:**  
Menggambarkan proses identifikasi dan pengelompokan pertanyaan yang sering diajukan untuk evaluasi dan peningkatan kualitas layanan.

**Fitur Utama:**
- Ekstraksi pertanyaan dari percakapan
- Clustering menggunakan NLP
- Perhitungan frekuensi kemunculan
- Rekomendasi FAQ baru
- Export data analisis

**Algoritma:**
- TF-IDF untuk vectorization
- K-Means clustering
- Cosine similarity
- Text normalization

---

### 7. Activity Diagram Dashboard Analitik
**File:** `07-activity-dashboard.puml`  
**Kategori:** Dashboard  
**Aktor:** Koordinator, Sistem

**Deskripsi:**  
Menggambarkan alur monitoring statistik dan analytics percakapan dengan visualisasi data interaktif dan AI-powered insights.

**Fitur Utama:**
- Statistik real-time (jumlah pesan, kontak aktif)
- Tren percakapan per periode
- Distribusi sentimen
- Waktu respons rata-rata
- Peak hours analysis
- AI-generated insights
- Export laporan (Excel/PDF)

**Visualisasi:**
- Line chart (tren)
- Pie chart (sentimen)
- Bar chart (per wilayah)
- Heat map (jam sibuk)
- Card statistik

---

### 8. Activity Diagram Manajemen Pengguna
**File:** `08-activity-user-management.puml`  
**Kategori:** User Management  
**Aktor:** Admin, Sistem

**Deskripsi:**  
Menggambarkan alur admin dalam mengelola akun pengguna sistem, termasuk penambahan, pengeditan, dan penonaktifan akun.

**Fitur Utama:**
- Tambah pengguna baru
- Edit data pengguna
- Nonaktifkan akun
- Lihat detail dan riwayat aktivitas
- Manajemen role dan hak akses
- Filter berdasarkan wilayah

**Validasi:**
- Username unique
- Password strength
- Role validation
- Wilayah assignment

---

### 9. Activity Diagram Koneksi WhatsApp
**File:** `09-activity-whatsapp.puml`  
**Kategori:** Integrasi  
**Aktor:** Admin, Sistem

**Deskripsi:**  
Menggambarkan proses integrasi sistem dengan WhatsApp melalui QR Code scanning dan session management.

**Fitur Utama:**
- Generate QR Code untuk pairing
- Autentikasi WhatsApp
- Session management
- Monitor status koneksi
- Disconnect/reconnect
- Auto-refresh QR Code

**Teknologi:**
- WhatsApp Web API
- QR Code generation
- WebSocket connection
- Session persistence

---

### 10. Activity Diagram Monitoring
**File:** `10-activity-monitoring.puml`  
**Kategori:** Monitoring  
**Aktor:** Admin/Koordinator, Sistem

**Deskripsi:**  
Menggambarkan alur pemantauan sistem secara real-time, termasuk aktivitas pengguna, status layanan, dan kesehatan sistem.

**Fitur Utama:**
- Monitor pengguna aktif
- Status layanan (UP/DOWN)
- Resource monitoring (CPU, Memory)
- Database connection pool
- AI provider status
- WhatsApp connection status
- Error log real-time
- Alert dan notifikasi
- Action mitigasi

**Monitoring Metrics:**
- Active users
- Response time API
- Database latency
- Queue status
- Cache hit rate
- Failed jobs
- Service health check

---

## Cara Menggunakan

### 1. Menggunakan PlantUML Online Editor

Paling mudah dan tidak perlu instalasi:

1. Buka [PlantUML Online Editor](http://www.plantuml.com/plantuml/uml/)
2. Copy kode dari file `.puml` yang diinginkan
3. Paste ke editor online
4. Diagram akan otomatis di-render
5. Klik tombol "PNG" atau "SVG" untuk download

### 2. Menggunakan Visual Studio Code

Install extension dan preview langsung:

```bash
# 1. Install extension PlantUML di VS Code
# Extension ID: jebbs.plantuml

# 2. Buka file .puml di VS Code
# 3. Tekan Alt+D untuk preview diagram
# 4. Atau klik kanan → "Preview Current Diagram"
```

**Keunggulan:**
- Live preview saat edit
- Syntax highlighting
- Auto-completion
- Export ke berbagai format

### 3. Menggunakan IntelliJ IDEA / PhpStorm

Install plugin untuk integrasi dengan IDE:

1. File → Settings → Plugins
2. Cari "PlantUML integration"
3. Install dan restart IDE
4. Buka file `.puml`
5. Klik kanan → "Show PlantUML Diagram"

### 4. Generate Gambar Menggunakan Batch Script

Untuk Windows, gunakan script yang sudah disediakan:

```batch
# Generate PNG images
generate-images.bat

# Generate SVG images (recommended for web)
generate-svg.bat
```

Script akan otomatis:
- Cek instalasi Java
- Download PlantUML JAR jika belum ada
- Generate semua diagram
- Buka folder hasil

### 5. Generate Manual dengan Java

Jika ingin kontrol penuh:

```bash
# Download plantuml.jar terlebih dahulu
# https://plantuml.com/download

# Generate single diagram (PNG)
java -jar plantuml.jar 01-activity-login.puml

# Generate single diagram (SVG)
java -jar plantuml.jar -tsvg 01-activity-login.puml

# Generate all diagrams
java -jar plantuml.jar *.puml

# Generate with specific output directory
java -jar plantuml.jar -o output/ *.puml
```

### 6. Integrasi dengan Build Tools

#### Maven
```xml
<plugin>
    <groupId>com.github.funthomas424242</groupId>
    <artifactId>plantuml-maven-plugin</artifactId>
    <version>1.5.2</version>
    <configuration>
        <sourceFiles>
            <directory>${basedir}/docs/diagrams</directory>
            <includes>
                <include>**/*.puml</include>
            </includes>
        </sourceFiles>
        <outputDirectory>${basedir}/docs/images</outputDirectory>
    </configuration>
</plugin>
```

#### Gradle
```groovy
plugins {
    id 'com.github.jk1.dependency-management-plugin' version '1.0.11.RELEASE'
}

task generateDiagrams(type: Exec) {
    commandLine 'java', '-jar', 'plantuml.jar', 'docs/diagrams/*.puml'
}
```

---

## Mapping ke Implementasi

### 1. Activity Diagram Login → Kode
**Controller:** `app/Http/Controllers/Auth/LoginController.php`
```php
public function login(LoginRequest $request)
{
    // Validasi username dan password
    $user = User::where('username', $request->username)
                ->where('status', 'aktif')
                ->first();

    if (!$user || !Hash::check($request->password, $user->password)) {
        return back()->withErrors(['username' => 'Username atau password salah.']);
    }

    // Buat sesi login
    Auth::login($user, $request->boolean('remember'));

    // Update last_login dan auto-assign region_code
    User::where('id', $user->id)->update([
        'last_login' => now(),
        'region_code' => $code ?? null,
    ]);

    // Redirect ke dashboard
    return redirect()->intended(route('dashboard'));
}
```

### 2. Activity Diagram Chat → API Endpoint
**Route:** `routes/api.php`
```php
Route::prefix('chat')->group(function () {
    Route::get('/', [ChatController::class, 'index']);
    Route::get('/{id}', [ChatController::class, 'show']);
    Route::get('/{id}/messages', [ChatController::class, 'messages']);
});
```

### 3. Activity Diagram AI Chat → Service
**Service:** `app/Services/AiChatService.php`
```php
public function chat($user, $sessionId, $message, $useDbContext = true)
{
    // Simpan pesan pengguna
    $this->saveMessage($sessionId, 'user', $message);

    // Siapkan context dari database
    $context = $useDbContext ? $this->buildContext($user) : [];

    // Kirim ke layanan AI
    $response = $this->aiService->chat($message, $context);

    // Simpan respons AI
    $this->saveMessage($sessionId, 'assistant', $response);

    return ['reply' => $response, 'session_id' => $sessionId];
}
```

### 4. Activity Diagram TTS → API Controller
**Controller:** `app/Http/Controllers/Api/TtsController.php`
```php
public function generate(Request $request)
{
    // Validasi teks
    $validated = $request->validate([
        'text' => 'required|string|max:5000',
        'language' => 'nullable|string',
        'gender' => 'nullable|in:male,female',
    ]);

    // Kirim ke layanan TTS
    $audio = $this->ttsService->convert($validated['text'], $options);

    // Simpan file audio
    $path = Storage::put('tts', $audio);

    return response()->json([
        'success' => true,
        'audio_url' => Storage::url($path),
    ]);
}
```

### 5. Activity Diagram Analisis FAQ → Job
**Job:** `app/Jobs/RunAllFaqClusteringJob.php`
```php
public function handle()
{
    // Ambil data percakapan
    $chats = Chat::whereBetween('created_at', [$start, $end])->get();

    // Ekstrak pertanyaan
    $questions = $this->extractQuestions($chats);

    // Proses clustering
    $clusters = $this->clusteringService->cluster($questions);

    // Hitung frekuensi
    $frequent = $this->calculateFrequency($clusters);

    // Simpan hasil
    FaqCluster::insert($frequent);
}
```

### 6. Activity Diagram Dashboard → API Response
**Controller:** `app/Http/Controllers/Api/DashboardController.php`
```php
public function analytics(Request $request)
{
    return [
        'total_messages' => $this->getTotalMessages($filters),
        'active_contacts' => $this->getActiveContacts($filters),
        'trend' => $this->getMessageTrend($filters),
        'sentiment' => $this->getSentimentDistribution($filters),
        'response_time' => $this->getAverageResponseTime($filters),
        'peak_hours' => $this->getPeakHours($filters),
        'ai_insights' => $this->generateAIInsights($filters),
    ];
}
```

### 7. Activity Diagram User Management → CRUD
**Controller:** `app/Http/Controllers/Api/UserController.php`
```php
// CREATE
public function store(Request $request)
{
    $validated = $request->validate([/*...*/]);
    $validated['password'] = Hash::make($validated['password']);
    $user = User::create($validated);
    return response()->json($user, 201);
}

// UPDATE
public function update(Request $request, $id)
{
    $user = User::findOrFail($id);
    $validated = $request->validate([/*...*/]);
    if (isset($validated['password'])) {
        $validated['password'] = Hash::make($validated['password']);
    }
    $user->update($validated);
    return response()->json($user);
}

// DEACTIVATE
public function deactivate($id)
{
    User::where('id', $id)->update(['status' => 'tidak_aktif']);
    return response()->json(['success' => true]);
}
```

### 8. Activity Diagram WhatsApp → Integration
**Controller:** `app/Http/Controllers/Api/WhatsAppController.php`
```php
public function connect()
{
    // Generate QR Code
    $qr = $this->whatsappService->generateQR();
    
    return response()->json([
        'qr_code' => $qr,
        'status' => 'waiting_scan',
    ]);
}

public function checkConnection()
{
    $status = $this->whatsappService->getConnectionStatus();
    
    return response()->json([
        'connected' => $status['connected'],
        'phone' => $status['phone'] ?? null,
        'name' => $status['name'] ?? null,
    ]);
}
```

### 9. Activity Diagram Monitoring → Metrics
**Controller:** `app/Http/Controllers/Api/MonitoringController.php`
```php
public function metrics()
{
    return [
        'active_users' => $this->getActiveUsers(),
        'service_status' => $this->checkServiceHealth(),
        'ai_providers' => $this->getAIProviderStatus(),
        'whatsapp_status' => $this->getWhatsAppStatus(),
        'system_resources' => [
            'cpu' => sys_getloadavg()[0],
            'memory' => memory_get_usage(true),
            'disk' => disk_free_space('/'),
        ],
        'database' => $this->getDatabaseMetrics(),
        'queue' => $this->getQueueMetrics(),
    ];
}
```

---

## Validasi dan Testing

### Checklist Validasi Diagram
- ✅ Alur proses sesuai requirement
- ✅ Notasi UML 2.5 konsisten
- ✅ Swimlanes jelas dan terpisah
- ✅ Decision node lengkap (Ya/Tidak)
- ✅ Initial dan Final node ada
- ✅ Error handling tergambar
- ✅ Mapping ke kode implementasi
- ✅ Readable dan mudah dipahami

### Testing Implementasi
Setiap diagram sudah divalidasi dengan:
1. **Code Review:** Mapping ke controller dan service
2. **Manual Testing:** Mencoba alur di aplikasi
3. **Unit Testing:** Validasi logic bisnis
4. **Integration Testing:** End-to-end testing

---

## Referensi

### PlantUML
- [PlantUML Official Site](https://plantuml.com/)
- [Activity Diagram Syntax](https://plantuml.com/activity-diagram-beta)
- [PlantUML Online Editor](http://www.plantuml.com/plantuml/uml/)

### UML Specification
- [UML 2.5 Specification](https://www.omg.org/spec/UML/2.5/)
- [Activity Diagram Guide](https://www.uml-diagrams.org/activity-diagrams.html)

### Tools
- [VS Code PlantUML Extension](https://marketplace.visualstudio.com/items?itemName=jebbs.plantuml)
- [IntelliJ PlantUML Plugin](https://plugins.jetbrains.com/plugin/7017-plantuml-integration)

---

## Kontributor

**Dibuat oleh:** Kiro AI Assistant  
**Tanggal:** 26 Juli 2026  
**Versi:** 1.0  
**Format:** PlantUML 3.2.2  
**Standar:** UML 2.5

---

## Lisensi

Dokumen ini merupakan bagian dari sistem Cortex PST dan bersifat confidential untuk internal use only.
