<?php

namespace App\Models\ISP;

use App\Traits\HasResellerScope;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Support\Carbon;

class Voucher extends Model
 {
    use HasResellerScope;

    use \App\Traits\HasBranchScope;
    use HasFactory, SoftDeletes, MassPrunable;

    protected $table = 'vouchers';

    protected $fillable = [
        'uuid',
        'code',
        'voucher_pool_id',
        'service_profile_id',
        'nas_device_id',
        'reseller_id',   // Reseller yang menerbitkan voucher ini (rename dari owner_id)
        'hotspot_user_id',
        'status',
        'type',
        'bind_on_login',
        'fee_seller',    // Dihitung otomatis dari SettlementCalculator, JANGAN diinput manual
        'login_method',
        'code_combination',
        'activated_at',
        'expires_at',
        'validity_days',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'activated_at' => 'datetime',
        'expires_at' => 'datetime',
        'bind_on_login' => 'boolean',
        'fee_seller' => 'decimal:2',
    ];

    public function voucherPool()
    {
        return $this->belongsTo(VoucherPool::class);
    }

    public function serviceProfile()
    {
        return $this->belongsTo(\App\Models\ISP\ServiceProfile::class);
    }

    public function hotspotUser()
    {
        return $this->belongsTo(HotspotUser::class);
    }

    public function customer()
    {
        // If the voucher is used by a hotspot user, get the customer from there
        return $this->hasOneThrough(
            \App\Models\CRM\Customer::class,
            HotspotUser::class,
            'id', // Foreign key on HotspotUser...
            'id', // Foreign key on Customer...
            'hotspot_user_id', // Local key on Voucher...
            'customer_service_id' // Local key on HotspotUser...
        )->with('customerService');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function nasDevice()
    {
        return $this->belongsTo(NasDevice::class);
    }

    /**
     * Reseller yang menerbitkan/memiliki voucher ini.
     * Rename dari owner_id untuk kejelasan semantik bisnis.
     * Reseller adalah financial actor (role=reseller).
     */
    public function reseller()
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    /**
     * Alias backward-compatible untuk relasi reseller.
     * Digunakan oleh VoucherPrintController, VoucherExport, dan template
     * voucher legacy yang masih memakai nama "owner" (sebelum di-refactor
     * menjadi "reseller" untuk kejelasan semantik).
     */
    public function owner()
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    /**
     * Alias untuk createdBy (backward-compatible & short-hand di blade).
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Hitung waktu kedaluwarsa (jatuh tempo) voucher berdasarkan "masa aktif"
     * yang dikonfigurasi pada Service Profile (paket) — SSOT masa aktif voucher.
     *
     * Logika mengikuti perhitungan sisi RADIUS (RadiusAccountingStateMachine)
     * agar jatuh tempo yang tampil di web/mobile konsisten dengan yang ditegakkan RADIUS.
     * Mengembalikan null jika masa aktif tidak dikonfigurasi (unlimited).
     */
    public function resolveValidityExpiry(?CarbonInterface $base = null): ?Carbon
    {
        $base = $base ? Carbon::instance($base) : now();
        $sp = $this->serviceProfile ?? $this->voucherPool?->serviceProfile;

        $unit = strtolower((string) ($sp?->validity_unit ?: ($sp?->duration_unit ?: '')));

        if ($unit === 'hours' || $unit === 'hour') {
            $dur = (int) ($sp?->validity_hours ?: ($sp?->duration_value ?: ($this->validity_days ? $this->validity_days * 24 : 0)));

            return $dur > 0 ? $base->copy()->addHours($dur) : null;
        }

        if ($unit === 'months' || $unit === 'month') {
            $dur = (int) ($sp?->validity_days ? (int) ($sp->validity_days / 30) : ($sp?->duration_value ?: 1));

            return $base->copy()->addMonths(max(1, $dur));
        }

        if ($unit === 'days' || $unit === 'day') {
            $dur = (int) ($this->validity_days ?: ($sp?->validity_days ?: ($sp?->duration_value ?: 0)));

            return $dur > 0 ? $base->copy()->addDays($dur) : null;
        }

        // Unit tidak dikenali: resolusi fallback jam → hari → validity_days voucher.
        if ((int) ($sp?->validity_hours ?? 0) > 0) {
            return $base->copy()->addHours((int) $sp->validity_hours);
        }
        if ((int) ($sp?->validity_days ?? 0) > 0) {
            return $base->copy()->addDays((int) $sp->validity_days);
        }
        if ((int) ($this->validity_days ?? 0) > 0) {
            return $base->copy()->addDays((int) $this->validity_days);
        }

        return null;
    }

    /**
     * Tentukan query model mana yang sudah usang dan boleh di-prune (hard delete).
     * Akan dijalankan otomatis jika schedule model:prune diaktifkan di Console/Kernel.
     */
    public function prunable()
    {
        return static::where(function ($query) {
            // Hapus voucher yang sudah kedaluwarsa lebih dari 1 tahun
            $query->where('status', 'expired')
                  ->where('expires_at', '<=', now()->subYear());
        })->orWhere(function ($query) {
            // Atau voucher yang sudah dihapus (soft-delete) dari UI lebih dari 1 tahun yang lalu
            $query->onlyTrashed()
                  ->where('deleted_at', '<=', now()->subYear());
        });
    }
}
