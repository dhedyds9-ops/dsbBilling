<?php

namespace App\Services\CRM;

use App\Models\CRM\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\CustomerPortal\CustomerCredentialService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * CustomerRegistrationService — SSOT resolusi & pembuatan record pelanggan
 * beserta akun portal untuk seluruh wizard PSB (Admin, Reseller, Teknisi).
 *
 * Mengekstraksi logika yang sebelumnya hidup ganda di
 * ProvisioningService::findOrCreateCustomer() dan Wizard Teknisi (inline),
 * sehingga aturan dedup nomor HP (0/62), pembuatan kode pelanggan, upgrade
 * guest voucher, dan pembuatan akun portal hanya ada di satu tempat.
 */
class CustomerRegistrationService
{
    /**
     * Resolusi tunggal pelanggan (pakai ulang / buat baru) untuk seluruh portal.
     *
     * @param  array  $data  name, phone, email, address, latitude, longitude,
     *                       reseller_id, branch_id, customer_code, username,
     *                       portal_password, customer_id
     * @param  int    $userId  aktor (created_by/updated_by)
     * @param  bool   $allowReuseExistingWithoutService  Bila true (alur Portal Teknisi),
     *                       pelanggan lama yang BELUM punya layanan boleh dipakai ulang;
     *                       bila punya layanan → ditolak. Bila false (kanonik), semua
     *                       duplikasi nomor HP ditolak.
     * @return array{customer: Customer, portal_password: ?string}
     */
    public function resolveOrCreate(array $data, int $userId, bool $allowReuseExistingWithoutService = false): array
    {
        // 1. customer_id eksplisit → pakai langsung, pastikan akun portal tersedia
        if (!empty($data['customer_id'])) {
            $customer = Customer::withoutGlobalScopes()->find($data['customer_id']);
            if ($customer) {
                $portalPassword = empty($customer->user_id)
                    ? $this->ensurePortalAccount($customer, $data)
                    : null;

                return ['customer' => $customer, 'portal_password' => $portalPassword];
            }
        }

        $phone = (string) ($data['phone'] ?? '');
        if ($phone === '') {
            throw new \InvalidArgumentException('Nomor HP pelanggan wajib diisi.');
        }

        // Normalisasi 0 / 62
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        $phone0 = $cleanPhone;
        $phone62 = $cleanPhone;
        if (str_starts_with($cleanPhone, '62')) {
            $phone0 = '0' . substr($cleanPhone, 2);
        } elseif (str_starts_with($cleanPhone, '0')) {
            $phone62 = '62' . substr($cleanPhone, 1);
        }

        // 2. Guard: nomor HP tidak boleh milik akun staf/admin
        $existingUser = User::whereRaw('LOWER(whatsapp) IN (?, ?)', [$phone0, $phone62])->first();
        if ($existingUser && !$existingUser->hasRole('customer')) {
            throw new \InvalidArgumentException(
                "Nomor HP '{$phone}' sudah terdaftar sebagai akun pengurus/admin ({$existingUser->name}). " .
                "Tidak dapat mendaftarkan pelanggan baru dengan nomor HP yang sama."
            );
        }

        // 3. Cari pelanggan berdasarkan nomor HP
        $customer = Customer::withoutGlobalScopes()
            ->where(function ($q) use ($phone, $phone0, $phone62) {
                $q->where('phone', $phone)
                  ->orWhere('phone', $phone0)
                  ->orWhere('phone', $phone62);
            })
            ->first();

        $isGuest = $customer && (
            empty($customer->code)
            || str_starts_with((string) $customer->code, 'GST-')
            || str_starts_with((string) $customer->name, 'Guest ')
        );

        // 4. Pelanggan reguler yang sudah ada & bukan guest
        if ($customer && !$isGuest) {
            if (!$allowReuseExistingWithoutService) {
                $code = $customer->display_id ?? $customer->code ?? 'ID-' . $customer->id;
                throw new \InvalidArgumentException(
                    "Nomor HP '{$phone}' sudah terdaftar di database milik pelanggan '{$customer->name}' (ID: {$code}). " .
                    "Satu nomor HP hanya boleh untuk satu pelanggan."
                );
            }

            if ($customer->customerServices()->withoutGlobalScopes()->exists()) {
                $code = $customer->display_id ?? $customer->code ?? 'ID-' . $customer->id;
                throw new \DomainException(
                    "Nomor HP '{$phone}' sudah terdaftar milik pelanggan '{$customer->name}' (ID: {$code}) yang telah memiliki layanan. " .
                    "Gunakan opsi Pelanggan Lama untuk menambah layanan."
                );
            }

            $customer->update([
                'name' => !empty($data['name']) ? $data['name'] : $customer->name,
                'phone' => $data['phone'] ?? $customer->phone,
                'address' => !empty($data['address']) ? $data['address'] : $customer->address,
                'latitude' => $data['latitude'] ?? $customer->latitude,
                'longitude' => $data['longitude'] ?? $customer->longitude,
                'reseller_id' => !empty($data['reseller_id']) ? $data['reseller_id'] : $customer->reseller_id,
                'branch_id' => !empty($data['branch_id']) ? $data['branch_id'] : $customer->branch_id,
                'updated_by' => $userId,
            ]);

            $portalPassword = empty($customer->user_id)
                ? $this->ensurePortalAccount($customer, $data)
                : null;

            return ['customer' => $customer, 'portal_password' => $portalPassword];
        }

        // 5. Pelanggan belum ada → buat baru + akun portal (retry bila kode bentrok)
        if (!$customer) {
            $requestedCode = $data['customer_code'] ?? null;

            for ($attempt = 1; $attempt <= 5; $attempt++) {
                DB::beginTransaction();
                try {
                    $generatedCode = ($attempt === 1 && !empty($requestedCode))
                        ? CustomerCodeGenerator::ensureUnique($requestedCode)
                        : CustomerCodeGenerator::generate();

                    $plainPortalPassword = $this->resolvePlainPassword($data);
                    $user = $this->buildPortalUser(
                        name: (string) $data['name'],
                        phone: $data['phone'] ?? null,
                        email: $data['email'] ?? null,
                        code: $generatedCode,
                        plainPassword: $plainPortalPassword,
                        pppoeUsername: $data['username'] ?? null,
                    );

                    $customer = Customer::create([
                        'code' => $generatedCode,
                        'user_id' => $user->id,
                        'name' => $data['name'],
                        'phone' => $data['phone'],
                        'email' => $data['email'] ?? null,
                        'address' => $data['address'] ?? null,
                        'latitude' => $data['latitude'] ?? null,
                        'longitude' => $data['longitude'] ?? null,
                        'reseller_id' => !empty($data['reseller_id']) ? $data['reseller_id'] : null,
                        'branch_id' => !empty($data['branch_id']) ? $data['branch_id'] : null,
                        'status' => 'active',
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    DB::commit();

                    return ['customer' => $customer, 'portal_password' => $plainPortalPassword];
                } catch (QueryException $qe) {
                    DB::rollBack();

                    if ($this->isDuplicateCodeException($qe) && $attempt < 5) {
                        Log::warning("[CustomerRegistration] code collision ('{$generatedCode}') on attempt {$attempt}: {$qe->getMessage()}. Retrying with fresh sequence...");
                        usleep(random_int(10000, 50000));
                        continue;
                    }

                    throw $qe;
                }
            }

            throw new \RuntimeException('Gagal membuat kode pelanggan unik setelah beberapa percobaan.');
        }

        // 6. Guest voucher → upgrade menjadi pelanggan reguler
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            DB::beginTransaction();
            try {
                $newCode = ($attempt === 1 && !empty($data['customer_code']))
                    ? CustomerCodeGenerator::ensureUnique($data['customer_code'])
                    : CustomerCodeGenerator::generate();

                $customer->update([
                    'code' => $newCode,
                    'name' => $data['name'],
                    'email' => $data['email'] ?? $customer->email,
                    'address' => $data['address'] ?? $customer->address,
                    'latitude' => $data['latitude'] ?? $customer->latitude,
                    'longitude' => $data['longitude'] ?? $customer->longitude,
                    'reseller_id' => !empty($data['reseller_id']) ? $data['reseller_id'] : $customer->reseller_id,
                    'status' => 'active',
                    'updated_by' => $userId,
                ]);

                if (!empty($customer->user_id)) {
                    $user = User::find($customer->user_id);
                    if ($user) {
                        $user->update([
                            'name' => $data['name'],
                            'customer_code' => $newCode,
                            'username' => $newCode,
                            'email' => $data['email'] ?? $user->email,
                            'is_active' => true,
                        ]);
                    }
                }

                DB::commit();
                break;
            } catch (QueryException $qe) {
                DB::rollBack();

                if ($this->isDuplicateCodeException($qe) && $attempt < 5) {
                    usleep(random_int(10000, 50000));
                    continue;
                }

                throw $qe;
            }
        }

        $portalPassword = empty($customer->user_id)
            ? $this->ensurePortalAccount($customer, $data)
            : null;

        return ['customer' => $customer, 'portal_password' => $portalPassword];
    }

    /**
     * Pastikan pelanggan memiliki akun login portal; buat bila belum ada.
     *
     * @return string Plain password portal yang baru dibuat
     */
    protected function ensurePortalAccount(Customer $customer, array $data): string
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            DB::beginTransaction();
            try {
                $code = ($attempt === 1 && !empty($customer->code))
                    ? $customer->code
                    : CustomerCodeGenerator::generate();

                if ($customer->code !== $code) {
                    $customer->update(['code' => $code]);
                }

                $plainPortalPassword = $this->resolvePlainPassword($data);
                $user = $this->buildPortalUser(
                    name: (string) $customer->name,
                    phone: $customer->phone,
                    email: $customer->email,
                    code: $code,
                    plainPassword: $plainPortalPassword,
                );

                $customer->update(['user_id' => $user->id]);
                DB::commit();

                return $plainPortalPassword;
            } catch (QueryException $qe) {
                DB::rollBack();

                if ($this->isDuplicateCodeException($qe) && $attempt < 5) {
                    usleep(random_int(10000, 50000));
                    continue;
                }

                throw $qe;
            }
        }

