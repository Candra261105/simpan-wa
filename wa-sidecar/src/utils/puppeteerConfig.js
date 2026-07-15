'use strict';

const fs   = require('fs');
const path = require('path');
const os   = require('os');

/**
 * Temukan Chrome/Edge atau Chromium bawaan Puppeteer.
 * Error ICU di Windows biasanya hilang jika memakai Chrome sistem, bukan Chromium bundel rusak.
 */
function resolveExecutablePath(log = null) {
    const fromEnv = (process.env.PUPPETEER_EXECUTABLE_PATH || process.env.CHROME_PATH || '').trim();
    if (fromEnv && fs.existsSync(fromEnv)) {
        log?.info?.(`🌐 Browser: ${fromEnv} (dari .env)`);
        return fromEnv;
    }

    if (process.platform === 'win32') {
        const localApp = process.env.LOCALAPPDATA || '';
        const programFiles = process.env['ProgramFiles'] || 'C:\\Program Files';
        const programFilesX86 = process.env['ProgramFiles(x86)'] || 'C:\\Program Files (x86)';

        const windowsCandidates = [
            path.join(programFiles, 'Google', 'Chrome', 'Application', 'chrome.exe'),
            path.join(programFilesX86, 'Google', 'Chrome', 'Application', 'chrome.exe'),
            path.join(localApp, 'Google', 'Chrome', 'Application', 'chrome.exe'),
            path.join(programFiles, 'Microsoft', 'Edge', 'Application', 'msedge.exe'),
            path.join(programFilesX86, 'Microsoft', 'Edge', 'Application', 'msedge.exe'),
        ];

        for (const candidate of windowsCandidates) {
            if (candidate && fs.existsSync(candidate)) {
                log?.info?.(`🌐 Browser: ${candidate} (otomatis Windows)`);
                return candidate;
            }
        }
    }

    if (process.platform === 'linux') {
        const linuxCandidates = [
            '/usr/bin/google-chrome-stable',
            '/usr/bin/google-chrome',
            '/usr/bin/chromium-browser',
            '/usr/bin/chromium',
        ];
        for (const candidate of linuxCandidates) {
            if (fs.existsSync(candidate)) {
                log?.info?.(`🌐 Browser: ${candidate} (otomatis Linux)`);
                return candidate;
            }
        }
    }

    try {
        const puppeteer = require('puppeteer');
        if (typeof puppeteer.executablePath === 'function') {
            const bundled = puppeteer.executablePath();
            if (bundled && fs.existsSync(bundled)) {
                log?.info?.(`🌐 Browser: ${bundled} (Puppeteer bundel)`);
                return bundled;
            }
        }
    } catch {}
    try {
        const puppeteer = require('whatsapp-web.js/node_modules/puppeteer');
        if (typeof puppeteer.executablePath === 'function') {
            const bundled = puppeteer.executablePath();
            if (bundled && fs.existsSync(bundled)) {
                log?.info?.(`🌐 Browser: ${bundled} (Puppeteer bundel)`);
                return bundled;
            }
        }
    } catch {}
    try {
        const puppeteer = require('whatsapp-web.js/node_modules/puppeteer-core');
        if (typeof puppeteer.executablePath === 'function') {
            const bundled = puppeteer.executablePath();
            if (bundled && fs.existsSync(bundled)) {
                log?.info?.(`🌐 Browser: ${bundled} (Puppeteer bundel)`);
                return bundled;
            }
        }
    } catch {}

    log?.warn?.('⚠️  Chrome/Chromium tidak ditemukan. Jalankan: npm run setup:chrome');
    return undefined;
}

