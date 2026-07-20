'use strict';

const { sendIncoming } = require('../utils/webhook');
const logger = require('../utils/logger');
const { transcribeAudioBuffer } = require('../services/transcription');

/**
 * Ambil nomor WhatsApp asli
 */
function extractRealNumber(msg, contact = null) {

    const possibleNumbers = [

        // dari contact
        contact?.id?.user,
        contact?.number,
        contact?.userid,

        // format normal
        msg.from,

        // WA MD / LID
        msg.author,
        msg.participant,

        // internal whatsapp-web.js
        msg?._data?.from,
        msg?._data?.author,
        msg?._data?.participant,

        // internal id
        msg?._data?.id?.participant,
        msg?._data?.id?.remote,

        // notify name kadang nomor
        msg?._data?.notifyName,

        // serialized
        msg?._data?.from?._serialized,
    ];

    for (const value of possibleNumbers) {
        if (!value) continue;

        const str = String(value);
        
        // Cek jika ini adalah LID (Linked Identity) - biasanya 14 digit angka tanpa kode negara yang jelas di awal
        // atau jika mengandung @lid
        if (str.includes('@lid') || (str.length === 14 && /^\d+$/.test(str))) {
            // Jika ada data contact yang valid (sudah diresolve oleh whatsapp-web.js), gunakan nomor dari contact
            if (contact && contact.number) {
                const cleanContact = contact.number.replace(/\D/g, '');
                if (cleanContact.startsWith('62') || cleanContact.startsWith('08')) {
                    return cleanContact.startsWith('08') ? '62' + cleanContact.substring(1) : cleanContact;
                }
            }
            // Jika tidak ada contact, tetap simpan ID aslinya agar tidak hilang
            return str.replace(/\D/g, '');
        }

        // ambil angka saja
        const clean = str.replace(/\D/g, '');

        // format 62
        if (
            clean.startsWith('62') &&
            clean.length >= 10 &&
            clean.length <= 15
        ) {
            return clean;
        }

        // format 08
        if (
            clean.startsWith('08') &&
            clean.length >= 10
        ) {
            return '62' + clean.substring(1);
        }
    }

    // fallback terakhir
    return msg.from.replace(/\D/g, '');
}

/**
 * Detect message type
 */
function detectMessageType(type) {

    const map = {
        chat: 'text',
        image: 'image',
        video: 'video',
        audio: 'audio',
        ptt: 'audio',
        document: 'document',
        sticker: 'sticker',
    };

    return map[type] || 'text';
}

/**
 * Build filename media
 */
function buildFilename(msg, mimetype) {

    const extMap = {
        'audio/ogg': 'ogg',
        'audio/ogg; codecs=opus': 'ogg',
        'audio/mpeg': 'mp3',
        'audio/mp4': 'm4a',
        'image/jpeg': 'jpg',
        'image/png': 'png',
        'image/webp': 'webp',
        'video/mp4': 'mp4',
        'application/pdf': 'pdf',
    };

    const ext =
        extMap[mimetype] ||
        mimetype?.split('/')[1]?.split(';')[0] ||
        'bin';

    if (msg.filename) {
        return msg.filename.replace(
            /[^a-zA-Z0-9._-]/g,
            '_'
        );
    }

    return `media_${Date.now()}.${ext}`;
}

function extractPepesanText(content) {

    if (!content) return null;
    if (typeof content === 'string') return content;
    if (content.text) return content.text;
    if (content.body) return content.body;
    if (content.message) return content.message;
    if (content.caption) return content.caption;
    if (content.content) return extractPepesanText(content.content);

    if (Array.isArray(content)) {
        return content.flatMap(c => { const t = extractPepesanText(c); return t ? [t] : []; }).join('\n');
    }

    return null;
}

