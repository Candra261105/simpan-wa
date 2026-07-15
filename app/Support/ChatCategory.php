<?php

namespace App\Support;

use App\Models\Chat;

class ChatCategory
{
    public static function detect(string $message): string
    {
        $m = mb_strtolower($message);

        if (preg_match('/\b(data|statistik|pdrb|penduduk|produksi|panen|ekonomi|inflasi|sensus|sakernas)\b/u', $m)) {
            if (preg_match('/\b(perpustakaan|publikasi|unduh|download)\b/u', $m)) {
                return 'Perpustakaan Digital';
            }

            return 'Permintaan Data';
        }

        if (preg_match('/\b(metodologi|konsultasi|penjelasan|definisi|ihk)\b/u', $m)) {
            return 'Konsultasi Statistik';
        }

        if (preg_match('/\b(perpustakaan|publikasi|digital|ebook)\b/u', $m)) {
            return 'Perpustakaan Digital';
        }

        if (preg_match('/\b(jam|buka|operasional|layanan|alamat|kontak)\b/u', $m)) {
            return 'Informasi Umum';
        }

        return 'Lainnya';
    }

    /**
     * @return list<array{key: string, label: string, class: string}>
     */
    public static function tagsForChat(Chat $chat): array
    {
        $tags = [];

        if ($chat->sentiment) {
            $tags[] = [
                'key'   => 'ai',
                'label' => '🤖 AI Analyzed',
                'class' => 'tag-ai',
            ];
        }

        $tags[] = [
            'key'   => 'category',
            'label' => self::detect($chat->message ?? ''),
            'class' => 'tag-category',
        ];

        if ($chat->is_auto_replied) {
            $tags[] = [
                'key'   => 'auto',
                'label' => '🤖 Respon Otomatis',
                'class' => 'tag-ai',
            ];
        } elseif ($chat->status === 'forwarded') {
            $tags[] = [
                'key'   => 'handover',
                'label' => 'Diteruskan Petugas',
                'class' => 'tag-manual',
            ];
        } elseif ($chat->status === 'replied') {
            $tags[] = [
                'key'   => 'manual',
                'label' => 'Dijawab Petugas',
                'class' => 'tag-manual',
            ];
        } elseif ($chat->status === 'unread') {
            $tags[] = [
                'key'   => 'pending',
                'label' => 'Menunggu Petugas',
                'class' => 'tag-manual',
            ];
        }

        return $tags;
    }
}
