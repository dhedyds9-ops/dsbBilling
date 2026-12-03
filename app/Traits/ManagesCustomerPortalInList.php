<?php

namespace App\Traits;

use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Services\CustomerPortal\CustomerCredentialService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

trait ManagesCustomerPortalInList
{
    /**
     * Resolve network user, CRM Customer, CustomerService, and template context for PPPoE / Hotspot list modals.
     *
     * @return array{networkUser: PPPoEUser|HotspotUser, customer: ?\App\Models\CRM\Customer, cs: ?\App\Models\Customer\CustomerService, serviceType: string, packageName: string, dueDate: string, extraCredentials: array<string, mixed>}
     */
    protected function resolvePortalModalContext(int $id): array
    {
        $serviceType = property_exists($this, 'portalServiceType') ? (string) $this->portalServiceType : 'pppoe';
        $relations = ['customerService.customer.user', 'customer.user', 'serviceProfile'];

        $networkUser = $serviceType === 'hotspot'
            ? HotspotUser::with($relations)->findOrFail($id)
            : PPPoEUser::with($relations)->findOrFail($id);

        $cs = $networkUser->customerService;
        $customer = $networkUser->real_customer ?? $cs?->customer;
        $packageName = $networkUser->serviceProfile?->name
            ?? $cs?->serviceProfile?->name
            ?? ($serviceType === 'hotspot' ? 'Internet Hotspot' : 'Internet PPPoE');

        $dueRaw = $cs?->due_date;
        $dueDate = '-';
        if (!empty($dueRaw)) {
            try {
                $dueDate = Carbon::parse($dueRaw)->format('d M Y');
            } catch (\Throwable) {
                $dueDate = (string) $dueRaw;
            }
        }

        $extraCredentials = [];
        if ($serviceType === 'hotspot') {
            $extraCredentials = [
                'hotspot_username' => $networkUser->username,
                'hotspot_password' => $networkUser->password,
            ];
        }

        return [
            'networkUser' => $networkUser,
            'customer' => $customer,
            'cs' => $cs,
            'serviceType' => $serviceType,
            'packageName' => $packageName,
            'dueDate' => $dueDate,
            'extraCredentials' => $extraCredentials,
        ];
    }

    public function generateAndSaveQuickPortalPassword(int $id): void
    {
        $newPass = CustomerCredentialService::generatePassword();
        $this->saveQuickPortalPassword($id, $newPass);
    }

    public function saveQuickPortalPassword(int $id, ?string $plainPassword = null): void
    {
        $ctx = $this->resolvePortalModalContext($id);
        $customer = $ctx['customer'];
        if (!$customer) {
            $this->dispatch('toast', type: 'error', message: 'Data pelanggan CRM tidak ditemukan untuk akun ini.');
            return;
        }

        $trimmed = $plainPassword !== null ? trim($plainPassword) : '';
        if ($trimmed === '') {
            $trimmed = CustomerCredentialService::generatePassword();
        }
        if (strlen($trimmed) < 4 || $trimmed === '123456') {
            $this->dispatch('toast', type: 'error', message: 'Password portal minimal 4 karakter dan tidak boleh 123456.');
            return;
        }

        $synced = app(CustomerCredentialService::class)->syncPortalAccountForCustomer(
            $customer,
            [
                'pppoe_username' => $ctx['networkUser']->username,
            ],
            $trimmed,
            $ctx['cs']
        );

        $this->dispatch('portal-password-updated', id: $id, portal_username: $synced['portal_username'], portal_password: $synced['plain_password']);
        $this->dispatch('toast', type: 'success', message: "Password portal disimpan ({$synced['plain_password']}) untuk {$synced['portal_username']}!");
    }

