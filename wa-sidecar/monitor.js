#!/usr/bin/env node
/**
 * WhatsApp Sidecar Health Monitor
 * 
 * Usage:
 *   node monitor.js
 *   
 * Or with PM2:
 *   pm2 start monitor.js --name wa-monitor
 */

const axios = require('axios');
const fs = require('fs');
const path = require('path');

const HEALTH_URL = process.env.HEALTH_URL || 'http://localhost:3001/health';
const CHECK_INTERVAL = parseInt(process.env.CHECK_INTERVAL_MS || '60000'); // 1 menit
const ALERT_THRESHOLD = 3; // Alert setelah 3x gagal berturut-turut

let consecutiveFailures = 0;
let lastSuccessTime = null;
let totalChecks = 0;
let totalFailures = 0;

function log(level, message, data = {}) {
    const timestamp = new Date().toISOString();
    const logEntry = {
        timestamp,
        level,
        message,
        ...data
    };
    
    console.log(`[${timestamp}] [${level}] ${message}`, data.error ? `\n  Error: ${data.error}` : '');
    
    // Append to log file
    const logFile = path.join(__dirname, 'logs', 'monitor.log');
    fs.appendFileSync(logFile, JSON.stringify(logEntry) + '\n');
}

async function checkHealth() {
    totalChecks++;
    
    try {
        const response = await axios.get(HEALTH_URL, { timeout: 5000 });
        
        if (response.data.status === 'ok') {
            consecutiveFailures = 0;
            lastSuccessTime = new Date();
            
            log('INFO', '✓ Service healthy', {
                uptime: response.data.uptime,
                database: response.data.database,
                totalChecks,
                totalFailures,
                successRate: ((totalChecks - totalFailures) / totalChecks * 100).toFixed(2) + '%'
            });
        } else {
            consecutiveFailures++;
            totalFailures++;
            
            log('WARN', '⚠️ Service degraded', {
                status: response.data.status,
                consecutiveFailures
            });
            
            if (consecutiveFailures >= ALERT_THRESHOLD) {
                await sendAlert('Service degraded', response.data);
            }
        }
    } catch (error) {
        consecutiveFailures++;
        totalFailures++;
        
        log('ERROR', '❌ Service down or unreachable', {
            error: error.message,
            consecutiveFailures,
            lastSuccess: lastSuccessTime ? lastSuccessTime.toISOString() : 'never'
        });
        
        if (consecutiveFailures >= ALERT_THRESHOLD) {
            await sendAlert('Service is down!', { error: error.message });
        }
    }
}

async function sendAlert(title, data) {
    log('ALERT', `🚨 ALERT: ${title}`, data);
    
    // TODO: Implement alerting
    // Options:
    // 1. Email
    // 2. Telegram bot
    // 3. Slack webhook
    // 4. SMS
    // 5. Windows notification
    
    // Example: Windows notification
    if (process.platform === 'win32') {
        try {
            const { exec } = require('child_process');
            exec(`msg * "WhatsApp Sidecar Alert: ${title}"`);
        } catch (e) {
            // Ignore
        }
    }
}

function printStats() {
    const uptime = lastSuccessTime 
        ? Math.floor((new Date() - lastSuccessTime) / 1000) 
        : 'N/A';
    
    console.log('\n═══════════════════════════════════════════════════════');
    console.log('          WhatsApp Sidecar Monitor Stats              ');
    console.log('═══════════════════════════════════════════════════════');
    console.log(`Total Checks:        ${totalChecks}`);
    console.log(`Total Failures:      ${totalFailures}`);
    console.log(`Success Rate:        ${((totalChecks - totalFailures) / totalChecks * 100).toFixed(2)}%`);
    console.log(`Consecutive Fails:   ${consecutiveFailures}`);
    console.log(`Last Success:        ${lastSuccessTime ? lastSuccessTime.toISOString() : 'Never'}`);
    console.log(`Service Uptime:      ${uptime !== 'N/A' ? uptime + 's ago' : uptime}`);
    console.log('═══════════════════════════════════════════════════════\n');
}

// Graceful shutdown
process.on('SIGINT', () => {
    console.log('\n\nShutting down monitor...\n');
    printStats();
    process.exit(0);
});

process.on('SIGTERM', () => {
    printStats();
    process.exit(0);
});

// Print stats every 10 minutes
setInterval(printStats, 600000);

// Start monitoring
console.log('╔═══════════════════════════════════════════════════════╗');
console.log('║      WhatsApp Sidecar Health Monitor Started        ║');
console.log('╚═══════════════════════════════════════════════════════╝');
console.log(`\nMonitoring: ${HEALTH_URL}`);
console.log(`Check interval: ${CHECK_INTERVAL / 1000}s`);
console.log(`Alert threshold: ${ALERT_THRESHOLD} consecutive failures\n`);

// Initial check
checkHealth();

// Schedule periodic checks
setInterval(checkHealth, CHECK_INTERVAL);
