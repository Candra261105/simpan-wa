<?php

namespace App\Services;

/**
 * Service untuk mengelola kode wilayah BPS Kepulauan Bangka Belitung.
 * 
 * Format kode: 19XX
 * - 1900: Provinsi Kepulauan Bangka Belitung
 * - 1901-1906: Kabupaten
 * - 1971: Kota Pangkalpinang
 */
class RegionCodeService
{
    /**
     * Master data kode wilayah BPS Bangka Belitung.
     */
    public const REGIONS = [
        // Provinsi
        '1900' => 'Provinsi Kepulauan Bangka Belitung',
        
        // Kabupaten
        '1901' => 'Kabupaten Bangka',
        '1902' => 'Kabupaten Belitung',
        '1903' => 'Kabupaten Bangka Barat',
        '1904' => 'Kabupaten Bangka Tengah',
        '1905' => 'Kabupaten Bangka Selatan',
        '1906' => 'Kabupaten Belitung Timur',
        
        // Kota
        '1971' => 'Kota Pangkalpinang',
    ];

    /**
     * Alias untuk matching flexible.
     */
    public const ALIASES = [
        'bps provinsi kepulauan bangka belitung' => '1900',
        'provinsi kepulauan bangka belitung' => '1900',
        'provinsi' => '1900',
        'babel' => '1900',

        'bps kabupaten bangka barat' => '1903',
        'kabupaten bangka barat' => '1903',
        'kab bangka barat' => '1903',
        'bangka barat' => '1903',

        'bps kabupaten bangka tengah' => '1904',
        'kabupaten bangka tengah' => '1904',
        'kab bangka tengah' => '1904',
        'bangka tengah' => '1904',

        'bps kabupaten bangka selatan' => '1905',
        'kabupaten bangka selatan' => '1905',
        'kab bangka selatan' => '1905',
        'bangka selatan' => '1905',

        'bps kabupaten belitung timur' => '1906',
        'kabupaten belitung timur' => '1906',
        'kab belitung timur' => '1906',
        'belitung timur' => '1906',

        'bps kabupaten bangka' => '1901',
        'kabupaten bangka' => '1901',
        'kab bangka' => '1901',
        'bangka' => '1901',

        'bps kabupaten belitung' => '1902',
        'kabupaten belitung' => '1902',
        'kab belitung' => '1902',
        'belitung' => '1902',

        'bps kota pangkalpinang' => '1971',
        'kota pangkalpinang' => '1971',
        'pangkalpinang' => '1971',
        'pangkal pinang' => '1971',
    ];

    /**
     * Get kode wilayah dari nama wilayah.
     * 
     * @param string $regionName Nama wilayah (flexible)
     * @return string|null Kode wilayah (misal: '1901')
     */
    public static function getCode(string $regionName): ?string
    {
        $normalized = strtolower(trim($regionName));
        
        // Exact match dengan alias
        if (isset(self::ALIASES[$normalized])) {
            return self::ALIASES[$normalized];
        }
        
        // Fuzzy match: urutkan alias terpanjang dulu agar Bangka Barat tidak terbaca Bangka.
        $aliases = self::ALIASES;
        uksort($aliases, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($aliases as $alias => $code) {
            if (str_contains($normalized, $alias) || str_contains($alias, $normalized)) {
                return $code;
            }
        }
        
        // Search by region name
        foreach (self::REGIONS as $code => $name) {
            $normalizedName = strtolower($name);
            if (str_contains($normalizedName, $normalized) || str_contains($normalized, $normalizedName)) {
                return $code;
            }
        }
        
        return null;
    }

    /**
     * Get nama wilayah dari kode.
     * 
     * @param string $code Kode wilayah (misal: '1901')
     * @return string|null Nama wilayah lengkap
     */
    public static function getName(string $code): ?string
    {
        return self::REGIONS[$code] ?? null;
    }

    /**
     * Get semua wilayah sebagai array [code => name].
     */
    public static function all(): array
    {
        return self::REGIONS;
    }

    /**
     * Get hanya provinsi.
     */
    public static function getProvinsi(): array
    {
        return [
            '1900' => self::REGIONS['1900'],
        ];
    }

    /**
     * Get hanya kabupaten.
     */
    public static function getKabupaten(): array
    {
        return array_filter(self::REGIONS, function ($code) {
            return $code >= '1901' && $code <= '1906';
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Get hanya kota.
     */
    public static function getKota(): array
    {
        return [
            '1971' => self::REGIONS['1971'],
        ];
    }

    /**
     * Check apakah kode valid.
     */
    public static function isValid(string $code): bool
    {
        return isset(self::REGIONS[$code]);
    }

    /**
     * Format display: "1901 - Kabupaten Bangka"
     */
    public static function format(string $code): string
    {
        $name = self::getName($code);
        return $name ? "{$code} - {$name}" : $code;
    }

    /**
     * Get wilayah by level (provinsi/kabupaten/kota).
     */
    public static function getByLevel(string $level): array
    {
        return match (strtolower($level)) {
            'provinsi' => self::getProvinsi(),
            'kabupaten' => self::getKabupaten(),
            'kota' => self::getKota(),
            default => [],
        };
    }

    /**
     * Get hierarchical structure for display.
     * 
     * @return array
     */
    public static function getHierarchy(): array
    {
        return [
            [
                'code' => '1900',
                'name' => 'Provinsi Kepulauan Bangka Belitung',
                'level' => 'provinsi',
                'children' => [
                    ['code' => '1901', 'name' => 'Kabupaten Bangka', 'level' => 'kabupaten'],
                    ['code' => '1902', 'name' => 'Kabupaten Belitung', 'level' => 'kabupaten'],
                    ['code' => '1903', 'name' => 'Kabupaten Bangka Barat', 'level' => 'kabupaten'],
                    ['code' => '1904', 'name' => 'Kabupaten Bangka Tengah', 'level' => 'kabupaten'],
                    ['code' => '1905', 'name' => 'Kabupaten Bangka Selatan', 'level' => 'kabupaten'],
                    ['code' => '1906', 'name' => 'Kabupaten Belitung Timur', 'level' => 'kabupaten'],
                    ['code' => '1971', 'name' => 'Kota Pangkalpinang', 'level' => 'kota'],
                ],
            ],
        ];
    }
}
