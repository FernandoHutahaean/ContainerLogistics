<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class DeliveryOrderLocationUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(public array $location)
    {
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('operations.tracking')];
        if (! empty($this->location['driver_id'])) {
            $channels[] = new PrivateChannel('driver.'.$this->location['driver_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'location.updated';
    }

    public function broadcastWith(): array
    {
        return $this->location;
    }
}
