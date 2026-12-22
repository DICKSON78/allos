<?php

use App\Models\Channel;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->id === $id);

// Typing indicators only. Message events travel on each member's own channel.
Broadcast::channel('channel.{channel}', fn (User $user, Channel $channel) => $channel->hasMember($user));

Broadcast::channel('office', fn (User $user) => ['id' => $user->id, 'name' => $user->name]);
