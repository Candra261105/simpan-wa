'use strict';

const { Client, LocalAuth, MessageTypes, MessageMedia } = require('whatsapp-web.js');
const qrcode     = require('qrcode');
const path       = require('path');
const fs         = require('fs');
const logger     = require('../utils/logger');
const db         = require('../utils/database');
const {
    getPuppeteerLaunchOptions,
    getPuppeteerStealthEvals,
    isBrowserLaunchError,
} = require('../utils/puppeteerConfig');
const { handleTextMessage, handleMediaMessage, detectMessageType } = require('../handlers/messageHandler');
const { safeRmSync } = require('../utils/fsUtils');
const { sendSessionEvent } = require('../utils/webhook');

// Map: sessionKey → { client, status, qrCode, reconnectAttempts, reconnectTimer }
const sessions = new Map();

const SESSION_DIR                = process.env.SESSION_DIR                || path.join(__dirname, '../../sessions');
const MAX_RECONNECT              = parseInt(process.env.MAX_RECONNECT_ATTEMPTS || '10');
const RECONNECT_INTERVAL         = parseInt(process.env.RECONNECT_INTERVAL_MS  || '5000');
const KEEP_ALIVE_INTERVAL_SEC    = parseInt(process.env.KEEP_ALIVE_INTERVAL_SECONDS || '120');
const KEEP_ALIVE_PING_INTERVAL   = KEEP_ALIVE_INTERVAL_SEC * 1000;
const RECONNECT_MAX_DELAY        = parseInt(process.env.RECONNECT_MAX_DELAY_MS || '300000');
const MIN_SEND_INTERVAL_MS       = parseInt(process.env.WA_MIN_SEND_INTERVAL_MS || '5000');

// C4 — antrian & jeda kirim per kontak (1 pesan / interval)
const lastSendAt  = new Map();
const sendQueues  = new Map();

// Pastikan folder session ada
if (!fs.existsSync(SESSION_DIR)) {
    fs.mkdirSync(SESSION_DIR, { recursive: true });
}

// ──────────────────────────────────────────────────────────────────────────────
// PUBLIC API
// ──────────────────────────────────────────────────────────────────────────────

async function getOrCreate(sessionKey) {
    if (sessions.has(sessionKey)) {
        const existing = sessions.get(sessionKey);
        if (['error', 'auth_failed'].includes(existing.status)) {
            await resetSession(sessionKey);
        } else {
            return existing;
        }
    }
    return createSession(sessionKey);
}

/**
 * Hapus session dari memory + folder profil Chromium (untuk retry QR).
 */
async function resetSession(sessionKey) {
    const log = logger.session(sessionKey);
    await destroySession(sessionKey);

    const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
    if (fs.existsSync(sessionPath)) {
        try {
            log.info(`🧹 Melakukan pembersihan sistem (aggressive cleanup): ${sessionPath}`);
            safeRmSync(sessionPath);
            
            // Juga bersihkan cache global .wwebjs_cache jika ada folder terkait
            const globalCachePath = path.join(__dirname, '../../.wwebjs_cache');
            if (fs.existsSync(globalCachePath)) {
                log.info(`🧹 Membersihkan cache sistem: ${globalCachePath}`);
                // safeRmSync(globalCachePath); // Jangan hapus semua cache, hanya jika bermasalah
            }
            
            log.info(`✅ Profil session berhasil dibersihkan.`);
        } catch (err) {
            log.warn(`⚠️ Gagal pembersihan sistem: ${err.message}`);
        }
    }
}

async function createSession(sessionKey) {
    const log = logger.session(sessionKey);
    log.info(`🆕 Membuat session baru: ${sessionKey}`);

    const sessionData = {
        client            : null,
        status            : 'initializing',
        qrCode            : null,
        phone             : null,
        name              : null,
        reconnectAttempts : 0,
        reconnectTimer    : null,
        keepAliveTimer    : null,
    };

    sessions.set(sessionKey, sessionData);
    await initClient(sessionKey, sessionData);
    return sessionData;
}

