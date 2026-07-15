<?php

namespace App\Exports;

use App\Models\Chat;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class DataExplorerSearchExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    protected array $params;
    protected ?\Illuminate\Contracts\Auth\Authenticatable $user;

    public function __construct(array $params, ?\Illuminate\Contracts\Auth\Authenticatable $user)
    {
        $this->params = $params;
        $this->user = $user;
    }

    public function collection(): Collection
    {
        $q = Chat::inbound()->with('tags');

        if ($this->user && !$this->user->isProvinsi()) {
            $q->where('wilayah', $this->user->wilayah);
        }

        $params = $this->params;

        if ($wilayah = $params['wilayah'] ?? null) {
            $q->where('wilayah', 'like', "%{$wilayah}%");
        }
        if ($intent = $params['intent'] ?? null) {
            $q->where('intent_category', $intent);
        }
        if ($sentiment = $params['sentiment'] ?? null) {
            $q->where('sentiment', $sentiment);
        }
        if ($urgency = $params['urgency'] ?? null) {
            $q->where('urgency_level', $urgency);
        }
        if ($contact = $params['contact'] ?? null) {
            $q->where('contact_number', 'like', "%{$contact}%");
        }
        if ($dateFrom = $params['date_from'] ?? null) {
            $q->whereDate('timestamp', '>=', $dateFrom);
        }
        if ($dateTo = $params['date_to'] ?? null) {
            $q->whereDate('timestamp', '<=', $dateTo);
        }

        if ($query = $params['query'] ?? null) {
            $words = array_filter(explode(' ', mb_strtolower(trim($query))));
            $q->where(function ($sub) use ($words, $query) {
                foreach ($words as $word) {
                    if (strlen($word) > 2) {
                        $sub->where('message', 'like', "%{$word}%");
                    }
                }
                $sub->orWhere('transcription', 'like', "%{$query}%");
                $sub->orWhere('contact_name', 'like', "%{$query}%");
                $sub->orWhere('contact_number', 'like', "%{$query}%");
            });
        }

        return $q->orderByDesc('timestamp')->limit(5000)->get();
    }

    public function headings(): array
    {
        return [
            'No',
            'Nomor WA',
            'Nama Kontak',
            'Pesan',
            'Transkripsi',
            'Sentimen',
            'Intent',
            'Urgensi',
            'Wilayah',
            'Waktu',
            'Tags',
        ];
    }

    public function map($chat): array
    {
        static $i = 0;
        $i++;

        $tags = $chat->tags->pluck('tag_value')->implode('; ');

        return [
            $i,
            $chat->contact_number,
            $chat->contact_name,
            $chat->message,
            $chat->transcription,
            $chat->sentiment,
            str_replace('_', ' ', $chat->intent_category ?? ''),
            $chat->urgency_level,
            $chat->wilayah,
            $chat->timestamp?->format('Y-m-d H:i'),
            $tags,
        ];
    }
}
