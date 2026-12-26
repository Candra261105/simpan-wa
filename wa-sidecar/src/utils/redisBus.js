'use strict';

/**
 * C1 — Redis pub/sub bridge (opsional, aktif bila SIDECAR_REDIS_ENABLED=true).
 * Sidecar berlangganan channel perintah dari Laravel dan mempublikasikan event status.
 */
const logger = require('./logger');

let publisher = null;
let subscriber = null;
let started = false;

function isEnabled() {
    return String(process.env.SIDECAR_REDIS_ENABLED || '').toLowerCase() === 'true';
}

function clientOptions() {
    return {
        url: process.env.REDIS_URL || undefined,
        socket: {
            host: process.env.REDIS_HOST || '127.0.0.1',
            port: parseInt(process.env.REDIS_PORT || '6379', 10),
        },
        password: process.env.REDIS_PASSWORD || undefined,
        database: parseInt(process.env.REDIS_DB || '0', 10),
    };
}

async function startRedisBus(handlers = {}) {
    if (!isEnabled() || started) return false;
    started = true;

    try {
        // Dependency opsional — hanya di-require bila Redis diaktifkan.
        const { createClient } = require('redis');

        publisher = createClient(clientOptions());
        subscriber = publisher.duplicate();

        publisher.on('error', (err) => logger.warn(`Redis publisher error: ${err.message}`));
        subscriber.on('error', (err) => logger.warn(`Redis subscriber error: ${err.message}`));

        await publisher.connect();
        await subscriber.connect();

        const commandChannel = process.env.SIDECAR_REDIS_COMMAND_CHANNEL || 'simpan-wa:commands';

        await subscriber.subscribe(commandChannel, async (raw) => {
            let payload;
            try {
                payload = JSON.parse(raw);
            } catch {
                return;
            }

            const { action, session_key: sessionKey } = payload || {};
            if (!action || !sessionKey) return;

            try {
                if (action === 'typing' && handlers.onTyping) {
                    await handlers.onTyping(sessionKey, payload.to);
                } else if (action === 'send' && handlers.onSend) {
                    await handlers.onSend(sessionKey, payload);
                } else if (action === 'connect' && handlers.onConnect) {
                    await handlers.onConnect(sessionKey);
                }
            } catch (err) {
                logger.warn(`Redis command '${action}' gagal [${sessionKey}]: ${err.message}`);
            }
        });

        logger.info(`✅ Redis pub/sub aktif — command channel: ${commandChannel}`);
        return true;
    } catch (err) {
        logger.warn(`⚠️ Redis pub/sub tidak aktif: ${err.message}`);
        started = false;
        return false;
    }
}

async function publishEvent(event, payload = {}) {
    if (!isEnabled() || !publisher || !publisher.isOpen) return false;

    try {
        const channel = process.env.SIDECAR_REDIS_EVENT_CHANNEL || 'simpan-wa:events';
        await publisher.publish(channel, JSON.stringify({ event, ...payload }));
        return true;
    } catch (err) {
        logger.warn(`Redis publish event '${event}' gagal: ${err.message}`);
        return false;
    }
}

async function stopRedisBus() {
    try {
        if (subscriber && subscriber.isOpen) await subscriber.quit();
        if (publisher && publisher.isOpen) await publisher.quit();
    } catch {
        // ignore
    }
    publisher = null;
    subscriber = null;
    started = false;
}

module.exports = { isEnabled, startRedisBus, publishEvent, stopRedisBus };