function buildPuppeteerArgs() {
    const isWin = process.platform === 'win32';

    const args = [
        '--no-sandbox',
        '--disable-setuid-sandbox',
        '--disable-dev-shm-usage',
        '--disable-accelerated-2d-canvas',
        '--no-first-run',
        '--disable-gpu',
        '--disable-software-rasterizer',
        '--disable-extensions',
        '--disable-background-networking',
        '--disable-background-timer-throttling',
        '--disable-backgrounding-occluded-windows',
        '--disable-renderer-backgrounding',
        '--disable-features=TranslateUI,VizDisplayCompositor',
        '--disable-ipc-flooding-protection',
        '--metrics-recording-only',
        '--mute-audio',
        '--lang=id-ID',
        // Anti-detection: sembunyikan automation dari WhatsApp
        '--disable-blink-features=AutomationControlled',
        '--disable-automation',
        '--disable-web-security',
    ];

    if (isWin) {
        // Windows: batasi renderer processes agar tidak boros RAM
        args.push('--renderer-process-limit=1');
        // Ukuran window kecil agar ringan
        args.push('--window-size=800,600');
    }

    // --no-zygote / --single-process sering memicu ICU error di Windows
    if (!isWin) {
        args.push('--no-zygote', '--single-process');
    }

    const extra = (process.env.PUPPETEER_EXTRA_ARGS || '')
        .split(/\s+/)
        .filter(Boolean);
    return [...args, ...extra];
}

/**
 * Override real browser signals via evaluateOnNewDocument.
 * Ini dieksekusi di setiap halaman/frame baru yang dimuat WhatsApp Web,
 * jadi semua evasi berlaku SEBELUM halaman menjalankan skrip deteksi.
 *
 * Referensi: teknik dari puppeteer-extra-plugin-stealth
 */
