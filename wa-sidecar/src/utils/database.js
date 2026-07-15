'use strict';

const mysql  = require('mysql2/promise');
const logger = require('./logger');

let pool = null;

function createPool() {
    pool = mysql.createPool({
        host              : process.env.DB_HOST     || '127.0.0.1',
        port              : parseInt(process.env.DB_PORT || '3306'),
        database          : process.env.DB_NAME     || 'cortex_pst',
        user              : process.env.DB_USER     || 'root',
        password          : process.env.DB_PASSWORD || '',
        waitForConnections: true,
        connectionLimit   : 10,
        queueLimit        : 0,
        charset           : 'utf8mb4',
        timezone          : '+07:00',
        enableKeepAlive   : true,
        keepAliveInitialDelay: 10000,
        connectTimeout    : 20000,
    });

    pool.on('connection', (conn) => {
        logger.debug(`MySQL: new connection acquired (threadId: ${conn.threadId})`);
    });

    logger.info('MySQL connection pool dibuat');
    return pool;
}

function getPool() {
    if (!pool) createPool();
    return pool;
}

async function closePool() {
    if (pool) {
        try {
            await pool.end();
            pool = null;
            logger.info('MySQL pool ditutup');
        } catch (err) {
            logger.warn(`closePool error: ${err.message}`);
        }
    }
}

async function testConnection() {
    try {
        const conn = await getPool().getConnection();
        await conn.ping();
        conn.release();
        logger.info('✅ Koneksi MySQL berhasil');
        return true;
    } catch (err) {
        logger.error('❌ Koneksi MySQL gagal: ' + err.message);
        logger.error('   Pastikan MySQL berjalan dan konfigurasi DB_* di .env sudah benar');
        return false;
    }
}

async function query(sql, params = []) {
    try {
        const [rows] = await getPool().execute(sql, params);
        return rows;
    } catch (err) {
        logger.error(`Query error: ${err.message}`, { sql: sql.substring(0, 100), params });
        throw err;
    }
}

/**
 * Update status session WA di database Laravel.
 * Dicari berdasarkan session_key (tidak perlu user_id).
 */
async function updateSessionStatus(sessionKey, connected, extra = {}) {
    try {
        const fields = ['connected = ?'];
        const vals   = [connected ? 1 : 0];

        if (extra.wa_number !== undefined) { fields.push('wa_number = ?'); vals.push(extra.wa_number); }
        if (extra.wa_name   !== undefined) { fields.push('wa_name = ?');   vals.push(extra.wa_name);   }
        if (extra.qr_code   !== undefined) { fields.push('qr_code = ?');   vals.push(extra.qr_code);   }

        fields.push(connected ? 'connected_at = NOW()' : 'connected_at = NULL');
        fields.push('updated_at = NOW()');
        vals.push(sessionKey);

        const result = await query(
            `UPDATE whatsapp_sessions SET ${fields.join(', ')} WHERE session_key = ?`,
            vals
        );

        logger.debug(`updateSessionStatus [${sessionKey}]: connected=${connected}, affected=${result.affectedRows}`);
    } catch (err) {
        logger.error(`updateSessionStatus error: ${err.message}`, { sessionKey });
    }
}

/**
 * Ambil semua session aktif untuk di-restore saat startup.
 *
 * PERUBAHAN: tidak lagi JOIN ke users via user_id.
 * Session sekarang milik wilayah — cukup ambil dari whatsapp_sessions langsung.
 */
async function getActiveSessions() {
    return query(
        `SELECT session_key, connected, wa_number, wilayah
         FROM whatsapp_sessions
         ORDER BY updated_at DESC`
    );
}

/**
 * Ambil informasi satu session berdasarkan session_key.
 */
async function getSessionByKey(sessionKey) {
    const rows = await query(
        `SELECT session_key, connected, wa_number, wa_name, wilayah
         FROM whatsapp_sessions
         WHERE session_key = ?
         LIMIT 1`,
        [sessionKey]
    );
    return rows[0] || null;
}

module.exports = {
    getPool,
    closePool,
    testConnection,
    query,
    updateSessionStatus,
    getActiveSessions,
    getSessionByKey,
};