async function initClient(sessionKey, sessionData, launchAttempt = 1) {
    const log = logger.session(sessionKey);

    // Modern User Agent — Chrome 125 Windows 11 (realistis untuk 2024/2025)
    const MODERN_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36';

    const client = new Client({
        authStrategy: new LocalAuth({
            clientId  : sessionKey,
            dataPath  : SESSION_DIR,
        }),
        puppeteer: getPuppeteerLaunchOptions(log),
        userAgent           : MODERN_UA,
        evalOnNewDoc        : getPuppeteerStealthEvals(),
        authTimeoutMs       : 90000, // 90 detik, lebih lama dari 60
        takeoverOnConflict  : false, // Jangan ambil alih session lain
        restartOnAuthFail   : false, // PENTING: Jangan auto-restart! Biarkan manual
        qrMaxRetries        : 5,     // Max 5x retry QR
    });

    sessionData.client = client;

    client.on('loading_screen', (percent, message) => {
        log.info(`⏳ Memuat WhatsApp Web: ${percent || 0}% ${message || ''}`.trim());
    });

    let prevState = 'UNKNOWN';
    client.on('change_state', (state) => {
        const isReconnect = prevState === 'CONNECTED' && state && state !== 'CONNECTED';
        if (isReconnect) {
            log.warn(`🔌 WA reconnect: ${prevState} → ${state} (silent disconnect)`);
        } else {
            log.info(`📶 State WA: ${prevState} → ${state}`);
        }

        if (state && state !== 'CONNECTED') {
            sessionData.status = String(state).toLowerCase();
        } else if (state === 'CONNECTED') {
            sessionData.status = 'ready';
            // Update status DB saat reconnect sukses
            db.updateSessionStatus(sessionKey, true, {}).catch(() => {});
            sendSessionEvent(sessionKey, 'change_state', { status: 'ready' }).catch(() => {});
        }
        prevState = state;
    });

    // ── Event: QR Code ─────────────────────────────────────────
    client.on('qr', async (qr) => {
        log.info('📱 QR Code baru tersedia — silakan scan');
        try {
            const qrBase64 = await qrcode.toDataURL(qr, {
                type  : 'image/png',
                width : 300,
                margin: 2,
                color : { dark: '#003087', light: '#ffffff' },
            });
            sessionData.qrCode = qrBase64.replace('data:image/png;base64,', '');
            sessionData.status = 'qr';

            await db.updateSessionStatus(sessionKey, false, {
                qr_code  : sessionData.qrCode,
                wa_number: null,
                wa_name  : null,
            });
            sendSessionEvent(sessionKey, 'qr', { status: 'qr' }).catch(() => {});
        } catch (err) {
            log.error(`QR generate error: ${err.message}`);
        }
    });

    // ── Event: Ready ─────────────────────────────────────────
    client.on('ready', async () => {
        sessionData.status            = 'ready';
        sessionData.qrCode            = null;
        sessionData.reconnectAttempts = 0;

        try {
            const info    = client.info;
            sessionData.phone = info?.wid?.user ? `62${info.wid.user}` : null;
            sessionData.name  = info?.pushname || null;

            log.info(`✅ WhatsApp terhubung: ${sessionData.name} (${sessionData.phone})`);

            await db.updateSessionStatus(sessionKey, true, {
                wa_number : sessionData.phone,
                wa_name   : sessionData.name,
                qr_code   : null,
            });
            sendSessionEvent(sessionKey, 'ready', {
                status: 'ready',
                phone: sessionData.phone,
                name: sessionData.name,
            }).catch(() => {});

            // ── Keep-Alive: ping WA periodik agar session tidak timeout ──
            if (KEEP_ALIVE_PING_INTERVAL > 0) {
                if (sessionData.keepAliveTimer) {
                    clearInterval(sessionData.keepAliveTimer);
                }

                let keepAliveCount = 0;
                let detachedFrameCount = 0;
                sessionData.keepAliveTimer = setInterval(async () => {
                    try {
                        if (client && client.info) {
                            // Kirim presence available agar WA tahu session masih aktif
                            await client.sendPresenceAvailable();
                            keepAliveCount++;
                            detachedFrameCount = 0;

                            // Update heartbeat di DB setiap 2x ping (~50 detik)
                            // agar cron Laravel tidak menandai session sebagai disconnect
                            if (keepAliveCount % 2 === 0) {
                                await db.updateSessionStatus(sessionKey, true, {});
                            }

                            log.info(`💓 Keep-alive #${keepAliveCount} untuk ${sessionKey}`);
                        }
                    } catch (pingErr) {
                        log.warn(`Keep-alive ping gagal: ${pingErr.message}`);
                        if (pingErr.message && (pingErr.message.includes('detached Frame') || pingErr.message.includes('timed out') || pingErr.message.includes('Timeout'))) {
                            detachedFrameCount++;
                            if (detachedFrameCount >= 3) {
                                log.warn(`🔌 Detected ${detachedFrameCount} consecutive failures (detached frame / timeout) — restarting session...`);
                                clearInterval(sessionData.keepAliveTimer);
                                sessionData.keepAliveTimer = null;
                                sessionData.status = 'disconnected';
                                db.updateSessionStatus(sessionKey, false, {
                                    wa_number: null,
                                    wa_name: null,
                                    qr_code: null,
                                }).catch(() => {});
                                sendSessionEvent(sessionKey, 'disconnected', {
                                    status: 'disconnected',
                                    reason: 'KEEP_ALIVE_FAILED',
                                    will_reconnect: true,
                                    next_retry_in_ms: 5000,
                                }).catch(() => {});
                                // Auto reconnect with fresh browser
                                setTimeout(async () => {
                                    try {
                                        await destroySession(sessionKey);
                                        await sleep(2000);
                                        await getOrCreate(sessionKey);
                                    } catch (e) {
                                        log.error(`Auto-reconnect after session failure: ${e.message}`);
                                    }
                                }, 5000);
                            }
                        }
                    }
                }, KEEP_ALIVE_PING_INTERVAL);

                log.info(`⏰ Keep-alive aktif setiap ${KEEP_ALIVE_INTERVAL_SEC} detik`);
            }
        } catch (err) {
            log.error(`ready event error: ${err.message}`);
        }
    });

    // ── Event: Authenticated ─────────────────────────────────
    client.on('authenticated', () => {
        log.info('🔐 Autentikasi berhasil — session disimpan');
        sessionData.status = 'authenticated';
        sessionData.qrCode = null;
    });

    // ── Event: Auth Failed ───────────────────────────────────
    client.on('auth_failure', async (msg) => {
        log.error(`❌ Auth gagal: ${msg} — menghapus session lama`);

        if (sessionData.keepAliveTimer) {
            clearInterval(sessionData.keepAliveTimer);
            sessionData.keepAliveTimer = null;
        }

        sessionData.status = 'auth_failed';

        // Hapus session folder agar bisa scan QR baru
        const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
        if (fs.existsSync(sessionPath)) {
            try {
                safeRmSync(sessionPath);
                log.info(`🗑️  Session lama dihapus: ${sessionPath}`);
            } catch (e) {
                log.warn(`Gagal hapus session folder: ${e.message}`);
            }
        }
        await db.updateSessionStatus(sessionKey, false, { qr_code: null });
        sendSessionEvent(sessionKey, 'auth_failed', { status: 'auth_failed', error: String(msg || '') }).catch(() => {});
    });

    // ── Event: Disconnected ──────────────────────────────────
    client.on('disconnected', async (reason) => {
        log.warn(`⚠️  WA terputus: ${reason}`);

        if (sessionData.keepAliveTimer) {
            clearInterval(sessionData.keepAliveTimer);
            sessionData.keepAliveTimer = null;
        }

        sessionData.status = 'disconnected';
        sessionData.qrCode = null;
        sessionData.phone  = null;

        await db.updateSessionStatus(sessionKey, false, {
            wa_number: null,
            wa_name  : null,
            qr_code  : null,
        });

        // PENTING: Hanya reconnect jika reason BUKAN LOGOUT dan bukan NAVIGATION
        const allowedReconnectReasons = ['CONFLICT_RESOLVED', 'UNLAUNCHED'];
        const shouldReconnect = reason && allowedReconnectReasons.includes(reason);

        // C5 — exponential backoff: 5s, 10s, 20s, ... maks RECONNECT_MAX_DELAY_MS
        let nextDelayMs = null;
        if (shouldReconnect && (MAX_RECONNECT === 0 || sessionData.reconnectAttempts < MAX_RECONNECT)) {
            sessionData.reconnectAttempts++;
            nextDelayMs = Math.min(
                RECONNECT_INTERVAL * Math.pow(2, sessionData.reconnectAttempts - 1),
                RECONNECT_MAX_DELAY
            );
            log.info(`🔄 Reconnect ke-${sessionData.reconnectAttempts} dalam ${nextDelayMs / 1000}s... (Reason: ${reason})`);
            sessionData.reconnectTimer = setTimeout(async () => {
                try {
                    await initClient(sessionKey, sessionData);
                } catch (e) {
                    log.error(`Reconnect error: ${e.message}`);
                }
            }, nextDelayMs);
        } else if (reason === 'LOGOUT' || reason === 'NAVIGATION') {
            log.info(`🛑 Session dihentikan: ${reason}. Tidak akan auto-reconnect.`);
            sessions.delete(sessionKey);
        } else {
            log.warn(`⚠️ Disconnect reason '${reason}' - menunggu reconnect manual.`);
        }

        // C5 — notifikasi disconnect ke Laravel (termasuk jadwal reconnect)
        sendSessionEvent(sessionKey, 'disconnected', {
            status: 'disconnected',
            reason: String(reason || 'UNKNOWN'),
            reconnect_attempts: sessionData.reconnectAttempts,
            next_retry_in_ms: nextDelayMs,
            will_reconnect: nextDelayMs !== null,
        }).catch(() => {});
    });

    // ── Event: Message Create (pesan masuk + pesan keluar dari HP) ──────────
    client.on('message_create', async (msg) => {
        try {
            const type = detectMessageType(msg.type);
            if (type === 'text') {
                await handleTextMessage(msg, sessionKey, client);
            } else {
                await handleMediaMessage(msg, sessionKey, client);
            }
        } catch (err) {
            log.error(`Message handler error: ${err.message}`);
        }
    });

    try {
        await client.initialize();
    } catch (err) {
        log.error(`Client initialize error: ${err.message}`);
        sessionData.status = 'error';

        if (isBrowserLaunchError(err) && launchAttempt < 2) {
            const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
            if (fs.existsSync(sessionPath)) {
                try {
                    safeRmSync(sessionPath);
                    log.warn('🗑️  Profil session dihapus — mencoba ulang dengan browser bersih');
                } catch (e) {
                    log.warn(`Gagal hapus profil: ${e.message}`);
                }
            }
            try {
                await client.destroy();
            } catch {
                // ignore
            }
            return initClient(sessionKey, sessionData, launchAttempt + 1);
        }

        if (isBrowserLaunchError(err)) {
            log.error(
                '💡 Pasang Google Chrome atau jalankan: npm run setup:chrome\n' +
                '   Lalu set di .env: PUPPETEER_EXECUTABLE_PATH=C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'
            );
        }

        throw err;
    }
}