function getPuppeteerStealthEvals() {
    const code = `
// ── 1. Override navigator.webdriver ────────────────────────
// Ini yang paling kritis — WhatsApp cek properti ini
Object.defineProperty(Object.getPrototypeOf(navigator), 'webdriver', {
    get: () => undefined,
    configurable: true,
});

// ── 2. Override chrome.runtime ──────────────────────────────
// Real Chrome selalu punya objek chrome
if (!window.chrome) {
    window.chrome = {
        runtime: {
            id: undefined,
            connect: () => {},
            sendMessage: () => {},
            onConnect: { addListener: () => {} },
            onMessage: { addListener: () => {} },
            onInstalled: { addListener: () => {} },
        },
        app: { isInstalled: false, InstallState: { DISABLED: 'DISABLED', INSTALLED: 'INSTALLED', NOT_INSTALLED: 'NOT_INSTALLED' }, RunningState: { CANNOT_RUN: 'CANNOT_RUN', READY_TO_RUN: 'READY_TO_RUN', RUNNING: 'RUNNING' } },
        storage: { local: { get: () => {}, set: () => {} } },
        webstore: { onInstallStage: { addListener: () => {} } },
        csi: () => {},
        loadTimes: () => {},
    };
}

// ── 3. Override navigator.plugins ───────────────────────────
// Real browser punya plugin terdaftar (Chrome punya setidaknya 5)
const fakePlugins = [
    { name: 'Chrome PDF Plugin', filename: 'internal-pdf-viewer', description: 'Portable Document Format' },
    { name: 'Chrome PDF Viewer', filename: 'mhjfbmdgcfjbbpaeojofohoefgiehjai', description: '' },
    { name: 'Native Client', filename: 'internal-nacl-plugin', description: '' },
];
Object.defineProperty(navigator, 'plugins', {
    get: () => {
        const arr = [];
        fakePlugins.forEach((p, i) => {
            arr[i] = p;
            arr[i].item = (idx) => arr[idx];
            arr[i].namedItem = (name) => arr.find(x => x.name === name);
            arr[i].length = fakePlugins.length;
        });
        arr.item = (idx) => arr[idx];
        arr.namedItem = (name) => arr.find(x => x.name === name);
        arr.refresh = () => {};
        arr.length = fakePlugins.length;
        // @ts-ignore
        arr[Symbol.iterator] = Array.prototype[Symbol.iterator];
        return arr;
    },
    configurable: true,
});

// ── 4. Override navigator.languages ─────────────────────────
Object.defineProperty(navigator, 'languages', {
    get: () => ['id-ID', 'id', 'en-US', 'en'],
    configurable: true,
});

// ── 5. Override navigator.permissions.query ──────────────────
// Cegah WhatsApp mendeteksi bahwa permission API tidak normal
const originalQuery = window.navigator.permissions.query.bind(window.navigator.permissions);
window.navigator.permissions.query = (parameters) => {
    if (parameters && parameters.name) {
        switch (parameters.name) {
            case 'clipboard-read':
            case 'clipboard-write':
                return Promise.resolve({ state: 'prompt', onchange: null });
            case 'payment-handler':
                return Promise.resolve({ state: 'prompt', onchange: null });
        }
    }
    return originalQuery(parameters);
};

// ── 6. Override navigator.hardwareConcurrency ────────────────
// Banyak bot punya 1 atau 2 core — set nilai realistis
Object.defineProperty(navigator, 'hardwareConcurrency', {
    get: () => 8,
    configurable: true,
});

// ── 7. Override navigator.deviceMemory ──────────────────────
Object.defineProperty(navigator, 'deviceMemory', {
    get: () => 8,
    configurable: true,
});

// ── 8. Override navigator.connection ────────────────────────
// Simulasi koneksi yang realistis
if (navigator.connection) {
    Object.defineProperty(navigator.connection, 'rtt', {
        get: () => 50,
        configurable: true,
    });
    Object.defineProperty(navigator.connection, 'downlink', {
        get: () => 10,
        configurable: true,
    });
    Object.defineProperty(navigator.connection, 'effectiveType', {
        get: () => '4g',
        configurable: true,
    });
}

// ── 9. Override WebGL vendor & renderer ─────────────────────
// Cegah fingerprinting WebGL yang bisa deteksi headless
try {
    const getParameter = WebGLRenderingContext.prototype.getParameter;
    WebGLRenderingContext.prototype.getParameter = function(p) {
        // UNMASKED_VENDOR_WEBGL
        if (p === 37445) return 'Google Inc. (Intel)';
        // UNMASKED_RENDERER_WEBGL
        if (p === 37446) return 'ANGLE (Intel, Intel(R) UHD Graphics Direct3D11 vs_5_0 ps_5_0)';
        return getParameter.call(this, p);
    };
} catch (e) {}

// ── 10. Override screen dimensions ──────────────────────────
// Pastikan ukuran layar realistis
Object.defineProperty(screen, 'width', { get: () => 1920, configurable: true });
Object.defineProperty(screen, 'height', { get: () => 1080, configurable: true });
Object.defineProperty(screen, 'availWidth', { get: () => 1920, configurable: true });
Object.defineProperty(screen, 'availHeight', { get: () => 1040, configurable: true });

// ── 11. Override navigator.mediaDevices ─────────────────────
// Cegah deteksi getUserMedia yang tidak ada di headless
if (navigator.mediaDevices) {
    Object.defineProperty(navigator.mediaDevices, 'enumerateDevices', {
        value: () => Promise.resolve([
            { deviceId: 'default', kind: 'audioinput', label: 'Internal Microphone', groupId: 'default' },
            { deviceId: 'default', kind: 'audiooutput', label: 'Internal Speakers', groupId: 'default' },
            { deviceId: 'default', kind: 'videoinput', label: 'Internal Webcam', groupId: 'default' },
        ]),
        writable: false,
    });
}
`;
    return code;
}

function getPuppeteerLaunchOptions(log = null) {
    let headless = true;
    if (process.env.PUPPETEER_HEADLESS === 'false') {
        headless = false;
    } else if (process.env.PUPPETEER_HEADLESS === 'true') {
        headless = true;
    } else if (process.platform === 'win32') {
        // Windows: default headless=false (Chrome muncul) lebih stabil
        // Set PUPPETEER_HEADLESS=true di .env jika ingin headless
        headless = false;
    }

    return {
        headless,
        executablePath : resolveExecutablePath(log),
        args           : buildPuppeteerArgs(),
        defaultViewport: null,
        handleSIGINT   : false,
        handleSIGTERM  : false,
        handleSIGHUP   : false,
    };
}

function isBrowserLaunchError(err) {
    const msg = (err?.message || String(err)).toLowerCase();
    return (
        msg.includes('failed to launch')
        || msg.includes('icu_util')
        || msg.includes('icu data')
        || msg.includes('browser process')
        || msg.includes('executable')
    );
}

module.exports = {
    resolveExecutablePath,
    buildPuppeteerArgs,
    getPuppeteerLaunchOptions,
    getPuppeteerStealthEvals,
    isBrowserLaunchError,
};
