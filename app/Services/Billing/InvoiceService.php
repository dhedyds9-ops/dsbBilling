<?php

namespace App\Services\Billing;

use App\Models\Billing\Invoice;
use App\Repositories\Billing\InvoiceItemRepository;
use App\Repositories\Billing\InvoiceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Src\Domain\Billing\Events\InvoiceCreatedEvent;
use Src\Domain\Billing\Events\InvoicePaidEvent;
use Src\Domain\Billing\Events\InvoiceOverdueEvent;

class InvoiceService
{
    public function __construct(
        protected InvoiceRepository $invoiceRepository,
        protected InvoiceItemRepository $invoiceItemRepository,
    ) {}

    public function findInvoiceById(int $id): ?Invoice
    {
        return $this->invoiceRepository->find($id);
    }

    /**
     * Kunci baris CustomerService (atau Customer) di dalam transaksi agar dua job/request
     * tidak dapat lolos pengecekan duplikat secara bersamaan (race condition).
     */
    public function lockBillingScope(int $customerId, ?int $customerServiceId = null): void
    {
        if ($customerServiceId) {
            \App\Models\Customer\CustomerService::withoutGlobalScopes()
                ->whereKey($customerServiceId)
                ->lockForUpdate()
                ->first();
            return;
        }

        \App\Models\CRM\Customer::withoutGlobalScopes()
            ->whereKey($customerId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Cari invoice aktif (tidak dihapus / dibatalkan) untuk layanan & periode bulan yang sama
     * guna mencegah pembuatan tagihan ganda pada siklus berjalan.
     */
    public function findExistingInvoiceForServicePeriod(
        int $customerId,
        ?int $customerServiceId,
        \DateTimeInterface $periodDate,
        bool $excludeVoucherOrders = true
    ): ?Invoice {
        $year = (int) $periodDate->format('Y');
        $month = (int) $periodDate->format('m');

        $base = Invoice::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereNotIn('status', ['cancelled', 'void', 'draft'])
            ->whereYear('issue_date', $year)
            ->whereMonth('issue_date', $month);

        if ($excludeVoucherOrders) {
            $base->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('voucher_orders')
                    ->whereColumn('voucher_orders.invoice_id', 'invoices.id');
            });
        }

        if ($customerServiceId) {
            $direct = (clone $base)
                ->where('customer_service_id', $customerServiceId)
                ->first();

            if ($direct) {
                return $direct;
            }

            // Fallback untuk invoice legacy/manual (customer_service_id NULL) hanya jika customer memiliki <= 1 layanan aktif (tidak terhapus)
            $serviceCount = \App\Models\Customer\CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->whereNull('deleted_at')
                ->where('customer_id', $customerId)
                ->count();

            if ($serviceCount <= 1) {
                return (clone $base)
                    ->where('customer_id', $customerId)
                    ->whereNull('customer_service_id')
                    ->first();
            }

            return null;
        }

        return $base->where('customer_id', $customerId)->first();
    }

    public function createInvoice(
        int $customerId,
        int $userId,
        array $items = [],
        ?\DateTimeInterface $issueDate = null,
        ?\DateTimeInterface $dueDate = null,
        ?string $invoiceNumber = null,
        ?int $contractId = null,
        string $currency = 'IDR',
        string $status = 'unpaid',
        ?int $customerServiceId = null,
        bool $preventDuplicateInPeriod = false,
    ): Invoice {
        return DB::transaction(function () use (
            $customerId, $userId, $items, $issueDate, $dueDate,
            $invoiceNumber, $contractId, $currency, $status, $customerServiceId,
            $preventDuplicateInPeriod
        ) {
            $effectiveIssueDate = $issueDate ?? now();

            if ($preventDuplicateInPeriod) {
                $this->lockBillingScope($customerId, $customerServiceId);
                $existing = $this->findExistingInvoiceForServicePeriod(
                    $customerId,
                    $customerServiceId,
                    $effectiveIssueDate
                );
                if ($existing) {
                    return $existing->load('items');
                }
            }
            $resolvedInvoiceNumber = $invoiceNumber ?? 'INV-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(6));

            $totalAmount = 0.0;
            foreach ($items as $itemData) {
                $totalAmount += round(($itemData['quantity'] ?? 1) * ($itemData['unit_price'] ?? 0), 2);
            }
            $totalAmount = round($totalAmount, 2);

            // Fetch customer profile and optional specific service to resolve settlement prices, reseller_id, and branch_id
            $customer = \App\Models\CRM\Customer::withoutGlobalScopes()->with('customerServices.serviceProfile')->find($customerId);
            $customerService = $customerServiceId
                ? \App\Models\Customer\CustomerService::withoutGlobalScopes()->with('serviceProfile')->find($customerServiceId)
                : null;

            $invoice = $this->invoiceRepository->create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customerId,
                'contract_id' => $contractId,
                'customer_service_id' => $customerServiceId,
                'invoice_number' => $resolvedInvoiceNumber,
                'issue_date' => $effectiveIssueDate,
                'due_date' => $dueDate ?? now()->addDays((int) \App\Models\Setting::getValue('billing.due_days', 7)),
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'currency' => $currency,
                'status' => $status,
                'item_details' => $this->normalizeItemDetails($items),
                'reseller_id' => $customerService?->reseller_id ?? ($customer?->reseller_id ?? null),
                'branch_id' => $customerService?->branch_id ?? ($customer?->branch_id ?? null),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
            $sp = $customerService?->serviceProfile
                ?? ($customer && $customer->customerServices->isNotEmpty() ? $customer->customerServices->first()->serviceProfile : null);

            $insertData = $this->buildInvoiceItemRows($invoice, $items, $userId, $sp);
            if (!empty($insertData)) {
                \App\Models\Billing\InvoiceItem::insert($insertData);
            }

            Event::dispatch(new InvoiceCreatedEvent(
                $invoice->uuid,
                $invoice->customer_id,
                $invoice->contract_id ?? 0,
            ));

            return $invoice->load('items');
        });
    }

