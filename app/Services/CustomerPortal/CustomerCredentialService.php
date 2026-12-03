<?php

declare(strict_types=1);

namespace App\Services\CustomerPortal;

use App\Models\CRM\Customer;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\WhatsApp\WhatsAppNotificationService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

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
                    'plain_password' => null,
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
                    'plain_password' => null,
                    'created' => false,
                ];
            }
        }

        $plainPassword = $this->resolvePlainPassword($preferredPassword);
        $portalEmail = !empty($customer->email) ? trim((string) $customer->email) : null;
        if ($portalEmail && User::where('email', $portalEmail)->exists()) {
            $portalEmail = null;
        }

        $username = $code !== '' ? $code : ('CUST-' . $customer->id);
        $userAttrs = array_merge([
            'name' => $customer->name,
            'email' => $portalEmail,
            'whatsapp' => $customer->phone,
            'customer_code' => $code !== '' ? $code : $username,
            'username' => $username,
            'password' => Hash::make($plainPassword),
            'is_active' => true,
        ], $extraUserAttrs);

        $user = User::create($userAttrs);
        $this->attachCustomerRole($user);

        if ($customer->user_id !== $user->id) {
            $customer->update(['user_id' => $user->id]);
        }

        return [
            'user' => $user,
            'plain_password' => $plainPassword,
            'created' => true,
        ];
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
