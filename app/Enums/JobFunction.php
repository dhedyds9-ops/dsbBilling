<?php

namespace App\Enums;

enum JobFunction: string
{
    case NOC = 'NOC';
    case TECHNICIAN = 'TECHNICIAN';
    case PENGURUS = 'PENGURUS';
    case SALES = 'SALES';

    public function label(): string
    {
        return match($this) {
            self::NOC           => 'NOC',
            self::TECHNICIAN    => 'Technician',
            self::PENGURUS      => 'Pengurus',
            self::SALES         => 'Sales',
        };
    }

    public function detailedLabel(): string
    {
        return $this->label();
    }

    /**
     * Daftar posisi standar khusus ISP (dsBilling).
     * MStore GTWash hanya ada di aplikasi MStore dan TIDAK dimasukkan ke dsBilling.
     */
    public static function ispPositions(): array
    {
        return [
            'Admin Gudang / Logistik',
            'Kepala Gudang',
            'Teknisi Lapangan',
            'NOC / Monitoring',
            'Customer Service',
            'Kasir Billing',
            'Marketing Internet',
            'Staf Administrasi',
        ];
    }

    /**
     * Backward-compatibility alias.
     */
    public static function allPositions(): array
    {
        return self::ispPositions();
    }

    /**
     * Resolusi otomatis JobFunction berdasarkan nama posisi.
     */
    public static function resolveJobFunction(?string $position): self
    {
        $target = strtolower(trim((string) $position));

        if (str_contains($target, 'noc') || str_contains($target, 'monitoring') || str_contains($target, 'network')) {
            return self::NOC;
        }

        if (str_contains($target, 'teknisi') || str_contains($target, 'technician') || str_contains($target, 'lapangan') || str_contains($target, 'installer')) {
            return self::TECHNICIAN;
        }

        if (str_contains($target, 'sales') || str_contains($target, 'marketing') || str_contains($target, 'penjualan') || str_contains($target, 'promosi')) {
            return self::SALES;
        }

        return self::PENGURUS;
    }

    /**
     * Divisi pada dsBilling selalu Layanan Internet & Jaringan.
     */
    public static function resolveDivision(?string $position = null): string
    {
        $target = strtolower(trim((string) $position));
        if (str_contains($target, 'gudang') || str_contains($target, 'logistik')) {
            return 'Inventaris & Logistik';
        }
        return 'Layanan Internet & Jaringan';
    }

    /**
     * Sinkronisasi default job_title, job_function, dan division berdasarkan role sistem.
     *
     * @return array{job_title: ?string, job_function: ?string, division: string}|null
     */
    public static function resolveDefaultsForRole(string $roleName): ?array
    {
        return match ($roleName) {
            UserRole::AdminGudang->value => [
                'job_title' => 'Admin Gudang / Logistik',
                'job_function' => self::PENGURUS->value,
                'division' => 'Logistik & Gudang',
            ],
            UserRole::Kasir->value => [
                'job_title' => 'Kasir Billing',
                'job_function' => self::PENGURUS->value,
                'division' => 'Layanan Internet & Jaringan',
            ],
            UserRole::CustomerService->value => [
                'job_title' => 'Customer Service',
                'job_function' => self::PENGURUS->value,
                'division' => 'Layanan Internet & Jaringan',
            ],
            UserRole::Noc->value => [
                'job_title' => 'NOC / Monitoring',
                'job_function' => self::NOC->value,
                'division' => 'Layanan Internet & Jaringan',
            ],
            UserRole::Teknisi->value => [
                'job_title' => 'Teknisi Lapangan',
                'job_function' => self::TECHNICIAN->value,
                'division' => 'Layanan Internet & Jaringan',
            ],
            UserRole::Marketing->value => [
                'job_title' => 'Marketing Internet',
                'job_function' => self::SALES->value,
                'division' => 'Layanan Internet & Jaringan',
            ],
            UserRole::Administrator->value => [
                'job_title' => 'Super Administrator',
                'job_function' => self::PENGURUS->value,
                'division' => 'Manajemen & IT',
            ],
            UserRole::Manager->value => [
                'job_title' => 'Manager Operasional',
                'job_function' => self::PENGURUS->value,
                'division' => 'Manajemen & IT',
            ],
            UserRole::Reseller->value => [
                'job_title' => null,
                'job_function' => null,
                'division' => 'Kemitraan & Reseller',
            ],
            UserRole::Customer->value => [
                'job_title' => null,
                'job_function' => null,
                'division' => 'Pelanggan',
            ],
            default => null,
        };
    }
}
