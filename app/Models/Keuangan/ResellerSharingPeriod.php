<?php

namespace App\Models\Keuangan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ResellerSharingPeriod extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'title',
        'start_date',
        'end_date',
        'allocation_mode',
        'revenue_basis',
        'total_member_revenue',
        'total_voucher_revenue',
        'total_revenue',
        'total_expense',
        'total_net',
        'settings_snapshot',
        'status',
        'locked_by',
        'locked_at',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'total_member_revenue' => 'decimal:2',
        'total_voucher_revenue' => 'decimal:2',
        'total_revenue' => 'decimal:2',
        'total_expense' => 'decimal:2',
        'total_net' => 'decimal:2',
        'settings_snapshot' => 'array',
        'locked_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(ResellerSharingLine::class, 'period_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(ResellerSharingExpense::class, 'period_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(ResellerSharingLedgerEntry::class, 'period_id');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
