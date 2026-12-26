'use strict';

/**
 * Routes khusus untuk kirim pesan — dipisah dari session.js
 * agar lebih terorganisir dan mudah di-maintain.
 *
 * Base path: /session (sudah di-mount di server.js)
 * Semua route di sini memerlukan X-WA-Secret (sudah di-handle di server.js)
 */

const express = require('express');
const multer  = require('multer');
const path    = require('path');
const router  = express.Router();
const sm      = require('../sessions/sessionManager');
const logger  = require('../utils/logger');
const { validateSessionKey } = require('../middleware/auth');

// Multer: memory storage, max 25MB
const ALLOWED_MIME = new Set([
    'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    'video/mp4', 'video/webm', 'video/quicktime',
    'audio/ogg', 'audio/opus', 'audio/mpeg', 'audio/mp4', 'audio/wav', 'audio/aac', 'audio/webm',
    'application/pdf', 'text/plain', 'text/csv',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/zip', 'application/x-zip-compressed',
]);

const upload = multer({
    storage: multer.memoryStorage(),
    limits : { fileSize: 25 * 1024 * 1024 },
    fileFilter: (req, file, cb) => {
        const allowedExt = /^(jpeg|jpg|png|gif|webp|mp4|webm|mov|pdf|doc|docx|xls|xlsx|ppt|pptx|txt|csv|zip|ogg|mp3|m4a|opus|wav|aac)$/;
        const ext = path.extname(file.originalname).toLowerCase().replace('.', '');
        const mime = String(file.mimetype || '').toLowerCase();

        if (!allowedExt.test(ext) || !ALLOWED_MIME.has(mime)) {
            return cb(new Error(`Tipe file tidak didukung: ${ext || '?'} (${mime || '?'})`));
        }
        cb(null, true);
    },
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/send
// Kirim pesan teks
// Body: { to: "628xxx", message: "...", quotedMessageId?: "..." }
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/send', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const { to, message, quotedMessageId } = req.body;
    const log = logger.session(sessionKey);

    if (!to || !message) {
        return res.status(400).json({ success: false, error: "'to' dan 'message' wajib diisi" });
    }
    if (typeof message !== 'string' || message.trim().length === 0) {
        return res.status(400).json({ success: false, error: 'Pesan tidak boleh kosong' });
    }
    if (message.length > 4096) {
        return res.status(400).json({ success: false, error: 'Pesan maksimal 4096 karakter' });
    }

    try {
        const result = await sm.sendMessage(sessionKey, to, message.trim(), quotedMessageId);
        return res.json({ success: true, ...result });
    } catch (err) {
        log.error(`send error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/typing
// C3 — kirim indikator "sedang mengetik" (best-effort)
// Body: { to: "628xxx" }
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/typing', validateSessionKey, async (req, res) => {
    const { sessionKey } = req.params;
    const { to } = req.body || {};

    if (!to) {
        return res.status(400).json({ success: false, error: "'to' wajib diisi" });
    }

    try {
        const sent = await sm.sendTyping(sessionKey, to);
        return res.json({ success: true, typing: sent });
    } catch (err) {
        logger.session(sessionKey).debug(`typing error: ${err.message}`);
        return res.json({ success: true, typing: false });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/send-media
// Kirim media dari multipart form
// Fields: to (string), caption (string, opsional), file (file)
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/send-media', validateSessionKey, upload.single('file'), async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);

    if (!req.file) {
        return res.status(400).json({ success: false, error: 'File media wajib diupload (field: file)' });
    }

    const { to, caption } = req.body;
    if (!to) {
        return res.status(400).json({ success: false, error: "'to' wajib diisi" });
    }

    try {
        const result = await sm.sendMedia(
            sessionKey, to,
            req.file.buffer, req.file.mimetype,
            req.file.originalname, caption || ''
        );
        return res.json({ success: true, ...result });
    } catch (err) {
        log.error(`send-media error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

// ──────────────────────────────────────────────────────────────────────────────
// POST /session/:sessionKey/send-audio
// Kirim voice note
// Fields: to (string), audio (file)
// ──────────────────────────────────────────────────────────────────────────────
router.post('/:sessionKey/send-audio', validateSessionKey, upload.single('audio'), async (req, res) => {
    const { sessionKey } = req.params;
    const log = logger.session(sessionKey);

    if (!req.file) {
        return res.status(400).json({ success: false, error: 'File audio wajib diupload (field: audio)' });
    }

    const { to } = req.body;
    if (!to) {
        return res.status(400).json({ success: false, error: "'to' wajib diisi" });
    }

    try {
        const result = await sm.sendVoiceNote(
            sessionKey, to,
            req.file.buffer,
            req.file.mimetype || 'audio/ogg',
            req.file.originalname || 'voice.ogg'
        );
        return res.json({ success: true, ...result });
    } catch (err) {
        log.error(`send-audio error: ${err.message}`);
        return res.status(500).json({ success: false, error: err.message });
    }
});

module.exports = router;
