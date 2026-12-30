<?php

namespace App\Services\CRM;

use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * SSOT akun layanan pelanggan (PPPoE & Hotspot) untuk halaman Edit Customer.
 *
 * Menyediakan daftar akun milik satu pelanggan serta pembaruan kredensial
 * (username/password) yang selalu tersinkron ke CustomerService pasangannya.
 * Validasi keunikan username didelegasikan ke CustomerValidationService agar
 * tidak ada definisi duplikat di tempat lain.
 */
class CustomerServiceAccountService
{
    /**
     * ID seluruh layanan milik pelanggan (tanpa global scope agar admin/reseller
     * dari cabang mana pun dapat mengelola pelanggan yang sama).
     *
     * @return Collection<int, int>
     */
    private function serviceIds(Customer $customer): Collection
    {
        return CustomerService::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->pluck('id');
    }

    /**
     * Akun PPPoE milik pelanggan.
     *
     * @return Collection<int, PPPoEUser>
     */
    public function pppoeAccounts(Customer $customer): Collection
    {
        $serviceIds = $this->serviceIds($customer);
        if ($serviceIds->isEmpty()) {
            return collect();
        }

        return PPPoEUser::withoutGlobalScopes()
            ->with('serviceProfile:id,name')
            ->whereIn('customer_service_id', $serviceIds)
            ->orderBy('username')
            ->get();
    }

    /**
     * Akun Hotspot milik pelanggan.
     *
     * @return Collection<int, HotspotUser>
     */
    public function hotspotAccounts(Customer $customer): Collection
    {
        $serviceIds = $this->serviceIds($customer);
        if ($serviceIds->isEmpty()) {
            return collect();
        }

        return HotspotUser::withoutGlobalScopes()
            ->with('serviceProfile:id,name')
            ->whereIn('customer_service_id', $serviceIds)
            ->orderBy('username')
            ->get();
    }

    /**
     * Perbarui kredensial akun PPPoE pelanggan.
     *
     * @return bool true bila ada perubahan yang disimpan
     */
    public function updatePppoeCredentials(Customer $customer, int $accountId, ?string $username, ?string $password, int $userId): bool
    {
        $account = $this->resolvePppoeAccount($customer, $accountId);

        return $this->applyCredentials($account, $username, $password, $userId);
    }

    /**
     * Perbarui kredensial akun Hotspot pelanggan.
     *
     * @return bool true bila ada perubahan yang disimpan
     */
    public function updateHotspotCredentials(Customer $customer, int $accountId, ?string $username, ?string $password, int $userId): bool
    {
        $account = $this->resolveHotspotAccount($customer, $accountId);

        return $this->applyCredentials($account, $username, $password, $userId);
    }

    private function resolvePppoeAccount(Customer $customer, int $accountId): PPPoEUser
    {
        $account = PPPoEUser::withoutGlobalScopes()
            ->whereIn('customer_service_id', $this->serviceIds($customer))
            ->find($accountId);

        if (!$account) {
            throw new \InvalidArgumentException('Akun PPPoE tidak ditemukan untuk pelanggan ini.');
        }

        return $account;
    }

    private function resolveHotspotAccount(Customer $customer, int $accountId): HotspotUser
    {
        $account = HotspotUser::withoutGlobalScopes()
            ->whereIn('customer_service_id', $this->serviceIds($customer))
            ->find($accountId);

        if (!$account) {
            throw new \InvalidArgumentException('Akun Hotspot tidak ditemukan untuk pelanggan ini.');
        }

        return $account;
    }

    /**
     * Terapkan perubahan kredensial ke akun ISP dan CustomerService pasangannya.
     * Password null/kosong berarti tidak diubah.
     */
    private function applyCredentials(Model $account, ?string $username, ?string $password, int $userId): bool
    {
        $newUsername = trim((string) $username);
        $newUsername = $newUsername !== '' ? $newUsername : null;
        $newPassword = (string) $password;
        $newPassword = $newPassword !== '' ? $newPassword : null;

        $usernameChanged = $newUsername !== null && $newUsername !== $account->username;
        $passwordChanged = $newPassword !== null;

        if (!$usernameChanged && !$passwordChanged) {
            return false;
        }

        if ($usernameChanged) {
            CustomerValidationService::validateUsername(
                $newUsername,
                $account instanceof PPPoEUser ? $account->id : null,
                $account instanceof HotspotUser ? $account->id : null,
            );
        }

        DB::transaction(function () use ($account, $newUsername, $newPassword, $usernameChanged, $passwordChanged, $userId) {
            $payload = ['updated_by' => $userId];
            if ($usernameChanged) {
                $payload['username'] = $newUsername;
            }
            if ($passwordChanged) {
                $payload['password'] = $newPassword;
            }
            $account->update($payload);

            if ($account instanceof PPPoEUser || $account instanceof HotspotUser) {
                $csPayload = [];
                if ($usernameChanged) {
                    $csPayload['username'] = $newUsername;
                }
                if ($passwordChanged) {
                    $csPayload['password'] = $newPassword;
                }
                if (!empty($csPayload) && !empty($account->customer_service_id)) {
                    CustomerService::withoutGlobalScopes()
                        ->where('id', $account->customer_service_id)
                        ->update($csPayload + ['updated_by' => $userId]);
                }
            }
        });

        return true;
    }
}
