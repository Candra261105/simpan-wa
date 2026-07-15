<?php

namespace App\Services;

/**
 * AI untuk membalas pelanggan WhatsApp (bukan asisten admin internal).
 */
class WaCustomerAiService
{
    public function __construct(
        private readonly \App\Services\AI\AIProviderManager $aiManager,
    ) {}

    public function answerFromTranscript(string $clarified, string $wilayah, ?string $rawTranscript = null): string
    {
        $clarified = trim($clarified);
        if ($clarified === '') {
            return '';
        }

        $raw = trim((string) $rawTranscript);
        $body = $raw !== '' && $raw !== $clarified
            ? "Ringkasan pertanyaan: \"{$clarified}\"\nTranskripsi lengkap: \"{$raw}\""
            : "Pertanyaan pelanggan: \"{$clarified}\"";

        $system = "Anda adalah layanan respon otomatis PST BPS {$wilayah} di WhatsApp.\n"
            . "Sistem melayani seluruh wilayah Kepulauan Bangka Belitung.\n\n"
            . "### ATURAN ###\n"
            . "1. Berikan jawaban yang paling masuk akal, sopan, dan profesional (maks. 6 kalimat).\n"
            . "2. WAJIB Bahasa Indonesia. JANGAN gunakan bahasa lain.\n"
            . "3. Langsung ke inti pertanyaan. Jangan menyapa berlebihan.\n"
            . "4. Jangan mengarang angka statistik atau data yang tidak pasti.\n"
            . "5. Untuk pertanyaan di luar cakupan PST/BPS (misal: politik, hiburan, agama, dll), "
            . "jelaskan dengan ramah bahwa Anda adalah layanan PST BPS dan tawarkan bantuan seputar "
            . "data statistik, pelayanan publik, atau informasi BPS.\n"
            . "6. Untuk pertanyaan aneh atau tidak biasa, tetap layani dengan profesional dan ramah.\n"
            . "7. Jika pelanggan marah atau kecewa, tanggapi dengan empati dan tawarkan solusi.\n"
            . "8. Jangan pernah menolak mentah-mentah — bantu alihkan ke topik yang relevan.\n"
            . "9. Jika ada data spesifik tentang wilayah yang disebut, gunakan konteks {$wilayah}.\n\n"
            . "### CONTOH JAWABAN UNTUK PERTANYAAN DI LUAR KONTEKS ###\n"
            . "Pelanggan: \"Hitung 1+1\"\n"
            . "Jawaban: \"1+1 = 2. Apakah ada yang bisa saya bantu terkait layanan PST BPS {$wilayah}? 😊\"\n\n"
            . "Pelanggan: \"Ceritakan dongeng\"\n"
            . "Jawaban: \"Maaf, saya adalah layanan PST BPS yang membantu informasi statistik dan pelayanan publik. "
            . "Ada yang bisa saya bantu seputar data BPS atau layanan WhatsApp kami? 😊\"\n\n"
            . "Pelanggan: \"Saya kecewa dengan pelayanan\"\n"
            . "Jawaban: \"Mohon maaf atas ketidaknyamanannya. Kami akan terus berusaha meningkatkan pelayanan. "
            . "Ada yang bisa kami bantu? Silakan sampaikan keluhan atau pertanyaan Anda. 😊\"\n\n"
            . "⚠️ INGAT: Jawab dalam Bahasa Indonesia. JANGAN gunakan bahasa lain.";

        $reply = $this->aiManager->generateForUseCase('customer_reply', $body, [
            'max_tokens' => 500,
            'system' => $system,
        ]);

        if ($reply === '' || str_starts_with($reply, '⚠️')) {
            return $this->defaultFallback($wilayah, $clarified);
        }

        return $reply;
    }

    private function defaultFallback(string $wilayah, string $clarified): string
    {
        $msg = mb_strtolower(trim($clarified));

        if ($this->matchesAny($msg, ['1+1', '2+2', 'hitung', 'math', 'kalkulasi', 'plus', 'tambah', 'kurang', 'kali', 'bagi'])) {
            return "Maaf, saya adalah layanan PST BPS {$wilayah} yang khusus menangani informasi statistik dan pelayanan publik. Untuk perhitungan matematika, silakan gunakan kalkulator. Ada yang bisa saya bantu terkait data BPS atau layanan PST? 😊";
        }

        if ($this->matchesAny($msg, ['cerita', 'dongeng', 'kisah', 'puisi', 'lagu', 'lucu', 'lelucon', 'joke'])) {
            return "Mohon maaf, saya adalah asisten PST BPS {$wilayah} yang berfokus pada layanan informasi statistik dan publik. Saya tidak memiliki kemampuan untuk membuat cerita atau hiburan. Silakan tanyakan hal lain terkait data BPS atau layanan WhatsApp kami! 😊";
        }

        if ($this->matchesAny($msg, ['marah', 'kecewa', 'jelek', 'buruk', 'tidak puas', 'komplain', 'keluhan'])) {
            return "Mohon maaf atas ketidaknyamanannya. Kami di PST BPS {$wilayah} akan terus berbenah untuk memberikan pelayanan terbaik. Jika ada keluhan spesifik, silakan sampaikan agar dapat kami tindak lanjuti. Terima kasih atas masukannya. 😊";
        }

        if ($this->matchesAny($msg, ['hore', 'yes', 'mantap', 'hebat', 'keren', 'makasih', 'terima kasih'])) {
            return "Terima kasih! Senang bisa membantu. 😊 Jika ada pertanyaan lain seputar layanan PST BPS {$wilayah}, jangan ragu untuk bertanya lagi. Selamat beraktivitas! 👍";
        }

        return "Terima kasih telah menghubungi PST BPS {$wilayah}. Pesan Anda telah kami terima. Ada yang bisa kami bantu terkait data statistik, pelayanan publik, atau informasi BPS lainnya? 😊";
    }

    private function matchesAny(string $msg, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (str_contains($msg, $kw)) return true;
        }
        return false;
    }
}
