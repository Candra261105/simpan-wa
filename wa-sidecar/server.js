'use strict';

// ── Load environment variables ─────────────────────────────────
require('dotenv').config({ path: require('path').join(__dirname, '.env') });

const express      = require('express');
const cors         = require('cors');
const helmet       = require('helmet');
const morgan       = require('morgan');
const rateLimit    = require('express-rate-limit');
const path         = require('path');

const logger       = require('./src/utils/logger');
const db           = require('./src/utils/database');
const sm           = require('./src/sessions/sessionManager');
const sessionRoute = require('./src/routes/session');
const messageRoute = require('./src/routes/message');
const healthRoute  = require('./src/routes/health');
const { requireSecret, errorHandler } = require('./src/middleware/auth');
const redisBus = require('./src/utils/redisBus');



// ──────────────────────────────────────────────────────────────────────────────
// Konfigurasi
// ──────────────────────────────────────────────────────────────────────────────
const PORT     = parseInt(process.env.PORT || '3001');
const NODE_ENV = process.env.NODE_ENV || 'development';

logger.info(`🚀 Memulai SIMPAN WA Sidecar — NODE_ENV: ${NODE_ENV}`);

// ──────────────────────────────────────────────────────────────────────────────
// Express App
// ──────────────────────────────────────────────────────────────────────────────
const app = express();

// ── Security headers ───────────────────────────────────────────
app.use(helmet({
    contentSecurityPolicy    : false,
    crossOriginEmbedderPolicy: false,
}));

// ── CORS ───────────────────────────────────────────────────────
const allowedOrigins = [
    process.env.LARAVEL_APP_URL,
    ...(process.env.CORS_ALLOWED_ORIGINS || '').split(','),
    'http://localhost',
    'http://127.0.0.1',
].map((o) => (o || '').trim()).filter(Boolean);

app.use(cors({
    origin: function (origin, callback) {
        if (!origin) return callback(null, true);
        if (allowedOrigins.includes(origin)) {
            return callback(null, true);
        }
        logger.warn(`CORS blocked: ${origin}`);
        callback(new Error(`CORS: Origin tidak diizinkan: ${origin}`));
    },
    methods      : ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
    allowedHeaders: ['Content-Type', 'Accept', 'X-WA-Secret'],
}));

// ── Rate limiting ──────────────────────────────────────────────
const limiter = rateLimit({
    windowMs: parseInt(process.env.RATE_LIMIT_WINDOW_MS || '60000'),
    max     : parseInt(process.env.RATE_LIMIT_MAX       || '100'),
    standardHeaders: true,
    legacyHeaders  : false,
    skip   : (req) => req.path === '/health' || req.path.startsWith('/health/'),
    handler: (req, res) => {
        logger.warn(`Rate limit exceeded: ${req.ip} — ${req.method} ${req.path}`);
        res.status(429).json({ success: false, error: 'Too many requests — coba lagi nanti' });
    },
});

app.use(limiter);

// ── Request logging ────────────────────────────────────────────
const morganFormat = NODE_ENV === 'production'
    ? 'combined'
    : ':method :url :status :response-time ms';

app.use(morgan(morganFormat, {
    stream: { write: (msg) => logger.info(msg.trim()) },
    skip  : (req) => req.path === '/health' || req.path.startsWith('/health/'),
}));

// ── Body parsers ───────────────────────────────────────────────
app.use(express.json({ limit: '50mb' }));
app.use(express.urlencoded({ extended: true, limit: '50mb' }));

// ──────────────────────────────────────────────────────────────────────────────
// Routes
// ──────────────────────────────────────────────────────────────────────────────

// Health check — tanpa auth, untuk monitoring/uptime check
app.use('/health', healthRoute);

// Session management (connect, disconnect, logout, status)
// Semua harus menyertakan X-WA-Secret header
app.use('/session', requireSecret, sessionRoute);

// Message routes (send, send-media, send-audio)
// Digabung ke /session/:key/send, /session/:key/send-media, dll
app.use('/session', requireSecret, messageRoute);

// ── 404 handler ────────────────────────────────────────────────
app.use((req, res) => {
    res.status(404).json({
        success: false,
        error  : `Endpoint tidak ditemukan: ${req.method} ${req.path}`,
        hint   : 'Endpoint tersedia: GET /health, POST /session/:key/connect, POST /session/:key/send, dll.',
    });
});

