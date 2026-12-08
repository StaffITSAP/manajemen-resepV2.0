<?php

namespace App\Policies;

use App\Models\JobCosting;
use App\Models\User;

class JobCostingPolicy
{
    public function before(User $user): ?bool
    {
        return $user->hasRole('superadmin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('view_job_costing');
    }

    public function view(User $user, JobCosting $record): bool
    {
        return $user->hasPermission('view_job_costing');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('create_job_costing');
    }

    public function update(User $user, JobCosting $record): bool
    {
        return $user->hasPermission('update_job_costing');
    }

    public function delete(User $user, JobCosting $record): bool
    {
        return $user->hasPermission('delete_job_costing');
    }

    public function restore(User $user, JobCosting $record): bool
    {
        return $user->hasPermission('delete_job_costing');
    }

    public function forceDelete(User $user, JobCosting $record): bool
    {
        return $user->hasPermission('delete_job_costing');
    }
}
