const { Controller, Response } = require("pepesan");
const axios = require("axios");

const userMenuState = new Map();
const menuCache = new Map();

function cacheTtl() {
    return parseInt(process.env.BOT_MENU_CACHE_TTL_MS || "10000", 10);
}

async function cachedQuery(key, sql, params = []) {
    const ttl = cacheTtl();
    const now = Date.now();
    const cached = menuCache.get(key);

    if (ttl > 0 && cached && (now - cached.at) < ttl) {
        return cached.rows;
    }

    if (!global.db || typeof global.db.query !== 'function') {
        console.error("Database not initialized!");
        return [];
    }

    try {
        const rows = await global.db.query(sql, params);
        menuCache.set(key, { at: now, rows });
        return rows;
    } catch (err) {
        console.error(`Database Query Error (${key}):`, err.message);
        return [];
    }
}

function normalizeText(text) {
    return String(text || "").trim().toLowerCase();
}

module.exports = class MenuController extends Controller {

    async mainMenu(request) {
        try {
            const rows = await cachedQuery(
                "root_menus",
                "SELECT * FROM bot_menus WHERE parent_id IS NULL AND is_active = 1 ORDER BY sort_order ASC"
            );

            const jid = request?.jid || "anonymous";
            userMenuState.set(jid, { parentId: null, updatedAt: Date.now() });

            if (rows.length === 0) {
                return Response.text.fromString("Maaf, saat ini belum ada menu yang tersedia.");
            }

            const menuArray = rows.map((m, idx) => `${idx + 1}. ${m.title}`);
            const responseText = "Halo! Selamat datang di Bot WhatsApp BPS Provinsi Kepulauan Bangka Belitung. Silakan pilih menu berikut:";
            
            this.logToLaravelAsync(request, request.text, responseText, 'menu_main', 1.0);
            return Response.menu.fromArrayOfString(menuArray, responseText);
        } catch (err) {
            console.error("Error fetching main menu:", err);
            return Response.text.fromString("Maaf, terjadi kesalahan saat mengambil menu.");
        }
    }

    async handleDynamicMenu(request) {
        const rawText = request.text ? String(request.text) : "";
        const text = normalizeText(rawText);
        const jid = request.jid || "anonymous";

        if (!text) return null;

        if (["00", "0", "menu", "halo", "pilihan"].includes(text)) {
            return this.mainMenu(request);
        }

        // 1. Cek Keyword/Trigger langsung
        const triggerRows = await cachedQuery(
            `trigger:${text}`,
            "SELECT * FROM bot_menus WHERE LOWER(trigger_key) = ? AND is_active = 1 LIMIT 1",
            [text]
        );

        if (triggerRows.length > 0) {
            return this.executeMenuAction(triggerRows[0], request);
        }

        // 2. Pilihan angka
        if (/^\d+$/.test(text)) {
            const index = parseInt(text, 10) - 1;
            const state = userMenuState.get(jid) || { parentId: null };
            const parentId = state.parentId;

            const menus = await cachedQuery(
                parentId ? `children:${parentId}` : "root_menus",
                parentId 
                    ? "SELECT * FROM bot_menus WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC"
                    : "SELECT * FROM bot_menus WHERE parent_id IS NULL AND is_active = 1 ORDER BY sort_order ASC",
                parentId ? [parentId] : []
            );

            if (menus[index]) {
                return this.executeMenuAction(menus[index], request);
            }

            // Jika input angka tapi tidak ada di menu, biarkan AI yang menangani (return null)
            return null;
        }

        return null;
    }

    async executeMenuAction(menu, request) {
        const jid = request?.jid || "anonymous";
        let response = null;

        if (menu.reply_type === "text") {
            userMenuState.set(jid, { parentId: menu.parent_id, updatedAt: Date.now() });
            response = Response.text.fromString(menu.reply_content || "—");
        } else if (menu.reply_type === "menu") {
            const children = await cachedQuery(
                `children:${menu.id}`,
                "SELECT * FROM bot_menus WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order ASC",
                [menu.id]
            );

            if (children.length === 0) {
                userMenuState.set(jid, { parentId: menu.parent_id, updatedAt: Date.now() });
                response = Response.text.fromString(menu.reply_content || "Menu ini belum memiliki submenu.");
            } else {
                userMenuState.set(jid, { parentId: menu.id, updatedAt: Date.now() });
                const menuArray = children.map((c, idx) => `${idx + 1}. ${c.title}`);
                menuArray.push("00. Kembali ke Menu Utama");
                response = Response.menu.fromArrayOfString(menuArray, `Menu: ${menu.title}\nSilakan pilih:`);
            }
        } else if (menu.reply_type === "action") {
            userMenuState.set(jid, { parentId: menu.parent_id, updatedAt: Date.now() });
            response = this.handleSpecialAction(menu);
        }

        if (response) {
            this.logToLaravelAsync(request, request.text, "Action: " + menu.title, `menu_item_${menu.id}`, 1.0);
        }

        return response || Response.text.fromString("Maaf, tipe respon tidak dikenali.");
    }

    handleSpecialAction(menu) {
        switch (menu.action) {
            case "handover":
                return Response.text.fromString("Mohon tunggu, saya akan menghubungkan Anda dengan petugas PST kami.");
            case "api_search":
                return Response.text.fromString("Silakan ketik kata kunci data yang Anda cari (misal: 'PDRB 2023'):");
            case "download_pdf":
                return Response.text.fromString(menu.reply_content || "Link dokumen: https://bps.go.id/calendar/pdf");
            case "booking_form":
                return Response.text.fromString("Silakan isi formulir kunjungan di: https://kunjungan.bps.go.id");
            case "check_queue":
                return Response.text.fromString("Silakan masukkan nomor antrean Anda untuk mengecek status.");
            case "send_link":
                return Response.text.fromString("Link formulir pengajuan data: https://bps.go.id/form-data");
            default:
                return Response.text.fromString(menu.reply_content || "Aksi sedang diproses...");
        }
    }

    logToLaravelAsync(request, incoming, outgoing, source, score) {
        const webhookUrl = process.env.LARAVEL_LOG_URL || `${process.env.LARAVEL_APP_URL}/api/wa/log-audit`;
        axios.post(webhookUrl, {
            secret: process.env.WA_SECRET,
            jid: request?.jid || "unknown",
            incoming,
            outgoing,
            source,
            score: Number(score || 0)
        }, { timeout: 5000 }).catch(() => {});
    }
}