        return '';
    }

    /**
     * Buat user login portal pelanggan beserta role 'customer'.
     */
    protected function buildPortalUser(
        string $name,
        ?string $phone,
        ?string $email,
        string $code,
        string $plainPassword,
        ?string $pppoeUsername = null,
    ): User {
        $resolvedEmail = !empty($email) ? trim((string) $email) : null;
        if ($resolvedEmail && User::where('email', $resolvedEmail)->exists()) {
            $resolvedEmail = null;
        }

        $payload = [
            'name' => $name,
            'email' => $resolvedEmail,
            'whatsapp' => $phone,
            'customer_code' => $code,
            'username' => $code,
            'pppoe_username' => $pppoeUsername,
            'password' => Hash::make($plainPassword),
            'is_active' => true,
        ];

        if (CustomerCredentialService::hasEncryptedColumn()) {
            $payload['portal_password_encrypted'] = CustomerCredentialService::encryptPortalPassword($plainPassword);
        }

        $user = User::create($payload);

        if ($role = Role::where('name', 'customer')->first()) {
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    /**
     * Tentukan password portal: pakai preferensi bila ada, selain itu generate.
     */
    protected function resolvePlainPassword(array $data): string
    {
        $preferred = isset($data['portal_password']) ? trim((string) $data['portal_password']) : '';

        return ($preferred !== '' && $preferred !== '123456')
            ? $preferred
            : CustomerCredentialService::generatePassword();
    }

    /**
     * Memeriksa apakah exception database disebabkan oleh benturan unique constraint
     * pada kode customer / username.
     */
    protected function isDuplicateCodeException(QueryException $qe): bool
    {
        $sqlState = (string) $qe->getCode();
        $errorCode = $qe->errorInfo[1] ?? 0;
        $message = $qe->getMessage();

        $isDuplicateCodeOrState =
            $sqlState === '23000' ||
            $sqlState === '1062' ||
            $sqlState === '19' ||
            $errorCode == 1062 ||
            $errorCode == 19 ||
            str_contains($message, '1062') ||
            str_contains($message, '23000');

        if ($isDuplicateCodeOrState) {
            if (
                str_contains($message, 'users_customer_code_unique') ||
                str_contains($message, 'users_username_unique') ||
                str_contains($message, 'customers_code_unique') ||
                str_contains($message, 'members_code_unique') ||
                str_contains($message, 'customer_code') ||
                str_contains($message, 'Duplicate entry') ||
                str_contains($message, 'UNIQUE constraint failed')
            ) {
                return true;
            }
        }

        return false;
    }
}
