<?php

namespace App\Services\CustomerPortal;

use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceItem;
use App\Models\Payment\Payment;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class CustomerBillingService
{
    public const EXCLUDED_STATUSES = ['draft', 'cancelled', 'void'];

    protected function baseCustomerInvoiceQuery(int $customerId)
    {
        return Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->where('customer_id', $customerId)
            ->whereNotIn('status', self::EXCLUDED_STATUSES);
    }

    public function getPaginatedInvoices(int $customerId, int $perPage = 10): LengthAwarePaginator
    {
        return $this->baseCustomerInvoiceQuery($customerId)
            ->with('items')
            ->latest('due_date')
            ->latest('id')
            ->paginate($perPage);
    }

    public function getInvoiceDetails(int $customerId, int $invoiceId): ?Invoice
    {
        return $this->baseCustomerInvoiceQuery($customerId)
            ->with([
                'items',
                'payments',
                'customer' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->where('id', $invoiceId)
            ->first();
    }

    public function getPaymentHistory(int $customerId, int $perPage = 10): LengthAwarePaginator
    {
        return Payment::with('invoice')
            ->whereHas('invoice', fn ($q) => $q
                ->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->whereNull('deleted_at')
                ->where('customer_id', $customerId))
            ->latest('payment_date')
            ->paginate($perPage);
    }
}

