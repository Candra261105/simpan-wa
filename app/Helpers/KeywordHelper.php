<?php

namespace App\Helpers;

class KeywordHelper
{
    private static array $stopwords = [
        'yang', 'di', 'ke', 'dari', 'pada', 'dengan', 'untuk', 'dalam', 'dan', 'atau',
        'tidak', 'akan', 'sudah', 'telah', 'bisa', 'dapat', 'ada', 'juga', 'itu', 'ini',
        'oleh', 'sebagai', 'seperti', 'karena', 'bahwa', 'jika', 'maka', 'antara',
        'setelah', 'sebelum', 'tentang', 'terhadap', 'secara', 'melalui', 'tanpa',
        'sejak', 'sementara', 'serta', 'agar', 'hingga', 'sampai', 'pun', 'belum',
        'saya', 'kami', 'kita', 'anda', 'mereka', 'dia', 'ia', 'kamu', 'kau',
        'nya', 'lah', 'kah', 'pun', 'tolong', 'maaf', 'permisi', 'hai', 'halo',
        'ya', 'oh', 'wah', 'lho', 'sih', 'kok', 'dong', 'deh', 'kan', 'yah',
        'pak', 'bu', 'mas', 'mba', 'kak', 'bang', 'om', 'tante',
        'bapak', 'ibu', 'mas', 'mba', 'bang', 'kakak', 'adik',
        'saya', 'kami', 'aku', 'engkau', 'kalian', 'beliau',
        'selamat', 'pagi', 'siang', 'sore', 'malam',
        'terima', 'kasih', 'makasih', 'thanks',
        'baik', 'iya', 'tidak', 'boleh', 'mau',
        'satu', 'dua', 'tiga', 'empat', 'lima',
        'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh',
        'ini', 'itu', 'sini', 'situ', 'sana',
        'hal', 'perihal', 'per',
    ];

    public static function extractKeywords(string $text): array
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        $words = preg_split('/\s+/', trim($text));

        $keywords = [];
        foreach ($words as $word) {
            $word = trim($word);
            if (mb_strlen($word) < 3) {
                continue;
            }
            if (in_array($word, self::$stopwords, true)) {
                continue;
            }
            $keywords[] = $word;
        }

        return array_values(array_unique($keywords));
    }

    public static function hasCommonKeyword(string $text1, string $text2): bool
    {
        $keywords1 = self::extractKeywords($text1);
        $keywords2 = self::extractKeywords($text2);

        if (empty($keywords1) || empty($keywords2)) {
            return true;
        }

        return !empty(array_intersect($keywords1, $keywords2));
    }
}
