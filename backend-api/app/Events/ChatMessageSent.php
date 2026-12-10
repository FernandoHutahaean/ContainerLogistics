<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ChatMessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(public array $message)
    {
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('operations.tracking')];
        if (! empty($this->message['driver_id'])) {
            $channels[] = new PrivateChannel('driver.'.$this->message['driver_id']);
        }
        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'chat.message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->message;
    }
}
