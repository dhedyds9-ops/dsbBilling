<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\Payment\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SSOT untuk Perpanjangan Layanan & Pembayaran Tunai (Cash Renewal)
 * pada menu PPPoE, Hotspot, dan Pelanggan (Admin & Portal Reseller).
 */
class CustomerRenewalService
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly PaymentService $paymentService,
        private readonly SubscriptionService $subscriptionService,
        private readonly CustomerBillingDueDateService $dueDateService,
    ) {}

    /**
     * Cek hak akses operator untuk menerbitkan/melunasi perpanjangan layanan ini.
     */
    public function canRenew(?User $user, CustomerService $cs): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->hasRole(UserRole::Administrator->value) || $user->hasRole('admin')) {
            return true;
        }

        if (!empty($user->branch_id) && !empty($cs->branch_id)) {
            if ((int) $user->branch_id !== (int) $cs->branch_id) {
                return false;
            }
        }

        if ($user->hasRole(UserRole::Reseller->value) || !empty($user->getEffectiveResellerId())) {
            $effectiveResellerId = (int) $user->getEffectiveResellerId();
            $customer = $cs->relationLoaded('customer')
                ? $cs->customer
                : Customer::withoutGlobalScopes()->find($cs->customer_id);
            $pppoe = $cs->relationLoaded('pppoeUser') ? $cs->pppoeUser : $cs->pppoeUser()->withoutGlobalScopes()->first();
            $hotspot = $cs->relationLoaded('hotspotUser') ? $cs->hotspotUser : $cs->hotspotUser()->withoutGlobalScopes()->first();

            return (int) ($cs->reseller_id ?? 0) === $effectiveResellerId
                || (int) ($cs->created_by ?? 0) === $effectiveResellerId
                || (int) ($customer?->reseller_id ?? 0) === $effectiveResellerId
                || (int) ($customer?->created_by ?? 0) === $effectiveResellerId
                || (int) ($pppoe?->reseller_id ?? 0) === $effectiveResellerId
                || (int) ($hotspot?->reseller_id ?? 0) === $effectiveResellerId;
        }

        if ($user->hasPermission('invoice.create')
            || $user->hasPermission('invoice.update')
            || $user->hasPermission('payment.create')
            || $user->hasPermission('customer.update')) {
            return true;
        }

        return $user->roles->whereIn('name', [
            UserRole::Manager->value,
            UserRole::Kasir->value,
            UserRole::CustomerService->value,
        ])->isNotEmpty();
    }

    /**
     * Ambil ringkasan tagihan / siklus sebelum konfirmasi perpanjangan cash.
     *
     * @return array{
     *   mode: string,
     *   open_invoices: array<int, array<string, mixed>>,
     *   default_amount: float,
     *   billing_cycle: string,
     *   current_due_date: ?string,
     *   suggested_next_due_date: string,
     *   is_suspended: bool,
     *   package_name: string,
     * }
     */
    public function previewRenewal(CustomerService $cs): array
    {
        $cs->loadMissing([
            'customer' => fn ($q) => $q->withoutGlobalScopes(),
            'serviceProfile' => fn ($q) => $q->withoutGlobalScopes(),
            'pppoeUser' => fn ($q) => $q->withoutGlobalScopes(),
            'hotspotUser' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $cs->id)
            ->first();

        $serviceProfile = $cs->serviceProfile
            ?? $cs->pppoeUser?->serviceProfile
            ?? $cs->hotspotUser?->serviceProfile;

        $billingCycle = (string) ($subscription?->billing_cycle
            ?: $cs->pppoeUser?->billing_cycle
            ?: $cs->hotspotUser?->billing_cycle
            ?: 'monthly');

        $openInvoices = $this->findOpenInvoicesForService($cs);
        $currentDueDate = $this->dueDateService->getDueDate($cs);

        $isFreePackage = $serviceProfile && ($serviceProfile->is_free || (float) ($serviceProfile->base_price ?? 0) === 0.0);
        $packagePrice = $isFreePackage ? 0.0 : (float) ($subscription?->recurring_price ?: ($serviceProfile?->base_price ?? 0));

        if ($openInvoices->isNotEmpty()) {
            $mode = 'pay_existing';
            $defaultAmount = round((float) $openInvoices->sum(fn (Invoice $inv) => max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount)), 2);
            $anchor = $subscription?->next_billing_date?->copy()
                ?? ($openInvoices->max('due_date') ? Carbon::parse($openInvoices->max('due_date')) : null)
                ?? Carbon::today();

            $suggestedNextDue = $anchor->greaterThan(Carbon::today())
                ? $anchor->copy()
                : $this->advanceToFutureCycle($anchor, $billingCycle);
        } else {
            $mode = 'new_cycle';
            $defaultAmount = round($packagePrice, 2);
            $baseDate = $currentDueDate ? Carbon::parse($currentDueDate) : ($subscription?->next_billing_date?->copy() ?? Carbon::today());
            $anchor = $baseDate->greaterThanOrEqualTo(Carbon::today()) ? $baseDate : Carbon::today();
            $suggestedNextDue = $this->advanceOneCycle($anchor, $billingCycle);
        }

        $isSuspended = in_array((string) $cs->status, CustomerService::SUSPENDED_STATUSES, true)
            || $cs->suspended_at !== null
            || in_array((string) ($cs->customer?->status ?? ''), CustomerService::SUSPENDED_STATUSES, true)
            || in_array((string) ($cs->pppoeUser?->status ?? ''), CustomerService::SUSPENDED_STATUSES, true)
            || in_array((string) ($cs->hotspotUser?->status ?? ''), CustomerService::SUSPENDED_STATUSES, true);

        return [
            'mode' => $mode,
            'open_invoices' => $openInvoices->map(fn (Invoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'status' => $inv->status,
                'due_date' => $inv->due_date ? $inv->due_date->format('d/m/Y') : '-',
                'total_amount' => (float) $inv->total_amount,
                'paid_amount' => (float) $inv->paid_amount,
                'remaining' => max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount),
            ])->values()->all(),
            'default_amount' => $defaultAmount,
            'billing_cycle' => $billingCycle,
            'current_due_date' => $currentDueDate,
            'suggested_next_due_date' => $suggestedNextDue->format('Y-m-d'),
            'is_suspended' => $isSuspended,
            'package_name' => (string) ($serviceProfile?->name ?? 'Paket Internet'),
        ];
    }

    /**
     * Terbitkan invoice perpanjangan (tanpa pelunasan langsung) untuk tombol "Terbitkan Invoice Renew".
     *
     * @throws AuthorizationException
     */
    public function createRenewalInvoice(CustomerService $cs, int $actorId): Invoice
    {
        $actor = User::find($actorId);
        if (!$this->canRenew($actor, $cs)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk menerbitkan tagihan perpanjangan layanan ini.');
        }

        return DB::transaction(function () use ($cs, $actorId): Invoice {
            $this->invoiceService->lockBillingScope((int) $cs->customer_id, (int) $cs->id);

            $openInvoices = $this->findOpenInvoicesForService($cs, lockForUpdate: true);
            if ($openInvoices->isNotEmpty()) {
                return $openInvoices->first();
            }

            $preview = $this->previewRenewal($cs);
            $contract = $this->ensureContract($cs, $actorId);
            $subscription = $this->ensureSubscription($cs, $contract, $preview['billing_cycle'], $actorId);
            $dueDate = Carbon::parse($preview['suggested_next_due_date']);
            $unitPrice = (float) ($subscription?->recurring_price ?: ($cs->serviceProfile?->base_price ?? 0));

            return $this->invoiceService->createInvoice(
                customerId: (int) $cs->customer_id,
                userId: $actorId,
                items: [
                    [
                        'description' => 'Renew Langganan ' . $preview['package_name'],
                        'quantity' => 1,
                        'unit_price' => $unitPrice,
                    ],
                ],
                issueDate: now(),
                dueDate: $dueDate,
                invoiceNumber: null,
                contractId: $contract->id,
                currency: 'IDR',
                status: $unitPrice <= 0 ? 'paid' : 'unpaid',
                customerServiceId: $cs->id,
            );
        });
    }

    /**
     * Perpanjang / lunasi layanan secara tunai (atau transfer/QRIS manual) dalam satu langkah:
     *  - Jika ada invoice terbuka -> lunasi invoice tersebut & buka isolir otomatis
     *  - Jika tidak ada invoice terbuka (termasuk kasus terisolir tanpa invoice) ->
     *    buat Contract/Subscription bila belum ada, terbitkan invoice baru, langsung
     *    lunasi cash, perpanjang jatuh tempo, dan aktifkan layanan kembali.
     *
     * @return array{mode: string, invoice: Invoice, payment: ?Payment, next_due_date: string, amount_paid: float}
     * @throws AuthorizationException
     */
    public function renewWithCash(
        CustomerService $cs,
        int $actorId,
        ?float $amount = null,
        string $paymentMethod = 'cash',
        ?string $notes = null,
        ?string $nextDueDate = null
    ): array {
        $actor = User::find($actorId);
        if (!$this->canRenew($actor, $cs)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk memproses pembayaran perpanjangan layanan ini.');
        }

        return DB::transaction(function () use ($cs, $actorId, $amount, $paymentMethod, $notes, $nextDueDate): array {
            $preview = $this->previewRenewal($cs);
            $contract = $this->ensureContract($cs, $actorId);
            $subscription = $this->ensureSubscription($cs, $contract, $preview['billing_cycle'], $actorId);

            $targetDueDate = !empty($nextDueDate)
                ? Carbon::parse($nextDueDate)->startOfDay()
                : Carbon::parse($preview['suggested_next_due_date'])->startOfDay();

            $openInvoices = $this->findOpenInvoicesForService($cs, lockForUpdate: true);
            $payment = null;

            if ($openInvoices->isNotEmpty()) {
                $mode = 'pay_existing';
                $totalRemaining = round((float) $openInvoices->sum(fn (Invoice $inv) => max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount)), 2);
                $payAmount = $amount !== null ? round((float) $amount, 2) : $totalRemaining;

                if ($totalRemaining > 0 && $payAmount <= 0) {
                    throw new \InvalidArgumentException('Nominal pembayaran harus lebih dari Rp 0.');
                }

                $invoiceIds = $openInvoices->pluck('id')->all();
                /** @var Invoice $primaryInvoice */
                $primaryInvoice = $openInvoices->first();

                if ($payAmount > 0) {
                    $payment = $this->paymentService->createPayment(
                        customerId: (int) $cs->customer_id,
                        amount: $payAmount,
                        userId: $actorId,
                        invoiceIds: $invoiceIds,
                        currency: 'IDR',
                        method: $paymentMethod,
                        status: 'success',
                        referenceNumber: 'RENEW-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4)),
                        gateway: 'manual',
                    );
                } else {
                    foreach ($openInvoices as $inv) {
                        $inv->update([
                            'status' => 'paid',
                            'updated_by' => $actorId,
                        ]);
                    }
                    $this->paymentService->handleInvoicePaid($primaryInvoice->fresh(), $actorId);
                }

                $fullySettled = $payAmount >= $totalRemaining;
                if ($fullySettled) {
                    $this->advanceBillingAnchor($cs, $subscription, $targetDueDate, $actorId);
                }

                $resultInvoice = $primaryInvoice->fresh();
                $recordedAmount = $payAmount;
            } else {
                $mode = 'new_cycle';
                $unitPrice = $amount !== null
                    ? max(0.0, round((float) $amount, 2))
                    : (float) $preview['default_amount'];

                $description = $unitPrice <= 0
                    ? "Perpanjangan Langganan {$preview['package_name']} (Gratis)"
                    : "Perpanjangan Langganan {$preview['package_name']}";

                $invoice = $this->invoiceService->createInvoice(
                    customerId: (int) $cs->customer_id,
                    userId: $actorId,
                    items: [
                        [
                            'description' => $description,
                            'quantity' => 1,
                            'unit_price' => $unitPrice,
                        ],
                    ],
                    issueDate: now(),
                    dueDate: $targetDueDate,
                    invoiceNumber: null,
                    contractId: $contract->id,
                    currency: 'IDR',
                    status: $unitPrice <= 0 ? 'paid' : 'unpaid',
                    customerServiceId: $cs->id,
                );

                if ($unitPrice > 0) {
                    $payment = $this->paymentService->createPayment(
                        customerId: (int) $cs->customer_id,
                        amount: $unitPrice,
                        userId: $actorId,
                        invoiceIds: [$invoice->id],
                        currency: 'IDR',
                        method: $paymentMethod,
                        status: 'success',
                        referenceNumber: 'RENEW-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4)),
                        gateway: 'manual',
                    );
                } else {
                    $this->paymentService->handleInvoicePaid($invoice, $actorId);
                }

                $this->advanceBillingAnchor($cs, $subscription, $targetDueDate, $actorId);

                $resultInvoice = $invoice->fresh();
                $recordedAmount = $unitPrice;
            }

            AuditLog::create([
                'auditable_type' => CustomerService::class,
                'auditable_id' => $cs->id,
                'event' => 'cash_renewal',
                'old_values' => ['due_date' => $preview['current_due_date']],
                'new_values' => [
                    'mode' => $mode,
                    'amount_paid' => $recordedAmount,
                    'payment_method' => $paymentMethod,
                    'invoice_number' => $resultInvoice?->invoice_number,
                    'next_due_date' => $targetDueDate->format('Y-m-d'),
                ],
                'user_id' => $actorId,
                'ip_address' => request()?->ip() ?? '127.0.0.1',
                'user_agent' => request()?->userAgent() ?? 'System',
                'notes' => $notes ?: 'Perpanjangan layanan & pembayaran ' . strtoupper($paymentMethod),
            ]);

            return [
                'mode' => $mode,
                'invoice' => $resultInvoice,
                'payment' => $payment,
                'next_due_date' => $targetDueDate->format('Y-m-d'),
                'amount_paid' => $recordedAmount,
            ];
        });
    }

    /**
     * @return Collection<int, Invoice>
     */
    protected function findOpenInvoicesForService(CustomerService $cs, bool $lockForUpdate = false): Collection
    {
        $query = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->with('items')
            ->where('customer_id', $cs->customer_id)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->orderBy('due_date', 'asc');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $candidates = $query->get();

        $totalServices = CustomerService::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->where('customer_id', $cs->customer_id)
            ->count();

        return $candidates->filter(function (Invoice $inv) use ($cs, $totalServices): bool {
            if ($inv->customer_service_id !== null) {
                return (int) $inv->customer_service_id === (int) $cs->id;
            }

            if ($totalServices <= 1) {
                return true;
            }

            if (!empty($inv->contract_id) && !empty($cs->contract_id) && (int) $inv->contract_id === (int) $cs->contract_id) {
                $sharedContract = CustomerService::withoutGlobalScopes()
                    ->where('contract_id', $cs->contract_id)
                    ->where('id', '!=', $cs->id)
                    ->exists();
                if (!$sharedContract) {
                    return true;
                }
            }

            $profileName = strtolower((string) ($cs->serviceProfile?->name ?? ''));
            $username = strtolower((string) ($cs->username ?? ''));
            foreach ($inv->items as $item) {
                $desc = strtolower((string) ($item->description ?? ''));
                if ($profileName !== '' && str_contains($desc, $profileName)) {
                    return true;
                }
                if ($username !== '' && str_contains($desc, $username)) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    protected function ensureContract(CustomerService $cs, int $actorId): Contract
    {
        if (!empty($cs->contract_id)) {
            $existing = Contract::withoutGlobalScopes()->find($cs->contract_id);
            if ($existing) {
                return $existing;
            }
        }

        $contract = Contract::withoutGlobalScopes()
            ->where('customer_id', $cs->customer_id)
            ->where('status', 'active')
            ->first()
            ?? Contract::withoutGlobalScopes()->where('customer_id', $cs->customer_id)->first();

        if (!$contract) {
            $contract = Contract::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $cs->customer_id,
                'contract_number' => 'CTR-' . strtoupper(Str::random(8)),
                'start_date' => now(),
                'status' => 'active',
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
        }

        if ((int) ($cs->contract_id ?? 0) !== (int) $contract->id) {
            $cs->forceFill(['contract_id' => $contract->id])->saveQuietly();
        }

        return $contract;
    }

    protected function ensureSubscription(CustomerService $cs, Contract $contract, string $billingCycle, int $actorId): ?Subscription
    {
        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $cs->id)
            ->first();

        if ($subscription) {
            return $subscription;
        }

        $profile = $cs->serviceProfile ?? $cs->pppoeUser?->serviceProfile ?? $cs->hotspotUser?->serviceProfile;
        $isFree = $profile && ($profile->is_free || (float) ($profile->base_price ?? 0) === 0.0);
        $price = $isFree ? 0.0 : (float) ($profile?->base_price ?? 0);

        return $this->subscriptionService->createSubscription(
            $cs,
            $contract,
            $price,
            $actorId,
            $billingCycle ?: 'monthly'
        );
    }

    protected function advanceBillingAnchor(CustomerService $cs, ?Subscription $subscription, Carbon $targetDueDate, int $actorId): void
    {
        if ($subscription) {
            $subscription->update([
                'status' => 'active',
                'last_billing_date' => now(),
                'next_billing_date' => $targetDueDate,
                'updated_by' => $actorId,
            ]);
        }

        $attrs = is_array($cs->attributes) ? $cs->attributes : [];
        $attrs['due_date'] = $targetDueDate->format('Y-m-d');
        $cs->forceFill([
            'attributes' => $attrs,
            'updated_by' => $actorId,
        ])->saveQuietly();
    }

    protected function advanceOneCycle(Carbon $base, string $billingCycle): Carbon
    {
        $next = $base->copy();

        return match ($billingCycle) {
            'weekly' => $next->addWeek(),
            'biweekly' => $next->addWeeks(2),
            'quarterly' => $next->addMonthsNoOverflow(3),
            'yearly' => $next->addYearNoOverflow(),
            default => $next->addMonthNoOverflow(),
        };
    }

    protected function advanceToFutureCycle(Carbon $base, string $billingCycle): Carbon
    {
        $next = $base->copy();
        $today = Carbon::today();

        do {
            $next = $this->advanceOneCycle($next, $billingCycle);
        } while ($next->lessThanOrEqualTo($today));

        return $next;
    }
}
