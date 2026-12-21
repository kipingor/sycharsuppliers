<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(['admin', 'manager', 'accountant']);
    }

    public function view(User $user, Account $account): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(['admin', 'accountant']);
    }

    public function update(User $user, Account $account): bool
    {
        return $user->hasRole(['admin', 'accountant']);
    }

    public function delete(User $user, Account $account): bool
    {
        return $user->hasRole('admin');
    }

    public function generateFromResidents(User $user): bool
    {
        return $user->hasRole('admin');
    }
}
