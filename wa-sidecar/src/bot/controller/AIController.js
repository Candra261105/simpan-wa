const { Controller, Response } = require("pepesan");
const aiProvider = require("../services/AIProvider");
const axios = require("axios");

function normalize(text) {
    return String(text || "")
        .toLowerCase()
        .replace(/[^\p{L}\p{N}\s]/gu, " ")
        .replace(/\s+/g, " ")
        .trim();
}

function scoreMatch(input, candidate) {
    // Proteksi: Pastikan input selalu string dan tidak null/undefined
    const safeInput = String(input || "");
    const a = normalize(safeInput);
    const b = normalize(candidate);
    if (!a || !b) return 0;
    if (a === b) return 1;
    if (b.includes(a) || a.includes(b)) return 0.82;

    const words = a.split(" ").filter(w => w.length >= 3);
    if (!words.length) return 0;

    const hits = words.filter(w => b.includes(w)).length;
    return hits / words.length;
}

module.exports = class AIController extends Controller {

    async handleIncomingMessage(request) {
        const text = request.text || "";
        const normalized = normalize(text);
        
        if (normalized.length < 3) return null;

        try {
            // 1. Cek Database lokal untuk Jawaban Resmi / Template (Cepat)
            const bestMatch = await this.findLocalMatch(text);
            
            if (bestMatch && bestMatch.score >= 0.6) {
                this.logToLaravelAsync(request, text, bestMatch.jawaban, bestMatch.source, bestMatch.score);
                return Response.text.fromString(bestMatch.jawaban);
            }

            // 2. Fallback ke AI Provider (Langsung dari Node.js untuk Kecepatan < 1s)
            const provider = process.env.DEFAULT_AI_PROVIDER || 'groq';
            const aiResponse = await aiProvider.getCompletion(text, provider);

            if (aiResponse) {
                this.logToLaravelAsync(request, text, aiResponse, `ai_${provider}`, 1.0);
                return Response.text.fromString(aiResponse);
            }

            return Response.text.fromString(
                "Maaf, saya belum menemukan jawaban yang spesifik. " +
                "Silakan ketik *menu* untuk bantuan lebih lanjut."
            );
        } catch (err) {
            console.error("Error in AIController:", err);
            return Response.text.fromString("Maaf, terjadi gangguan teknis. Mohon coba lagi nanti.");
        }
    }

    async findLocalMatch(text) {
        const maxCandidates = parseInt(process.env.BOT_AI_MAX_CANDIDATES || "80", 10);
        const candidates = [];

        const [officialRows, templateRows] = await Promise.all([
            global.db.query(
                "SELECT id, pertanyaan, jawaban, hit_count, 'official_answer' AS source FROM official_answers WHERE is_active = 1 ORDER BY hit_count DESC LIMIT ?",
                [maxCandidates]
            ),
            global.db.query(
                "SELECT id, pertanyaan, jawaban, hit_count, 'auto_reply' AS source FROM auto_replies WHERE is_active = 1 ORDER BY hit_count DESC LIMIT ?",
                [maxCandidates]
            ),
        ]);

        for (const row of [...officialRows, ...templateRows]) {
            const score = Math.max(
                scoreMatch(text, row.pertanyaan),
                scoreMatch(text, row.jawaban) * 0.55
            );

            if (score >= 0.45) {
                candidates.push({ ...row, score });
            }
        }

        candidates.sort((a, b) => b.score - a.score);
        return candidates[0];
    }

    /**
     * Kirim log ke Laravel secara Asinkron (Fire-and-Forget)
     * Tidak ditunggu (await) agar respon WA tetap instan (< 1s)
     */
    logToLaravelAsync(request, incoming, outgoing, source, score) {
        const payload = {
            secret: process.env.WA_SECRET,
            jid: request?.jid || "unknown",
            incoming,
            outgoing,
            source,
            score: Number(score || 0)
        };

        const webhookUrl = process.env.LARAVEL_LOG_URL || `${process.env.LARAVEL_APP_URL}/api/wa/log-audit`;

        axios.post(webhookUrl, payload, { timeout: 5000 })
            .catch(err => console.error("Async Log Error:", err.message));
    }
}