async function executePepesanBot({ requestJid, replyJid, text, client, log, isVoice = false }) {

    if (!global.pepesan || !client || !text) {
        return;
    }

    try {
        const pepesanJid = String(requestJid).replace('@c.us', '@s.whatsapp.net');
        
        // Proteksi: Pastikan input selalu string
        const safeText = String(text || "");
        
        let responseContents;
        try {
            responseContents = await global.pepesan.execute({
                jid: pepesanJid,
                text: safeText,
            });
        } catch (execErr) {
            log.warn(`⚠️ Pepesan Matcher Error: ${execErr.message}`);
            // Jika matcher library crash (misal karena internal regex), fallback ke null agar ditangani handler catch-all
            responseContents = null;
        }

        const responses = Array.isArray(responseContents)
            ? responseContents
            : (responseContents ? [responseContents] : []);

        if (responses.length === 0) {
            log.warn(`🤖 Pepesan tidak mengembalikan response untuk teks: "${String(text).substring(0, 40)}"`);
            return;
        }

        log.info(`🤖 Pepesan generating ${responses.length} response(s)`);

        await Promise.all(responses.map(async (content) => {
            const outText = extractPepesanText(content);
            if (outText) {
                // Bersihkan asterik dll jika di-TTS (opsional, tapi TTS lebih natural tanpa markdown)
                const cleanTextForTTS = outText.replace(/[*_~`]/g, '');

                if (isVoice) {
                    try {
                        const { generateTTSBuffer } = require('../services/tts');
                        const { MessageMedia } = require('whatsapp-web.js');

                        const audioBuffer = await generateTTSBuffer(cleanTextForTTS);
                        if (audioBuffer) {
                            const media = new MessageMedia('audio/mp3', audioBuffer.toString('base64'), 'reply.mp3');
                            await client.sendMessage(replyJid, media, { sendAudioAsVoice: true });
                            log.info(`✅ Dikirim balasan berupa Pesan Suara (Voice Note) ke ${replyJid}`);
                            return;
                        }
                    } catch (ttsErr) {
                        log.warn(`Gagal mengirim TTS, fallback ke teks: ${ttsErr.message}`);
                    }
                }
                
                await client.sendMessage(replyJid, outText);
            } else {
                log.warn(`🤖 Format response Pepesan tidak dikenali: ${JSON.stringify(content).substring(0, 300)}`);
            }
        }));
    } catch (pepExecErr) {
        log.error(`❌ Pepesan execution error: ${pepExecErr.message}`);
        try {
            await client.sendMessage(replyJid, "Maaf, sistem sedang sibuk. Mohon ketik *menu* untuk kembali ke Menu Utama.");
        } catch (msgErr) {
            log.error(`Gagal mengirim pesan fallback: ${msgErr.message}`);
        }
    }
}

/**
 * Retry download media dengan multiple strategies.
 * Strategy 1: downloadMedia() dari library
 * Strategy 2: pupPage.evaluate langsung dengan wait loop
 * Strategy 3: getMessageById + downloadMedia
 */
async function retryDownloadMedia(msg, client, log) {
    for (let attempt = 1; attempt <= 3; attempt++) {
        try {
            let media = null;
            let filename = null;

            if (attempt === 1) {
                // Strategy 1: downloadMedia langsung
                media = await msg.downloadMedia();
            } else if (attempt === 2 && client && msg._data) {
                // Strategy 2: pake _data.directPath langsung ke WAWebDownloadManager
                // tanpa perlu cari message di store (bypass Msg.get yg sering gagal)
                try {
                    const mediaData = msg._data;
                    const result = await client.pupPage.evaluate(async (md) => {
                        const { directPath, encFilehash, filehash, mediaKey, mediaKeyTimestamp, type, mimetype } = md;
                        if (!directPath || !mediaKey) return null;

                        const mockQpl = {
                            addAnnotations() { return this; },
                            addPoint() { return this; },
                        };
                        try {
                            const decrypted = await window
                                .require('WAWebDownloadManager')
                                .downloadManager.downloadAndMaybeDecrypt({
                                    directPath,
                                    encFilehash,
                                    filehash,
                                    mediaKey,
                                    mediaKeyTimestamp,
                                    type,
                                    signal: new AbortController().signal,
                                    downloadQpl: mockQpl,
                                });
                            const b64 = await window.WWebJS.arrayBufferToBase64Async(decrypted);
                            return { data: b64, mimetype: mimetype || 'audio/ogg' };
                        } catch (dlErr) {
                            return { error: dlErr.message };
                        }
                    }, {
                        directPath: mediaData.directPath,
                        encFilehash: mediaData.encFilehash,
                        filehash: mediaData.filehash,
                        mediaKey: mediaData.mediaKey,
                        mediaKeyTimestamp: mediaData.mediaKeyTimestamp,
                        type: mediaData.type,
                        mimetype: mediaData.mimetype,
                    });

                    if (result?.data) {
                        media = result;
                    } else if (result?.error) {
                        log.warn(`⚠️ Direct WAWebDownloadManager error: ${result.error}`);
                    }
                } catch (evalErr) {
                    log.warn(`⚠️ PupPage evaluate (direct) attempt ${attempt}: ${evalErr.message}`);
                }
            } else if (attempt === 3 && client && msg.id?._serialized) {
                // Strategy 3: getMessageById
                try {
                    const freshMsg = await client.getMessageById(msg.id._serialized);
                    if (freshMsg) {
                        media = await freshMsg.downloadMedia();
                    }
                } catch (fetchErr) {
                    log.warn(`⚠️ Fresh fetch attempt ${attempt}: ${fetchErr.message}`);
                }
            }

            if (!media) {
                media = await msg.downloadMedia();
            }

            if (media && media.data) {
                const mime = media.mimetype || 'audio/ogg';
                log.info(`✅ Media downloaded (attempt ${attempt})`);
                return { base64: media.data, filename: buildFilename(msg, mime) };
            }
        } catch (err) {
            const errMsg = (err.message || '').toLowerCase();
            if (attempt < 3 && (errMsg.includes('detached') || errMsg === 'r' || errMsg.includes('frame') || errMsg.includes('timeout'))) {
                const delay = attempt * 3000;
                log.warn(`⚠️ Download media attempt ${attempt}/3 gagal (${err.message}), coba ulang dalam ${delay}ms...`);
                await new Promise(r => setTimeout(r, delay));
                continue;
            }
            log.warn(`⚠️ Gagal download media (${attempt}/3): ${err.message}`);
        }
    }
    return null;
}

/**
 * Handle text message
 */
async function handleTextMessage(msg, sessionKey, client = null) {

    const log = logger.session(sessionKey);

    try {
        // 1. FILTER: Abaikan Grup dan Story (Kecuali Newsletter/Channel)
        // Untuk outbound (fromMe), msg.from mungkin ID internal, cek msg.to juga
        const isGroup = (msg.from.endsWith('@g.us') || 
                        msg.to?.endsWith('@g.us') || 
                        (msg.author && msg.author.endsWith('@g.us'))) && 
                        !msg.from.endsWith('@newsletter') && 
                        !msg.to?.endsWith('@newsletter');
                        
        const isStatus = msg.from === 'status@broadcast' || msg.to === 'status@broadcast';

        if (isGroup || isStatus) {
            // log.debug('Ignoring group or status message');
            return; 
        }

        // 2. FILTER: Abaikan pesan lama (backlog) saat restart/sinkronisasi
        const messageAgeSeconds = Math.floor(Date.now() / 1000) - msg.timestamp;
        if (messageAgeSeconds > 60) {
            log.info(`⏭️ Skipping old message (${messageAgeSeconds}s old) - backlog protection`);
            return;
        }

        // Ambil contact
        // Jika outbound (fromMe), msg.getContact() seringkali mengembalikan admin.
        // Kita perlu ambil contact dari tujuan (msg.to) jika client tersedia.
        let contact = null;
        if (msg.fromMe && client) {
            try {
                contact = await client.getContactById(msg.to);
            } catch (e) {
                log.warn(`Gagal ambil contact tujuan (outbound): ${e.message}`);
            }
        }
        
        if (!contact) {
            contact = await msg.getContact().catch(() => null);
        }

        // Jika pesan dari saya sendiri, pastikan contact_number adalah tujuan pesan (to)
        let remoteJid = msg.from;
        const fromMe = msg.fromMe || false;

        if (fromMe) {
            // console.log(`[${sessionKey}] 🔄 Outbound sync detected (from other device)`);
            remoteJid = msg.to;
        }

        // nomor asli
        const realNumber = extractRealNumber(
            { from: remoteJid, to: msg.to, author: msg.author },
            contact 
        );
        
        // LOG DIHAPUS (Duplicate Clean-up)


        if (!realNumber) {
            if (!fromMe) {
                console.log(`[${sessionKey}] ⚠️ Message ignored: could not extract real number from ${msg.from}`);
            }
            return;
        }

        // console.log(`[${sessionKey}] 📨 Message from ${realNumber} (fromMe: ${fromMe})`);

        const payload = {
            session_key: sessionKey,
            contact_number: realNumber,
            contact_name:
                contact?.pushname ||
                contact?.name ||
                null,
            message: msg.body || '',
            timestamp: new Date(
                msg.timestamp * 1000
            ).toISOString(),
            message_type: 'text',
            from_me: msg.fromMe || false,
            is_group: false, // Sudah di-filter di atas
            wa_message_id: msg.id?._serialized || null,
        };

        // log.info(
        //    `📨 Pesan text ${msg.fromMe ? 'keluar' : 'masuk'} (${realNumber}): "${payload.message.substring(0, 50)}..."`
        // );

        await sendIncoming(payload);

        // 3. PEPESAN BOT LOGIC
        if (!fromMe) {
            await executePepesanBot({
                requestJid: remoteJid,
                replyJid: remoteJid,
                text: payload.message,
                client,
                log,
            });
        }

    } catch (err) {
        log.error(
            `Text handler error: ${err.message}`
        );
    }
}

/**
 * Handle media message
 */
async function handleMediaMessage(msg, sessionKey, client = null) {

    const log = logger.session(sessionKey);

    try {
        // 1. FILTER: Abaikan Grup dan Story
        const isGroup = msg.from.endsWith('@g.us') || 
                        msg.to?.endsWith('@g.us') || 
                        (msg.author && msg.author.endsWith('@g.us'));
        const isStatus = msg.from === 'status@broadcast' || msg.to === 'status@broadcast';

        if (isGroup || isStatus) {
            return;
        }

        // 2. FILTER: Abaikan pesan lama (backlog) saat restart/sinkronisasi
        const messageAgeSeconds = Math.floor(Date.now() / 1000) - msg.timestamp;
        if (messageAgeSeconds > 60) {
            log.info(`⏭️ Skipping old media message (${messageAgeSeconds}s old) - backlog protection`);
            return;
        }

        // Ambil contact - sama seperti text handler
        let contact = null;
        if (msg.fromMe && client) {
            try {
                contact = await client.getContactById(msg.to);
            } catch (e) {
                log.warn(`Gagal ambil contact tujuan (media outbound): ${e.message}`);
            }
        }

        if (!contact) {
            contact = await msg.getContact().catch(() => null);
        }

        // Jika pesan dari saya sendiri, pastikan contact_number adalah tujuan pesan (to)
        let remoteJid = msg.from;
        if (msg.fromMe) {
            remoteJid = msg.to;
        }

        const realNumber = extractRealNumber(
            { from: remoteJid, to: msg.to, author: msg.author },
            contact // Kirim contact agar LID bisa di-resolve
        );

        const messageType = detectMessageType(
            msg.type
        );

        let mediaBase64 = null;
        let mediaFilename = null;

        // Retry download media dengan multiple strategies
        const mediaResult = await retryDownloadMedia(msg, client, log);

        if (mediaResult) {
            mediaBase64 = mediaResult.base64;
            mediaFilename = mediaResult.filename;
        } else {
            log.warn(`⚠️ Semua percobaan download media gagal — kirim sebagai [audio]`);
        }

        let transcription = null;
        if (messageType === 'audio' && mediaBase64) {
            log.info('🎙️ Memulai transkripsi pesan suara...');
            try {
                const audioBuf = Buffer.from(mediaBase64, 'base64');
                transcription = await transcribeAudioBuffer(
                    audioBuf,
                    mediaFilename || 'voice.ogg'
                );
            } catch (trErr) {
                log.warn(`Transkripsi gagal: ${trErr.message}`);
            }
        }

        const payload = {
            session_key: sessionKey,
            contact_number: realNumber,
            contact_name:
                contact?.pushname ||
                contact?.name ||
                null,
            message:
                (messageType === 'audio' && transcription)
                    ? transcription
                    : (msg.body || `[${messageType}]`),
            timestamp: new Date(
                msg.timestamp * 1000
            ).toISOString(),
            message_type: messageType,
            media_base64: mediaBase64,
            media_filename: mediaFilename,
            transcription: transcription || null,
            from_me: msg.fromMe || false,
            is_group: false,
            wa_message_id: msg.id?._serialized || null,
        };

        // log.info(
        //    `📨 Pesan ${messageType} ${msg.fromMe ? 'keluar' : 'masuk'} (${realNumber})`
        // );

        await sendIncoming(payload);

        // Jalankan bot juga untuk pesan suara jika transkripsi tersedia.
        // Contoh: user kirim audio "janji temu" => bot bisa masuk menu/FAQ janji temu.
        if (!msg.fromMe && payload.message && payload.message !== `[${messageType}]`) {
            await executePepesanBot({
                requestJid: remoteJid,
                replyJid: remoteJid,
                text: payload.message,
                client,
                log,
                isVoice: (messageType === 'audio'),
            });
        }

    } catch (err) {
        log.error(
            `Media handler error: ${err.message}`
        );
    }
}

module.exports = {
    handleTextMessage,
    handleMediaMessage,
    detectMessageType,
    extractRealNumber,
    buildFilename,
};