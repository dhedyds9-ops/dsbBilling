<?php

namespace Src\Domain\Workforce\Enums;

/**
 * AdvanceStatus — Status siklus hidup Kasbon Karyawan.
 *
 * Alur normal: pending → approved → disbursed → paid
 * Cabang: rejected (ditolak), cancelled (dibatalkan sebelum cair).
 */
enum AdvanceStatus: string
{
    case PENDING   = 'pending';
    case APPROVED  = 'approved';
    case DISBURSED = 'disbursed';
    case PAID      = 'paid';
    case REJECTED  = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'Menunggu Persetujuan',
            self::APPROVED  => 'Disetujui',
            self::DISBURSED => 'Sudah Dicairkan',
            self::PAID      => 'Lunas',
            self::REJECTED  => 'Ditolak',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    /**
     * Status yang masih "terbuka" — memblokir pengajuan kasbon baru untuk pegawai yang sama.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::PENDING, self::APPROVED, self::DISBURSED], true);
    }

    /**
     * Status aktif: dana sudah cair dan masih ada sisa utang.
     */
    public function isActive(): bool
    {
        return $this === self::DISBURSED;
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::PENDING   => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400',
            self::APPROVED  => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-400',
            self::DISBURSED => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400',
            self::PAID      => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400',
            self::REJECTED  => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400',
            self::CANCELLED => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
        };
    }

    /**
     * Semua nilai status sebagai array string. Berguna untuk validasi.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
