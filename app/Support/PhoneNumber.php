<?php

namespace App\Support;

/**
 * Normalisasi & validasi nomor WhatsApp Indonesia (+62).
 */
class PhoneNumber
{
    /**
     * Normalisasi ke format 628xxxxxxxxx (tanpa tanda +).
     * Contoh: "+62 812-3456-7890" → "6281234567890", "0812..." → "62812...".
     */
    public static function normalize(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        if ($digits === '') {
            return '';
        }

        // "6208..." → "628..."
        if (str_starts_with($digits, '6208')) {
            $digits = '62'.substr($digits, 3);
        }

        if (str_starts_with($digits, '08')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8') && strlen($digits) >= 9 && strlen($digits) <= 13) {
            return '62'.$digits;
        }

        return $digits;
    }

    /**
     * Nomor seluler Indonesia valid: 62 + 8 + 7..11 digit (total 11–14 digit).
     */
    public static function isValidMobile(?string $number): bool
    {
        $normalized = self::normalize($number);

        return (bool) preg_match('/^628\d{7,11}$/', $normalized);
    }

    /**
     * Fallback untuk identifier @lid WhatsApp (14–15 digit numeric, bukan nomor telepon).
     */
    public static function isLidIdentifier(?string $number): bool
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        return (bool) preg_match('/^\d{14,15}$/', $digits) && ! str_starts_with($digits, '62');
    }

    /**
     * Untuk webhook masuk: nomor valid +62 atau identifier LID yang sudah dinormalisasi.
     * Mengembalikan null bila tidak dapat diterima.
     */
    public static function forIncoming(?string $number): ?string
    {
        $normalized = self::normalize($number);

        if (self::isValidMobile($normalized)) {
            return $normalized;
        }

        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';
        if (self::isLidIdentifier($digits)) {
            return $digits;
        }

        return null;
    }

    /**
     * Sensor nomor untuk audit log: 62812****890.
     */
    public static function mask(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';

        if ($digits === '') {
            return '-';
        }

        if (strlen($digits) <= 6) {
            return substr($digits, 0, 2).str_repeat('*', max(0, strlen($digits) - 2));
        }

        $head = substr($digits, 0, 5);
        $tail = substr($digits, -3);
        $masked = max(4, strlen($digits) - strlen($head) - strlen($tail));

        return $head.str_repeat('*', $masked).$tail;
    }
}
