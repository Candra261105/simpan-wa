'use strict';

// TTS opsional memakai edge-tts seperti Laravel, tanpa HTTP dependency lama.
const { execFile } = require('node:child_process');
const { promisify } = require('node:util');
const fs = require('node:fs/promises');
const path = require('node:path');
const os = require('node:os');
const logger = require('../utils/logger');
const execute = promisify(execFile);

async function generateTTSBuffer(text) {
    if (!text || !String(text).trim()) return null;
    const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'simpan-tts-'));
    const file = path.join(dir, 'reply.mp3');
    try {
        await execute(process.env.PYTHON_PATH || 'python3', [
            '-m', 'edge_tts', '--voice', process.env.TTS_EDGE_VOICE || 'id-ID-ArdiNeural',
            '--text', String(text).slice(0, 4096), '--write-media', file,
        ], { timeout: 60000, maxBuffer: 1024 * 1024 });
        return await fs.readFile(file);
    } catch {
        logger.warn('TTS tidak tersedia; gunakan balasan teks.');
        return null;
    } finally {
        await fs.rm(file, { force: true });
        await fs.rmdir(dir);
    }
}

module.exports = { generateTTSBuffer };
