<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\PermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RoleAccessSsotTest — verifikasi kepatuhan SSOT role & akses.
 *
 * Mengunci perilaku hasil perbaikan:
 *  R1: role Teknisi memiliki izin GIS (konflik 'technician' vs 'teknisi').
 *  R2: config('roles.system_roles') selaras dengan UserRole enum.
 *  R3: hasRole('manager') tidak lagi otomatis diberikan ke staf backoffice lain.
 *  R4: PermissionResolver mempertahankan bypass Administrator.
 */
class RoleAccessSsotTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->attachRole($role);

        return $user->fresh();
    }

    /** @test */
    public function manager_role_is_not_implicitly_granted_to_other_staff(): void
    {
        $staffRoles = [
            UserRole::Kasir,
            UserRole::CustomerService,
            UserRole::Marketing,
            UserRole::Teknisi,
            UserRole::Noc,
            UserRole::AdminGudang,
        ];

        foreach ($staffRoles as $role) {
            $user = $this->userWithRole($role->value);

            $this->assertTrue($user->hasRole($role->value), "User harus punya role {$role->value}");
            $this->assertFalse(
                $user->hasRole(UserRole::Manager->value),
                "Role {$role->value} tidak boleh otomatis dianggap sebagai manager"
            );
            $this->assertFalse(
                $user->hasAnyRole(['manager', UserRole::Administrator->value]),
                "Role {$role->value} tidak boleh lolos guard manager/administrator"
            );
        }
    }

    /** @test */
    public function technician_role_has_gis_permissions(): void
    {
        foreach (['gis.view', 'olt.view', 'odc.view', 'odp.view'] as $perm) {
            $this->assertContains(
                $perm,
                UserPermission::defaultTeknisiPermissions(),
                "Default permission Teknisi harus memuat {$perm}"
            );
        }

        $role = Role::where('name', UserRole::Teknisi->value)->first();
        $this->assertNotNull($role, 'Role teknisi harus ada (di-seed via SSOT)');

        foreach (['gis.view', 'olt.view', 'odc.view', 'odp.view'] as $perm) {
            $this->assertTrue(
                $role->permissions->contains('name', $perm),
                "Role teknisi harus memiliki permission {$perm}"
            );
        }
    }

    /** @test */
    public function system_roles_config_matches_userrole_enum(): void
    {
        $this->assertEqualsCanonicalizing(UserRole::allValues(), config('roles.system_roles'));
    }

    /** @test */
    public function permission_resolver_preserves_administrator_bypass(): void
    {
        $admin = $this->userWithRole(UserRole::Administrator->value);

        $this->assertTrue(PermissionResolver::resolve($admin, 'anything.at.all'));
        $this->assertTrue($admin->hasPermission('role.manage'));
        $this->assertTrue($admin->isSuperAdmin());
    }
}
