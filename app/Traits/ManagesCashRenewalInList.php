<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Services\Billing\CustomerRenewalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Aksi UI bersama (Admin & Portal Reseller) untuk tombol
 * "Perpanjang & Bayar Cash" pada daftar PPPoE, Hotspot, Customer, dan Customer360.
 */
trait ManagesCashRenewalInList
{
    public bool $showCashRenewModal = false;
    public ?int $cashRenewTargetId = null;
    public ?int $cashRenewCsId = null;
    public string $cashRenewTitle = '';
    public string $cashRenewSubtitle = '';
    public string $cashRenewMode = 'new_cycle';
    public array $cashRenewOpenInvoices = [];
    public $cashRenewAmount = 0;
    public string $cashRenewMethod = 'cash';
    public string $cashRenewNextDueDate = '';
    public string $cashRenewNotes = '';
    public bool $cashRenewIsSuspended = false;

    public function openCashRenewModal(?int $id = null): void
    {
        $targetId = $id ?? (property_exists($this, 'customerId') ? (int) $this->customerId : 0);
        if ($targetId <= 0) {
            $this->flashCashRenewError('Data pelanggan tidak ditemukan.');
            return;
        }

        try {
            $ctx = $this->resolveCashRenewalTarget($targetId);
            /** @var CustomerService|null $cs */
            $cs = $ctx['cs'];
            if (!$cs) {
                $this->flashCashRenewError('Layanan pelanggan (CustomerService) belum terhubung ke paket billing.');
                return;
            }

            $renewalService = app(CustomerRenewalService::class);
            if (!$renewalService->canRenew(Auth::user(), $cs)) {
                $this->flashCashRenewError('Anda tidak memiliki izin billing untuk memperpanjang layanan ini.');
                return;
            }

            $preview = $renewalService->previewRenewal($cs);

            $this->cashRenewTargetId = $targetId;
            $this->cashRenewCsId = $cs->id;
            $this->cashRenewTitle = (string) ($ctx['customer']?->name ?? $cs->username ?? 'Pelanggan');
            $this->cashRenewSubtitle = trim(($ctx['username'] ?: ($cs->username ?? '-')) . ' • ' . $preview['package_name']);
            $this->cashRenewMode = $preview['mode'];
            $this->cashRenewOpenInvoices = $preview['open_invoices'];
            $this->cashRenewAmount = $preview['default_amount'];
            $this->cashRenewMethod = 'cash';
            $this->cashRenewNextDueDate = $preview['suggested_next_due_date'];
            $this->cashRenewNotes = '';
            $this->cashRenewIsSuspended = $preview['is_suspended'];
            $this->showCashRenewModal = true;
        } catch (Throwable $e) {
            $this->flashCashRenewError('Gagal memuat detail perpanjangan: ' . $e->getMessage());
        }
    }

    public function closeCashRenewModal(): void
    {
        $this->showCashRenewModal = false;
        $this->cashRenewTargetId = null;
        $this->cashRenewCsId = null;
        $this->cashRenewTitle = '';
        $this->cashRenewSubtitle = '';
        $this->cashRenewMode = 'new_cycle';
        $this->cashRenewOpenInvoices = [];
        $this->cashRenewAmount = 0;
        $this->cashRenewMethod = 'cash';
        $this->cashRenewNextDueDate = '';
        $this->cashRenewNotes = '';
        $this->cashRenewIsSuspended = false;
    }

