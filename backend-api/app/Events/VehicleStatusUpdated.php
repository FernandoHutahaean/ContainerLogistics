<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class VehicleStatusUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(public array $payload)
    {
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('operations.tracking'), new PrivateChannel('workshop.alerts')];
        if (! empty($this->payload['driver_id'])) {
            $channels[] = new PrivateChannel('driver.'.$this->payload['driver_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'vehicle.status.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
