<?php

namespace App\Services\Skills;

use App\Support\ChatCategory;

class ContextExtractor
{
    private const YEAR_PATTERN = '/\b(1[6-9]\d{2}|20\d{2})\b/';

    private const KNOWN_LOCATIONS = [
        'bangka barat', 'bangka tengah', 'bangka selatan', 'bangka induk',
        'belitung timur', 'belitung',
        'pangkalpinang', 'sungailiat', 'mentok', 'toboali', 'koba',
        'tanjung pandan', 'manggar', 'pemali', 'bakam', 'simpang katis',
        'bangka', 'babel', 'provinsi', 'babel',
    ];

    private const LOCATION_PREFIXES = [
        'kabupaten', 'kota', 'provinsi', 'kab', 'kecamatan', 'desa', 'kelurahan',
    ];

    private const STOPWORDS = [
        'halo', 'hai', 'hy', 'hay', 'assalamualaikum', 'permisi', 'punten',
        'saya', 'aku', 'kami', 'kita', 'anda', 'kau', 'mu', 'nya',
        'tolong', 'mohon', 'minta', 'berikan', 'kasih', 'bagi',
        'pak', 'bu', 'kak', 'mas', 'mbak', 'bang', 'bro', 'sis',
        'yang', 'dan', 'di', 'ke', 'dari', 'pada', 'dengan', 'untuk', 'oleh',
        'ini', 'itu', 'adalah', 'tersebut', 'sebagai', 'secara',
        'bisa', 'dapat', 'mau', 'ingin', 'sudah', 'telah', 'belum', 'akan',
        'tidak', 'ada', 'iya', 'ya', 'oh', 'wah', 'nah',
        'maaf', 'ok', 'oke', 'baik', 'siap', 'mantap',
        'lagi', 'juga', 'saja', 'hanya', 'selalu', 'sering',
        'satu', 'dua', 'tiga', 'semua', 'setiap',
        'kalau', 'jika', 'maka', 'karena', 'sebab', 'agar', 'supaya',
        'tentang', 'soal', 'mengenai', 'perihal',
        'dulu', 'nanti', 'sekarang', 'baru', 'masih',
        'info', 'informasi', 'layanan', 'layan',
        'apa', 'dimana', 'kapan', 'kenapa', 'bagaimana', 'apakah',
        'berapa', 'siapa', 'mengapa', 'bisakah', 'bolehkah',
    ];

    private const EXCLUDED_TOPICS = [
        'tolong', 'minta', 'kasih', 'beri', 'bagi',
    ];

    public function extract(string $question, ?string $wilayah = null): ContextBag
    {
        $normalized = $this->normalize($question);

        $bag = new ContextBag();
        $bag->question = $question;
        $bag->normalized = $normalized;
        $bag->wilayah = $wilayah;
        $bag->questionHash = md5($normalized);
        $bag->year = $this->extractYear($normalized);
        $bag->locations = $this->extractLocations($normalized);
        $bag->topics = $this->extractTopics($normalized);
        $bag->intent = $this->detectIntent($normalized);

        return $bag;
    }

    public function extractYear(string $text): ?int
    {
        if (preg_match(self::YEAR_PATTERN, $text, $matches)) {
            $year = (int) $matches[1];
            if ($year >= 1600 && $year <= 2099) {
                return $year;
            }
        }
        return null;
    }

    public function extractLocations(string $text): array
    {
        $found = [];

        foreach (self::KNOWN_LOCATIONS as $loc) {
            if (str_contains($text, $loc)) {
                $found[] = $loc;
            }
        }

        foreach (self::LOCATION_PREFIXES as $prefix) {
            if (preg_match('/' . $prefix . '\s+(\w+)/i', $text, $m)) {
                $found[] = $m[1];
            }
        }

        return array_values(array_unique($found));
    }

    public function extractTopics(string $text): array
    {
        $words = explode(' ', $text);
        $words = array_filter($words, function ($w) {
            $w = trim($w);
            if (mb_strlen($w) < 3) return false;
            if (in_array($w, self::STOPWORDS, true)) return false;
            if (in_array($w, self::EXCLUDED_TOPICS, true)) return false;
            if (is_numeric($w)) return false;
            if (in_array($w, self::KNOWN_LOCATIONS, true)) return false;
            return true;
        });

        return array_values(array_unique($words));
    }

    public function detectIntent(string $text): string
    {
        return ChatCategory::detect($text);
    }

    public function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }
}
