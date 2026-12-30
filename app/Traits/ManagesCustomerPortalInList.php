<?php

namespace App\Traits;

use App\Models\CRM\Customer;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Services\CustomerPortal\CustomerCredentialService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

trait ManagesCustomerPortalInList
{
    /**
     * Resolve network user, CRM Customer, CustomerService, and template context for Customer / PPPoE / Hotspot list modals.
     *
     * @return array{networkUser: PPPoEUser|HotspotUser|null, customer: ?Customer, cs: ?\App\Models\Customer\CustomerService, serviceType: string, packageName: string, dueDate: string, extraCredentials: array<string, mixed>}
     */
    protected function resolvePortalModalContext(int $id): array
    {
        $serviceType = property_exists($this, 'portalServiceType') ? (string) $this->portalServiceType : 'pppoe';
        $isResellerScoped = (property_exists($this, 'portalResellerScoped') && $this->portalResellerScoped)
            || str_contains(static::class, 'ResellerPortal\\');
        $ownerId = $isResellerScoped ? Auth::user()?->getEffectiveResellerId() : null;

        if ($serviceType === 'customer') {
            $query = Customer::withoutGuests()->with([
                'user',
                'customerServices' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                    ->with([
                        'serviceProfile' => fn ($pq) => $pq->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']),
                        'pppoeUser' => fn ($pq) => $pq->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']),
                        'hotspotUser' => fn ($hq) => $hq->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']),
                    ]),
            ]);
            if ($isResellerScoped) {
                $query->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']);
            }
            $customer = $query->findOrFail($id);

            if ($isResellerScoped && (
                !$ownerId || ((int) ($customer->reseller_id ?? 0) !== (int) $ownerId && (int) ($customer->created_by ?? 0) !== (int) $ownerId)
            )) {
                abort(403, 'Anda tidak memiliki akses ke akun portal pelanggan ini.');
            }

            $cs = $customer->customerServices->first();
            $networkUser = $cs?->pppoeUser ?? $cs?->hotspotUser;
            $resolvedType = ($cs?->hotspotUser || strtolower((string) ($cs?->service_type ?? '')) === 'hotspot')
                ? 'hotspot'
                : 'pppoe';
            $packageName = $cs?->serviceProfile?->name
                ?? $networkUser?->serviceProfile?->name
                ?? ($resolvedType === 'hotspot' ? 'Internet Hotspot' : 'Internet PPPoE');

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
            if ($resolvedType === 'hotspot' && $cs?->hotspotUser) {
                $extraCredentials = [
                    'hotspot_username' => $cs->hotspotUser->username,
                    'hotspot_password' => $cs->hotspotUser->password,
                ];
            }

            return [
                'networkUser' => $networkUser,
                'customer' => $customer,
                'cs' => $cs,
                'serviceType' => $resolvedType,
                'packageName' => $packageName,
                'dueDate' => $dueDate,
                'extraCredentials' => $extraCredentials,
            ];
        }

        $relations = [
            'customerService.customer.user',
            'customer.user',
            'serviceProfile',
        ];

        if ($isResellerScoped) {
            $relations = [
                'customerService' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                    ->with(['customer' => fn ($cq) => $cq->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->with('user')]),
                'customer' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])->with('user'),
                'serviceProfile' => fn ($q) => $q->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']),
            ];
        }

        $query = $serviceType === 'hotspot'
            ? HotspotUser::with($relations)
            : PPPoEUser::with($relations);

        if ($isResellerScoped) {
            $query->withoutGlobalScopes(['branch_isolation', 'reseller_isolation']);
        }

        $networkUser = $query->findOrFail($id);
        $cs = $networkUser->customerService;
        $customer = $networkUser->real_customer ?? $cs?->customer;

        if ($isResellerScoped) {
            $ownsRecord = $ownerId && (
                (int) ($networkUser->reseller_id ?? 0) === (int) $ownerId ||
                (int) ($networkUser->created_by ?? 0) === (int) $ownerId ||
                (int) ($customer?->reseller_id ?? 0) === (int) $ownerId ||
                (int) ($customer?->created_by ?? 0) === (int) $ownerId ||
                (int) ($cs?->reseller_id ?? 0) === (int) $ownerId ||
                (int) ($cs?->created_by ?? 0) === (int) $ownerId
            );
            if (!$ownsRecord) {
                abort(403, 'Anda tidak memiliki akses ke akun portal pelanggan ini.');
            }
        }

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
                'pppoe_username' => $ctx['networkUser']?->username,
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
                'pppoe_username' => $ctx['networkUser']?->username,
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
                'pppoe_username' => $ctx['networkUser']?->username,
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

    public function saveQuickServiceCredentials(int $id, ?string $newUsername = null, ?string $newPassword = null): void
    {
        $ctx = $this->resolvePortalModalContext($id);
        $networkUser = $ctx['networkUser'];
        $cs = $ctx['cs'];
        $serviceType = $ctx['serviceType'] === 'hotspot' ? 'hotspot' : 'pppoe';
        $label = $serviceType === 'hotspot' ? 'Hotspot' : 'PPPoE';

        if (!$networkUser && !$cs) {
            $this->dispatch('toast', type: 'error', message: "Akun layanan {$label} tidak ditemukan untuk pelanggan ini.");
            return;
        }

        $username = trim((string) ($newUsername ?? ''));
        $password = trim((string) ($newPassword ?? ''));

        if ($username === '') {
            $this->dispatch('toast', type: 'error', message: "Username {$label} tidak boleh kosong.");
            return;
        }
        if (strlen($username) > 100) {
            $this->dispatch('toast', type: 'error', message: "Username {$label} maksimal 100 karakter.");
            return;
        }
        if (strlen($password) > 100) {
            $this->dispatch('toast', type: 'error', message: "Password {$label} maksimal 100 karakter.");
            return;
        }

        // Validasi unik di customer_services (termasuk soft-deleted) untuk mencegah error 500
        $dupCs = \App\Models\Customer\CustomerService::withoutGlobalScopes()
            ->withTrashed()
            ->where('username', $username)
            ->when($cs, fn ($q) => $q->where('id', '!=', $cs->id))
            ->first();

        if ($dupCs) {
            $suffix = $dupCs->trashed() ? ' (data arsip/terhapus)' : '';
            $this->dispatch('toast', type: 'error', message: "Username '{$username}' sudah dipakai layanan lain{$suffix}.");
            return;
        }

        // Validasi unik di tabel pppoe_users / hotspot_users
        if ($networkUser) {
            $modelClass = $serviceType === 'hotspot' ? HotspotUser::class : PPPoEUser::class;
            $dupNet = $modelClass::withoutGlobalScopes()
                ->withTrashed()
                ->where('username', $username)
                ->where('id', '!=', $networkUser->id)
                ->first();

            if ($dupNet) {
                $suffix = $dupNet->trashed() ? ' (data arsip/terhapus)' : '';
                $this->dispatch('toast', type: 'error', message: "Username '{$username}' sudah dipakai akun {$label} lain{$suffix}.");
                return;
            }
        }

        $oldUsername = (string) ($networkUser?->username ?? $cs?->username ?? '');
        $oldPassword = (string) ($networkUser?->password ?? $cs?->password ?? '');
        $finalPassword = $password !== '' ? $password : $oldPassword;

        $changed = ($username !== $oldUsername) || ($finalPassword !== $oldPassword);

        if (!$changed) {
            $this->dispatch('toast', type: 'info', message: "Tidak ada perubahan pada akun {$label}.");
            return;
        }

        if ($cs) {
            $csUpdates = ['username' => $username];
            if ($password !== '') {
                $csUpdates['password'] = $finalPassword;
            }
            $cs->update($csUpdates);
        }

        if ($networkUser) {
            $netUpdates = ['username' => $username];
            if ($password !== '') {
                $netUpdates['password'] = $finalPassword;
            }
            $networkUser->update($netUpdates);

            $userId = Auth::id() ?? 1;
            $targetId = (int) $networkUser->id;
            $isSuspended = in_array(strtolower((string) $networkUser->status), \App\Models\Customer\CustomerService::SUSPENDED_STATUSES, true);

            app()->terminating(static function () use ($serviceType, $targetId, $isSuspended, $userId): void {
                try {
                    if ($serviceType === 'hotspot') {
                        $svc = app(\App\Services\ISP\HotspotService::class);
                        $isSuspended
                            ? $svc->suspendHotspotUser($targetId, $userId)
                            : $svc->activateHotspotUser($targetId, $userId);
                    } else {
                        $svc = app(\App\Services\ISP\PPPoEService::class);
                        $isSuspended
                            ? $svc->suspendPPPoEUser($targetId, $userId)
                            : $svc->reactivatePPPoEUser($targetId, $userId);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[ManagesCustomerPortalInList] Deferred MikroTik sync failed: ' . $e->getMessage(), [
                        'service_type' => $serviceType,
                        'target_id' => $targetId,
                    ]);
                }
            });
        }

        $this->dispatch('service-credentials-updated', id: $id, service_username: $username, service_password: $finalPassword);
        $this->dispatch('toast', type: 'success', message: "Username & password {$label} berhasil diperbarui ({$username})!");
    }
}
