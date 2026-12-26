'use strict';

const logger = require('../utils/logger');

const crypto = require('crypto');

const WA_SECRET = process.env.WA_SECRET;
if (!WA_SECRET) throw new Error('WA_SECRET environment variable is required');

// Rotasi secret: terima secret lama selama masa transisi.
const ACCEPTED_SECRETS = [WA_SECRET, process.env.WA_SECRET_PREVIOUS]
    .filter(Boolean)
    .map((s) => Buffer.from(String(s), 'utf8'));

function timingSafeEquals(a, b) {
    const bufA = Buffer.from(a, 'utf8');
    if (bufA.length !== b.length) return false;
    return crypto.timingSafeEqual(bufA, b);
}

/**
 * Middleware: validasi X-WA-Secret header.
 * Semua request dari Laravel harus menyertakan header ini.
 */
function requireSecret(req, res, next) {
    const secret = req.headers['x-wa-secret'] || req.headers['X-WA-Secret'];

    const valid = Boolean(secret) && ACCEPTED_SECRETS.some((expected) => timingSafeEquals(String(secret), expected));

    if (!valid) {
        logger.warn(`⛔ Unauthorized request dari ${req.ip}: ${req.method} ${req.path}`);
        return res.status(401).json({
            success: false,
            error  : 'Unauthorized — X-WA-Secret tidak valid',
        });
    }

    next();
}

/**
 * Middleware: validasi session_key dari URL parameter.
 * Pastikan session key tidak kosong dan tidak mengandung karakter berbahaya.
 */
function validateSessionKey(req, res, next) {
    const { sessionKey } = req.params;

    if (!sessionKey) {
        return res.status(400).json({ success: false, error: 'Session key diperlukan' });
    }

    // Hanya izinkan karakter alphanumeric, underscore, hyphen
    if (!/^[a-zA-Z0-9_\-]{1,200}$/.test(sessionKey)) {
        return res.status(400).json({ success: false, error: 'Session key tidak valid' });
    }

    next();
}

/**
 * Middleware: error handler global untuk Express.
 */
function errorHandler(err, req, res, _next) {
    logger.error(`Unhandled error: ${err.message}`, { stack: err.stack, path: req.path });
    res.status(500).json({
        success: false,
        error  : process.env.NODE_ENV === 'production'
            ? 'Internal server error'
            : err.message,
    });
}

module.exports = { requireSecret, validateSessionKey, errorHandler };
