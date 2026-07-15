'use strict';

const express  = require('express');
const router   = express.Router();
const sm       = require('../sessions/sessionManager');
const logger   = require('../utils/logger');
const { validateSessionKey } = require('../middleware/auth');

// ──────────────────────────────────────────────────────────────────────────────
// GET /session/:sessionKey/status
// Cek status koneksi session secara real-time
// ──────────────────────────────────────────────────────────────────────────────
router.get('/:sessionKey/status', validateSessionKey, (req, res) => {
    const { sessionKey } = req.params;
    const status = sm.getSessionStatus(sessionKey);

    return res.json({
        session_key      : sessionKey,
        exists           : status.exists,
        connected        : status.connected,
        status           : status.status,
        phone            : status.phone,
        name             : status.name,
        qrCode           : status.qrCode,
        reconnectAttempts: status.reconnectAttempts,
    });
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/connect
// Mulai koneksi WA / generate QR Code
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/connect', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);

    try {
        const existing = sm.getSessionStatus(sessionKey);

        // Sudah terhubung
        if (existing.connected) {
            return res.json({
                success  : true,
                connected: true,
                status   : 'ready',
                message  : 'Sudah terhubung',
                phone    : existing.phone,
                name     : existing.name,
            });
        }

        // QR sudah ada di memory
        if (existing.status === 'qr' && existing.qrCode) {
            return res.json({
                success: true,
                status : 'qr',
                qrCode : existing.qrCode,
                message: 'QR Code tersedia — silakan scan dengan WhatsApp',
            });
        }

        log.info(`📡 Memulai inisiasi session: ${sessionKey}`);

        const current = sm.getSessionStatus(sessionKey);
        const shouldStartInit = !current.exists
            || ['not_found', 'error', 'auth_failed', 'disconnected'].includes(current.status);

        if (shouldStartInit) {
            if (current.exists && ['error', 'auth_failed'].includes(current.status)) {
                log.warn(`♻️  Reset session (${current.status}) sebelum inisiasi ulang`);
                await sm.resetSession(sessionKey);
            }
            sm.getOrCreate(sessionKey).catch((err) => {
                log.error(`init session error: ${err.message}`);
            });
        }

        const quickWaitMs = Math.min(
            parseInt(process.env.QR_CONNECT_QUICK_MS || '15000', 10),
            60000
        );
        const qr = await waitForQR(sessionKey, quickWaitMs);

        if (qr) {
            log.info('📱 QR Code siap dikirim ke client');
            return res.json({
                success: true,
                status : 'qr',
                qrCode : qr,
                message: 'Scan QR Code dengan WhatsApp di HP Anda',
            });
        }

        const finalStatus = sm.getSessionStatus(sessionKey);
        if (finalStatus.connected) {
            return res.json({
                success  : true,
                connected: true,
                status   : 'ready',
                phone    : finalStatus.phone,
                name     : finalStatus.name,
                message  : 'WhatsApp terhubung (session dipulihkan)',
            });
        }

        if (finalStatus.qrCode) {
            return res.json({
                success: true,
                status : 'qr',
                qrCode : finalStatus.qrCode,
                message: 'QR Code tersedia — silakan scan',
            });
        }

        return res.json({
            success : true,
            status  : finalStatus.status || 'initializing',
            polling : true,
            message : 'Session sedang diinisiasi. Gunakan polling /qr untuk mendapatkan QR.',
        });

    } catch (err) {
        log.error(`connect error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/disconnect
// Putuskan koneksi — session tetap ada, bisa connect ulang tanpa scan QR
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/disconnect', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);

    try {
        await sm.destroySession(sessionKey);
        log.info('✅ Session diputuskan (bisa reconnect)');
        return res.json({ success: true, message: 'Koneksi WA diputuskan' });
    } catch (err) {
        log.error(`disconnect error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/logout
// Logout WA permanen — hapus session, harus scan QR baru
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/logout', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);

    try {
        await sm.logoutSession(sessionKey);
        log.info('👋 Logout berhasil — session dihapus permanen');
        return res.json({
            success: true,
            message: 'Logout berhasil. Scan QR Code untuk login kembali.',
        });
    } catch (err) {
        // Jika session tidak ada di memory, tetap anggap sukses
        if (err.message.includes('tidak ditemukan') || err.message.includes('not found')) {
            return res.json({
                success: true,
                message: 'Session sudah tidak aktif',
            });
        }
        log.error(`logout error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// GET /session/:sessionKey/qr
// Ambil QR Code terbaru (polling dari frontend)
// ──────────────────────────────────────────────────────────────────────────────
router.get('/:sessionKey/qr', validateSessionKey, (req, res) => {
    const { sessionKey } = req.params;
    const status = sm.getSessionStatus(sessionKey);

    if (!status.exists) {
        return res.status(404).json({ success: false, error: 'Session belum diinisiasi' });
    }

    if (status.connected) {
        return res.json({ success: true, connected: true, qrCode: null });
    }

    if (status.qrCode) {
        return res.json({ success: true, connected: false, qrCode: status.qrCode, status: status.status });
    }

    if (status.status === 'error' || status.status === 'auth_failed') {
        return res.json({
            success  : false,
            connected: false,
            qrCode   : null,
            status   : status.status,
            error    : 'Browser WhatsApp gagal dimuat. Klik Hubungkan lagi atau restart sidecar. Pastikan PUPPETEER_EXECUTABLE_PATH mengarah ke chrome.exe di wa-sidecar/.env',
        });
    }

    return res.json({
        success  : true,
        connected: false,
        qrCode   : null,
        status   : status.status,
        message  : 'QR belum tersedia, tunggu...',
    });
});

// POST /session/:sessionKey/reset — paksa hapus profil & mulai ulang
router.post('/:sessionKey/reset', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);
    try {
        await sm.resetSession(sessionKey);
        log.info('♻️  Session di-reset oleh API');
        return res.json({ success: true, message: 'Session direset. Panggil /connect untuk QR baru.' });
    } catch (err) {
        log.error(`reset error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// Helper: polling status QR dengan timeout
// ──────────────────────────────────────────────────────────────────────────────
function waitForQR(sessionKey, timeoutMs = 90000) {
    return new Promise((resolve) => {
        const start = Date.now();

        const check = () => {
            const s = sm.getSessionStatus(sessionKey);
            if (s.qrCode)    return resolve(s.qrCode);
            if (s.connected) return resolve(null);
            if (s.status === 'auth_failed' || s.status === 'error') return resolve(null);
            if (Date.now() - start >= timeoutMs) return resolve(null);
            setTimeout(check, 400);
        };

        check();
    });
}

module.exports = router;