// ──────────────────────────────────────────────────────────────────────────────
// C4 — Throttle kirim per kontak & C3 — typing indicator
// ──────────────────────────────────────────────────────────────────────────────

function contactKey(sessionKey, to) {
    return `${sessionKey}:${normalizePhoneNumber(String(to).split('@')[0])}`;
}

/**
 * Pastikan jeda minimal MIN_SEND_INTERVAL_MS antar pengiriman ke kontak yang sama.
 * Pengiriman ke kontak sama diantrikan berurutan; kontak berbeda tetap paralel.
 */
function waitForSendSlot(sessionKey, to) {
    const key = contactKey(sessionKey, to);
    const prev = sendQueues.get(key) || Promise.resolve();
    const next = prev.then(async () => {
        const last = lastSendAt.get(key) || 0;
        const wait = Math.max(0, MIN_SEND_INTERVAL_MS - (Date.now() - last));
        if (wait > 0) await sleep(wait);
        lastSendAt.set(key, Date.now());
    });
    sendQueues.set(key, next.catch(() => {}));
    return next;
}

/**
 * C3 — kirim status "sedang mengetik" ke kontak.
 */
async function sendTyping(sessionKey, to) {
    const session = sessions.get(sessionKey);
    if (!session || session.status !== 'ready' || !session.client) return false;

    const normalizedNumber = normalizePhoneNumber(to);
    const candidates = buildChatIdCandidates(to, normalizedNumber);

    for (const chatId of candidates) {
        try {
            const chat = await session.client.getChatById(chatId);
            if (chat && typeof chat.sendStateTyping === 'function') {
                await chat.sendStateTyping();
                return true;
            }
        } catch (err) {
            logger.session(sessionKey).debug(`typing gagal untuk ${chatId}: ${err.message}`);
        }
    }
    return false;
}

