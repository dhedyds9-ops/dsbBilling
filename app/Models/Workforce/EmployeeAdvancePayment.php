<?php

namespace App\Models\Workforce;

use App\Models\Finance\JournalEntry;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EmployeeAdvancePayment — satu baris pelunasan kasbon (potong gaji / tunai / transfer).
 *
 * Isolasi tenant diwarisi dari parent EmployeeAdvance (akses selalu lewat parent).
 */
class EmployeeAdvancePayment extends Model
{
    use HasFactory;

    protected $table = 'employee_advance_payments';

    protected $fillable = [
        'employee_advance_id',
        'payroll_id',
        'installment_no',
        'amount',
        'method',
        'paid_at',
        'journal_entry_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'installment_no' => 'integer',
        'amount'         => 'decimal:2',
        'paid_at'        => 'date',
    ];

    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'employee_advance_id');
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
