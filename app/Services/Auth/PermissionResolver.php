<?php

namespace App\Services\Auth;

use App\Enums\UserPermission;
use App\Models\User;

/**
 * PermissionResolver — SSOT tunggal untuk resolusi hak akses (permission) per-user.
 *
 * Dipisahkan dari App\Models\User agar logika otorisasi tidak tercampur dengan
 * model Eloquent (Thin Model). Dipanggil oleh User::hasPermission() dan Gate::before.
 *
 * URUTAN EVALUASI:
 *  1. Administrator bypass penuh (isSuperAdmin).
 *  2. Direct permission per-user (tabel permission_user) — bila ada, bersifat STRICT.
 *  3. Fallback berbasis role/jabatan (warehouse, kasir, CS, teknisi, reseller, marketing).
 *  4. Fallback permission dari role yang dimiliki user.
 */
class PermissionResolver
{
    public static function resolve(User $user, string $permission): bool
    {
        // 1. Bypass Administrator (Akses penuh seluruh sistem) — SSOT: isSuperAdmin()
        if ($user->isSuperAdmin()) {
            return true;
        }

        // 2. Kustomisasi Hak Akses Spesifik Per-User (Granular Custom Permissions).
        // Jika user memiliki direct permissions, maka hak akses dievaluasi STRICT
        // berdasarkan permissions yang diberikan (menghindari kebocoran via role).
        if ($user->directPermissions->isNotEmpty()) {
            return $user->directPermissions->contains('name', $permission);
        }

        // 3. Fallback berbasis role/jabatan bila tidak ada custom permissions.
        $title = strtolower((string) ($user->job_title ?? ''));

        if ($user->isWarehouseAdmin()) {
            return str_starts_with($permission, 'inventory.') || str_starts_with($permission, 'warehouse.');
        }

        if (str_contains($title, 'kasir') || str_contains($title, 'billing') || $user->hasRole('kasir')) {
            return str_starts_with($permission, 'invoice.')
                || str_starts_with($permission, 'payment.')
                || $permission === 'customer.view';
        }

        if (str_contains($title, 'customer service') || $title === 'cs' || $user->hasRole('customer_service')) {
            return str_starts_with($permission, 'customer.') || str_starts_with($permission, 'ticket.');
        }

        if ($user->isTechnician()) {
            return str_starts_with($permission, 'technician.')
                || str_starts_with($permission, 'workforce.')
                || in_array($permission, UserPermission::defaultTeknisiPermissions())
                || in_array($permission, [
                    'onu.view', 'onu.diagnose', 'onu.configure.wifi', 'onu.configure.wan',
                    'onu.reboot', 'inventory.custody', 'inventory.usage', 'inventory.return',
                    'inventory.requisition', 'technician.portal',
                ]);
        }

        if ($user->isReseller()) {
            if (in_array($permission, UserPermission::defaultResellerPermissions(), true)
                || in_array($permission, [
                    'onu.view', 'onu.diagnose', 'onu.reboot',
                    'reseller.portal', 'reseller.dashboard', 'reseller.view',
                ], true)) {
                return true;
            }
            foreach ($user->roles as $role) {
                if ($role->permissions->contains('name', $permission)) {
                    return true;
                }
            }
            return false;
        }

        if (str_contains($title, 'marketing') || str_contains($title, 'sales') || $user->hasRole('marketing')) {
            return str_starts_with($permission, 'crm.') || str_starts_with($permission, 'customer.');
        }

        // 4. Fallback permission dari role (staf umum / manager).
        foreach ($user->roles as $role) {
            if ($role->permissions->contains('name', $permission)) {
                return true;
            }
        }

        return false;
    }
}
