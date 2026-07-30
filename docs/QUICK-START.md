# 🚀 Quick Start - Activity Diagrams

## File yang Tersedia

### 📁 Struktur Folder
```
docs/
├── activity-diagrams.puml              # Semua diagram dalam 1 file
├── README-Activity-Diagrams.md         # Panduan singkat
├── ACTIVITY-DIAGRAMS-DOCUMENTATION.md  # Dokumentasi lengkap
├── QUICK-START.md                      # File ini
└── diagrams/
    ├── 01-activity-login.puml          # Diagram Login
    ├── 02-activity-kelola-chat.puml    # Diagram Kelola Chat
    ├── 03-activity-transkripsi-audio.puml  # Diagram Transkripsi
    ├── 04-activity-ai-chat.puml        # Diagram AI Chat
    ├── 05-activity-tts.puml            # Diagram Text-to-Speech
    ├── 06-activity-analisis-faq.puml   # Diagram Analisis FAQ
    ├── 07-activity-dashboard.puml      # Diagram Dashboard
    ├── 08-activity-user-management.puml # Diagram User Management
    ├── 09-activity-whatsapp.puml       # Diagram WhatsApp
    ├── 10-activity-monitoring.puml     # Diagram Monitoring
    ├── generate-images.bat             # Script generate PNG
    ├── generate-svg.bat                # Script generate SVG
    └── index.html                      # Web viewer
```

## ⚡ Cara Tercepat

### Option 1: Online (Termudah - Tanpa Instalasi)
1. Buka [PlantUML Online](http://www.plantuml.com/plantuml/uml/)
2. Copy isi file `.puml` yang ingin dilihat
3. Paste di editor
4. Lihat hasilnya langsung

### Option 2: Web Viewer (Paling Praktis)
1. Buka file `docs/diagrams/index.html` di browser
2. Klik diagram yang ingin dilihat
3. Download file PUML atau view online

### Option 3: VS Code (Untuk Developer)
1. Install extension "PlantUML" di VS Code
2. Buka file `.puml`
3. Tekan `Alt+D` untuk preview

### Option 4: Generate Image (Untuk Dokumentasi)
```batch
# Masuk ke folder diagrams
cd docs\diagrams

# Generate PNG
generate-images.bat

# Generate SVG (recommended)
generate-svg.bat
```

## 📋 Daftar 10 Activity Diagram

| No | Nama Diagram | File | Kategori |
|----|--------------|------|----------|
| 1 | Login | `01-activity-login.puml` | Autentikasi |
| 2 | Kelola Chat | `02-activity-kelola-chat.puml` | Manajemen |
| 3 | Transkripsi Audio | `03-activity-transkripsi-audio.puml` | AI Processing |
| 4 | AI Chat Interaktif | `04-activity-ai-chat.puml` | AI Interaktif |
| 5 | Text-to-Speech | `05-activity-tts.puml` | AI Processing |
| 6 | Analisis FAQ | `06-activity-analisis-faq.puml` | Analisis |
| 7 | Dashboard Analitik | `07-activity-dashboard.puml` | Dashboard |
| 8 | Manajemen Pengguna | `08-activity-user-management.puml` | User Management |
| 9 | Koneksi WhatsApp | `09-activity-whatsapp.puml` | Integrasi |
| 10 | Monitoring | `10-activity-monitoring.puml` | Monitoring |

## 🎨 Kode Warna

- 🔵 **Biru** - Autentikasi & Login
- 🟢 **Hijau** - Manajemen Chat & WhatsApp
- 🟠 **Orange** - AI Processing (Transkripsi)
- 🟣 **Ungu** - AI Chat Interaktif
- 🔷 **Cyan** - Text-to-Speech
- 🔴 **Pink** - Analisis & FAQ
- 💙 **Indigo** - Dashboard & Reporting
- 💚 **Teal** - User Management
- 🟡 **Kuning** - Monitoring & System

## 📖 Dokumentasi

- **Panduan Singkat:** Baca `README-Activity-Diagrams.md`
- **Dokumentasi Lengkap:** Baca `ACTIVITY-DIAGRAMS-DOCUMENTATION.md`
- **Web Viewer:** Buka `diagrams/index.html`

## 💡 Tips

1. **Untuk Presentasi:** Generate SVG (scalable, kualitas tinggi)
2. **Untuk Dokumentasi:** Generate PNG (compatible)
3. **Untuk Edit:** Gunakan VS Code dengan PlantUML extension
4. **Untuk Share:** Gunakan PlantUML Online Editor

## 🔧 Requirements

### Untuk Viewing
- **Browser** (untuk index.html)
- **Text Editor** (untuk lihat source)
- **Internet** (untuk online editor)

### Untuk Generate Image
- **Java JRE 8+** ([download](https://www.java.com/download/))
- **plantuml.jar** (auto-download by script)

## ❓ Troubleshooting

### Diagram tidak muncul di VS Code?
```bash
# Install Java dulu
# Install PlantUML extension
# Restart VS Code
```

### Generate image error?
```bash
# Pastikan Java terinstall
java -version

# Download plantuml.jar manual jika perlu
# https://plantuml.com/download
```

### QR Code tidak muncul di PlantUML?
PlantUML standar tidak support QR Code generation. Untuk diagram WhatsApp, fokus ke alur prosesnya saja.

## 📞 Support

Untuk pertanyaan atau issue, hubungi tim development Cortex PST.

---

**Quick Start Guide v1.0**  
**Created:** 26 Juli 2026  
**Format:** PlantUML 3.2.2
