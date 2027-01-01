<?php

namespace App\Policies\Workforce;

use App\Models\User;
use App\Models\Workforce\EmployeeAdvance;

/**
 * Otorisasi Kasbon Karyawan. Memakai permission `workforce.advance.*`.
 */
class EmployeeAdvancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('workforce.advance.view');
    }

    public function view(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('workforce.advance.create');
    }

    public function update(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.manage');
    }

    public function approve(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.approve');
    }

    public function disburse(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.disburse');
    }

    public function repay(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.manage');
    }

    public function delete(User $user, EmployeeAdvance $advance): bool
    {
        return $user->hasPermission('workforce.advance.manage');
    }
}
