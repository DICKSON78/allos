<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Tells open pages that somebody's status changed. They fetch the statuses themselves. */
class StatusChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('office');
    }

    public function broadcastAs(): string
    {
        return 'status';
    }
}
