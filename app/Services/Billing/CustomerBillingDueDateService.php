<?php

namespace App\Services\Billing;

use App\Jobs\Billing\ReactivateCustomerJob;
use App\Models\AuditLog;
use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\Customer\CustomerService;
use App\Models\User;
use App\Enums\UserRole;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CustomerBillingDueDateService
{
    /**
     * Get resolved due date for CustomerService.
     *
     * SSOT: Invoice due_date adalah sumber kebenaran karena engine auto-suspend
     * (ProcessAutoSuspend) menggunakan invoice.due_date untuk memicu isolir.
     * Urutan prioritas:
     *  1. Invoice open yang tertaut ke layanan ini, lalu invoice legacy yang dapat dicocokkan
     *  2. Subscription.next_billing_date (siklus berikutnya — di-advance saat invoice dibuat
     *     & saat jatuh tempo digeser manual)
     *  3. Fallback cache di CustomerService.attributes['due_date'] (layanan legacy tanpa subscription)
     *
     * Catatan: cache attributes sengaja DITARUH SETELAH subscription agar form tidak
     * menampilkan tanggal periode yang sudah lunas (cache tidak di-refresh saat pembayaran).
     */
    public function getDueDate(CustomerService $customerService): ?string
    {
        // Explicit service-linked invoices take precedence over legacy customer invoices.
        $invoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->where('customer_id', $customerService->customer_id)
            ->where('customer_service_id', $customerService->id)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->latest('due_date')
            ->first();

        if (!$invoice) {
            $invoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->whereNull('deleted_at')
                ->with('items')
                ->where('customer_id', $customerService->customer_id)
                ->whereNull('customer_service_id')
                ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
                ->latest('due_date')
                ->get()
                ->first(fn (Invoice $candidate) => $this->invoiceMatchesCustomerService($candidate, $customerService));
        }

        if ($invoice && $invoice->due_date) {
            return $invoice->due_date->format('Y-m-d');
        }

        // 2. Subscription.next_billing_date — SSOT siklus berikutnya.
        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $customerService->id)
            ->first();

        if ($subscription && $subscription->next_billing_date) {
            return $subscription->next_billing_date->format('Y-m-d');
        }

        // 3. Komputasi siklus berikutnya dari invoice terakhir yang LUNAS untuk layanan
        //    tanpa Subscription (mis. hotspot yang dibuat di luar alur provisioning).
        //    Mencegah form menampilkan tanggal periode yang sudah lunas (cache stale).
        $lastPaidInvoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->with('items')
            ->where('customer_id', $customerService->customer_id)
            ->where('status', 'paid')
            ->where(function ($q) use ($customerService) {
                $q->where('customer_service_id', $customerService->id)
                  ->orWhereNull('customer_service_id');
            })
            ->latest('due_date')
            ->get()
            ->first(fn (Invoice $candidate) => $this->invoiceMatchesCustomerService($candidate, $customerService));

        if ($lastPaidInvoice) {
            $base = $lastPaidInvoice->due_date ?? $lastPaidInvoice->issue_date;
            if ($base) {
                $cycle = $subscription?->billing_cycle ?: 'monthly';
                $next = Carbon::parse($base)->copy();
                do {
                    switch ($cycle) {
                        case 'weekly':
                            $next->addWeek();
                            break;
                        case 'biweekly':
                            $next->addWeeks(2);
                            break;
                        case 'quarterly':
                            $next->addMonthsNoOverflow(3);
                            break;
                        case 'yearly':
                            $next->addYearNoOverflow();
                            break;
                        default:
                            $next->addMonthNoOverflow();
                            break;
                    }
                } while ($next->lessThan(Carbon::today()));

                return $next->format('Y-m-d');
            }
        }

        // 4. Fallback cache di CustomerService.attributes (layanan legacy tanpa subscription & invoice).
        $attrs = $customerService->attributes;
        if (is_array($attrs) && !empty($attrs['due_date'])) {
            return Carbon::parse($attrs['due_date'])->format('Y-m-d');
        }

        return null;
    }

    /**
     * Check if user is authorized to manage due date for this service.
     */
    public function canManageDueDate(?User $user, CustomerService $customerService): bool
    {
        if (!$user) {
            return false;
        }

        // Administrator / SuperAdmin always authorized
        if ($user->isSuperAdmin() || $user->roles->contains('name', UserRole::Administrator->value) || $user->roles->contains('name', 'admin')) {
            return true;
        }

        // Branch Isolation: if user belongs to a specific branch, service must match
        if (!empty($user->branch_id) && !empty($customerService->branch_id)) {
            if ((int)$user->branch_id !== (int)$customerService->branch_id) {
                return false;
            }
        }

        // Reseller Isolation: reseller can only manage their own customers
        if ($user->roles->contains('name', UserRole::Reseller->value) || !empty($user->getEffectiveResellerId())) {
            $effectiveResellerId = $user->getEffectiveResellerId();
            if ((int)$customerService->reseller_id !== (int)$effectiveResellerId) {
                return false;
            }
            return true;
        }

        // Technicians or NOC staff without billing permission should never manage billing due dates
        if ($user->roles->contains('name', UserRole::Teknisi->value) || $user->roles->contains('name', 'teknisi') || $user->roles->contains('name', 'noc')) {
            return $user->hasPermission('invoice.update');
        }

        // Staff / Manager permissions check
        if ($user->hasPermission('invoice.update') || $user->hasPermission('customer.update')) {
            return true;
        }

        if ($user->roles->whereIn('name', [UserRole::Manager->value, UserRole::Kasir->value])->isNotEmpty()) {
            return true;
        }

        return false;
    }

    /**
     * Update customer service due date, corresponding subscription, and open invoices.
     * Paid invoices are IMMUTABLE and never modified.
     * No duplicate invoices are generated.
     * MikroTik credentials and device configurations are untouched.
     *
     * @throws AuthorizationException
     */
    public function updateDueDate(
        CustomerService $customerService,
        string $newDueDate,
        ?string $reason = null,
        ?int $actorId = null
    ): array {
        $actorId = $actorId ?? auth()->id() ?? 1;
        $actor = User::find($actorId);

        if (!$this->canManageDueDate($actor, $customerService)) {
            throw new AuthorizationException('Anda tidak memiliki izin billing untuk mengubah tanggal jatuh tempo pelanggan ini.');
        }

        $parsedNewDueDate = Carbon::parse($newDueDate)->format('Y-m-d');
        $oldDueDate = $this->getDueDate($customerService);

        $result = DB::transaction(function () use ($customerService, $parsedNewDueDate, $oldDueDate, $reason, $actorId) {
            // 1. Update CustomerService attributes
            $attrs = is_array($customerService->attributes) ? $customerService->attributes : [];
            $attrs['due_date'] = $parsedNewDueDate;
            $customerService->attributes = $attrs;
            $customerService->updated_by = $actorId;
            $customerService->save();

            // 2. Update Subscription next_billing_date
            $subscription = Subscription::withoutGlobalScopes()
                ->where('customer_service_id', $customerService->id)
                ->first();

            if ($subscription) {
                $subscription->update([
                    'next_billing_date' => Carbon::parse($parsedNewDueDate),
                    'updated_by' => $actorId,
                ]);
            }

            // 3. Update open invoices, including partial payments. Paid invoices stay immutable.
            //    Saat jatuh tempo digeser ke hari ini/masa depan, invoice yang tadinya overdue
            //    dikembalikan ke unpaid agar tidak lagi memicu isolir otomatis.
            $movedForward = Carbon::parse($parsedNewDueDate)->greaterThanOrEqualTo(Carbon::today());

            $openInvoices = Invoice::withoutGlobalScopes()
                ->with('items')
                ->where('customer_id', $customerService->customer_id)
                ->where(function ($query) use ($customerService) {
                    $query->where('customer_service_id', $customerService->id)
                        ->orWhereNull('customer_service_id');
                })
                ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
                ->get();

            $updatedInvoicesCount = 0;
            $representativeInvoice = null;

            foreach ($openInvoices as $invoice) {
                if (!$this->invoiceMatchesCustomerService($invoice, $customerService)) {
                    continue;
                }

                $payload = [
                    'due_date' => Carbon::parse($parsedNewDueDate),
                    'updated_by' => $actorId,
                ];

                if ($movedForward && $invoice->status === 'overdue') {
                    $payload['status'] = 'unpaid';
                }

                $invoice->update($payload);
                $updatedInvoicesCount++;
                $representativeInvoice = $invoice;
            }

            // 4. Auto-reaktivasi: bila jatuh tempo digeser ke depan dan tidak ada lagi tagihan
            //    lewat jatuh tempo, layanan yang ter-isolir dipulihkan agar kembali aktif
            //    mengikuti jatuh tempo baru (SSOT reaktivasi: ReactivateCustomerJob).
            $reactivated = $this->reactivateIfEligible($customerService, $movedForward, $representativeInvoice);

            // 5. Record Audit Log
            AuditLog::create([
                'auditable_type' => CustomerService::class,
                'auditable_id' => $customerService->id,
                'event' => 'due_date_updated',
                'old_values' => ['due_date' => $oldDueDate],
                'new_values' => ['due_date' => $parsedNewDueDate],
                'user_id' => $actorId,
                'ip_address' => request()?->ip() ?? '127.0.0.1',
                'user_agent' => request()?->userAgent() ?? 'System',
                'notes' => $reason ?: 'Perubahan tanggal jatuh tempo layanan billing',
            ]);

            return [
                'success' => true,
                'old_due_date' => $oldDueDate,
                'new_due_date' => $parsedNewDueDate,
                'updated_invoices_count' => $updatedInvoicesCount,
                'customer_service_id' => $customerService->id,
                'reactivated' => $reactivated,
            ];
        });

        // Bila jatuh tempo digeser ke tanggal lampau, jalankan isolir segera melalui
        // engine SSOT agar status layanan konsisten tanpa menunggu proses terjadwal.
        $result['isolation'] = $this->suspendIfPastDue($customerService, $parsedNewDueDate);

        return $result;
    }

    /**
     * Jalankan isolir on-demand bila jatuh tempo baru sudah lewat (sebelum hari ini).
     *
     * @return array{scanned:int,suspended:int,skipped:int,failed:int,errors:array<int,string>}|null
     */
    protected function suspendIfPastDue(CustomerService $customerService, string $newDueDate): ?array
    {
        if (!Carbon::parse($newDueDate)->lt(Carbon::today())) {
            return null;
        }

        try {
            return app(BillingAutomationService::class)
                ->suspendOverdueForCustomer($customerService->customer_id);
        } catch (\Throwable $e) {
            Log::error('updateDueDate isolir on-demand gagal', [
                'customer_service_id' => $customerService->id,
                'err' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Pulihkan layanan yang ter-isolir ketika jatuh tempo digeser ke depan.
     *
     * Syarat: jatuh tempo baru >= hari ini, layanan berstatus suspended, dan
     * tidak ada lagi tagihan (unpaid/pending/overdue/partial) yang lewat jatuh tempo.
     */
    protected function reactivateIfEligible(
        CustomerService $customerService,
        bool $movedForward,
        ?Invoice $representativeInvoice
    ): bool {
        if (!$movedForward || $customerService->status !== 'suspended') {
            return false;
        }

        $stillOverdue = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customerService->customer_id)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->whereDate('due_date', '<', Carbon::today())
            ->exists();

        if ($stillOverdue) {
            return false;
        }

        $invoice = $representativeInvoice
            ?? Invoice::withoutGlobalScopes()
                ->with('items')
                ->where('customer_id', $customerService->customer_id)
                ->where(function ($query) use ($customerService) {
                    $query->where('customer_service_id', $customerService->id)
                        ->orWhereNull('customer_service_id');
                })
                ->latest('id')
                ->get()
                ->first(fn (Invoice $candidate) => $this->invoiceMatchesCustomerService($candidate, $customerService));

        if (!$invoice) {
            return false;
        }

        ReactivateCustomerJob::dispatch($invoice, $customerService->id)->afterCommit();

        return true;
    }

    /**
     * Determine if an invoice corresponds to the given CustomerService,
     * particularly when a customer has multiple services.
     */
    protected function invoiceMatchesCustomerService(Invoice $invoice, CustomerService $customerService): bool
    {
        if ($invoice->customer_service_id !== null) {
            return (int) $invoice->customer_service_id === (int) $customerService->id;
        }

        // If customer only has 1 service, all their invoices match
        $totalServices = CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customerService->customer_id)
            ->count();

        if ($totalServices <= 1) {
            return true;
        }

        // Multiple services: match by contract_id if distinct
        if (!empty($invoice->contract_id) && !empty($customerService->contract_id)) {
            if ((int) $invoice->contract_id !== (int) $customerService->contract_id) {
                return false;
            }

            // If contract matches and not shared with other services, it's a match
            $sharedContract = CustomerService::withoutGlobalScopes()
                ->where('contract_id', $customerService->contract_id)
                ->where('id', '!=', $customerService->id)
                ->exists();

            if (!$sharedContract) {
                return true;
            }
        }

        // Check if invoice items or item_details match service profile name or username
        $serviceProfileName = $customerService->serviceProfile?->name;
        $username = $customerService->username;

        // Check relational items
        if ($invoice->relationLoaded('items') || $invoice->items()->exists()) {
            foreach ($invoice->items as $item) {
                $desc = strtolower($item->description ?? '');
                if ($serviceProfileName && str_contains($desc, strtolower($serviceProfileName))) {
                    return true;
                }
                if ($username && str_contains($desc, strtolower($username))) {
                    return true;
                }
            }
        }

        // Check item_details array
        if (is_array($invoice->item_details)) {
            foreach ($invoice->item_details as $item) {
                $desc = strtolower($item['description'] ?? '');
                if ($serviceProfileName && str_contains($desc, strtolower($serviceProfileName))) {
                    return true;
                }
                if ($username && str_contains($desc, strtolower($username))) {
                    return true;
                }
            }
        }

        // Do not assign an ambiguous legacy invoice to an arbitrary service.
        return false;
    }
}
