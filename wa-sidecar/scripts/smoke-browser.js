'use strict';

// Smoke test in CI: initialise Chromium, without navigating to WhatsApp.
(async () => {
    const puppeteer = await import('puppeteer');
    const browser = await puppeteer.default.launch({
        executablePath: process.env.PUPPETEER_EXECUTABLE_PATH || '/usr/bin/chromium',
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
    });
    try {
        const page = await browser.newPage();
        await page.setContent('<html lang="id"><body>SIMPAN WA</body></html>');
        if (await page.$eval('body', el => el.textContent) !== 'SIMPAN WA') {
            throw new Error('Chromium rendering failed');
        }
        console.log('Chromium smoke test passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
