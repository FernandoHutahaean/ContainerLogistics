<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class VehicleIssueReported implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(public array $issue)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('operations.tracking'),
            new PrivateChannel('workshop.alerts'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'vehicle.issue.reported';
    }

    public function broadcastWith(): array
    {
        return $this->issue;
    }
}
