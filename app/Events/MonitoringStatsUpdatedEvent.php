<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event untuk update real-time monitoring stats.
 * Dikirim saat ada perubahan penting di dashboard monitoring.
 */
class MonitoringStatsUpdatedEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $stats;
    public ?string $wilayah;

    public function __construct(array $stats, ?string $wilayah = null)
    {
        $this->stats = $stats;
        $this->wilayah = $wilayah;
    }

    public function broadcastOn(): Channel
    {
        if ($this->wilayah) {
            $wilayahSlug = str_replace(' ', '-', strtolower($this->wilayah));
            return new Channel('monitoring.' . $wilayahSlug);
        }
        
        return new Channel('monitoring.all');
    }

    public function broadcastAs(): string
    {
        return 'monitoring.stats.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'stats' => $this->stats,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
