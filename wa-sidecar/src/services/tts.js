'use strict';

const googleTTS = require('google-tts-api');
const logger = require('../utils/logger');

/**
 * Generate TTS Audio Buffer from text.
 */
async function generateTTSBuffer(text) {
    if (!text || text.trim() === '') return null;

    try {
        // Karena WhatsApp membatasi voice note jika durasi terlalu lama,
        // google-tts-api.getAllAudioBase64 otomatis memecah jika > 200 karakter
        // Namun, kita ambil hasil base64 pertamanya saja jika terlalu panjang untuk simplisitas
        // Atau gabungkan buffer jika perlu (karena base64 array dikembalikan).

        const results = await googleTTS.getAllAudioBase64(text, {
            lang: 'id',
            slow: false,
            host: 'https://translate.google.com',
            splitPunct: ',.?'
        });

        if (!results || results.length === 0) return null;

        // Gabungkan semua base64 audio menjadi satu buffer
        const buffers = results.map(r => Buffer.from(r.base64, 'base64'));
        const combinedBuffer = Buffer.concat(buffers);
        
        logger.info(`✅ TTS Generated (${combinedBuffer.length} bytes) for: "${text.substring(0, 40)}..."`);
        
        return combinedBuffer;

    } catch (err) {
        logger.error(`❌ TTS Generation failed: ${err.message}`);
        return null;
    }
}

module.exports = { generateTTSBuffer };
