<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('projects.view_all');
    }

    public function view(User $user, Project $project): bool
    {
        return $user->can('projects.view_all') || $project->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return false; // Projects originate from Mobile App sync
    }

    public function update(User $user, Project $project): bool
    {
        return $user->can('projects.manage');
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->can('projects.manage');
    }
}
