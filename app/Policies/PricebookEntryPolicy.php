<?php

namespace App\Policies;

use App\Models\PricebookEntry;
use App\Models\User;

class PricebookEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pricebook.view');
    }

    public function view(User $user, PricebookEntry $entry): bool
    {
        return $user->can('pricebook.view');
    }

    public function create(User $user): bool
    {
        return $user->can('pricebook.manage');
    }

    public function update(User $user, PricebookEntry $entry): bool
    {
        return $user->can('pricebook.manage');
    }

    public function delete(User $user, PricebookEntry $entry): bool
    {
        return $user->can('pricebook.manage');
    }
}