    public function submitCashRenew(): void
    {
        $this->validate([
            'cashRenewAmount' => 'required|numeric|min:0',
            'cashRenewMethod' => 'required|in:cash,bank_transfer,qris',
            'cashRenewNextDueDate' => 'nullable|date',
            'cashRenewNotes' => 'nullable|string|max:255',
        ], [
            'cashRenewAmount.required' => 'Nominal pembayaran wajib diisi.',
            'cashRenewAmount.numeric' => 'Nominal pembayaran harus berupa angka.',
            'cashRenewAmount.min' => 'Nominal pembayaran tidak boleh negatif.',
        ]);

        $actorId = Auth::id();
        if (!$actorId) {
            abort(403, 'Autentikasi diperlukan.');
        }

        $targetId = (int) ($this->cashRenewTargetId ?? 0);
        if ($targetId <= 0) {
            $this->flashCashRenewError('Target pelanggan tidak valid.');
            $this->closeCashRenewModal();
            return;
        }

        try {
            $ctx = $this->resolveCashRenewalTarget($targetId);
            $cs = $this->cashRenewCsId
                ? CustomerService::withoutGlobalScopes()->find((int) $this->cashRenewCsId)
                : $ctx['cs'];

            if (!$cs || (int) $cs->customer_id !== (int) ($ctx['customer']?->id ?? $cs->customer_id)) {
                $this->flashCashRenewError('Layanan pelanggan tidak ditemukan.');
                $this->closeCashRenewModal();
                return;
            }

            $result = app(CustomerRenewalService::class)->renewWithCash(
                cs: $cs,
                actorId: (int) $actorId,
                amount: (float) $this->cashRenewAmount,
                paymentMethod: $this->cashRenewMethod,
                notes: $this->cashRenewNotes !== '' ? $this->cashRenewNotes : null,
                nextDueDate: $this->cashRenewNextDueDate !== '' ? $this->cashRenewNextDueDate : null,
            );

            $invNumber = $result['invoice']?->invoice_number ?? '-';
            $dueFormatted = \Carbon\Carbon::parse($result['next_due_date'])->format('d/m/Y');
            $amountFormatted = 'Rp ' . number_format((float) $result['amount_paid'], 0, ',', '.');
            $label = $result['mode'] === 'pay_existing'
                ? "Tagihan {$invNumber} dilunasi ({$amountFormatted}). Layanan aktif & jatuh tempo berikutnya: {$dueFormatted}."
                : "Perpanjangan cash berhasil ({$invNumber}, {$amountFormatted}). Layanan aktif hingga {$dueFormatted}.";

            $this->closeCashRenewModal();

            if (method_exists($this, 'getCustomer')) {
                try {
                    $this->getCustomer()->refresh();
                } catch (Throwable) {}
            }

            session()->flash('success', $label);
            $this->dispatch('toast', type: 'success', message: $label);
        } catch (AuthorizationException $e) {
            $this->flashCashRenewError($e->getMessage());
        } catch (Throwable $e) {
            $this->flashCashRenewError('Gagal memproses pembayaran perpanjangan: ' . $e->getMessage());
        }
    }

    /**
     * @return array{customer: ?Customer, cs: ?CustomerService, username: string}
     */
    protected function resolveCashRenewalTarget(int $id): array
    {
        if (method_exists($this, 'resolvePortalModalContext')) {
            $ctx = $this->resolvePortalModalContext($id);
            $customer = $ctx['customer'];
            $cs = $ctx['cs'];

            $serviceType = property_exists($this, 'portalServiceType') ? (string) $this->portalServiceType : 'customer';
            if ($serviceType === 'customer' && $customer && $customer->customerServices->count() > 1) {
                $suspended = $customer->customerServices->first(function (CustomerService $item): bool {
                    return $item->status === 'suspended'
                        || $item->suspended_at !== null
                        || ($item->pppoeUser && $item->pppoeUser->status === 'suspended')
                        || ($item->hotspotUser && $item->hotspotUser->status === 'suspended');
                });
                if ($suspended) {
                    $cs = $suspended;
                }
            }

            return [
                'customer' => $customer,
                'cs' => $cs,
                'username' => (string) ($ctx['networkUser']?->username ?? $cs?->username ?? ''),
            ];
        }

        $isResellerScoped = str_contains(static::class, 'ResellerPortal\\');
        $ownerId = $isResellerScoped ? Auth::user()?->getEffectiveResellerId() : null;

        $customer = Customer::withoutGlobalScopes()
            ->with([
                'customerServices' => fn ($q) => $q->withoutGlobalScopes()->with(['pppoeUser', 'hotspotUser', 'serviceProfile']),
            ])
            ->findOrFail($id);

        if ($isResellerScoped && (!$ownerId || ((int) ($customer->reseller_id ?? 0) !== (int) $ownerId && (int) ($customer->created_by ?? 0) !== (int) $ownerId))) {
            abort(403, 'Anda tidak memiliki akses ke pelanggan ini.');
        }

        $cs = $customer->customerServices->first(fn (CustomerService $item) => $item->status === 'suspended' || $item->suspended_at !== null)
            ?? $customer->customerServices->firstWhere('status', 'active')
            ?? $customer->customerServices->first();

        return [
            'customer' => $customer,
            'cs' => $cs,
            'username' => (string) ($cs?->pppoeUser?->username ?? $cs?->hotspotUser?->username ?? $cs?->username ?? ''),
        ];
    }

    private function flashCashRenewError(string $message): void
    {
        session()->flash('error', $message);
        $this->dispatch('toast', type: 'error', message: $message);
    }
}