// ──────────────────────────────────────────────────────────────────────────────
// SEND MESSAGE — dengan LID fix
// ──────────────────────────────────────────────────────────────────────────────

/**
 * Kirim pesan teks dengan penanganan LID (Linked Identity) dan Quote support.
 * WhatsApp Web terbaru kadang membutuhkan chat ID berbeda (@lid vs @c.us).
 * 
 * @param {string} sessionKey - Session key
 * @param {string} to - Nomor tujuan
 * @param {string} message - Pesan text
 * @param {string} quotedMessageId - ID pesan yang akan di-quote (optional)
 */
async function sendMessage(sessionKey, to, message, quotedMessageId = null) {
    const log = logger.session(sessionKey);

    const session = sessions.get(sessionKey);
    if (!session || session.status !== 'ready') {
        throw new Error('Session tidak terhubung');
    }

    const client = session.client;
    if (!client) {
        throw new Error('Client WhatsApp tidak tersedia');
    }

    // C4 — throttle per kontak
    await waitForSendSlot(sessionKey, to);

    // Normalize nomor
    const normalizedNumber = normalizePhoneNumber(to);
    log.info(`📤 Mengirim pesan ke ${normalizedNumber}${quotedMessageId ? ' (dengan quote)' : ''}...`);

    // Coba beberapa format chat ID
    const chatIdCandidates = buildChatIdCandidates(to, normalizedNumber);

    // Prepare message options
    const messageOptions = {};
    
    // IMPORTANT: Quote harus menggunakan object Message, bukan hanya ID
    if (quotedMessageId) {
        try {
            // Kita coba cari message by id terlebih dahulu melalui API whatsapp-web.js
            let quotedMsg = null;
            try {
                quotedMsg = await client.getMessageById(quotedMessageId);
            } catch (ignore) {}

            // Jika gagal mendapatkan message object, fallback untuk menggunakan quotedMessageId
            if (quotedMsg) {
                messageOptions.quotedMsgId = quotedMessageId; // Gunakan parameter ID saja karena library versi saat ini kadang tidak mendukung object penuh
                // Atau, alternatifnya kita oper id object full: 
                messageOptions.quotedMessageId = quotedMessageId; 
                log.info(`  ✅ Quote message found & set for ID: ${quotedMessageId}`);
            } else {
                // Walau getMessageById gagal, tetap coba inject property
                messageOptions.quotedMessageId = quotedMessageId;
                log.warn(`  ⚠️ Quote message object not found but trying with ID anyway: ${quotedMessageId}`);
            }
        } catch (quoteErr) {
            log.warn(`  ⚠️ Error configuring quote message: ${quoteErr.message} - sending without quote`);
        }
    }

    let lastError;
    const chatIdResults = await Promise.allSettled(chatIdCandidates.map(chatId => {
        log.info(`  → Mencoba chatId: ${chatId}`);
        if (quotedMessageId) {
            messageOptions.quotedMessageId = quotedMessageId;
        }
        return client.sendMessage(chatId, message, messageOptions).then(sentMsg => {
            log.info(`✅ Pesan terkirim ke ${chatId}: "${message.substring(0, 50)}"`);
            return { success: true, id: sentMsg?.id?._serialized || null, chatId };
        });
    }));
    const success = chatIdResults.find(r => r.status === 'fulfilled');
    if (success) return success.value;
    const lastErr = chatIdResults[chatIdResults.length - 1];
    if (lastErr.status === 'rejected') lastError = lastErr.reason;

    // Semua gagal — coba lewat getChat sebagai fallback terakhir
    try {
        log.info(`  → Mencoba fallback via getChat...`);
        const chatId = normalizedNumber + '@c.us';
        const chat = await client.getChatById(chatId);
        if (chat) {
            const sentMsg = await chat.sendMessage(message, messageOptions);
            log.info(`✅ Pesan terkirim via getChat ke ${chatId}`);
            return { success: true, id: sentMsg?.id?._serialized || null, chatId };
        }
    } catch (fallbackErr) {
        log.warn(`  ⚠️  Fallback getChat gagal: ${fallbackErr.message}`);
    }

    log.error(`❌ Gagal kirim pesan ke ${to}: ${lastError?.message || 'Tanpa pesan error spesifik'}`);
    throw lastError || new Error('Gagal mengirim pesan');
}

