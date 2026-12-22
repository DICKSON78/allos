<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->can('projects.view-all') || $project->members()->whereKey($user->id)->exists();
    }

    /** Work on tasks. */
    public function contribute(User $user, Project $project): bool
    {
        return $project->status !== 'archived' && ($user->can('projects.view-all') || $project->members()->whereKey($user->id)->wherePivot('role', '!=', 'viewer')->exists());
    }

    /** Edit the project itself, its members and milestones. */
    public function manage(User $user, Project $project): bool
    {
        return $project->owner_id === $user->id || $user->can('projects.view-all')
            || $project->members()->whereKey($user->id)->wherePivot('role', 'lead')->exists();
    }
}
