'use strict';

/**
 * Hentikan proses yang memakai port WA Sidecar (default 3001).
 * Jalankan: npm run stop
 */

const { execSync } = require('child_process');

const port = process.env.PORT || '3001';

function killOnWindows() {
    const out = execSync(`netstat -ano | findstr ":${port}" | findstr LISTENING`, { encoding: 'utf8' });
    const lines = out.trim().split(/\r?\n/).filter(Boolean);
    const pids = new Set();

    for (const line of lines) {
        const parts = line.trim().split(/\s+/);
        const pid = parts[parts.length - 1];
        if (pid && pid !== '0') pids.add(pid);
    }

    if (!pids.size) {
        console.log(`✅ Port ${port} tidak dipakai — tidak ada yang dihentikan.`);
        return;
    }

    for (const pid of pids) {
        try {
            execSync(`taskkill /PID ${pid} /F`, { stdio: 'inherit' });
            console.log(`✅ Proses ${pid} dihentikan (port ${port}).`);
        } catch (e) {
            console.warn(`⚠️  Gagal menghentikan PID ${pid}:`, e.message);
        }
    }
}

try {
    if (process.platform === 'win32') {
        killOnWindows();
    } else {
        execSync(`lsof -ti:${port} | xargs kill -9`, { stdio: 'inherit', shell: true });
        console.log(`✅ Port ${port} dibebaskan.`);
    }
} catch (e) {
    if (String(e.message || e).includes('findstr')) {
        console.log(`✅ Port ${port} tidak dipakai.`);
    } else {
        console.error('Gagal:', e.message);
        process.exit(1);
    }
}