/**
 * Bangun daftar kandidat chat ID untuk dicoba.
 * Menangani format @c.us dan @lid.
 */
function buildChatIdCandidates(rawInput, normalizedNumber) {
    const candidates = [];

    // Jika input sudah dalam format @lid, tambahkan itu dulu
    if (rawInput.includes('@lid')) {
        candidates.push(rawInput);
        // Juga coba versi @c.us dari nomor yang sama
        const numOnly = rawInput.replace('@lid', '');
        candidates.push(numOnly + '@c.us');
    } else if (rawInput.includes('@c.us')) {
        candidates.push(rawInput);
        // Coba tanpa @c.us lalu tambahkan lagi
        const numOnly = rawInput.replace('@c.us', '');
        candidates.push(normalizePhoneNumber(numOnly) + '@c.us');
    } else {
        // Input adalah nomor biasa
        candidates.push(normalizedNumber + '@c.us');
        // Untuk nomor yang memiliki LID, kadang formatnya berbeda
        // Coba dengan format asli input jika berbeda
        if (rawInput !== normalizedNumber) {
            candidates.push(rawInput + '@c.us');
        }
    }

    // Hilangkan duplikat
    return [...new Set(candidates)];
}

/**
 * Cek apakah error layak di-retry dengan format lain.
 */
