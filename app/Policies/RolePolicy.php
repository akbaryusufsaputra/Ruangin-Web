<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can('roles.view');
    }

    public function create(User $user): bool
    {
        return $user->can('roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        if ($role->name === 'super_admin' && ! $user->hasRole('super_admin')) {
            return false;
        }

        return $user->can('roles.manage');
    }

    public function delete(User $user, Role $role): bool
    {
        // Protect core system roles from accidental deletion
        if (in_array($role->name, ['super_admin', 'admin', 'staff'], true)) {
            return false;
        }

        return $user->can('roles.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('roles.manage');
    }
}
