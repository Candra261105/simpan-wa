# 📋 Panduan Pemasangan Tabel AI Chats

Dokumentasi ini menjelaskan langkah-langkah memasang tabel data `ai_chats` di halaman Laravel Anda.

---

## 🎯 Tujuan

Menampilkan data dari tabel database `ai_chats` dalam bentuk tabel HTML yang dapat di-include ke halaman mana saja.

---

## 📦 Komponen yang Dibutuhkan

1. **Database Table:** `ai_chats`
2. **Controller:** `PageController.php` (atau controller lain)
3. **View Partial:** `resources/views/ai-chats/table.blade.php`
4. **View Halaman:** Halaman yang akan menampilkan tabel (contoh: `tts/index.blade.php`)
5. **Route:** Route untuk mengakses halaman

---

## 🛠️ Langkah-Langkah Pemasangan

### **LANGKAH 1: Siapkan Tabel Database**

Pastikan tabel `ai_chats` sudah ada di database dengan struktur:

```sql
CREATE TABLE ai_chats (
    id INT PRIMARY KEY AUTO_INCREMENT,
    session_id VARCHAR(255),
    session_uuid VARCHAR(255),
    user_id INT,
    role VARCHAR(50),
    message TEXT,
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

---

### **LANGKAH 2: Buat File View Partial untuk Tabel**

Buat file: `resources/views/ai-chats/table.blade.php`

**Versi Lengkap (dengan semua kolom):**

```blade
<h3>Data AI Chats</h3>
<table border="1" cellpadding="5" style="width:100%; border-collapse:collapse;">
    <thead>
        <tr style="background:#f5f5f5;">
            <th>ID</th>
            <th>Session ID</th>
            <th>Session UUID</th>
            <th>User ID</th>
            <th>Role</th>
            <th>Pesan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($chats as $c)
        <tr>
            <td>{{ $c->id }}</td>
            <td>{{ $c->session_id }}</td>
            <td>{{ $c->session_uuid ?? '-' }}</td>
            <td>{{ $c->user_id ?? '-' }}</td>
            <td>{{ $c->role }}</td>
            <td>{{ Str::limit($c->message, 80) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
```

**Versi Minimalis (hanya 3 kolom penting):**

```blade
<h3>Data AI Chats</h3>
<table border="1" cellpadding="5" style="width:100%; border-collapse:collapse;">
    <thead>
        <tr style="background:#f5f5f5;">
            <th>ID</th>
            <th>Role</th>
            <th>Pesan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($chats as $c)
        <tr>
            <td>{{ $c->id }}</td>
            <td>{{ $c->role }}</td>
            <td>{{ Str::limit($c->message, 100) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
```

---

### **LANGKAH 3: Tambahkan Query di Controller**

Edit file controller Anda (contoh: `app/Http/Controllers/PageController.php`)

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    public function namaHalaman()
    {
        // Query data dari tabel ai_chats
        $chats = DB::table('ai_chats')->orderByDesc('id')->get();
        
        // Return view dengan data $chats
        return view('nama-folder.index', [
            'chats' => $chats
        ]);
    }
}
```

**Penjelasan Query:**
- `DB::table('ai_chats')` → Ambil data dari tabel ai_chats
- `->orderByDesc('id')` → Urutkan berdasarkan ID terbaru dulu
- `->get()` → Ambil semua data hasil query

---

### **LANGKAH 4: Include Tabel di View Halaman**

Edit file view halaman Anda (contoh: `resources/views/tts/index.blade.php`)

```blade
@extends('layouts.app')

@section('content')
<div class="container">
    
    <!-- Konten halaman Anda -->
    <h1>Halaman TTS</h1>
    
    <!-- Include tabel AI Chats -->
    
    <div>
        @include('ai-chats.table')
    </div>
    
</div>
@endsection
```

**Catatan:**
- `@include('ai-chats.table')` → Laravel akan mencari file `resources/views/ai-chats/table.blade.php`
- Data `$chats` otomatis tersedia di file yang di-include

---

### **LANGKAH 5: Daftarkan Route**

Edit file `routes/web.php`:

```php
use App\Http\Controllers\PageController;

Route::get('/nama-halaman', [PageController::class, 'namaHalaman'])->name('nama.halaman');
```

**Contoh untuk halaman TTS:**

```php
Route::get('/tts', [PageController::class, 'tts'])->name('tts');
```

---

## ✅ Checklist Pemasangan

- [ ] Tabel `ai_chats` sudah ada di database
- [ ] File `resources/views/ai-chats/table.blade.php` sudah dibuat
- [ ] Query `$chats = DB::table('ai_chats')->orderByDesc('id')->get();` sudah ditambahkan di controller
- [ ] Controller mengirim data `$chats` ke view
- [ ] `@include('ai-chats.table')` sudah ditambahkan di halaman yang diinginkan
- [ ] Route sudah didaftarkan di `routes/web.php`

---

## 🔧 Variasi Penggunaan

### **1. Filter Data Berdasarkan User**

```php
$chats = DB::table('ai_chats')
    ->where('user_id', Auth::id())
    ->orderByDesc('id')
    ->get();
```

### **2. Batasi Jumlah Data (Pagination)**

```php
$chats = DB::table('ai_chats')
    ->orderByDesc('id')
    ->paginate(20);
```

Lalu di view tambahkan pagination:

```blade
@include('ai-chats.table')
{{ $chats->links() }}
```

### **3. Filter Berdasarkan Role**

```php
$chats = DB::table('ai_chats')
    ->where('role', 'user')
    ->orderByDesc('id')
    ->get();
```

### **4. Cari Berdasarkan Kata Kunci**

```php
$chats = DB::table('ai_chats')
    ->where('message', 'LIKE', '%kata kunci%')
    ->orderByDesc('id')
    ->get();
```

---

## 🎨 Kustomisasi Styling

### **Tambahkan Class CSS**

```blade
<table class="table table-striped table-bordered">
```

### **Styling Inline**

```blade
<table style="
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
">
```

---

## 🐛 Troubleshooting

### **Error: Undefined variable $chats**

**Penyebab:** Controller tidak mengirim data `$chats` ke view

**Solusi:**
```php
return view('nama.view', ['chats' => $chats]);
```

---

### **Error: View [ai-chats.table] not found**

**Penyebab:** File `ai-chats/table.blade.php` tidak ada

**Solusi:** Pastikan struktur folder:
```
resources/
└── views/
    └── ai-chats/
        └── table.blade.php
```

---

### **Tabel Kosong / Tidak Ada Data**

**Penyebab:** Tabel database belum ada data

**Solusi:** Insert data dummy:
```sql
INSERT INTO ai_chats (session_id, role, message, created_at, updated_at)
VALUES ('session-123', 'user', 'Halo, ini pesan test', NOW(), NOW());
```

---

## 📚 Referensi

- **Laravel Query Builder:** https://laravel.com/docs/queries
- **Blade Templates:** https://laravel.com/docs/blade
- **Database:** https://laravel.com/docs/database

---

## 📝 Contoh Lengkap: Halaman TTS

### **Controller: `PageController.php`**

```php
public function tts()
{
    $chats = DB::table('ai_chats')->orderByDesc('id')->get();
    return view('tts.index', [
        'user' => $this->userData(), 
        'chats' => $chats
    ]);
}
```

### **View: `resources/views/tts/index.blade.php`**

```blade
@extends('layouts.app')
@section('title', 'Text-to-Speech')

@section('content')
<div class="container">
    
    <h1>Halaman TTS</h1>
    
    <!-- Konten TTS lainnya -->
    
    <!-- Tabel AI Chats -->
    <div>
        @include('ai-chats.table')
    </div>
    
</div>
@endsection
```

### **Route: `routes/web.php`**

```php
Route::get('/tts', [PageController::class, 'tts'])->name('tts');
```

---

## 🎯 Tips & Best Practices

1. **Gunakan Eloquent Model** untuk query yang lebih kompleks
2. **Tambahkan pagination** jika data banyak
3. **Cache data** jika tidak sering berubah
4. **Validasi data** sebelum ditampilkan
5. **Gunakan komponen Blade** untuk reusability

---

**Dibuat:** 2026-07-14  
**Versi:** 1.0  
**Project:** Cortex PST