function isRetryableError(err) {
    const retryableMessages = [
        'No LID for user',
        'not found',
        'invalid wid',
        'getChat',
        'invalid id',
        'send failed',
    ];
    const msg = (err.message || '').toLowerCase();
    return retryableMessages.some(r => msg.includes(r.toLowerCase()));
}

// ──────────────────────────────────────────────────────────────────────────────
// SEND MEDIA
// ──────────────────────────────────────────────────────────────────────────────

async function sendMedia(sessionKey, to, fileData, mimetype, filename, caption = '') {
    const log = logger.session(sessionKey);

    const session = sessions.get(sessionKey);
    if (!session || session.status !== 'ready') {
        throw new Error('Session tidak terhubung');
    }

    if (!session.client) {
        throw new Error('Client WhatsApp tidak tersedia');
    }

    await waitForSendSlot(sessionKey, to);

    const normalizedNumber = normalizePhoneNumber(to);
    const chatIdCandidates = buildChatIdCandidates(to, normalizedNumber);

    let base64Data;
    if (Buffer.isBuffer(fileData)) {
        base64Data = fileData.toString('base64');
    } else {
        base64Data = fileData;
    }

    const media = new MessageMedia(mimetype, base64Data, filename);

    const mediaResults = await Promise.allSettled(chatIdCandidates.map(chatId =>
        session.client.sendMessage(chatId, media, {
            caption,
            sendMediaAsDocument: mimetype === 'application/pdf',
        }).then(sentMsg => {
            log.info(`📤 Media terkirim ke ${chatId}: ${filename}`);
            return { success: true, id: sentMsg?.id?._serialized || null };
        })
    ));
    const mediaSuccess = mediaResults.find(r => r.status === 'fulfilled');
    if (mediaSuccess) return mediaSuccess.value;
    const mediaLastErr = mediaResults[mediaResults.length - 1];
    throw (mediaLastErr.status === 'rejected' ? mediaLastErr.reason : new Error('Gagal mengirim media'));
}

