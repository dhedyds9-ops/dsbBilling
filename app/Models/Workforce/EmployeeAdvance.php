<?php

namespace App\Models\Workforce;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use App\Traits\HasBranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Src\Domain\Workforce\Enums\AdvanceStatus;

/**
 * EmployeeAdvance — Kasbon / Pinjaman Karyawan (SSOT).
 *
 * Field turunan (outstanding_amount, paid_installments, status) dikelola oleh
 * App\Services\Workforce\EmployeeAdvanceService, bukan input bebas.
 */
class EmployeeAdvance extends Model
{
    use HasFactory, SoftDeletes, HasBranchScope;

    protected $table = 'employee_advances';

    protected $fillable = [
        'employee_id',
        'code',
        'principal_amount',
        'installment_amount',
        'total_installments',
        'paid_installments',
        'outstanding_amount',
        'request_date',
        'reason',
        'status',
        'method',
        'approved_by',
        'approved_at',
        'disbursed_at',
        'branch_id',
        'reseller_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'principal_amount'   => 'decimal:2',
        'installment_amount' => 'decimal:2',
        'outstanding_amount' => 'decimal:2',
        'total_installments' => 'integer',
        'paid_installments'  => 'integer',
        'request_date'       => 'date',
        'approved_at'        => 'datetime',
        'disbursed_at'       => 'datetime',
        'status'             => AdvanceStatus::class,
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EmployeeAdvancePayment::class, 'employee_advance_id')->orderBy('installment_no');
    }

    /** Kasbon yang sudah cair & masih ada sisa utang. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', AdvanceStatus::DISBURSED->value)
            ->where('outstanding_amount', '>', 0);
    }

    /** Kasbon yang masih membuka siklus (pending/approved/disbursed). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [
            AdvanceStatus::PENDING->value,
            AdvanceStatus::APPROVED->value,
            AdvanceStatus::DISBURSED->value,
        ]);
    }

    public function getRemainingInstallmentsAttribute(): int
    {
        return max(0, (int) $this->total_installments - (int) $this->paid_installments);
    }
}
