<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DeliveryOrderCheckpointRecorded implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(public array $checkpoint)
    {
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('operations.tracking')];
        if (! empty($this->checkpoint['driver_id'])) {
            $channels[] = new PrivateChannel('driver.'.$this->checkpoint['driver_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'checkpoint.recorded';
    }

    public function broadcastWith(): array
    {
        return $this->checkpoint;
    }
}
