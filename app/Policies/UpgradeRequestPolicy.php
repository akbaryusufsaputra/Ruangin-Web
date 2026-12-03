<?php

namespace App\Policies;

use App\Models\UpgradeRequest;
use App\Models\User;

class UpgradeRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('packages.view');
    }

    public function view(User $user, UpgradeRequest $request): bool
    {
        return $user->can('packages.view');
    }

    public function create(User $user): bool
    {
        return $user->can('packages.manage');
    }

    public function update(User $user, UpgradeRequest $request): bool
    {
        return $user->can('packages.manage');
    }

    public function delete(User $user, UpgradeRequest $request): bool
    {
        return $user->can('packages.manage');
    }
}
