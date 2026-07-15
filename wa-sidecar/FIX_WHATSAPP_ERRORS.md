# 🛠️ Panduan Perbaikan Error WhatsApp

## 🔍 Analisis Error dari Log

### **Error 1: Duplicate Entry Conflict** ⚠️
```
⚠️ Webhook attempt 1/3 gagal: Duplicate entry conflict
❌ Webhook gagal setelah retry: 628316719895
```

**Penyebab:**
- Pesan yang sama dikirim berkali-kali ke Laravel
- Laravel menolak karena sudah ada (duplicate key constraint)
- WhatsApp Web.js mengirim event message berkali-kali

---

### **Error 2: EBUSY Resource Locked** ❌
```
❌ Unhandled Rejection: Error: EBUSY: resource busy or locked, 
unlink 'wa-sidecar\sessions\session-wa_user_a215ac517a50440e90848232dc95adfb\lockfile'
```

**Penyebab:**
- File `lockfile` masih digunakan oleh Chromium/Chrome
- Windows tidak mengizinkan hapus file yang sedang aktif
- Session cleanup gagal karena lockfile terkunci

---

### **Error 3: Logout Sendiri** 🔌
```
⚠️ WA terputus: LOGOUT
```

**Penyebab:**
- Keep-alive terlalu agresif (25 detik terlalu cepat)
- WhatsApp mendeteksi bot behavior
- Session conflict atau multi-device issue

---

## ✅ Solusi untuk Setiap Masalah

### **Fix 1: Duplicate Entry** - Tambah Deduplication

Buat file: `wa-sidecar/src/utils/messageDedup.js`

```javascript
'use strict';

// In-memory cache untuk prevent duplicate webhook dalam 5 menit
const recentMessages = new Map();
const CACHE_DURATION_MS = 5 * 60 * 1000; // 5 menit

/**
 * Check apakah message sudah pernah dikirim
 * @param {string} sessionKey 
 * @param {string} contactNumber 
 * @param {string} messageId 
 * @param {string} messageBody 
 * @returns {boolean} true jika duplicate
 */
function isDuplicate(sessionKey, contactNumber, messageId, messageBody) {
    // Generate unique key
    const key = `${sessionKey}:${contactNumber}:${messageId}`;
    
    // Cek apakah sudah ada
    if (recentMessages.has(key)) {
        return true; // Duplicate!
    }
    
    // Tambahkan ke cache dengan timestamp
    recentMessages.set(key, {
        timestamp: Date.now(),
        body: messageBody,
    });
    
    // Cleanup cache yang sudah expired (lebih dari 5 menit)
    cleanupExpired();
    
    return false;
}

function cleanupExpired() {
    const now = Date.now();
    for (const [key, value] of recentMessages.entries()) {
        if (now - value.timestamp > CACHE_DURATION_MS) {
            recentMessages.delete(key);
        }
    }
}

// Auto cleanup setiap 2 menit
setInterval(cleanupExpired, 2 * 60 * 1000);

module.exports = {
    isDuplicate,
};
```

---

### **Fix 2: EBUSY Lockfile** - Safe Delete untuk Windows

Buat file: `wa-sidecar/src/utils/fsUtils.js`

