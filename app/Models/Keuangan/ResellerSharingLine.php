<?php

namespace App\Models\Keuangan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResellerSharingLine extends Model
{
    protected $fillable = [
        'period_id',
        'line_type',
        'reseller_id',
        'reseller_name',
        'member_revenue',
        'voucher_revenue',
        'total_revenue',
        'share_percent',
        'expense_share',
        'net_amount',
        'destination_label',
    ];

    protected $casts = [
        'member_revenue' => 'decimal:2',
        'voucher_revenue' => 'decimal:2',
        'total_revenue' => 'decimal:2',
        'share_percent' => 'decimal:4',
        'expense_share' => 'decimal:2',
        'net_amount' => 'decimal:2',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(ResellerSharingPeriod::class, 'period_id');
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }
}
