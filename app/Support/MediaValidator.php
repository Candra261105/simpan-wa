<?php

namespace App\Support;

/**
 * Validasi ukuran & tipe MIME media WhatsApp berdasarkan isi file (magic bytes),
 * bukan sekadar ekstensi dari nama file yang dikirim sidecar (B8).
 */
class MediaValidator
{
    /** Batas ukuran byte per tipe pesan */
    public const MAX_BYTES = [
        'image' => 10 * 1024 * 1024,
        'audio' => 16 * 1024 * 1024,
        'document' => 20 * 1024 * 1024,
        'video' => 32 * 1024 * 1024,
        'sticker' => 2 * 1024 * 1024,
    ];

    /** MIME yang diizinkan per tipe → ekstensi aman */
    public const ALLOWED_MIME = [
        'image' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ],
        'sticker' => [
            'image/webp' => 'webp',
            'image/png' => 'png',
            'image/gif' => 'gif',
        ],
        'audio' => [
            'audio/ogg' => 'ogg',
            'audio/opus' => 'ogg',
            'application/ogg' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/mp3' => 'mp3',
            'audio/wav' => 'wav',
            'audio/x-wav' => 'wav',
            'audio/mp4' => 'm4a',
            'audio/x-m4a' => 'm4a',
            'audio/aac' => 'aac',
            'audio/webm' => 'webm',
            'video/ogg' => 'ogg',
            'video/mp4' => 'm4a',
        ],
        'video' => [
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'video/quicktime' => 'mov',
            'video/3gpp' => '3gp',
            'video/x-matroska' => 'mkv',
        ],
        'document' => [
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/csv' => 'csv',
            'application/zip' => 'zip',
            'application/x-zip-compressed' => 'zip',
            'application/vnd.rar' => 'rar',
            'application/x-rar-compressed' => 'rar',
        ],
    ];

    /**
     * Validasi base64 media dari webhook.
     *
     * @return array{ok: bool, extension?: string, mime?: string, size?: int, error?: string}
     */
    public static function validateBase64(string $base64, string $messageType, string $originalFilename = ''): array
    {
        $maxBytes = self::MAX_BYTES[$messageType] ?? null;
        $allowed = self::ALLOWED_MIME[$messageType] ?? null;

        if ($maxBytes === null || $allowed === null) {
            return ['ok' => false, 'error' => 'Tipe media tidak dikenali'];
        }

        // Tolak payload yang jelas melebihi batas sebelum decode (hemat memori)
        // base64 ≈ 4/3 ukuran asli
        if (strlen($base64) > (int) ceil($maxBytes * 1.4) + 1024) {
            return ['ok' => false, 'error' => "Ukuran media melebihi batas {$maxBytes} byte"];
        }

        // Buang prefix data URI bila ada
        if (str_contains($base64, ',')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $base64) ?? '', true);
        if ($binary === false || $binary === '') {
            return ['ok' => false, 'error' => 'Data base64 tidak valid'];
        }

        $size = strlen($binary);
        if ($size > $maxBytes) {
            return ['ok' => false, 'size' => $size, 'error' => "Ukuran media {$size} byte melebihi batas {$maxBytes} byte"];
        }

        $mime = self::detectMime($binary);
        if ($mime === null || ! isset($allowed[$mime])) {
            return ['ok' => false, 'size' => $size, 'mime' => $mime, 'error' => 'Tipe MIME tidak diizinkan untuk '.$messageType];
        }

        $extension = $allowed[$mime];

        // Dokumen OOXML (docx/xlsx/pptx) terdeteksi finfo sebagai application/zip.
        // Gunakan ekstensi asli hanya untuk keluarga dokumen tersebut, tetap dengan MIME zip yang tervalidasi.
        if ($messageType === 'document' && in_array($mime, ['application/zip', 'application/x-zip-compressed'], true)) {
            $origExt = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
            if (in_array($origExt, ['docx', 'xlsx', 'pptx', 'zip'], true)) {
                $extension = $origExt;
            }
        }

        return [
            'ok' => true,
            'extension' => $extension,
            'mime' => $mime,
            'size' => $size,
            'binary' => $binary,
        ];
    }

    /**
     * Deteksi MIME dari isi biner (finfo). Fallback null bila tidak tersedia.
     */
    public static function detectMime(string $binary): ?string
    {
        if (! function_exists('finfo_open')) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return null;
        }

        $mime = finfo_buffer($finfo, $binary) ?: null;
        finfo_close($finfo);

        return $mime ? strtolower($mime) : null;
    }

    /**
     * Validasi screenshot yang dikirim dari browser (PNG/JPEG/WebP, maks 5MB).
     *
     * @return array{ok: bool, binary?: string, extension?: string, error?: string}
     */
    public static function validateScreenshotBase64(string $base64, int $maxBytes = 5 * 1024 * 1024): array
    {
        if (str_contains($base64, ',')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }

        if (strlen($base64) > (int) ceil($maxBytes * 1.4) + 1024) {
            return ['ok' => false, 'error' => 'Ukuran gambar melebihi 5 MB'];
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $base64) ?? '', true);
        if ($binary === false || $binary === '') {
            return ['ok' => false, 'error' => 'Data gambar tidak valid'];
        }

        if (strlen($binary) > $maxBytes) {
            return ['ok' => false, 'error' => 'Ukuran gambar melebihi 5 MB'];
        }

        $mime = self::detectMime($binary);
        $map = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

        if ($mime === null || ! isset($map[$mime])) {
            return ['ok' => false, 'error' => 'Format gambar harus PNG, JPEG, atau WebP'];
        }

        return ['ok' => true, 'binary' => $binary, 'extension' => $map[$mime], 'mime' => $mime];
    }
}
