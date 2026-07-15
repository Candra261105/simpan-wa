'use strict';

/**
 * Cek / unduh browser untuk Puppeteer (whatsapp-web.js).
 * Jalankan: npm run setup:chrome
 */

const { execSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const { resolveExecutablePath } = require('../src/utils/puppeteerConfig');

console.log('═══ Cortex WA — Setup Chrome/Chromium ═══\n');

const found = resolveExecutablePath(console);
if (found) {
    console.log('\n✅ Browser siap dipakai.');
    process.exit(0);
}

console.log('⏳ Mengunduh Chromium via Puppeteer (sekali saja, ~150 MB)...\n');

const candidates = [
    path.join(__dirname, '..', 'node_modules', 'puppeteer'),
    path.join(__dirname, '..', 'node_modules', 'whatsapp-web.js', 'node_modules', 'puppeteer'),
];

let installed = false;
for (const dir of candidates) {
    const cli = path.join(dir, 'lib', 'esm', 'puppeteer', 'node', 'cli.js');
    const cliCjs = path.join(dir, 'node_modules', '@puppeteer', 'browsers', 'lib', 'cjs', 'main-cli.js');
    try {
        if (fs.existsSync(cli)) {
            execSync(`node "${cli}" install chrome`, { stdio: 'inherit', cwd: path.join(__dirname, '..') });
            installed = true;
            break;
        }
        if (fs.existsSync(path.join(dir, 'package.json'))) {
            execSync('npx puppeteer browsers install chrome', {
                stdio: 'inherit',
                cwd: path.join(__dirname, '..'),
                env: { ...process.env, PUPPETEER_CACHE_DIR: process.env.PUPPETEER_CACHE_DIR || path.join(__dirname, '..', '.puppeteer-cache') },
            });
            installed = true;
            break;
        }
    } catch (e) {
        console.warn('Percobaan install gagal:', e.message);
    }
}

if (!installed) {
    console.error('\n❌ Gagal mengunduh Chromium otomatis.');
    console.error('   Pasang Google Chrome, lalu di wa-sidecar/.env set:');
    console.error('   PUPPETEER_EXECUTABLE_PATH=C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe');
    process.exit(1);
}

const after = resolveExecutablePath(console);
if (after) {
    console.log('\n✅ Setup selesai.');
    process.exit(0);
}

console.error('\n⚠️  Unduhan selesai tapi path belum terdeteksi. Set PUPPETEER_EXECUTABLE_PATH di .env');
process.exit(1);
