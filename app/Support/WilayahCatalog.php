<?php

namespace App\Support;

class WilayahCatalog
{
    public const PROVINSI = 'BPS Provinsi Kepulauan Bangka Belitung';

    public static function kabkota(): array
    {
        return [
            'BPS Kota Pangkalpinang',
            'BPS Kabupaten Bangka',
            'BPS Kabupaten Bangka Barat',
            'BPS Kabupaten Bangka Tengah',
            'BPS Kabupaten Bangka Selatan',
            'BPS Kabupaten Belitung',
            'BPS Kabupaten Belitung Timur',
        ];
    }

    public static function all(): array
    {
        return array_merge([self::PROVINSI], self::kabkota());
    }

    /** Kunci tenant logis per wilayah (isolasi data per user_id + wilayah). */
    public static function tenantKey(string $wilayah): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '_', $wilayah));
    }
}
