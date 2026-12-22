<?php

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Carries ids only. Clients fetch the message over HTTP, where the policy is checked again,
 * so someone removed from a channel cannot keep reading it through an open socket.
 * ShouldRescue keeps messages sending when Reverb is down.
 */
class ChannelActivity implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    /** @param list<int> $userIds */
    public function __construct(private Message $message, private string $action, private array $userIds) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("App.Models.User.{$id}"), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'chat';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'channel_id' => $this->message->channel_id,
            'message_id' => $this->message->id,
            'parent_id' => $this->message->parent_id,
            'user_id' => $this->message->user_id,
        ];
    }
}
