'use strict';

// In-memory cache untuk prevent duplicate webhook dalam 5 menit
const recentMessages = new Map();
const CACHE_DURATION_MS = 5 * 60 * 1000; // 5 menit

/**
 * Check apakah message sudah pernah dikirim
 * @param {string} sessionKey 
 * @param {string} contactNumber 
 * @param {string} messageId 
 * @param {string} messageBody 
 * @returns {boolean} true jika duplicate
 */
function isDuplicate(sessionKey, contactNumber, messageId, messageBody) {
    // Generate multiple keys untuk multi-layer deduplication
    const keyById = `${sessionKey}:${contactNumber}:${messageId}`;
    const keyByContent = `${sessionKey}:${contactNumber}:${messageBody}`;
    
    // Layer 1: Check by message ID (paling akurat)
    if (messageId && recentMessages.has(keyById)) {
        return true; // Duplicate by ID!
    }
    
    // Layer 2: Check by content (backup jika messageId sama tapi konten beda - rare case)
    // Window lebih pendek untuk content-based check (30 detik)
    if (messageBody) {
        const contentEntry = recentMessages.get(keyByContent);
        if (contentEntry && (Date.now() - contentEntry.timestamp) < 10000) {
            return true; // Duplicate by content!
        }
    }
    
    // Tambahkan ke cache dengan timestamp
    const now = Date.now();
    
    if (messageId) {
        recentMessages.set(keyById, {
            timestamp: now,
            body: messageBody,
        });
    }
    
    if (messageBody) {
        recentMessages.set(keyByContent, {
            timestamp: now,
            messageId: messageId,
        });
    }
    
    // Cleanup cache yang sudah expired (lebih dari 5 menit)
    cleanupExpired();
    
    return false;
}

function cleanupExpired() {
    const now = Date.now();
    for (const [key, value] of recentMessages.entries()) {
        if (now - value.timestamp > CACHE_DURATION_MS) {
            recentMessages.delete(key);
        }
    }
}

// Auto cleanup setiap 2 menit
setInterval(cleanupExpired, 2 * 60 * 1000).unref();

module.exports = {
    isDuplicate,
};