```javascript
'use strict';

const fs = require('fs');
const path = require('path');

/**
 * Safe remove untuk Windows - retry jika EBUSY
 * @param {string} targetPath 
 * @param {number} maxRetries 
 */
function safeRmSync(targetPath, maxRetries = 5) {
    for (let i = 0; i < maxRetries; i++) {
        try {
            if (fs.existsSync(targetPath)) {
                // Coba hapus lockfile dulu jika ada
                const lockfilePath = path.join(targetPath, 'lockfile');
                if (fs.existsSync(lockfilePath)) {
                    try {
                        fs.unlinkSync(lockfilePath);
                    } catch (err) {
                        // Ignore lockfile error
                    }
                }
                
                // Hapus folder session
                fs.rmSync(targetPath, { 
                    recursive: true, 
                    force: true,
                    maxRetries: 3,
                    retryDelay: 1000,
                });
            }
            return; // Berhasil
        } catch (err) {
            if (err.code === 'EBUSY' || err.code === 'EPERM') {
                if (i < maxRetries - 1) {
                    // Tunggu sebentar lalu retry
                    const delay = (i + 1) * 500; // 500ms, 1s, 1.5s, dst
                    sleepSync(delay);
                    continue;
                }
            }
            // Error lain atau retry habis
            throw err;
        }
    }
}

/**
 * Force close semua handle ke folder (Windows only)
 * @param {string} folderPath 
 */
function forceCloseHandles(folderPath) {
    if (process.platform === 'win32') {
        try {
            const { execSync } = require('child_process');
            // Gunakan handle.exe dari Sysinternals (jika tersedia)
            // Atau skip jika tidak ada
            execSync(`handle.exe "${folderPath}" /accepteula`, { 
                stdio: 'ignore',
                timeout: 5000,
            });
        } catch (err) {
            // Ignore - handle.exe mungkin tidak terinstall
        }
    }
}

/**
 * Synchronous sleep
 */
function sleepSync(ms) {
    const start = Date.now();
    while (Date.now() - start < ms) {
        // Busy wait
    }
}

module.exports = {
    safeRmSync,
    forceCloseHandles,
};
```

---

### **Fix 3: Logout Sendiri** - Kurangi Keep-Alive Frequency

Edit file: `wa-sidecar/.env`

```env
# Keep-alive interval (detik) - PENTING: Jangan terlalu cepat!
# Sebelumnya: 25 detik → Terlalu agresif
# Sekarang: 120 detik (2 menit) → Lebih aman
KEEP_ALIVE_INTERVAL_SECONDS=120

# Reconnect settings
MAX_RECONNECT_ATTEMPTS=10
RECONNECT_INTERVAL_MS=5000

# Session timeout (ms)
SESSION_TIMEOUT_MS=300000
```

---

### **Fix 4: Update webhook.js** - Tambah Deduplication

Edit file: `wa-sidecar/src/utils/webhook.js`

Tambahkan di bagian atas:

```javascript
const { isDuplicate } = require('./messageDedup');
```

Lalu update function `sendIncoming`:

```javascript
async function sendIncoming(payload) {
    const log = logger.session(payload.session_key);

    // =========================
    // NORMALISASI NOMOR
    // =========================
    payload.contact_number = cleanNumber(
        payload.contact_number,
        payload.raw_message || null
    );

    // skip group/status
    if (
        !payload.contact_number ||
        payload.contact_number === 'group' ||
        payload.contact_number === 'status'
    ) {
        return false;
    }

    // =========================
    // DEDUPLICATION CHECK ✅ BARU!
    // =========================
    const messageId = payload.message_id || payload.raw_message?.id?.id || '';
    if (isDuplicate(
        payload.session_key,
        payload.contact_number,
        messageId,
        payload.message
    )) {
        log.info(`🔁 Pesan duplicate dilewati: ${payload.contact_number} - ${messageId}`);
        return true; // Skip tapi return true (bukan error)
    }

    // =========================
    // DEBUG
    // =========================
    log.info(`RAW CONTACT: ${payload.contact_number}`);

    // ... sisa kode sama seperti sebelumnya
}
```

---

### **Fix 5: Update sessionManager.js** - Safe Cleanup

Edit function `resetSession` di `wa-sidecar/src/sessions/sessionManager.js`:

