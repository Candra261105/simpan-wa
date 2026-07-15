<?php

namespace App\Events;

use App\Models\Chat;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event yang di-broadcast saat ada pesan chat baru.
 * Frontend akan menerima notifikasi real-time.
 */
class NewChatMessageEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $data;

    public function __construct(Chat $chat)
    {
        $this->data = [
            'id'                => $chat->id,
            'contact_number'    => $chat->contact_number,
            'contact_name'      => $chat->contact_name,
            'message'           => $chat->message,
            'message_type'      => $chat->message_type,
            'direction'         => $chat->direction,
            'status'            => $chat->status,
            'wilayah'           => $chat->wilayah,
            'timestamp'         => $chat->timestamp->toIso8601String(),
            'transcription'     => $chat->transcription,
            'is_voice'          => $chat->message_type === 'audio',
        ];
    }

    /**
     * Channel untuk broadcast berdasarkan wilayah.
     * Format: wilayah.{wilayah_name}
     * 
     * Petugas hanya subscribe ke channel wilayah mereka.
     */
    public function broadcastOn(): Channel
    {
        $wilayahSlug = str_replace(' ', '-', strtolower($this->data['wilayah'] ?? 'default'));
        return new Channel('wilayah.' . $wilayahSlug);
    }

    /**
     * Nama event yang akan diterima frontend.
     */
    public function broadcastAs(): string
    {
        return 'new.chat.message';
    }

    /**
     * Data yang dikirim ke frontend.
     */
    public function broadcastWith(): array
    {
        return $this->data;
    }
}
