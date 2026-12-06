<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function view(?User $user, Report $report): bool
    {
        if ($report->publication_status === 'published' && $report->deleted_at === null) {
            return true;
        }

        return $user !== null && (
            $user->id === $report->user_id || $user->hasRole('admin') || $user->hasRole('volunteer')
        );
    }

    public function create(User $user): bool
    {
        return $user->account_status === 'active' && $user->hasRole('user');
    }

    /** Only the author may resubmit, and only while the account is active. */
    public function resubmit(User $user, Report $report): bool
    {
        return $user->account_status === 'active' && $user->id === $report->user_id;
    }

    public function review(User $user): bool
    {
        return $user->account_status === 'active' && ($user->hasRole('admin') || $user->hasRole('volunteer'));
    }

    public function viewAiAnalysis(User $user, Report $report): bool
    {
        return $user->account_status === 'active'
            && ($user->id === $report->user_id || $user->hasRole('admin'));
    }

    public function publish(User $user): bool
    {
        // Stage-1 rule: only platform admins finalize publication.
        return $user->account_status === 'active' && $user->hasRole('admin');
    }
}