```javascript
async function resetSession(sessionKey) {
    const log = logger.session(sessionKey);
    
    // Destroy session dulu (tutup browser)
    await destroySession(sessionKey);
    
    // Tunggu 2 detik agar Chromium benar-benar close
    await new Promise(resolve => setTimeout(resolve, 2000));

    const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
    if (fs.existsSync(sessionPath)) {
        try {
            log.info(`🧹 Melakukan pembersihan sistem: ${sessionPath}`);
            
            // Gunakan safe remove (handle EBUSY)
            safeRmSync(sessionPath);
            
            log.info(`✅ Profil session berhasil dibersihkan.`);
        } catch (err) {
            log.warn(`⚠️ Gagal pembersihan sistem: ${err.message}`);
            log.warn(`   Silakan hapus manual folder: ${sessionPath}`);
        }
    }
}
```

---

## 🚀 Langkah Implementasi

### **1. Buat File Baru**

```bash
cd c:\laragon\www\cortex-pst\project\cortex-pst\wa-sidecar

# Buat file deduplication
notepad src\utils\messageDedup.js

# Buat file fsUtils (jika belum ada)
notepad src\utils\fsUtils.js
```

Copy kode dari Fix 1 dan Fix 2 di atas.

---

### **2. Update File yang Ada**

Edit 3 file berikut:
- `.env` → Ubah `KEEP_ALIVE_INTERVAL_SECONDS=120`
- `src/utils/webhook.js` → Tambah import dan dedup check
- `src/sessions/sessionManager.js` → Update resetSession function

---

### **3. Restart WhatsApp Sidecar**

```bash
# Stop sidecar yang sedang berjalan
npm run stop

# Atau paksa stop jika masih jalan
taskkill /F /IM node.exe

# Hapus lockfile manual (jika masih ada)
del /F /Q sessions\session-*\lockfile

# Start ulang
npm start
```

---

### **4. Test Hasilnya**

1. **Test Duplicate:**
   - Kirim pesan yang sama 3x berturut-turut
   - Seharusnya hanya masuk 1x ke database

2. **Test Lockfile:**
   - Logout session
   - Folder session harusnya terhapus tanpa error

3. **Test Stability:**
   - Biarkan session connect selama 30 menit
   - Seharusnya tidak logout sendiri

---

## 📊 Monitoring

Setelah fix, pantau log untuk memastikan:

```bash
# Tidak ada lagi error ini:
❌ Duplicate entry conflict
❌ EBUSY: resource busy or locked
⚠️ WA terputus: LOGOUT

# Yang muncul:
✅ Webhook OK [200]: 628xxx
🔁 Pesan duplicate dilewati: 628xxx
✅ Profil session berhasil dibersihkan
```

---

## 🔧 Troubleshooting Tambahan

### **Jika masih ada EBUSY:**

1. **Install Handle.exe** (Sysinternals):
   ```
   Download: https://learn.microsoft.com/en-us/sysinternals/downloads/handle
   Extract ke: C:\Windows\System32\
   ```

2. **Atau hapus manual:**
   ```bash
   # Stop semua node
   taskkill /F /IM node.exe
   
   # Stop semua chrome
   taskkill /F /IM chrome.exe
   taskkill /F /IM chromium.exe
   
   # Hapus folder session
   rmdir /S /Q sessions\session-*
   ```

---

### **Jika masih logout sendiri:**

1. **Ganti User Agent** lebih realistis
2. **Matikan takeoverOnConflict** (sudah false)
3. **Cek multi-device** - pastikan hanya 1 WA Web aktif
4. **Tingkatkan keep-alive** jadi 180 detik (3 menit)

---

## 📝 Checklist Fix

- [ ] File `messageDedup.js` dibuat
- [ ] File `fsUtils.js` dibuat
- [ ] File `webhook.js` di-update (tambah dedup)
- [ ] File `sessionManager.js` di-update (safe cleanup)
- [ ] File `.env` di-update (`KEEP_ALIVE_INTERVAL_SECONDS=120`)
- [ ] Sidecar di-restart
- [ ] Test duplicate message
- [ ] Test session cleanup
- [ ] Test stability (30 menit)
- [ ] Monitor log error

---

**Dibuat:** 2026-07-15  
**Versi:** 1.0  
**Project:** Cortex PST WhatsApp Sidecar
