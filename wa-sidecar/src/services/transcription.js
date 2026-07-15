'use strict';

const axios    = require('axios');
const FormData = require('form-data');
const logger   = require('../utils/logger');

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

    const apiKey = provider === 'openai'
        ? (process.env.OPENAI_API_KEY || '')
        : (process.env.GROQ_API_KEY || '');

    if (!apiKey) {
        logger.warn(`⚠️ TRANSCRIPTION_PROVIDER=${provider} tapi API key kosong — isi di wa-sidecar/.env`);
        return '';
    }

    const url = provider === 'openai'
        ? 'https://api.openai.com/v1/audio/transcriptions'
        : 'https://api.groq.com/openai/v1/audio/transcriptions';

    const model = provider === 'openai'
        ? (process.env.OPENAI_TRANSCRIPTION_MODEL || 'whisper-1')
        : (process.env.GROQ_TRANSCRIPTION_MODEL || 'whisper-large-v3');

    const form = new FormData();
    form.append('file', buffer, {
        filename: filename || 'voice.ogg',
        contentType: guessMime(filename),
    });
    form.append('model', model);
    form.append('language', 'id');
    form.append('response_format', 'json');
    form.append('temperature', '0');

    const timeoutMs = parseInt(process.env.TRANSCRIPTION_TIMEOUT_MS || '120000', 10);

    try {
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
            logger.info(`✅ Transkripsi API [${provider}] (${text.length} chars): "${text.substring(0, 80)}..."`);
        } else {
            logger.warn(`⚠️ Transkripsi API [${provider}] mengembalikan teks kosong`);
        }

        return text;
    } catch (err) {
        const detail = err.response?.data
            ? JSON.stringify(err.response.data).slice(0, 200)
            : err.message;
        logger.error(`Transkripsi API [${provider}] gagal: ${detail}`);

        return '';
    }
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
