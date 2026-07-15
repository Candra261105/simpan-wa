'use strict';

const axios  = require('axios');
const logger = require('./logger');
const { isDuplicate } = require('./messageDedup');

const LARAVEL_WEBHOOK_URL = process.env.LARAVEL_WEBHOOK_URL;
const WA_SECRET           = process.env.WA_SECRET;
if (!LARAVEL_WEBHOOK_URL) throw new Error('LARAVEL_WEBHOOK_URL environment variable is required');
if (!WA_SECRET) throw new Error('WA_SECRET environment variable is required');

// axios client
const webhookClient = axios.create({
    baseURL: LARAVEL_WEBHOOK_URL.replace('/api/wa/incoming', ''),
    timeout: parseInt(process.env.WEBHOOK_TIMEOUT_MS || '120000', 10),
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-WA-Secret': WA_SECRET,
    },
});

/**
 * Kirim webhook incoming
 */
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
    // DEDUPLICATION CHECK ✅
    // =========================
    const messageId = payload.message_id || (payload.raw_message && payload.raw_message.id && payload.raw_message.id.id) || '';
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

    if (payload.raw_message) {
        try {
            log.info(
                `RAW MSG DATA: ${JSON.stringify({
                    from: payload.raw_message.from,
                    author: payload.raw_message.author,
                    participant: payload.raw_message.participant,
                    data: payload.raw_message._data || {}
                })}`
            );
        } catch (e) {}
    }

    log.info(
        `📨 Pesan ${payload.message_type} dari ${payload.contact_number}: "${String(payload.message).substring(0, 50)}..."`
    );

    // background send
    sendWithRetry(payload, log).catch(err => {
        log.error(`❌ Background webhook error: ${err.message}`);
    });

    return true;
}

/**
 * Retry webhook
 */
async function sendWithRetry(payload, log, attempt = 1) {

    const maxAttempts = 3;

    try {

        const res = await webhookClient.post(
            '/api/wa/incoming',
            payload
        );

        if (res.status >= 200 && res.status < 300) {

            log.info(
                `✅ Webhook OK [${res.status}]: ${payload.contact_number}`
            );

            return true;
        }

        log.warn(
            `⚠️ Webhook response ${res.status}: ${JSON.stringify(res.data)}`
        );

    } catch (err) {

        const status = err.response?.status;
        const body   = err.response?.data;
        const msg    = body?.error || body?.message || err.message;

        if (status === 404) {
            log.error(
                `❌ Webhook 404 — pastikan Laravel jalan & LARAVEL_WEBHOOK_URL benar. Detail: ${JSON.stringify(body || msg)}`
            );
            return false;
        }

        if (status === 401) {

            log.error(
                `❌ Webhook Unauthorized: ${msg}`
            );

            return false;
        }
        
        // 409 Conflict = Duplicate entry (bukan error sebenarnya, skip retry)
        if (status === 409) {
            log.info(
                `🔁 Webhook 409 Conflict: Duplicate message prevented (normal behavior)`
            );
            return true; // Anggap sukses, jangan retry
        }

        if (status === 422) {

            log.error(
                `❌ Validation Error: ${JSON.stringify(err.response?.data)}`
            );

            return false;
        }

        log.warn(
            `⚠️ Webhook attempt ${attempt}/${maxAttempts} gagal: ${msg}`
        );
    }

    if (attempt < maxAttempts) {
        await sleep(attempt * 3000);
        return sendWithRetry(payload, log, attempt + 1);
    }

    log.error(
        `❌ Webhook gagal setelah retry: ${payload.contact_number}`
    );

    return false;
}

/**
 * CLEAN NUMBER
 *
 * support:
 * - 628xxx@c.us
 * - 628xxx@s.whatsapp.net
 * - 786xxx@lid
 * - participant fallback
 */
function cleanNumber(raw, msg = null) {

    if (!raw) return '';

    const str = String(raw);

    // =========================
    // GROUP
    // =========================
    if (str.includes('@g.us')) {
        return 'group';
    }

    // =========================
    // STATUS
    // =========================
    if (str === 'status@broadcast') {
        return 'status';
    }

    // =========================
    // HANDLE @lid
    // =========================
    if (str.includes('@lid')) {

        // cari nomor asli
        const participant =
            msg?.author ||
            msg?.participant ||
            msg?._data?.author ||
            msg?._data?.participant ||
            msg?._data?.from ||
            '';

        if (participant) {
            return toInternationalNumber(String(participant).split('@')[0]);
        }

        // fallback LID
        return str.split('@')[0];
    }

    // =========================
    // FORMAT NORMAL
    // =========================
    return toInternationalNumber(str.split('@')[0]);
}

/**
 * Normalisasi ke format 62xxxxxxxx (konsisten dengan Laravel).
 */
function toInternationalNumber(raw) {
    let number = String(raw).replace(/\D/g, '');

    if (number.startsWith('62') && number.length >= 10) {
        return number;
    }

    if (number.startsWith('08') && number.length >= 10) {
        return '62' + number.substring(1);
    }

    if (number.startsWith('8') && number.length >= 9) {
        return '62' + number;
    }

    return number;
}

/**
 * Sleep helper
 */
function sleep(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

module.exports = {
    sendIncoming,
    cleanNumber,
};