/**
 * Kirim voice note (PTT) — balasan audio auto-reply.
 */
async function sendVoiceNote(sessionKey, to, fileData, mimetype, filename) {
    const log = logger.session(sessionKey);

    const session = sessions.get(sessionKey);
    if (!session || session.status !== 'ready') {
        throw new Error('Session tidak terhubung');
    }

    if (!session.client) {
        throw new Error('Client WhatsApp tidak tersedia');
    }

    await waitForSendSlot(sessionKey, to);

    const normalizedNumber = normalizePhoneNumber(to);
    const chatIdCandidates = buildChatIdCandidates(to, normalizedNumber);

    const base64Data = Buffer.isBuffer(fileData)
        ? fileData.toString('base64')
        : fileData;

    const media = new MessageMedia(
        mimetype || 'audio/ogg; codecs=opus',
        base64Data,
        filename || 'voice.ogg'
    );

    const page = session.client.puppeteerPage;
    if (!page || page.isClosed()) {
        throw new Error('Browser frame terdeteksi detached, mencoba mengirim ulang...');
    }

    const voiceResults = await Promise.allSettled(chatIdCandidates.map(chatId =>
        session.client.sendMessage(chatId, media, { sendAudioAsVoice: true }).then(sentMsg => {
            log.info(`🎙️ Voice note terkirim ke ${chatId}`);
            return { success: true, id: sentMsg?.id?._serialized || null };
        })
    ));
    const voiceSuccess = voiceResults.find(r => r.status === 'fulfilled');
    if (voiceSuccess) return voiceSuccess.value;
    const voiceLastErr = voiceResults[voiceResults.length - 1];
    throw (voiceLastErr.status === 'rejected' ? voiceLastErr.reason : new Error('Gagal mengirim voice note'));
}

// ──────────────────────────────────────────────────────────────────────────────
// SESSION MANAGEMENT
// ──────────────────────────────────────────────────────────────────────────────

function getSessionStatus(sessionKey) {
    const session = sessions.get(sessionKey);
    if (!session) {
        return { exists: false, connected: false, status: 'not_found', phone: null, name: null, qrCode: null, reconnectAttempts: 0 };
    }
    return {
        exists            : true,
        connected         : session.status === 'ready',
        status            : session.status,
        phone             : session.phone,
        name              : session.name,
        qrCode            : session.qrCode,
        reconnectAttempts : session.reconnectAttempts,
    };
}

async function destroySession(sessionKey) {
    const log = logger.session(sessionKey);
    const session = sessions.get(sessionKey);

    if (!session) return;

    if (session.reconnectTimer) {
        clearTimeout(session.reconnectTimer);
    }

    if (session.keepAliveTimer) {
        clearInterval(session.keepAliveTimer);
        session.keepAliveTimer = null;
    }

    if (session.client) {
        try {
            await session.client.destroy();
            log.info('🗑️  Client destroyed');
            // Beri jeda sedikit agar OS melepas file lock (terutama di Windows)
            await sleep(2000);
        } catch (err) {
            log.warn(`destroy error: ${err.message}`);
        }
    }

    sessions.delete(sessionKey);
    log.info('🗑️  Session dihapus dari memory');
}

