<?php

use App\Models\Call;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, int $id) => $user->id === $id);

// Typing indicators only. Message events travel on each member's own channel.
Broadcast::channel('channel.{channel}', fn (User $user, Channel $channel) => $channel->hasMember($user));

// People in a call find each other here and agree on how to connect.
Broadcast::channel('call.{call}', fn (User $user, Call $call) => ! $call->ended_at && $call->channel->hasMember($user) ? ['id' => $user->id, 'name' => $user->name] : false);

Broadcast::channel('office', fn (User $user) => ['id' => $user->id, 'name' => $user->name]);
