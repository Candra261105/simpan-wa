'use strict';

const express = require('express');
const router  = express.Router();
const sm      = require('../sessions/sessionManager');
const db      = require('../utils/database');
const os      = require('os');

// GET /health — tidak butuh auth, untuk monitoring
router.get('/', async (req, res) => {
    const sessions = sm.getAllSessions();
    let dbOk = false;

    try {
        dbOk = await db.testConnection();
    } catch (e) {
        dbOk = false;
    }

    const sessionSummary = [];
    for (const [key, data] of sessions.entries()) {
        sessionSummary.push({
            session_key: key,
            status     : data.status,
            connected  : data.status === 'ready',
            phone      : data.phone,
        });
    }

    res.json({
        status    : 'ok',
        timestamp : new Date().toISOString(),
        uptime_s  : Math.round(process.uptime()),
        memory_mb : Math.round(process.memoryUsage().heapUsed / 1024 / 1024),
        node_v    : process.version,
        platform  : process.platform,
        cpus      : os.cpus().length,
        database  : dbOk ? 'connected' : 'error',
        sessions  : {
            total    : sessions.size,
            connected: sessionSummary.filter(s => s.connected).length,
            list     : sessionSummary,
        },
    });
});

// GET /health/sessions — daftar semua session aktif
router.get('/sessions', (req, res) => {
    const sessions = sm.getAllSessions();
    const list = [];
    for (const [key, data] of sessions.entries()) {
        list.push({
            session_key: key,
            status     : data.status,
            connected  : data.status === 'ready',
            phone      : data.phone,
            name       : data.name,
            reconnects : data.reconnectAttempts,
        });
    }
    res.json({ total: list.length, sessions: list });
});

module.exports = router;
