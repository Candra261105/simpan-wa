'use strict';

const axios    = require('axios');
const FormData = require('form-data');
const logger   = require('../utils/logger');

const CACHE_TTL = 300000; // 5 menit cache key
let cachedApiKey = null;
let cachedKeyTime = 0;

/**
 * Transkripsi pesan suara via API cloud (Groq gratis / OpenAI Whisper resmi).
 * Tidak memerlukan Python, FFmpeg, atau model lokal.
 */
async function transcribeAudioBuffer(buffer, filename = 'voice.ogg') {
    if (!buffer || buffer.length < 100) {
        return '';
    }

    const provider = (process.env.TRANSCRIPTION_PROVIDER || 'groq').toLowerCase();

    if (provider === 'none') {
        return '';
    }

    const apiKey = await getApiKey(provider);
    if (!apiKey) {
        return '';
    }

    const url = provider === 'openai'
        ? 'https://api.openai.com/v1/audio/transcriptions'
        : 'https://api.groq.com/openai/v1/audio/transcriptions';

    // Coba beberapa model secara berurutan
    const models = provider === 'openai'
        ? ['whisper-1']
        : ['whisper-large-v3', 'whisper-large-v3-turbo', 'whisper-large-v2'];

    const timeoutMs = parseInt(process.env.TRANSCRIPTION_TIMEOUT_MS || '120000', 10);

    let lastError = '';

    for (const model of models) {
        try {
            const form = new FormData();
            form.append('file', buffer, {
                filename: filename || 'voice.ogg',
                contentType: guessMime(filename),
            });
            form.append('model', model);
            form.append('language', 'id');
            form.append('response_format', 'json');
            form.append('temperature', '0');

            const res = await axios.post(url, form, {
                headers: {
                    Authorization: `Bearer ${apiKey}`,
                    ...form.getHeaders(),
                },
                maxBodyLength: Infinity,
                maxContentLength: Infinity,
                timeout: timeoutMs,
            });

            const text = (res.data?.text || '').trim();

            if (text) {
                logger.info(`✅ Transkripsi API [${provider}/${model}] (${text.length} chars): "${text.substring(0, 80)}..."`);
                return text;
            }
        } catch (err) {
            lastError = err.response?.data
                ? JSON.stringify(err.response.data).slice(0, 200)
                : err.message;
            const status = err.response?.status;
            logger.warn(`⚠️ Transkripsi [${provider}/${model}] gagal (${status}): ${lastError.slice(0, 80)}`);

            // 404 = model not found, lanjut model berikutnya
            // 429 = rate limited, tunggu lalu lanjut
            if (status === 429) {
                await new Promise(r => setTimeout(r, 3000));
                continue;
            }
            // 401/403 = auth error, jangan coba model lain
            if (status === 401 || status === 403) {
                logger.error(`❌ Transkripsi API auth error: ${lastError}`);
                return '';
            }
            // Model not found, coba model berikutnya
            if (status === 404) {
                continue;
            }
        }
    }

    logger.error(`❌ Transkripsi API [${provider}] semua model gagal: ${lastError}`);
    return '';
}

/**
 * Dapatkan API key untuk transkripsi dengan cache
 */
async function getApiKey(provider) {
    // Cache key dari env (selalu fresh)
    const envKey = provider === 'openai'
        ? (process.env.OPENAI_API_KEY || '')
        : (process.env.GROQ_API_KEY || '');

    if (envKey) return envKey;

    // Cache key dari Laravel (5 menit)
    const now = Date.now();
    if (cachedApiKey && (now - cachedKeyTime) < CACHE_TTL) {
        return cachedApiKey;
    }

    // Fallback: fetch API key dari Laravel
    try {
        const laravelUrl = process.env.LARAVEL_WEBHOOK_URL || 'http://localhost:8000/api/wa/incoming';
        const baseUrl = laravelUrl.substring(0, laravelUrl.indexOf('/api/wa/'));
        const secret = process.env.WA_SECRET || '';

        if (baseUrl && secret) {
            const keyRes = await axios.get(`${baseUrl}/api/transcription-key`, {
                headers: { 'X-WA-Secret': secret },
                timeout: 5000,
            });
            if (keyRes.data?.key) {
                cachedApiKey = keyRes.data.key;
                cachedKeyTime = now;
                logger.info(`🔑 Transkripsi: API key dari Laravel (${provider})`);
                return cachedApiKey;
            }
        }
    } catch (fetchErr) {
        logger.warn(`⚠️ Gagal fetch API key dari Laravel: ${fetchErr.message}`);
    }

    logger.warn(`⚠️ TRANSCRIPTION_PROVIDER=${provider} tapi API key kosong — isi di wa-sidecar/.env atau di Pengaturan AI`);
    return '';
}

function guessMime(filename) {
    const ext = (filename || '').split('.').pop()?.toLowerCase();
    const map = {
        wav: 'audio/wav',
        mp3: 'audio/mpeg',
        m4a: 'audio/mp4',
        webm: 'audio/webm',
    };

    return map[ext] || 'audio/ogg';
}

module.exports = { transcribeAudioBuffer };
