const { execSync, spawn } = require('child_process');
const path = require('path');
const fs = require('fs');

const phpBin = process.env.PHP_PATH || 'C:\\laragon\\bin\\php\\php-8.4.23-Win32-vs17-x64\\php.exe';
const artisan = path.join(__dirname, 'artisan');
const logDir = path.join(__dirname, 'storage', 'logs');
const schedulerPidFile = path.join(logDir, 'scheduler.pid');

if (!fs.existsSync(logDir)) {
    fs.mkdirSync(logDir, { recursive: true });
}

console.log(`[Scheduler] Starting Laravel scheduler using: ${phpBin}`);
console.log(`[Scheduler] Artisan path: ${artisan}`);

function runSchedule() {
    try {
        execSync(`"${phpBin}" "${artisan}" schedule:run`, {
            cwd: __dirname,
            timeout: 60000,
            stdio: 'pipe'
        });
        console.log(`[Scheduler] Ran at ${new Date().toISOString()}`);
    } catch (err) {
        console.error(`[Scheduler] Error: ${err.message}`);
    }
}

runSchedule();
setInterval(runSchedule, 60000);

process.on('SIGTERM', () => {
    console.log('[Scheduler] Received SIGTERM, shutting down...');
    process.exit(0);
});

process.on('SIGINT', () => {
    console.log('[Scheduler] Received SIGINT, shutting down...');
    process.exit(0);
});

console.log('[Scheduler] Running every 60 seconds...');
