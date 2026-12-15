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
     * Sejak revisi ini, method ini juga menyelaraskan invoice yang BELUM LUNAS
     * (unpaid/partial/overdue/pending) pada periode berjalan agar baris langganan
     * mengikuti paket baru. Invoice yang sudah LUNAS bersifat immutable dan tidak
     * pernah diubah.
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

        // SSOT: invoice periode berjalan yang belum lunas wajib ikut berubah
        // mengikuti paket baru (invoice lunas tidak pernah disentuh).
        $this->syncOutstandingInvoicesToPackage($customerService, $serviceProfile, $isFreePackage, $recurringPrice);

        return $subscription;
    }

    /**
     * Selaraskan baris langganan pada invoice yang belum lunas ke paket terbaru.
     *
     * Hanya menyentuh invoice yang tertaut langsung ke layanan ini
     * (customer_service_id) dan berstatus outstanding. Baris langganan dikenali
     * dari deskripsi yang mengandung "Langganan" (dibuat oleh provisioner/renew);
     * untuk invoice legacy dengan satu baris, baris tunggal tersebut dianggap
     * sebagai baris langganan.
     *
     * @return int Jumlah invoice yang diperbarui.
     */
    protected function syncOutstandingInvoicesToPackage(
        CustomerService $customerService,
        ServiceProfile $serviceProfile,
        bool $isFreePackage,
        float $recurringPrice
    ): int {
        $invoices = Invoice::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('customer_service_id', $customerService->id)
            ->whereIn('status', Invoice::OUTSTANDING_STATUSES)
            ->with('items')
            ->get();

        if ($invoices->isEmpty()) {
            return 0;
        }

        $actorId = auth()->id() ?? 1;
        $packageName = $serviceProfile->name ?? 'Bulanan';
        $description = $isFreePackage ? "Langganan {$packageName} (Gratis)" : "Langganan {$packageName}";
        $updated = 0;

        foreach ($invoices as $invoice) {
            $rows = is_array($invoice->item_details) ? $invoice->item_details : [];
            $rowCount = count($rows);
            $normalized = [];
            $total = 0.0;
            $changed = false;

            foreach ($rows as $row) {
                $quantity = (int) ($row['quantity'] ?? 1);
                $rowDescription = (string) ($row['description'] ?? '');

                if ($this->isSubscriptionLine($rowDescription, $rowCount)) {
                    $rowDescription = $description;
                    $unitPrice = $recurringPrice;
                    $changed = true;
                } else {
                    $unitPrice = (float) ($row['unit_price'] ?? 0);
                }

                $normalized[] = [
                    'description' => $rowDescription,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => round($quantity * $unitPrice, 2),
                ];
                $total += $quantity * $unitPrice;
            }

            if (!$changed) {
                continue;
            }

            $total = round($total, 2);

            // Sinkronkan baris relasional invoice_items (dipakai dokumen & laporan).
            $itemRowCount = $invoice->items->count();
            foreach ($invoice->items as $itemRow) {
                if (!$this->isSubscriptionLine((string) $itemRow->description, $itemRowCount)) {
                    continue;
                }
                $itemRow->update([
                    'description' => $description,
                    'unit_price' => $recurringPrice,
                    'subtotal' => round((int) $itemRow->quantity * $recurringPrice, 2),
                    'updated_by' => $actorId,
                ]);
            }

            $payload = [
                'item_details' => $normalized,
                'total_amount' => $total,
                'updated_by' => $actorId,
            ];

            // Bila paket baru (mis. downgrade ke gratis/0) membuat tagihan lunas
            // dengan sendirinya, samakan status agar tidak lagi dianggap tunggakan.
            if (round((float) $invoice->paid_amount, 2) >= $total) {
                $payload['status'] = 'paid';
            }

            $invoice->update($payload);
            $updated++;
        }

        return $updated;
    }

    /**
     * Tentukan apakah sebuah baris invoice adalah baris langganan (mengikuti harga paket).
     */
    protected function isSubscriptionLine(string $description, int $rowCount): bool
    {
        if (stripos($description, 'langganan') !== false) {
            return true;
        }

        // Invoice legacy (mis. hotspot lama) sering hanya punya satu baris generik.
        return $rowCount === 1;
    }
}