async function logoutSession(sessionKey) {
    const log = logger.session(sessionKey);
    const session = sessions.get(sessionKey);

    if (!session || !session.client) {
        throw new Error('Session tidak ditemukan');
    }

    try {
        await session.client.logout();
        log.info('👋 Logout berhasil — session dihapus');
    } catch (err) {
        log.warn(`logout error: ${err.message}`);
    }

    const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
    if (fs.existsSync(sessionPath)) {
        try {
            log.info(`🧹 Menjalankan perintah sistem: Pembersihan total profil session...`);
            safeRmSync(sessionPath);
            log.info(`✅ Folder session dihapus secara permanen.`);
        } catch (err) {
            log.warn(`⚠️ Gagal pembersihan sistem pada logout: ${err.message}`);
        }
    }

    await destroySession(sessionKey);
    await db.updateSessionStatus(sessionKey, false, { wa_number: null, wa_name: null, qr_code: null });
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

async function restoreSessionsFromDB() {
    if (process.env.AUTO_RESTORE_SESSIONS === 'false') {
        logger.info('⏭️  Auto-restore session dimatikan (AUTO_RESTORE_SESSIONS=false)');
        return;
    }

    logger.info('♻️  Memulihkan session dari database...');

    try {
        const rows = await db.getActiveSessions();
        logger.info(`📋 Ditemukan ${rows.length} session di database`);

        const withFolder = [];
        let orphanCount  = 0;

        const orphanUpdates = [];
        for (const row of rows) {
            const sessionKey  = row.session_key;
            const sessionPath = path.join(SESSION_DIR, `session-${sessionKey}`);
            if (fs.existsSync(sessionPath)) {
                withFolder.push(sessionKey);
            } else {
                orphanCount++;
                orphanUpdates.push(db.updateSessionStatus(sessionKey, false, {
                    wa_number: null,
                    wa_name  : null,
                    qr_code  : null,
                }));
            }
        }
        await Promise.all(orphanUpdates);

        if (orphanCount > 0) {
            logger.warn(`⚠️  ${orphanCount} session di DB tanpa folder — status diset offline (jalankan: npm run prune:sessions)`);
        }

        const delayMs = parseInt(process.env.RESTORE_SESSION_DELAY_MS || '3000', 10);

        await withFolder.reduce(async (prev, sessionKey) => {
            await prev;
            logger.info(`♻️  Memulihkan session: ${sessionKey}`);
            try {
                await getOrCreate(sessionKey);
            } catch (err) {
                logger.error(`Gagal restore session ${sessionKey}: ${err.message}`);
            }
            if (delayMs > 0) {
                await sleep(delayMs);
            }
        }, Promise.resolve());
    } catch (err) {
        logger.error(`restoreSessionsFromDB error: ${err.message}`);
    }
}

async function shutdownAll() {
    logger.info('🛑 Menutup semua session...');
    const keys = Array.from(sessions.keys());
    await Promise.all(keys.map(key =>
        destroySession(key).catch(err => {
            logger.warn(`Shutdown error for ${key}: ${err.message}`);
        })
    ));
    logger.info('✅ Semua session ditutup');
}

// ──────────────────────────────────────────────────────────────────────────────
// UTILITIES
// ──────────────────────────────────────────────────────────────────────────────

/**
 * Normalisasi nomor telepon Indonesia ke format internasional.
 * "08xxx" → "628xxx", "628xxx" tetap, "8xxx" → "628xxx"
 */
function normalizePhoneNumber(number) {
    let n = String(number).replace(/[^0-9@.]/g, '');

    // Jika sudah ada @ (chatId), ambil bagian nomornya saja
    if (n.includes('@')) {
        n = n.split('@')[0];
    }

    // 08xxx → 628xxx
    if (n.startsWith('08')) {
        n = '62' + n.substring(1);
    }
    // 8xxx → 628xxx (untuk nomor yang mulai 8 tanpa 0 atau 62)
    else if (n.startsWith('8') && !n.startsWith('62')) {
        n = '62' + n;
    }

    return n;
}

/**
 * Format chat ID lama (untuk kompatibilitas).
 */
function formatChatId(number) {
    const n = normalizePhoneNumber(number);
    if (!n.includes('@')) {
        return n + '@c.us';
    }
    return n;
}

module.exports = {
    getOrCreate,
    getSessionStatus,
    sendMessage,
    sendMedia,
    sendVoiceNote,
    sendTyping,
    destroySession,
    resetSession,
    logoutSession,
    restoreSessionsFromDB,
    shutdownAll,
    getAllSessions: () => sessions,
};
