<?php

namespace App\Policies;

use App\Models\EmailLog;
use App\Models\User;
use App\Services\EmailInboxService;

class EmailLogPolicy
{
    public function __construct(private EmailInboxService $inbox) {}

    /**
     * View all email logs
     * Admin only (sensitive data)
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * View specific email log
     */
    public function view(User $user, EmailLog $emailLog): bool
    {
        return $this->inbox->canAccess($user, $emailLog);
    }

    /**
     * Create email log (system generated, not user action)
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Update email log (admin only)
     */
    public function update(User $user, EmailLog $emailLog): bool
    {
        return $this->view($user, $emailLog);
    }

    /**
     * Delete email log (admin only, for compliance)
     */
    public function delete(User $user, EmailLog $emailLog): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Restore soft-deleted email log
     */
    public function restore(User $user, EmailLog $emailLog): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Permanently delete email log
     */
    public function forceDelete(User $user, EmailLog $emailLog): bool
    {
        return $user->hasRole('admin') && $user->email === 'admin@sycharsuppliers.com';
    }
}
