<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\User;

class ChannelPolicy
{
    public function view(User $user, Channel $channel): bool
    {
        return $channel->type === 'public' || $channel->hasMember($user);
    }

    public function post(User $user, Channel $channel): bool
    {
        return $channel->archived_at === null && $channel->hasMember($user);
    }

    /** Project channels follow the project's member list, so they are not managed here. */
    public function manage(User $user, Channel $channel): bool
    {
        return $channel->type !== 'dm'
            && $channel->project_id === null
            && ($channel->created_by === $user->id || $user->hasRole('Admin'));
    }

    /** Name, topic and connected apps. In a project channel this belongs to whoever runs the project. */
    public function configure(User $user, Channel $channel): bool
    {
        return $channel->project_id
            ? $channel->hasMember($user) && $user->can('manage', $channel->project)
            : $this->manage($user, $channel);
    }
}