// ── Error handler global ───────────────────────────────────────
app.use(errorHandler);

// ──────────────────────────────────────────────────────────────────────────────
// Startup
// ──────────────────────────────────────────────────────────────────────────────
async function start() {
    logger.info('📡 Mengecek koneksi database MySQL...');
    const dbOk = await db.testConnection();




    if (!dbOk) {
        logger.warn('⚠️  Database tidak terhubung — server tetap berjalan tapi fitur DB terbatas');
        logger.warn('   Periksa konfigurasi DB_* di file wa-sidecar/.env');
    }

    const server = app.listen(PORT, process.env.HOST || '127.0.0.1', () => {
        logger.info(`✅ WA Sidecar berjalan di http://127.0.0.1:${PORT}`);
        logger.info(`   Env     : ${NODE_ENV}`);
        logger.info(`   DB      : ${dbOk ? '✅ Terhubung' : '❌ Tidak terhubung'}`);
        logger.info(`   Webhook : ${process.env.LARAVEL_WEBHOOK_URL || 'http://localhost/api/wa/incoming'}`);
        logger.info(`   Node.js : ${process.version}`);
        logger.info('─────────────────────────────────────────────────────');
        logger.info('📋 Endpoint tersedia:');
        logger.info('   GET  /health');
        logger.info('   GET  /session/:key/status');
        logger.info('   POST /session/:key/connect');
        logger.info('   POST /session/:key/disconnect');
        logger.info('   POST /session/:key/logout');
        logger.info('   POST /session/:key/send');
        logger.info('   POST /session/:key/send-media');
        logger.info('   POST /session/:key/send-audio');
        logger.info('─────────────────────────────────────────────────────');

        if (dbOk) {
            logger.info('⏳ Akan memulihkan session WA dalam 5 detik...');
            setTimeout(() => sm.restoreSessionsFromDB(), 5000);
        }

        // C1 — Redis pub/sub (opsional)
        redisBus.startRedisBus({
            onTyping: (sessionKey, to) => sm.sendTyping(sessionKey, to),
            onSend: (sessionKey, payload) => sm.sendMessage(sessionKey, payload.to, payload.message, payload.quoted_message_id || null),
            onConnect: (sessionKey) => sm.getOrCreate(sessionKey),
        }).catch(() => {});
    });

    server.on('error', (err) => {
        if (err.code === 'EADDRINUSE') {
            logger.error(`❌ Port ${PORT} sudah dipakai — instance sidecar lain masih berjalan.`);
            logger.error(`   Jalankan: cd wa-sidecar && npm run stop`);
            logger.error(`   Lalu: npm start`);
            process.exit(1);
        }
        logger.error(`❌ Gagal bind port: ${err.message}`);
        process.exit(1);
    });

    server.timeout = 60000;

    // ── Graceful shutdown ────────────────────────────────────────
    async function shutdown(signal) {
        logger.info(`\n🛑 Menerima ${signal} — graceful shutdown...`);

        server.close(async () => {
            await sm.shutdownAll();
            await redisBus.stopRedisBus();
            await db.closePool();
            logger.info('✅ Server berhenti dengan bersih');
            process.exit(0);
        });

        // Force exit setelah 15 detik jika shutdown terlambat
        setTimeout(() => {
            logger.error('❌ Force exit setelah 15 detik (shutdown timeout)');
            process.exit(1);
        }, 15000);
    }

    process.on('SIGTERM', () => shutdown('SIGTERM'));
    process.on('SIGINT',  () => shutdown('SIGINT'));

    // Jaga server tetap hidup dari uncaught error
    process.on('uncaughtException', (err) => {
        logger.error(`❌ Uncaught Exception: ${err.message}`, { stack: err.stack });
    });

    process.on('unhandledRejection', (reason) => {
        logger.error(`❌ Unhandled Rejection: ${reason instanceof Error ? reason.message : reason}`);
    });

    return server;
}

start().catch((err) => {
    logger.error(`❌ Gagal start server: ${err.message}`);
    process.exit(1);
});

module.exports = app;
