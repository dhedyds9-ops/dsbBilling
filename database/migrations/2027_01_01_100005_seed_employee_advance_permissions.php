<?php

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Seed & assign permission Kasbon (Employee Advance).
     */
    public function up(): void
    {
        $definitions = [
            UserPermission::WorkforceAdvanceView->value     => 'Lihat Kasbon Karyawan',
            UserPermission::WorkforceAdvanceCreate->value   => 'Ajukan Kasbon Karyawan',
            UserPermission::WorkforceAdvanceApprove->value  => 'Setujui Kasbon Karyawan',
            UserPermission::WorkforceAdvanceDisburse->value => 'Cairkan Kasbon Karyawan',
            UserPermission::WorkforceAdvanceManage->value   => 'Kelola Kasbon Karyawan',
        ];

        $ids = [];
        foreach ($definitions as $name => $label) {
            $perm = Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $label, 'guard_name' => 'web']
            );
            $ids[$name] = $perm->id;
        }

        // Manager: View/Create/Approve/Disburse/Manage
        $manager = Role::where('name', UserRole::Manager->value)->first();
        if ($manager) {
            $manager->permissions()->syncWithoutDetaching(array_values($ids));
        }

        // Reseller: View/Create/Disburse/Manage (tanpa approve)
        $reseller = Role::where('name', UserRole::Reseller->value)->first();
        if ($reseller) {
            $reseller->permissions()->syncWithoutDetaching([
                $ids[UserPermission::WorkforceAdvanceView->value],
                $ids[UserPermission::WorkforceAdvanceCreate->value],
                $ids[UserPermission::WorkforceAdvanceDisburse->value],
                $ids[UserPermission::WorkforceAdvanceManage->value],
            ]);
        }
    }

    public function down(): void
    {
        // Safe keep (permission tidak dihapus otomatis).
    }
};
