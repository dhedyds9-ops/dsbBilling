<?php

namespace App\Models\Keuangan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerSharingExpense extends Model
{
    protected $fillable = [
        'period_id',
        'range_start_date',
        'range_end_date',
        'category',
        'expense_role',
        'expense_date',
        'amount',
        'notes',
        'source_type',
        'source_expense_id',
        'source_ref_id',
        'created_by',
    ];

    protected $casts = [
        'range_start_date' => 'date',
        'range_end_date' => 'date',
        'expense_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(ResellerSharingPeriod::class, 'period_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
