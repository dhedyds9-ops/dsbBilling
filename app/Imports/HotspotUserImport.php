<?php

namespace App\Imports;

use App\Imports\Concerns\ResolvesImportEntities;
use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Services\CRM\CustomerCodeGenerator;
use App\Services\CRM\CustomerValidationService;
use App\Services\CustomerPortal\CustomerCredentialService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class HotspotUserImport implements ToCollection, WithHeadingRow
{
    use ResolvesImportEntities;

    protected $user;

    public function __construct($user)
    {
        $this->user = $user;
    }

    public function collection(Collection $rows)
    {
        $successCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $errorMessages = [];

        $enforcedResellerId = $this->getEffectiveResellerIdFromUser();
        $operatorUserId = $this->getOperatorUserId();
        $operatorBranchId = $this->getOperatorBranchId();

        foreach ($rows as $index => $row) {
            $norm = $this->normalizeRowKeys($row);

            // 1. Deteksi Username Hotspot
            $username = $norm['username']
                ?? $norm['login']
                ?? $norm['user']
                ?? $norm['userid']
                ?? $norm['kode']
                ?? $norm['account']
                ?? null;

            if (empty($username) && !empty($norm['name'])) {
                $username = $norm['name'];
            }

            // 2. Deteksi Paket / Service Profile
            $packageName = $norm['serviceprofile']
                ?? $norm['paketlangganan']
                ?? $norm['paket']
                ?? $norm['profile']
                ?? $norm['plan']
                ?? $norm['groupname']
                ?? $norm['group']
                ?? $norm['profilename']
                ?? $norm['namapaket']
                ?? null;

            if (empty($username) && empty($packageName)) {
                $skippedCount++;
                continue;
            }

            if (empty($username)) {
                $errorMessages[] = 'Baris ' . ($index + 2) . ': Username wajib diisi.';
                continue;
            }

            try {
                // 3. Pencarian Paket (ter-cache & lintas scope)
                $serviceProfile = $this->resolveServiceProfile($packageName, ['hotspot', 'member_hotspot', 'member'], true);
                if (!$serviceProfile) {
                    throw new \Exception("Paket '$packageName' tidak ditemukan di sistem.");
                }

                // 4. Deteksi Router / NAS & Reseller
                $routerName = $norm['router']
                    ?? $norm['nas']
                    ?? $norm['mikrotik']
                    ?? $norm['mikrotiknas']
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

                // 5. Data Pelanggan & Kredensial
                $customerName = $norm['customer']
                    ?? $norm['customername']
                    ?? $norm['namapelanggan']
                    ?? $norm['fullname']
                    ?? $norm['nama']
                    ?? $norm['comment']
                    ?? null;

                if (empty($customerName) && !empty($norm['name']) && $username !== $norm['name']) {
                    $customerName = $norm['name'];
                }

                if (empty($customerName)) {
                    $customerName = 'Pelanggan ' . ucwords(str_replace(['.', '_', '-'], ' ', $username));
                }

                $rawPhone = $norm['phone']
                    ?? $norm['nohp']
                    ?? $norm['whatsapp']
                    ?? $norm['notelp']
                    ?? $norm['telp']
                    ?? $norm['telepon']
                    ?? null;

                $password = $norm['password']
                    ?? $norm['pass']
                    ?? $norm['sandi']
                    ?? $norm['katasandi']
                    ?? $norm['value']
                    ?? null;
                $password = $password ?: Str::random(8);

                $macAddress = $norm['macaddress']
                    ?? $norm['mac']
                    ?? $norm['callerid']
                    ?? $norm['callingstationid']
                    ?? null;

                $staticIp = $norm['staticip']
                    ?? $norm['ip']
                    ?? $norm['ipaddress']
                    ?? $norm['framedipaddress']
                    ?? null;

                $rawStatus = strtolower((string) ($norm['status'] ?? $norm['state'] ?? 'active'));
                $status = in_array($rawStatus, ['active', 'inactive', 'suspended', 'pending'], true) ? $rawStatus : 'active';

                $isUpdate = false;

                DB::transaction(function () use (
                    $username,
                    $password,
                    $serviceProfile,
                    $router,
                    $resellerId,
                    $operatorUserId,
                    $operatorBranchId,
                    $customerName,
                    $rawPhone,
                    $macAddress,
                    $staticIp,
                    $status,
                    $index,
                    &$isUpdate
                ) {
                    $existingHotspotUser = HotspotUser::withoutGlobalScopes()
                        ->withTrashed()
                        ->whereRaw('LOWER(username) = ?', [strtolower($username)])
                        ->first();

                    if (!$existingHotspotUser && PPPoEUser::withoutGlobalScopes()->whereRaw('LOWER(username) = ?', [strtolower($username)])->exists()) {
                        throw new \InvalidArgumentException("Username '{$username}' sudah digunakan oleh akun PPPoE.");
                    }

                    $cs = CustomerService::withoutGlobalScopes()
                        ->withTrashed()
                        ->whereRaw('LOWER(username) = ?', [strtolower($username)])
                        ->first();

                    // 6. Penanganan Pelanggan & Nomor HP
                    $existingCustomer = $existingHotspotUser?->real_customer ?? $cs?->customer;
                    $isEmptyPhone = empty($rawPhone) || in_array($rawPhone, ['0', '0000', '0000000000'], true);

                    if (!$existingCustomer && !$isEmptyPhone) {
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

                            if ($phoneCandidate && mb_strtolower(trim((string) $phoneCandidate->name)) === mb_strtolower(trim((string) $customerName))) {
                                $existingCustomer = $phoneCandidate;
                            }
                        }
                    } elseif (!$existingCustomer && $isEmptyPhone) {
                        $existingCustomer = Customer::withoutGlobalScopes()
                            ->whereNull('deleted_at')
                            ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
                            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $customerName))])
                            ->first();
                    }

                    $phoneToUse = $isEmptyPhone
                        ? ('0899' . str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT) . random_int(100, 999))
                        : $rawPhone;

                    $customer = $existingCustomer;
                    if (!$customer) {
                        CustomerValidationService::validateName($customerName);
                        if (!$isEmptyPhone) {
                            CustomerValidationService::validatePhone($phoneToUse);
                        }
                        $customer = Customer::create([
                            'code' => CustomerCodeGenerator::generate(),
                            'name' => $customerName,
                            'phone' => $phoneToUse,
                            'status' => $status === 'active' ? 'active' : 'inactive',
                            'reseller_id' => $resellerId,
                            'branch_id' => $operatorBranchId,
                            'created_by' => $operatorUserId,
                            'updated_by' => $operatorUserId,
                        ]);
                        app(CustomerCredentialService::class)
                            ->createOrAttachPortalUser($customer, $password ?: null);
                    }

                    if ($cs) {
                        if ($cs->trashed()) {
                            $cs->restore();
                        }
                        $cs->update([
                            'customer_id' => $customer->id,
                            'service_profile_id' => $serviceProfile->id,
                            'password' => $password,
                            'reseller_id' => $resellerId ?? $cs->reseller_id,
                            'branch_id' => $cs->branch_id ?? $operatorBranchId,
                            'status' => $status === 'active' ? 'active' : $cs->status,
                            'updated_by' => $operatorUserId,
                        ]);
                    } else {
                        $cs = CustomerService::create([
                            'uuid' => (string) Str::uuid(),
                            'customer_id' => $customer->id,
                            'service_profile_id' => $serviceProfile->id,
                            'username' => $username,
                            'password' => $password,
                            'reseller_id' => $resellerId,
                            'branch_id' => $operatorBranchId,
                            'status' => $status === 'active' ? 'active' : 'inactive',
                            'created_by' => $operatorUserId,
                            'updated_by' => $operatorUserId,
                        ]);
                    }

                    $customerServiceId = $cs->id;

                    // 7. Simpan atau Perbarui Hotspot User
                    if ($existingHotspotUser) {
                        $isUpdate = true;
                        if ($existingHotspotUser->trashed()) {
                            $existingHotspotUser->restore();
                        }
                        $existingHotspotUser->update([
                            'password' => $password,
                            'customer_service_id' => $customerServiceId,
                            'service_profile_id' => $serviceProfile->id,
                            'router_id' => $router?->id ?? $existingHotspotUser->router_id,
                            'reseller_id' => $resellerId ?? $existingHotspotUser->reseller_id,
                            'branch_id' => $existingHotspotUser->branch_id ?? $operatorBranchId,
                            'mac_address' => $macAddress ?? $existingHotspotUser->mac_address,
                            'static_ip' => $staticIp ?? $existingHotspotUser->static_ip,
                            'status' => $status,
                            'activated_at' => $status === 'active' ? ($existingHotspotUser->activated_at ?? now()) : null,
                            'updated_by' => $operatorUserId,
                        ]);
                    } else {
                        HotspotUser::create([
                            'uuid' => (string) Str::uuid(),
                            'username' => $username,
                            'password' => $password,
                            'customer_service_id' => $customerServiceId,
                            'service_profile_id' => $serviceProfile->id,
                            'router_id' => $router?->id,
                            'reseller_id' => $resellerId,
                            'branch_id' => $operatorBranchId,
                            'mac_address' => $macAddress,
                            'static_ip' => $staticIp,
                            'status' => $status,
                            'activated_at' => $status === 'active' ? now() : null,
                            'created_by' => $operatorUserId,
                            'updated_by' => $operatorUserId,
                        ]);
                    }

                    // 8. Pasang mesin penagih (Subscription + invoice periode pertama).
                    //    Tanpa langkah ini, pelanggan hasil import tidak akan pernah
                    //    ditagih karena pipeline billing harian hanya membaca tabel
                    //    `subscriptions`.
                    if ($cs->status === 'active') {
                        $cs->setRelation('serviceProfile', $serviceProfile);
                        app(\App\Services\Billing\ServiceBillingProvisioner::class)
                            ->ensure($cs, $operatorUserId);
                    }
                });

                $successCount++;
                if ($isUpdate) {
                    $updatedCount++;
                }
            } catch (\Throwable $e) {
                $this->safeLogError('Import failed for hotspot user row', [
                    'username' => $username,
                    'error' => $e->getMessage(),
                ]);
                $errorMessages[] = 'Baris ' . ($index + 2) . " ($username): " . $e->getMessage();
            }
        }

        if ($successCount === 0) {
            $msg = 'Gagal mengimpor data Hotspot User! Tidak ada baris yang valid.';
            if ($skippedCount > 0) {
                $msg .= " Sistem melewatkan $skippedCount baris kosong.";
            }
            if (count($errorMessages) > 0) {
                $msg .= ' Error: ' . implode('; ', array_slice($errorMessages, 0, 3));
            }
            throw new \Exception($msg);
        }

        $infoMsg = "$successCount Hotspot User berhasil diproses" . ($updatedCount > 0 ? " ($updatedCount diperbarui)" : '') . '.';
        if (count($errorMessages) > 0) {
            $infoMsg .= ' Beberapa baris dilewati: ' . implode('; ', array_slice($errorMessages, 0, 3));
        }

        session()->flash('import_result', $infoMsg);
    }
}
