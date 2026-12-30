<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CrowdStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  int  $tempatNugasId
     * @param  array{level: ?int, label: string, active_reports_count: int, last_reported_at: ?string}  $crowdStatus
     */
    public function __construct(
        public readonly int $tempatNugasId,
        public readonly array $crowdStatus,
    ) {}

    /**
     * Broadcast ke channel daftar tempat dan channel detail tempat terkait.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('tempat-nugas'),
            new Channel("tempat-nugas.{$this->tempatNugasId}"),
        ];
    }

    /**
     * Payload publik tanpa identitas atau koordinat user.
     *
     * @return array{tempat_nugas_id: int, level: ?int, label: string, active_reports_count: int, last_reported_at: ?string}
     */
    public function broadcastWith(): array
    {
        return [
            'tempat_nugas_id' => $this->tempatNugasId,
            'level' => $this->crowdStatus['level'] ?? null,
            'label' => $this->crowdStatus['label'] ?? 'Belum ada laporan terbaru',
            'active_reports_count' => (int) ($this->crowdStatus['active_reports_count'] ?? 0),
            'last_reported_at' => $this->crowdStatus['last_reported_at'] ?? null,
        ];
    }
}
