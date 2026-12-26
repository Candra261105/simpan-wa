'use strict';

const { createLogger, format, transports } = require('winston');
const DailyRotateFile = require('winston-daily-rotate-file');
const path = require('path');
const fs   = require('fs');

const LOG_DIR   = process.env.LOG_DIR || path.join(__dirname, '../../logs');
const LOG_LEVEL = process.env.LOG_LEVEL || 'info';

// Pastikan folder logs ada
if (!fs.existsSync(LOG_DIR)) {
    fs.mkdirSync(LOG_DIR, { recursive: true });
}

const { combine, timestamp, printf, colorize, errors } = format;
const redact = format(info => {
    for (const key of ['message', 'stack']) {
        if (typeof info[key] === 'string') {
            info[key] = info[key].replace(/\b(?:62|08)\d{7,14}\b/g, '[kontak]')
                .replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, '[email]');
        }
    }
    return info;
});

// Format console: berwarna + mudah dibaca
const consoleFormat = combine(
    redact(),
    colorize({ all: true }),
    timestamp({ format: 'HH:mm:ss' }),
    errors({ stack: true }),
    printf(({ level, message, timestamp: ts, session, stack }) => {
        const sess = session ? ` [${session}]` : '';
        return `${ts} ${level}${sess}: ${stack || message}`;
    })
);

// Format file: JSON structured untuk parsing
const fileFormat = combine(
    redact(),
    timestamp({ format: 'YYYY-MM-DD HH:mm:ss' }),
    errors({ stack: true }),
    format.json()
);

const logger = createLogger({
    level: LOG_LEVEL,
    defaultMeta: { service: 'simpan-wa-sidecar' },
    transports: [
        // Console output
        new transports.Console({
            format: consoleFormat,
        }),

        // File: semua log berputar harian
        new DailyRotateFile({
            filename       : path.join(LOG_DIR, 'app-%DATE%.log'),
            datePattern    : 'YYYY-MM-DD',
            zippedArchive  : true,
            maxSize        : '20m',
            maxFiles       : '14d',
            format         : fileFormat,
        }),

        // File: error saja
        new DailyRotateFile({
            filename       : path.join(LOG_DIR, 'error-%DATE%.log'),
            datePattern    : 'YYYY-MM-DD',
            zippedArchive  : true,
            maxSize        : '10m',
            maxFiles       : '30d',
            level          : 'error',
            format         : fileFormat,
        }),
    ],
});

// Helper: log dengan session context
logger.session = function (sessionKey) {
    return logger.child({ session: sessionKey });
};

module.exports = logger;
