<?php

use Illuminate\Database\Migrations\Migration;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\Permission;

/**
 * Migration: Koreksi pemberian izin GIS ke role Teknisi.
 *
 * LATAR BELAKANG (Bug SSOT):
 *  Migration 2026_11_18_125000 mencari Role dengan name 'technician', padahal
 *  SSOT (UserRole::Teknisi) menamai role ini 'teknisi'. Akibatnya blok assign
 *  izin GIS menjadi no-op (silently skipped) pada database yang sudah berjalan.
 *
 * Migration ini bersifat idempoten: hanya menambahkan (syncWithoutDetaching)
 * izin gis.view, odp.view, odc.view, olt.view ke role 'teknisi' bila belum ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $names = ['gis.view', 'odp.view', 'odc.view', 'olt.view'];

        $permissionIds = collect($names)->map(function (string $name) {
            return Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => 'Lihat ' . strtoupper(explode('.', $name)[0])]
            )->id;
        })->all();

        $techRole = Role::where('name', UserRole::Teknisi->value)->first();
        if ($techRole) {
            $techRole->permissions()->syncWithoutDetaching($permissionIds);
        }
    }

    public function down(): void
    {
        // Non-destruktif: izin GIS pada role Teknisi dibiarkan tetap ada.
    }
};
