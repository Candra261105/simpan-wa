'use strict';

const fs = require('fs');
const path = require('path');

/**
 * Safe remove untuk Windows - retry jika EBUSY
 * @param {string} targetPath 
 * @param {number} maxRetries 
 */
function safeRmSync(targetPath, maxRetries = 5) {
    for (let i = 0; i < maxRetries; i++) {
        try {
            if (fs.existsSync(targetPath)) {
                // Coba hapus lockfile dulu jika ada
                const lockfilePath = path.join(targetPath, 'lockfile');
                if (fs.existsSync(lockfilePath)) {
                    try {
                        fs.unlinkSync(lockfilePath);
                    } catch (err) {
                        // Ignore lockfile error
                    }
                }
                
                // Hapus folder session
                fs.rmSync(targetPath, { 
                    recursive: true, 
                    force: true,
                    maxRetries: 3,
                    retryDelay: 1000,
                });
            }
            return; // Berhasil
        } catch (err) {
            if (err.code === 'EBUSY' || err.code === 'EPERM') {
                if (i < maxRetries - 1) {
                    // Tunggu sebentar lalu retry
                    const delay = (i + 1) * 500; // 500ms, 1s, 1.5s, dst
                    sleepSync(delay);
                    continue;
                }
            }
            // Error lain atau retry habis
            throw err;
        }
    }
}

/**
 * Force close semua handle ke folder (Windows only)
 * @param {string} folderPath 
 */
function forceCloseHandles(folderPath) {
    if (process.platform === 'win32') {
        try {
            const { execSync } = require('child_process');
            // Gunakan handle.exe dari Sysinternals (jika tersedia)
            // Atau skip jika tidak ada
            execSync(`handle.exe "${folderPath}" /accepteula`, { 
                stdio: 'ignore',
                timeout: 5000,
            });
        } catch (err) {
            // Ignore - handle.exe mungkin tidak terinstall
        }
    }
}

/**
 * Synchronous sleep
 */
function sleepSync(ms) {
    const start = Date.now();
    while (Date.now() - start < ms) {
        // Busy wait
    }
}

module.exports = {
    safeRmSync,
    forceCloseHandles,
};
