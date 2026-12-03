<?php

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\WhatsApp\WaTemplateEngine;
use App\Services\Notifications\WhatsApp\WhatsAppNotificationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Manajemen kredensial akun portal pelanggan & pengiriman via WhatsApp.
 */
class CustomerCredentialService
{
    private const LOWER_CHARS = 'abcdefghjkmnpqrstuvwxyz';
    private const UPPER_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const DIGIT_CHARS = '23456789';

    /**
     * Generate password acak kombinasi huruf dan angka yang mudah dibaca.
     */
    public static function generatePassword(int $length = 8): string
    {
        $length = max(8, $length);
        $allChars = self::LOWER_CHARS . self::UPPER_CHARS . self::DIGIT_CHARS;

        $chars = [
            self::UPPER_CHARS[random_int(0, strlen(self::UPPER_CHARS) - 1)],
            self::LOWER_CHARS[random_int(0, strlen(self::LOWER_CHARS) - 1)],
            self::DIGIT_CHARS[random_int(0, strlen(self::DIGIT_CHARS) - 1)],
            self::DIGIT_CHARS[random_int(0, strlen(self::DIGIT_CHARS) - 1)],
        ];

        $allMax = strlen($allChars) - 1;
        while (count($chars) < $length) {
            $chars[] = $allChars[random_int(0, $allMax)];
        }

        // Fisher-Yates shuffle with CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    public static function hasEncryptedColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'portal_password_encrypted');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function encryptPortalPassword(string $plainPassword): string
    {
        return Crypt::encryptString($plainPassword);
    }

    public static function decryptPortalPassword(?string $cipher): ?string
    {
        if (empty($cipher)) {
            return null;
        }
        try {
            $decrypted = Crypt::decryptString($cipher);
            return $decrypted !== '' ? $decrypted : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Simpan hash password portal + salinan terenkripsi (agar admin bisa melihat/mengirim ulang tanpa hilang setelah save).
     */
    public static function storePortalPassword(
        User $user,
        ?Customer $customer,
        string $plainPassword,
        ?CustomerService $cs = null,
        bool $markChanged = false
    ): void {
        $trimmed = trim($plainPassword);
        if ($trimmed === '' || $trimmed === '123456') {
            return;
        }

        $encrypted = self::encryptPortalPassword($trimmed);
        $updates = [
            'password' => Hash::make($trimmed),
            'is_active' => true,
            'password_changed_at' => $markChanged ? now() : null,
        ];

        if (self::hasEncryptedColumn()) {
            $updates['portal_password_encrypted'] = $encrypted;
        }

        if ($customer) {
            $code = trim((string) $customer->code);
            if ($code !== '' && empty($user->customer_code)) {
                $updates['customer_code'] = $code;
            }
            if ($customer->user_id !== $user->id) {
                $customer->update(['user_id' => $user->id]);
            }
        }

        $user->update($updates);

        // Simpan juga ke attributes CustomerService sebagai cadangan bila migrasi DB belum dijalankan di remote server
        $targetCs = $cs;
        if (!$targetCs && $customer) {
            $targetCs = CustomerService::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('customer_id', $customer->id)
                ->first();
        }
        if ($targetCs) {
            $attrs = is_array($targetCs->attributes) ? $targetCs->attributes : [];
            $attrs['portal_password_enc'] = $encrypted;
            $targetCs->update(['attributes' => $attrs]);
        }
    }

    /**
     * Ambil plaintext password portal dari salinan terenkripsi (jika tersedia).
     */
    public static function getPlainPortalPassword(
        ?User $user,
        ?Customer $customer = null,
        ?CustomerService $cs = null
    ): ?string {
        if ($user && !empty($user->portal_password_encrypted)) {
            $plain = self::decryptPortalPassword((string) $user->portal_password_encrypted);
            if ($plain !== null) {
                return $plain;
            }
        }

        $targetCs = $cs;
        if (!$targetCs && $customer) {
            $targetCs = $customer->relationLoaded('customerServices')
                ? $customer->customerServices->first()
                : CustomerService::withoutGlobalScopes()
                    ->whereNull('deleted_at')
                    ->where('customer_id', $customer->id)
                    ->first();
        }
        if ($targetCs && is_array($targetCs->attributes) && !empty($targetCs->attributes['portal_password_enc'])) {
            return self::decryptPortalPassword((string) $targetCs->attributes['portal_password_enc']);
        }

        return null;
    }

    /**
     * Pastikan akun portal User tersedia untuk Customer.
     * Password acak hanya dibuat jika akun User baru dibuat.
     *
     * @param  array<string, mixed>  $extraUserAttrs
     * @return array{user: User, plain_password: ?string, created: bool}
     */
    public function createOrAttachPortalUser(Customer $customer, ?string $preferredPassword = null, array $extraUserAttrs = []): array
    {
        if (!empty($customer->user_id)) {
            $existing = User::find($customer->user_id);
            if ($existing) {
                $this->attachCustomerRole($existing);
                if (isset($existing->is_active) && !$existing->is_active) {
                    $existing->update(['is_active' => true]);
                }
                return [
                    'user' => $existing,
                    'plain_password' => self::getPlainPortalPassword($existing, $customer),
                    'created' => false,
                ];
            }
        }

        $code = trim((string) $customer->code);
        if ($code !== '') {
            $lowerCode = mb_strtolower($code);
            $matchedUser = User::where(function ($q) use ($lowerCode) {
                $q->whereRaw('LOWER(username) = ?', [$lowerCode])
                    ->orWhereRaw('LOWER(customer_code) = ?', [$lowerCode]);
            })->first();

            if ($matchedUser) {
                $this->attachCustomerRole($matchedUser);
                if (isset($matchedUser->is_active) && !$matchedUser->is_active) {
                    $matchedUser->update(['is_active' => true]);
                }
                if ($customer->user_id !== $matchedUser->id) {
                    $customer->update(['user_id' => $matchedUser->id]);
                }

                return [
                    'user' => $matchedUser,
                    'plain_password' => self::getPlainPortalPassword($matchedUser, $customer),
                    'created' => false,
                ];
            }
        }

        $plainPassword = $this->resolvePlainPassword($preferredPassword);
        $portalEmail = !empty($customer->email) ? trim((string) $customer->email) : null;
        if ($portalEmail && User::where('email', $portalEmail)->exists()) {
            $portalEmail = null;
        }

        $username = $code !== '' ? $code : ($customer->display_id ?: ('CUST-' . $customer->id));
        if ($code === '' && !empty($username)) {
            $customer->update(['code' => $username]);
            $code = $username;
        }

        $userAttrs = array_merge([
            'name' => $customer->name,
            'email' => $portalEmail,
            'whatsapp' => $customer->phone,
            'customer_code' => $code !== '' ? $code : $username,
            'username' => $username,
            'password' => Hash::make($plainPassword),
            'is_active' => true,
        ], $extraUserAttrs);

        if (self::hasEncryptedColumn()) {
            $userAttrs['portal_password_encrypted'] = self::encryptPortalPassword($plainPassword);
        }

        $user = User::create($userAttrs);
        $this->attachCustomerRole($user);

        if ($customer->user_id !== $user->id) {
            $customer->update(['user_id' => $user->id]);
        }

        self::storePortalPassword($user, $customer, $plainPassword);

        return [
            'user' => $user,
            'plain_password' => $plainPassword,
            'created' => true,
        ];
    }

    /**
     * Sinkronkan akun portal customer (PPPoE / Hotspot Edit & Popup Kelola) dan simpan password bila diberikan.
     *
     * @param  array<string, mixed>  $userAttrs
     * @return array{customer: Customer, user: User, plain_password: ?string, portal_username: string}
     */
    public function syncPortalAccountForCustomer(
        Customer $customer,
        array $userAttrs = [],
        ?string $plainPassword = null,
        ?CustomerService $cs = null
    ): array {
        $trimmedNew = $plainPassword !== null ? trim($plainPassword) : '';
        $preferred = ($trimmedNew !== '' && $trimmedNew !== '123456') ? $trimmedNew : null;

        $attached = $this->createOrAttachPortalUser($customer, $preferred, $userAttrs);
        /** @var User $user */
        $user = $attached['user'];
        $finalPlain = $attached['plain_password'];

        $updates = array_filter([
            'name' => $userAttrs['name'] ?? $customer->name,
            'whatsapp' => $userAttrs['whatsapp'] ?? $customer->phone,
            'pppoe_username' => $userAttrs['pppoe_username'] ?? null,
            'is_active' => true,
        ], fn ($v) => $v !== null);

        if (!empty($customer->code) && empty($user->customer_code)) {
            $updates['customer_code'] = $customer->code;
        }
        $user->update($updates);

        if ($preferred !== null) {
            self::storePortalPassword($user, $customer, $preferred, $cs, markChanged: false);
            $finalPlain = $preferred;
        } elseif (!empty($finalPlain) && $attached['created']) {
            self::storePortalPassword($user, $customer, $finalPlain, $cs, markChanged: false);
        }

        $portalUsername = (string) ($user->username ?: ($customer->code ?: $customer->display_id));

        return [
            'customer' => $customer->fresh(),
            'user' => $user->fresh(),
            'plain_password' => $finalPlain,
            'portal_username' => $portalUsername,
        ];
    }

    /**
     * Buat URL WhatsApp Web/App lengkap dengan template kredensial pelanggan resmi.
     *
     * @param  array<string, mixed>  $context
     */
    public function buildWhatsAppUrl(
        string $phone,
        Customer $customer,
        User $user,
        ?string $plainPassword,
        array $context = []
    ): string {
        $payload = array_merge([
            'customer_name' => $customer->name,
            'service_type' => $context['service_type'] ?? 'pppoe',
            'package_name' => $context['package_name'] ?? 'Portal Pelanggan',
            'due_date' => $context['due_date'] ?? '-',
            'portal_username' => $user->username ?: ($customer->code ?: $customer->phone),
            'portal_password' => $plainPassword,
            'portal_only' => (bool) ($context['portal_only'] ?? false),
        ], $context['extra_credentials'] ?? []);

        $text = app(WaTemplateEngine::class)->customerCreated($payload);

        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62' . substr($cleanPhone, 1);
        }

        return 'https://api.whatsapp.com/send?phone=' . $cleanPhone . '&text=' . rawurlencode($text);
    }

    /**
     * Buat akun portal (jika belum ada) lalu kirim kredensial ke WhatsApp pelanggan.
     *
     * @param  array<string, mixed>  $context
     * @return array{user: User, plain_password: ?string, created: bool, wa_dispatched: bool}
     */
    public function provisionAndNotify(Customer $customer, array $context = [], bool $sync = true): array
    {
        $preferredPassword = isset($context['preferred_password']) ? (string) $context['preferred_password'] : null;
        $userAttrs = is_array($context['user_attrs'] ?? null) ? $context['user_attrs'] : [];

        $result = $this->createOrAttachPortalUser($customer, $preferredPassword, $userAttrs);
        $waDispatched = false;

        $shouldSend = ($result['created'] && !empty($result['plain_password'])) || !empty($context['force_send']);
        if ($shouldSend && !empty($result['plain_password'])) {
            $waDispatched = $this->sendCredentialsViaWhatsApp(
                $customer,
                $result['user'],
                $result['plain_password'],
                $context,
                $sync
            );
        }

        return [
            'user' => $result['user'],
            'plain_password' => $result['plain_password'],
            'created' => $result['created'],
            'wa_dispatched' => $waDispatched,
        ];
    }

    /**
     * Kirim kredensial login portal pelanggan ke WhatsApp.
     *
     * @param  array<string, mixed>  $context
     */
    public function sendCredentialsViaWhatsApp(
        Customer $customer,
        User $user,
        string $plainPassword,
        array $context = [],
        bool $sync = true
    ): bool {
        if (empty($customer->phone) && empty($user->whatsapp)) {
            return false;
        }

        try {
            $payload = array_merge([
                'service_type' => $context['service_type'] ?? 'pppoe',
                'package_name' => $context['package_name'] ?? 'Portal Pelanggan',
                'due_date' => $context['due_date'] ?? '-',
                'portal_username' => $user->username ?: $customer->code ?: $customer->phone,
                'portal_password' => $plainPassword,
                'portal_only' => (bool) ($context['portal_only'] ?? false),
            ], $context['extra_credentials'] ?? []);

            app(WhatsAppNotificationService::class)->notifyCustomerCreated(
                $customer,
                $payload,
                sync: $sync
            );

            return true;
        } catch (\Throwable $e) {
            Log::warning('[CustomerCredentialService] Gagal kirim kredensial WhatsApp: ' . $e->getMessage(), [
                'customer_id' => $customer->id,
                'user_id' => $user->id,
            ]);
            return false;
        }
    }

    private function resolvePlainPassword(?string $preferredPassword): string
    {
        $trimmed = $preferredPassword !== null ? trim($preferredPassword) : '';
        if ($trimmed === '' || $trimmed === '123456') {
            return self::generatePassword();
        }
        // Jangan gunakan bcrypt hash sebagai plain password
        if (str_starts_with($trimmed, '$2y$') || str_starts_with($trimmed, '$2b$') || str_starts_with($trimmed, '$argon2')) {
            return self::generatePassword();
        }
        return $trimmed;
    }

    private function attachCustomerRole(User $user): void
    {
        if (!$user->hasRole('customer')) {
            $role = Role::where('name', 'customer')->first();
            if ($role) {
                $user->roles()->syncWithoutDetaching([$role->id]);
            }
        }
    }
}
