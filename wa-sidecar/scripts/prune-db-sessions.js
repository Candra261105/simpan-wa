'use strict';

/**
 * Bersihkan baris whatsapp_sessions di DB yang tidak punya folder session lokal.
 * Jalankan: npm run prune:sessions
 */

require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });

const fs   = require('fs');
const path = require('path');
const db   = require('../src/utils/database');

const SESSION_DIR = process.env.SESSION_DIR || path.join(__dirname, '..', 'sessions');

async function main() {
    db.getPool();
    const rows = await db.getActiveSessions();
    let pruned = 0;

    for (const row of rows) {
        const sessionPath = path.join(SESSION_DIR, `session-${row.session_key}`);
        if (!fs.existsSync(sessionPath)) {
            await db.updateSessionStatus(row.session_key, false, {
                wa_number: null,
                wa_name  : null,
                qr_code  : null,
            });
            console.log(`🗑️  Dinonaktifkan (tanpa folder): ${row.session_key}`);
            pruned++;
        }
    }

    console.log(`\n✅ Selesai. ${pruned} session yatim diperbarui dari ${rows.length} baris.`);
    process.exit(0);
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
