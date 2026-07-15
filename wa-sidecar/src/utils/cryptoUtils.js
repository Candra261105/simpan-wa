'use strict';

const crypto = require('crypto');

const ALGORITHM = 'aes-256-gcm';
const IV_LENGTH = 16;
const TAG_LENGTH = 16;

function getEncryptionKey() {
    const key = process.env.ENCRYPTION_KEY || process.env.WA_SECRET || 'cortex_default_encryption_key_32bit!';
    return crypto.createHash('sha256').update(key).digest();
}

function encrypt(text) {
    if (!text) return null;
    try {
        const iv = crypto.randomBytes(IV_LENGTH);
        const cipher = crypto.createCipheriv(ALGORITHM, getEncryptionKey(), iv);
        let encrypted = cipher.update(text, 'utf8', 'hex');
        encrypted += cipher.final('hex');
        const tag = cipher.getAuthTag().toString('hex');
        return JSON.stringify({
            iv: iv.toString('hex'),
            tag: tag,
            data: encrypted
        });
    } catch (err) {
        return null;
    }
}

function decrypt(encryptedData) {
    if (!encryptedData) return null;
    try {
        const parsed = typeof encryptedData === 'string' ? JSON.parse(encryptedData) : encryptedData;
        const iv = Buffer.from(parsed.iv, 'hex');
        const tag = Buffer.from(parsed.tag, 'hex');
        const decipher = crypto.createDecipheriv(ALGORITHM, getEncryptionKey(), iv);
        decipher.setAuthTag(tag);
        let decrypted = decipher.update(parsed.data, 'hex', 'utf8');
        decrypted += decipher.final('utf8');
        return decrypted;
    } catch (err) {
        return null;
    }
}

module.exports = { encrypt, decrypt };