    public function sendQuickPortalWhatsApp(int $id, ?string $plainPassword = null): void
    {
        $ctx = $this->resolvePortalModalContext($id);
        $customer = $ctx['customer'];
        if (!$customer) {
            $this->dispatch('toast', type: 'error', message: 'Data pelanggan CRM tidak ditemukan untuk akun ini.');
            return;
        }

        $trimmed = $plainPassword !== null ? trim($plainPassword) : '';
        $existingUser = $customer->user_id ? \App\Models\User::find($customer->user_id) : null;
        if ($trimmed === '') {
            $trimmed = CustomerCredentialService::getPlainPortalPassword($existingUser, $customer, $ctx['cs'])
                ?: CustomerCredentialService::generatePassword();
        }

        $synced = app(CustomerCredentialService::class)->syncPortalAccountForCustomer(
            $customer,
            [
                'pppoe_username' => $ctx['networkUser']->username,
            ],
            $trimmed,
            $ctx['cs']
        );

        $this->dispatch('portal-password-updated', id: $id, portal_username: $synced['portal_username'], portal_password: $synced['plain_password']);

        if (empty($synced['customer']->phone) && empty($synced['user']->whatsapp)) {
            $this->dispatch('toast', type: 'warning', message: 'Password disimpan, tetapi nomor WhatsApp pelanggan kosong.');
            return;
        }

        $sent = app(CustomerCredentialService::class)->sendCredentialsViaWhatsApp(
            $synced['customer'],
            $synced['user'],
            (string) $synced['plain_password'],
            [
                'service_type' => $ctx['serviceType'],
                'package_name' => $ctx['packageName'],
                'due_date' => $ctx['dueDate'],
                'extra_credentials' => $ctx['extraCredentials'],
            ],
            sync: true
        );

        if ($sent) {
            $this->dispatch('toast', type: 'success', message: "Kredensial dikirim ke WhatsApp ({$synced['customer']->phone})! Pass: {$synced['plain_password']}");
        } else {
            $this->dispatch('toast', type: 'warning', message: 'Password disimpan, namun WA Gateway gagal. Silakan klik Kirim Manual WA.');
        }
    }

    public function openQuickManualWhatsapp(int $id, ?string $plainPassword = null): void
    {
        $ctx = $this->resolvePortalModalContext($id);
        $customer = $ctx['customer'];
        if (!$customer) {
            $this->dispatch('toast', type: 'error', message: 'Data pelanggan CRM tidak ditemukan untuk akun ini.');
            return;
        }

        $trimmed = $plainPassword !== null ? trim($plainPassword) : '';
        $existingUser = $customer->user_id ? \App\Models\User::find($customer->user_id) : null;
        if ($trimmed === '') {
            $trimmed = CustomerCredentialService::getPlainPortalPassword($existingUser, $customer, $ctx['cs'])
                ?: CustomerCredentialService::generatePassword();
        }

        $credService = app(CustomerCredentialService::class);
        $synced = $credService->syncPortalAccountForCustomer(
            $customer,
            [
                'pppoe_username' => $ctx['networkUser']->username,
            ],
            $trimmed,
            $ctx['cs']
        );

        $this->dispatch('portal-password-updated', id: $id, portal_username: $synced['portal_username'], portal_password: $synced['plain_password']);

        $phone = (string) ($synced['customer']->phone ?: $synced['user']->whatsapp ?: '');
        if (trim($phone) === '') {
            $this->dispatch('toast', type: 'warning', message: 'Password disimpan, tetapi nomor WhatsApp pelanggan kosong.');
            return;
        }

        $url = $credService->buildWhatsAppUrl(
            $phone,
            $synced['customer'],
            $synced['user'],
            $synced['plain_password'],
            [
                'service_type' => $ctx['serviceType'],
                'package_name' => $ctx['packageName'],
                'due_date' => $ctx['dueDate'],
                'extra_credentials' => $ctx['extraCredentials'],
            ]
        );

        $this->dispatch('toast', type: 'success', message: "Password disimpan ({$synced['plain_password']}). Membuka WhatsApp...");
        $this->dispatch('open-wa-url', url: $url);
    }
}
