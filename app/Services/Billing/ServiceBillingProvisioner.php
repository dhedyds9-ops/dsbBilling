<?php

namespace App\Services\Billing;

use App\Models\Billing\Invoice;
use App\Models\Billing\Subscription;
use App\Models\CRM\Contract;
use App\Models\Customer\CustomerService;
use App\Models\ISP\ServiceProfile;
use Illuminate\Support\Carbon;

/**
 * Melengkapi "mesin penagih" (Subscription) dan invoice periode pertama untuk
 * CustomerService yang dibuat TANPA melewati wizard provisioning.
 *
 * Pipeline tagihan harian (billing:run-automation) hanya membaca tabel
 * `subscriptions`; tanpa Subscription, layanan tidak akan pernah ditagih.
 * Dipakai oleh: import massal hotspot dan perintah backfill data lama.
 *
 * Aturan harga/diskon sengaja dibuat identik dengan
 * ProvisioningService::activatePPPoEService()/activateHotspotService() agar hasil
 * penagihan konsisten dengan pelanggan yang didaftarkan lewat form.
 */
class ServiceBillingProvisioner
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected InvoiceService $invoiceService,
    ) {}

    /**
     * @return array{subscription: ?Subscription, invoice: ?Invoice, created_subscription: bool, created_invoice: bool}
     */
    public function ensure(
        CustomerService $customerService,
        int $userId,
        bool $createFirstInvoice = true,
        ?\DateTimeInterface $dueDate = null
    ): array {
        $result = [
            'subscription' => null,
            'invoice' => null,
            'created_subscription' => false,
            'created_invoice' => false,
        ];

        $serviceProfile = $customerService->serviceProfile;
        if (!$serviceProfile) {
            return $result;
        }

        $isFreePackage = $serviceProfile->is_free || (float) $serviceProfile->base_price === 0.0;
        $recurringPrice = $isFreePackage ? 0.0 : (float) ($serviceProfile->base_price ?? 0);

        // Paket tanpa harga dan tidak ditandai gratis: tidak ada yang bisa ditagih.
        if ($recurringPrice <= 0 && !$isFreePackage) {
            return $result;
        }

        $contract = $customerService->contract
            ?? Contract::withoutGlobalScopes()->where('customer_id', $customerService->customer_id)->first();

        if (!$contract) {
            return $result;
        }

        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $customerService->id)
            ->first();

        if ($subscription) {
            $result['subscription'] = $subscription;
        } else {
            $subscription = $this->subscriptionService->createSubscription(
                $customerService,
                $contract,
                $recurringPrice,
                $userId
            );
            $result['subscription'] = $subscription;
            $result['created_subscription'] = true;
        }

        if (!$createFirstInvoice) {
            return $result;
        }

        $hasInvoice = Invoice::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('customer_service_id', $customerService->id)
            ->exists();

        if ($hasInvoice) {
            return $result;
        }

        $invoiceStatus = $isFreePackage ? 'paid' : 'unpaid';
        $packageName = $serviceProfile->name ?? 'Bulanan';
        $itemDescription = $isFreePackage ? "Langganan {$packageName} (Gratis)" : "Langganan {$packageName}";

        $invoice = $this->invoiceService->createInvoice(
            $contract->customer_id,
            $userId,
            [
                [
                    'description' => $itemDescription,
                    'quantity' => 1,
                    'unit_price' => $recurringPrice,
                ],
            ],
            null,
            $dueDate ? Carbon::parse($dueDate) : null,
            null,
            $contract->id,
            'IDR',
            $invoiceStatus,
            $customerService->id,
        );

        if ($isFreePackage) {
            $invoice->update([
                'paid_amount' => 0,
                'paid_at' => now(),
                'payment_method' => 'free',
                'status' => 'paid',
            ]);
        }

        $result['invoice'] = $invoice;
        $result['created_invoice'] = true;

        if (empty($subscription->last_billing_date)) {
            $subscription->update([
                'last_billing_date' => $invoice->issue_date ?? now(),
            ]);
        }

        return $result;
    }

    /**
     * Sinkronkan harga berlangganan (recurring_price) Subscription dengan paket
     * layanan saat ini. Wajib dipanggil saat pelanggan ganti paket agar invoice
     * periode berikutnya memakai harga paket baru (bukan harga paket lama).
     *
     * Aturan harga identik dengan ProvisioningService: paket ditandai gratis
     * (is_free) atau base_price = 0 → recurring_price = 0. Selain itu → base_price.
     *
     * @return ?Subscription Subscription yang diupdate (null jika paket tidak ditemukan).
     */
    public function syncSubscriptionPrice(CustomerService $customerService): ?Subscription
    {
        $serviceProfile = $customerService->relationLoaded('serviceProfile')
            ? $customerService->serviceProfile
            : ($customerService->service_profile_id
                ? ServiceProfile::withoutGlobalScopes()->find($customerService->service_profile_id)
                : null);

        if (!$serviceProfile) {
            return null;
        }

        $isFreePackage = (bool) $serviceProfile->is_free || (float) ($serviceProfile->base_price ?? 0) === 0.0;
        $recurringPrice = $isFreePackage ? 0.0 : (float) ($serviceProfile->base_price ?? 0);

        $subscription = Subscription::withoutGlobalScopes()
            ->where('customer_service_id', $customerService->id)
            ->first();

        if ($subscription) {
            $subscription->update([
                'recurring_price' => $recurringPrice,
                'updated_by' => auth()->id() ?? 1,
            ]);
        }

        return $subscription;
    }
}
