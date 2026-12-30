<?php

namespace App\Models\Billing;

use App\Traits\HasResellerScope;

use App\Models\CRM\Customer;
use App\Models\User;
use App\Models\Payment\Payment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
 {
    use HasResellerScope;

    use \App\Traits\HasBranchScope;
    use HasFactory, SoftDeletes;

    /**
     * Status invoice yang dianggap masih terutang (belum lunas).
     *
     * SSOT definisi "invoice terbuka" — dipakai engine isolir, penentuan tampilan
     * jatuh tempo, dan perubahan jatuh tempo agar tidak ada perbedaan definisi.
     * `pending` mengikuti form Invoice (default) = tagihan terbit & belum dibayar.
     */
    public const OUTSTANDING_STATUSES = ['unpaid', 'pending', 'overdue', 'partial'];

    protected $fillable = [
        'uuid',
        'customer_id',
        'contract_id',
        'customer_service_id',
        'invoice_number',
        'issue_date',
        'due_date',
        'grace_period_until',
        'total_amount',
        'paid_amount',
        'currency',
        'status',
        'item_details',
        'reseller_id',
        'branch_id',
        'created_by',
        'updated_by',
    ];

    protected static function booted()
    {
        static::creating(function ($invoice) {
            if ($invoice->customer_id) {
                $customer = Customer::withoutGlobalScopes()->find($invoice->customer_id);
                if ($customer) {
                    if (empty($invoice->reseller_id)) {
                        $invoice->reseller_id = $customer->reseller_id;
                    }
                    if (empty($invoice->branch_id)) {
                        $invoice->branch_id = $customer->branch_id;
                    }
                }
            }
        });
    }

    protected $casts = [
        'issue_date' => 'datetime',
        'due_date' => 'datetime',
        'grace_period_until' => 'datetime',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'item_details' => 'array',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function contract()
    {
        return $this->belongsTo(\App\Models\CRM\Contract::class, 'contract_id');
    }

    public function customerService()
    {
        return $this->belongsTo(\App\Models\Customer\CustomerService::class, 'customer_service_id');
    }

    public function reseller()
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    public function branch()
    {
        return $this->belongsTo(\App\Models\Master\Branch::class, 'branch_id');
    }

    public function payments()
    {
        return $this->belongsToMany(Payment::class, 'invoice_payment')->withTimestamps();
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Dapatkan Subtotal invoice dari rincian items atau total
     */
    public function getSubtotalAttribute(): float
    {
        if ($this->relationLoaded('items') && $this->items->isNotEmpty()) {
            return (float) $this->items->sum('subtotal');
        }
        if (!empty($this->item_details) && is_array($this->item_details)) {
            $sum = 0.0;
            foreach ($this->item_details as $item) {
                $sum += (float) ($item['subtotal'] ?? (($item['quantity'] ?? 1) * ($item['unit_price'] ?? 0)));
            }
            if ($sum > 0) {
                return $sum;
            }
        }
        return (float) ($this->total_amount ?? 0);
    }

    /**
     * Dapatkan Service Profile paket internet terkait invoice ini
     */
    public function getServiceProfileAttribute(): ?\App\Models\ISP\ServiceProfile
    {
        if ($this->contract_id) {
            $cs = \App\Models\Customer\CustomerService::with('serviceProfile')
                ->where('contract_id', $this->contract_id)
                ->first();
            if ($cs && $cs->serviceProfile) {
                return $cs->serviceProfile;
            }
        }

        if ($this->customer_id) {
            $cs = \App\Models\Customer\CustomerService::with('serviceProfile')
                ->where('customer_id', $this->customer_id)
                ->latest()
                ->first();
            if ($cs && $cs->serviceProfile) {
                return $cs->serviceProfile;
            }
        }

        return null;
    }

    /**
     * Dapatkan Layanan Pelanggan (CustomerService) terkait invoice ini
     */
    public function getCustomerServiceAttribute(): ?\App\Models\Customer\CustomerService
    {
        if ($this->customer_service_id) {
            if ($this->relationLoaded('customerService')) {
                $loaded = $this->getRelation('customerService');
                if ($loaded) {
                    return $loaded;
                }
            }
            $direct = \App\Models\Customer\CustomerService::with(['serviceProfile'])
                ->find($this->customer_service_id);
            if ($direct) {
                return $direct;
            }
        }

        if ($this->contract_id) {
            $cs = \App\Models\Customer\CustomerService::with(['serviceProfile'])
                ->where('contract_id', $this->contract_id)
                ->first();
            if ($cs) {
                return $cs;
            }
        }

        if ($this->customer_id) {
            return \App\Models\Customer\CustomerService::with(['serviceProfile'])
                ->where('customer_id', $this->customer_id)
                ->latest()
                ->first();
        }

        return null;
    }

    /**
     * Cek apakah invoice masih dalam grace period.
     *
     * Prioritas:
     *  1. Janji Bayar eksplisit per-invoice (grace_period_until diisi dari UI "Janji Bayar").
     *  2. Grace period global (billing.grace_period_days) dihitung dari due_date.
     */
    public function hasActiveGracePeriod(): bool
    {
        if (!empty($this->grace_period_until)) {
            return now()->lessThanOrEqualTo(
                \Illuminate\Support\Carbon::parse($this->grace_period_until)->endOfDay()
            );
        }

        $graceDays = (int) \App\Models\Setting::getValue('billing.grace_period_days', 0);
        if ($graceDays <= 0 || empty($this->due_date)) {
            return false;
        }

        $graceEnd = $this->due_date->copy()->addDays($graceDays)->endOfDay();
        return now()->lessThanOrEqualTo($graceEnd);
    }

    /**
     * Tanggal berakhirnya masa Janji Bayar (untuk ditampilkan ke user).
     */
    public function gracePeriodEndDate(): ?\Illuminate\Support\Carbon
    {
        if (!empty($this->grace_period_until)) {
            return \Illuminate\Support\Carbon::parse($this->grace_period_until)->endOfDay();
        }

        $graceDays = (int) \App\Models\Setting::getValue('billing.grace_period_days', 0);
        if ($graceDays <= 0 || empty($this->due_date)) {
            return null;
        }

        return $this->due_date->copy()->addDays($graceDays)->endOfDay();
    }

    /**
     * SSOT: apakah pelanggan masih memiliki tagihan menunggak yang seharusnya
     * menahan reaktivasi layanan (buka isolir).
     *
     * Definisi tunggal untuk semua jalur (pembayaran, ubah jatuh tempo):
     *  - status termasuk tagihan terbuka (Invoice::OUTSTANDING_STATUSES)
     *  - sudah lewat jatuh tempo (due_date < hari ini)
     *  - BUKAN dalam masa grace / Janji Bayar — selaras dengan engine isolir
     *    yang menghormati grace, sehingga pelanggan yang membayar tagihan lama
     *    tidak "tertahan" oleh invoice yang masih dalam masa tenggang.
     *
     * @param  int       $customerId
     * @param  int|null  $excludeInvoiceId  invoice yang baru saja dibayar (dikecualikan)
     */
    public static function customerHasBlockingOverdue(int $customerId, ?int $excludeInvoiceId = null): bool
    {
        $query = static::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->where('customer_id', $customerId)
            ->whereIn('status', self::OUTSTANDING_STATUSES)
            ->whereDate('due_date', '<', now()->toDateString());

        if ($excludeInvoiceId) {
            $query->where('id', '!=', $excludeInvoiceId);
        }

        return $query->get(['id', 'due_date', 'grace_period_until'])
            ->contains(fn (self $invoice) => ! $invoice->hasActiveGracePeriod());
    }
}