    public function updateInvoice(
        Invoice $invoice,
        int $customerId,
        int $userId,
        array $items = [],
        ?\DateTimeInterface $issueDate = null,
        ?\DateTimeInterface $dueDate = null,
        ?string $invoiceNumber = null,
        ?int $contractId = null,
        ?string $currency = null,
        ?string $status = null,
    ): Invoice {
        return DB::transaction(function () use (
            $invoice, $customerId, $userId, $items, $issueDate, $dueDate,
            $invoiceNumber, $contractId, $currency, $status
        ) {
            $totalAmount = 0.0;
            foreach ($items as $itemData) {
                $totalAmount += round(($itemData['quantity'] ?? 1) * ($itemData['unit_price'] ?? 0), 2);
            }
            $totalAmount = round($totalAmount, 2);

            $invoice->update([
                'customer_id' => $customerId,
                'contract_id' => $contractId ?? $invoice->contract_id,
                'customer_service_id' => (int) $invoice->customer_id === $customerId
                    && ($contractId === null || (int) $invoice->contract_id === $contractId)
                    ? $invoice->customer_service_id
                    : null,
                'invoice_number' => $invoiceNumber ?? $invoice->invoice_number,
                'issue_date' => $issueDate ?? $invoice->issue_date,
                'due_date' => $dueDate ?? $invoice->due_date,
                'total_amount' => $totalAmount,
                'currency' => $currency ?? $invoice->currency,
                'status' => $status ?? $invoice->status,
                'item_details' => $this->normalizeItemDetails($items),
                'updated_by' => $userId,
            ]);

            $invoice->items()->delete();

            // Fetch customer profile to get settlement prices if missing
            $customer = \App\Models\CRM\Customer::with('customerServices.serviceProfile')->find($customerId);
            $sp = $customer && $customer->customerServices->isNotEmpty()
                ? $customer->customerServices->first()->serviceProfile
                : null;

            $insertData = $this->buildInvoiceItemRows($invoice, $items, $userId, $sp);
            if (!empty($insertData)) {
                \App\Models\Billing\InvoiceItem::insert($insertData);
            }

            return $invoice->load('items');
        });
    }

    /**
     * Build invoice_items insert rows with SSOT reseller commission settlement pricing.
     */
    private function buildInvoiceItemRows(Invoice $invoice, array $items, int $userId, $sp): array
    {
        $defOwner = $sp ? ($sp->owner_settlement_price ?: $sp->owner_price) : 0;
        $defBranch = $sp ? $sp->branch_settlement_price : 0;
        $rawReseller = $sp ? ($sp->reseller_settlement_price ?: $sp->reseller_price) : 0;
        $resellerUser = $invoice->reseller_id ? \App\Models\User::find($invoice->reseller_id) : null;
        $commissionSvc = app(\App\Services\Keuangan\ResellerCommissionService::class);

        $insertData = [];
        $now = now();
        foreach ($items as $itemData) {
            $unitPrice = (float) ($itemData['unit_price'] ?? 0);
            $subtotal = round(($itemData['quantity'] ?? 1) * $unitPrice, 2);
            $resolvedResellerPrice = $itemData['reseller_settlement_price'] ?? (
                $invoice->reseller_id
                    ? $commissionSvc->resolveResellerSettlementPrice($unitPrice, (float) $rawReseller, $resellerUser)
                    : (float) $rawReseller
            );

            $insertData[] = [
                'uuid' => (string) Str::uuid(),
                'invoice_id' => $invoice->id,
                'description' => $itemData['description'],
                'quantity' => $itemData['quantity'] ?? 1,
                'unit_price' => $unitPrice,
                'owner_settlement_price' => $itemData['owner_settlement_price'] ?? $defOwner,
                'branch_settlement_price' => $itemData['branch_settlement_price'] ?? $defBranch,
                'reseller_settlement_price' => $resolvedResellerPrice,
                'subtotal' => $subtotal,
                'created_by' => $userId,
                'updated_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $insertData;
    }

    public function applyPayment(int $invoiceId, float $amount, int $userId): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $amount, $userId) {
            $invoice = Invoice::lockForUpdate()->find($invoiceId);
            if (!$invoice) {
                throw new \Exception("Invoice not found.");
            }

            // Prevent floating point errors using round with 2 decimal precision
            $newPaidAmount = round($invoice->paid_amount + $amount, 2);
            $status = $newPaidAmount >= round($invoice->total_amount, 2) ? 'paid' : 'partial';

            $invoice->update([
                'paid_amount' => $newPaidAmount,
                'status' => $status,
                'updated_by' => $userId,
            ]);

            Event::dispatch(new InvoicePaidEvent(
                $invoice->uuid,
                $invoice->customer_id,
                $amount,
            ));

            return $invoice;
        });
    }

    public function markAsOverdue(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->status !== 'overdue') {
            $invoice->update([
                'status' => 'overdue',
                'updated_by' => $userId,
            ]);

            Event::dispatch(new InvoiceOverdueEvent(
                $invoice->uuid,
                $invoice->customer_id,
                $invoice->total_amount,
            ));
        }

        return $invoice;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeItemDetails(array $items): array
    {
        return array_map(function (array $itemData): array {
            $quantity = (int) ($itemData['quantity'] ?? 1);
            $unitPrice = (float) ($itemData['unit_price'] ?? 0);

            return [
                'description' => (string) ($itemData['description'] ?? ''),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => $quantity * $unitPrice,
            ];
        }, $items);
    }
}
