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

// Format console: berwarna + mudah dibaca
const consoleFormat = combine(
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
    timestamp({ format: 'YYYY-MM-DD HH:mm:ss' }),
    errors({ stack: true }),
    format.json()
);

const logger = createLogger({
    level: LOG_LEVEL,
    defaultMeta: { service: 'cortex-wa-sidecar' },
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
