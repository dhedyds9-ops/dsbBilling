<?php

namespace App\Models\Keuangan;

use App\Models\Billing\Invoice;
use App\Models\CRM\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesCommissionEntry extends Model
{
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'sales_id',
        'invoice_id',
        'customer_id',
        'payout_id',
        'entry_date',
        'description',
        'base_amount',
        'percent',
        'amount',
        'status',
        'source_type',
        'created_by',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'base_amount' => 'decimal:2',
        'percent' => 'decimal:4',
        'amount' => 'decimal:2',
    ];

    public function sales(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(SalesCommissionPayout::class, 'payout_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
