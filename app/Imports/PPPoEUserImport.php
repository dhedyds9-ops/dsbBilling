<?php

namespace App\Imports;

use App\Imports\Concerns\ResolvesImportEntities;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Services\Provisioning\ProvisioningService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class PPPoEUserImport implements ToCollection, WithHeadingRow
{
    use ResolvesImportEntities;

    protected $user;
    protected $provisioningService;

    public function __construct($user)
    {
        $this->user = $user;
        $this->provisioningService = app(ProvisioningService::class);
    }

    public function collection(Collection $rows)
    {
        $successCount = 0;
        $skippedCount = 0;
        $updatedCount = 0;
        $errorMessages = [];

        // Nama pelanggan yang BARU dibuat pada batch impor ini (lowercase, trimmed).
        // Dipakai untuk menolak baris duplikat nama pelanggan di dalam satu berkas impor,
        // tanpa mengganggu penambahan layanan multi-service untuk pelanggan yang sudah ada.
        $batchCreatedCustomerNames = [];

        $enforcedResellerId = $this->getEffectiveResellerIdFromUser();
        $operatorUserId = $this->getOperatorUserId();
        $operatorBranchId = $this->getOperatorBranchId();

        foreach ($rows as $index => $row) {
            $norm = $this->normalizeRowKeys($row);

            // Deteksi Username PPPoE (mendukung standar ekspor MikroTik, MSRadius, & template)
            $username = $norm['username']
                ?? $norm['login']
                ?? $norm['user']
                ?? $norm['userid']
                ?? $norm['loginid']
                ?? $norm['account']
                ?? $norm['kode']
                ?? null;

            if (empty($username) && !empty($norm['name'])) {
                $username = $norm['name'];
            }

            // Deteksi Nama Pelanggan
            $namaPelanggan = $norm['namapelanggan']
                ?? $norm['fullname']
                ?? $norm['customer']
                ?? $norm['customername']
                ?? $norm['nama']
                ?? $norm['comment']
                ?? null;

            if (empty($namaPelanggan) && !empty($norm['name']) && $username !== $norm['name']) {
                $namaPelanggan = $norm['name'];
            }

            if (empty($username) && empty($namaPelanggan)) {
                $skippedCount++;
                continue;
            }

            if (empty($username)) {
                $errorMessages[] = 'Baris ' . ($index + 2) . ': Kolom Username tidak ditemukan / kosong.';
                continue;
            }

            if (empty($namaPelanggan)) {
                $namaPelanggan = ucwords(str_replace(['.', '_', '-'], ' ', $username));
            }

            try {
                // 1. Paket Langganan / Service Profile (ter-cache per import)
                $paketRaw = $norm['paketlangganan']
                    ?? $norm['paket']
                    ?? $norm['serviceprofile']
                    ?? $norm['profile']
                    ?? $norm['plan']
                    ?? $norm['groupname']
                    ?? $norm['group']
                    ?? $norm['profilename']
                    ?? $norm['namapaket']
                    ?? $norm['service']
                    ?? null;

                $serviceProfile = $this->resolveServiceProfile($paketRaw, ['pppoe', 'ftth', 'kombinasi'], true);
                if (!$serviceProfile) {
                    throw new \RuntimeException('Belum ada Paket Layanan (ServiceProfile) yang terdaftar di sistem.');
                }

                // 2. Router / NAS & Reseller
                $routerName = $norm['router']
                    ?? $norm['mikrotiknas']
                    ?? $norm['nas']
                    ?? $norm['routernas']
                    ?? $norm['nasname']
                    ?? null;
                $router = $this->resolveRouter($routerName);

                $resellerName = $norm['reseller']
                    ?? $norm['mitra']
                    ?? $norm['owner']
                    ?? $norm['resellername']
                    ?? null;
                $resellerId = $this->resolveResellerId($resellerName, $enforcedResellerId);

                // 3. Data Teknis
                $mac = $norm['macaddress']
                    ?? $norm['mac']
                    ?? $norm['callerid']
                    ?? $norm['callingstationid']
                    ?? null;

                $ip = $norm['ipaddress']
                    ?? $norm['ip']
                    ?? $norm['staticip']
                    ?? $norm['framedip']
                    ?? $norm['framedipaddress']
                    ?? null;

                $password = $norm['password']
                    ?? $norm['pass']
                    ?? $norm['sandi']
                    ?? $norm['katasandi']
                    ?? $norm['value']
                    ?? null;

                $email = $norm['email'] ?? null;
                if (empty($password) && !empty($email) && !str_contains($email, '@')) {
                    $password = $email;
                    $email = null;
                }
                $password = $password ?: Str::random(8);

                $statusRaw = strtolower((string) ($norm['status'] ?? $norm['state'] ?? 'active'));
                $status = in_array($statusRaw, ['active', 'inactive', 'suspended', 'pending'], true) ? $statusRaw : 'active';

                // 4. Cek Duplikasi / Re-import (termasuk yang pernah soft-delete)
                $existingPPPoE = PPPoEUser::withoutGlobalScopes()
                    ->withTrashed()
                    ->whereRaw('LOWER(username) = ?', [strtolower($username)])
                    ->first();

                if ($existingPPPoE) {
                    if ($existingPPPoE->trashed()) {
                        $existingPPPoE->restore();
                    }

                    $existingPPPoE->update([
                        'password' => $password,
                        'service_profile_id' => $serviceProfile->id ?? $existingPPPoE->service_profile_id,
                        'router_id' => $router?->id ?? $existingPPPoE->router_id,
                        'reseller_id' => $resellerId ?? $existingPPPoE->reseller_id,
                        'branch_id' => $existingPPPoE->branch_id ?? $operatorBranchId,
                        'mac_address' => $mac ?? $existingPPPoE->mac_address,
                        'static_ip' => $ip ?? $existingPPPoE->static_ip,
                        'status' => $status,
                        'activated_at' => $status === 'active' ? ($existingPPPoE->activated_at ?? now()) : $existingPPPoE->activated_at,
                        'suspended_at' => $status === 'suspended' ? now() : null,
                        'updated_by' => $operatorUserId,
                    ]);

                    $cs = $existingPPPoE->customer_service_id
                        ? CustomerService::withoutGlobalScopes()->withTrashed()->find($existingPPPoE->customer_service_id)
                        : null;

                    if ($cs) {
                        if ($cs->trashed()) {
                            $cs->restore();
                        }
                        $cs->update([
                            'password' => $password,
                            'service_profile_id' => $serviceProfile->id ?? $cs->service_profile_id,
                            'reseller_id' => $resellerId ?? $cs->reseller_id,
                            'branch_id' => $cs->branch_id ?? $operatorBranchId,
                            'status' => $status,
                            'suspended_at' => $status === 'suspended' ? now() : null,
                            'updated_by' => $operatorUserId,
                        ]);
                    }

                    $successCount++;
                    $updatedCount++;
                    continue;
                }

                // Cek konflik lintas layanan sebelum provisioning
                if (HotspotUser::withoutGlobalScopes()->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists()) {
                    throw new \InvalidArgumentException("Username '{$username}' sudah digunakan oleh akun Hotspot.");
                }

                // 5. Pengikatan Nomor HP & Pelanggan Eksisting
                $rawPhone = $norm['phone']
                    ?? $norm['whatsapp']
                    ?? $norm['nohp']
                    ?? $norm['notelp']
                    ?? $norm['telp']
                    ?? $norm['telepon']
                    ?? null;

                $isEmptyPhone = empty($rawPhone) || in_array($rawPhone, ['0', '0000', '0000000000'], true);
                $existingCustomer = null;

                if (!$isEmptyPhone) {
                    $cleanPhone = preg_replace('/[^0-9]/', '', $rawPhone);
                    if (strlen($cleanPhone) >= 8) {
                        $p0 = str_starts_with($cleanPhone, '62') ? ('0' . substr($cleanPhone, 2)) : $cleanPhone;
                        $p62 = str_starts_with($cleanPhone, '0') ? ('62' . substr($cleanPhone, 1)) : $cleanPhone;

                        $phoneCandidate = Customer::withoutGlobalScopes()
                            ->whereNull('deleted_at')
                            ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
                            ->where(function ($q) use ($rawPhone, $p0, $p62) {
                                $q->where('phone', $rawPhone)
                                    ->orWhere('phone', $p0)
                                    ->orWhere('phone', $p62);
                            })
                            ->first();

                        if ($phoneCandidate && mb_strtolower(trim((string) $phoneCandidate->name)) === mb_strtolower(trim((string) $namaPelanggan))) {
                            $existingCustomer = $phoneCandidate;
                        }
                    }
                } else {
                    // Jika no HP kosong di Excel tetapi nama pelanggan sudah ada, tautkan ke pelanggan tsb (multi-layanan)
                    $nameKey = mb_strtolower(trim((string) $namaPelanggan));

                    // Tolak duplikat nama pelanggan yang BARU dibuat pada batch impor yang sama.
                    // Satu nama hanya boleh untuk satu pelanggan sehingga baris kedua (berbeda username)
                    // tidak boleh menempel/menduplikasi pelanggan yang baru dibuat di berkas yang sama.
                    if (in_array($nameKey, $batchCreatedCustomerNames, true)) {
                        throw new \InvalidArgumentException(
                            "Nama pelanggan '{$namaPelanggan}' duplikat di dalam berkas impor. " .
                            "Satu nama hanya boleh untuk satu pelanggan."
                        );
                    }

                    $existingCustomer = Customer::withoutGlobalScopes()
                        ->whereNull('deleted_at')
                        ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
                        ->whereRaw('LOWER(TRIM(name)) = ?', [$nameKey])
                        ->first();
                }

                $phoneToUse = $isEmptyPhone
                    ? ('0899' . str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT) . random_int(100, 999))
                    : $rawPhone;

                // 6. Payload Provisioning (non-blocking untuk bulk Excel import)
                $data = [
                    'name' => $namaPelanggan,
                    'phone' => $phoneToUse,
                    'email' => $email,
                    'address' => $norm['address'] ?? $norm['alamat'] ?? null,
                    'username' => $username,
                    'password' => $password,
                    'service_profile_id' => $serviceProfile->id,
                    'status' => $status,
                    'activation_date' => now()->format('Y-m-d'),
                    'notes' => 'Imported via Excel (Auto-Mapped)',
                    'router_id' => $router?->id,
                    'mac_address' => $mac,
                    'static_ip' => $ip,
                    'reseller_id' => $resellerId,
                    'branch_id' => $operatorBranchId,
                    'billing_cycle' => 'monthly',
                    'setup_fee' => 0,
                    'is_import' => true,
                    'skip_hardware_provisioning' => true,
                    'ignore_hardware_errors' => true,
                    'send_whatsapp' => false,
                ];

                if ($existingCustomer) {
                    $data['customer_id'] = $existingCustomer->id;
                }

                $isNewCustomerRow = ($existingCustomer === null);

                $this->provisioningService->activatePPPoEService($data, (int) ($operatorUserId ?? 1));

                if ($isNewCustomerRow) {
                    $batchCreatedCustomerNames[] = mb_strtolower(trim((string) $namaPelanggan));
                }

                $successCount++;
            } catch (\Throwable $e) {
                $this->safeLogError('PPPoE Import failed for row', [
                    'username' => $username,
                    'error' => $e->getMessage(),
                ]);
                $errorMessages[] = 'Baris ' . ($index + 2) . " ($username): " . $e->getMessage();
            }
        }

        if ($successCount === 0) {
            $msg = 'Gagal mengimpor data PPPoE! Tidak ada baris yang valid.';
            if ($skippedCount > 0) {
                $msg .= " Sistem melewatkan $skippedCount baris karena kolom 'username' atau data kosong.";
            }
            if (count($errorMessages) > 0) {
                $msg .= ' Error: ' . implode('; ', array_slice($errorMessages, 0, 3));
            }
            throw new \Exception($msg);
        }

        $infoMsg = "$successCount akun PPPoE berhasil diproses" . ($updatedCount > 0 ? " ($updatedCount diperbarui)" : '') . '.';
        if (count($errorMessages) > 0) {
            $infoMsg .= ' Beberapa baris dilewati: ' . implode('; ', array_slice($errorMessages, 0, 3));
        }
        session()->flash('import_result', $infoMsg);
    }
}
