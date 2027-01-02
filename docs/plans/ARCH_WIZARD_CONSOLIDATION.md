# ARCH — Konsolidasi Wizard Pendaftaran Pelanggan (Admin · Reseller · Teknisi)

Status: **IMPLEMENTED (P0–P3)** — lihat status per-fase di §7
Modul: CRM / PSB (Provisioning) / Portal Teknisi
Penulis: dsbilling-architect (didahului recon `01-dsbilling-recon`)
Bahasa kode: English identifier · Prosa: Bahasa Indonesia
Referensi: `docs/SSOT.md`, `docs/audit/PHASE_9_2_1_WIZARD_PERSISTENCE_INTEGRITY_AUDIT.md`

---

## 1. Ringkasan & Keputusan

Terdapat **3 wizard pelanggan** tetapi hanya **2 basis kode**:

| Portal | Komponen | Route (name) | Middleware grup |
|---|---|---|---|
| Admin (CRM) | [Wizard.php](file:///d:/dsBilling/app/Livewire/Crm/Customer/Wizard.php) | `crm.customers.wizard` | **hanya `auth`** ⚠ |
| Reseller | [Wizard.php](file:///d:/dsBilling/app/Livewire/ResellerPortal/Customer/Wizard.php) | `reseller-portal.customers.wizard` | `role:reseller,administrator,manager` |
| Teknisi | [Wizard.php](file:///d:/dsBilling/app/Livewire/Isp/Technician/Installation/Wizard.php) | `technician.installation.wizard` | `role:administrator,manager,teknisi` + `job_function:TECHNICIAN` + `workforce.checked_in` |

**Fakta kunci:** Admin = *thin subclass* dari Reseller (mewarisi view & logika). Yang benar-benar divergen hanya **Teknisi**.

Keputusan desain yang **diusulkan** (menunggu konfirmasi):

| # | Pertanyaan | Usulan keputusan |
|---|-----------|------------------|
| 1 | Basis kode | Pertahankan **2 wizard** (Komersial & Teknisi); satukan *core onboarding* agar tidak duplikat |
| 2 | SSOT pembuatan pelanggan | Satu service `CustomerRegistrationService` dipakai ketiganya |
| 3 | Otorisasi Admin/CRM | Perketat grup `crm.*` dengan `role:` (tanpa role baru) |
| 4 | Mutasi stok custody PSB | Satu SSOT yang dipanggil konsisten lintas portal |

---

## 2. Masalah Saat Ini (gap teridentifikasi)

### 2.1 Duplikasi pembuatan pelanggan (SSOT breach)

Jalur Admin/Reseller **100% mendelegasikan** ke `ProvisioningService::activatePPPoEService()` / `activateHotspotService()`, yang di dalamnya memanggil [`findOrCreateCustomer()`](file:///d:/dsBilling/app/Services/Provisioning/ProvisioningService.php#L1071) (protected) — ini perilaku kanonik.

Sebaliknya, [Wizard Teknisi](file:///d:/dsBilling/app/Livewire/Isp/Technician/Installation/Wizard.php#L1003-L1068) **menulis ulang** resolusi pelanggan secara inline (`Customer::create`, `CustomerCodeGenerator::generate()`, `CustomerValidationService::validateName()`, normalisasi 0/62, deteksi duplikat nomor HP) sebelum akhirnya tetap memanggil `activate*Service()`. Artinya logika yang sama hidup di **dua tempat** dan harus disinkronkan manual setiap kali aturan pelanggan berubah.

### 2.2 Otorisasi lemah pada CRM (role boundary)

Grup route [crm.*](file:///d:/dsBilling/routes/web.php#L557) hanya dibungkus `auth` (komentar: "BACKWARD COMPAT"). Karena [Crm\Customer\Wizard](file:///d:/dsBilling/app/Livewire/Crm/Customer/Wizard.php#L17) menyalakan `showOwnershipFields = true`, wizard yang dapat menetapkan `reseller_id` / `sales_id` / `branch_id` berpotensi diakses pengguna terautentikasi mana pun. Bertentangan dengan prinsip *role boundary* (`UserRole`), yang juga melarang pembuatan role baru.

### 2.3 Asimetri efek samping stok — **hasil audit: TIDAK ADA gap kode**

Pemotongan custody PSB (`StockMutationService::recordPsbConsumption`) ternyata sudah dipanggil dari **kedua** jalur:

- Teknisi — [Wizard.php L1373](file:///d:/dsBilling/app/Livewire/Isp/Technician/Installation/Wizard.php#L1373)
- Reseller — [Wizard.php L295](file:///d:/dsBilling/app/Livewire/ResellerPortal/Customer/Wizard.php#L295)

Keduanya menuju SSOT yang sama. Gap yang tersisa murni **kebijakan**, bukan duplikasi kode:

- Portal **Reseller** memangkas custody tangan reseller pemilik (`$ownerId && $isPppoe`) — pemilik memegang stok perangkat.
- Portal **Admin/CRM** (`showOwnershipFields = true`) **tidak** memangkas custody tangan; keputusan eksplisit karena Admin tidak memegang stok (lihat §4.5).

Karena itu **P2 = verifikasi/konsistensi**, tanpa perubahan kode wajib.

### 2.4 Divergensi input tanggal — **diselesaikan pada P3**

Wizard Teknisi awalnya memakai `now()`/`created_at` untuk tanggal pelanggan; tanpa input tanggal bisnis manual (kontras dengan *lesson learned* back-dating pada inventaris). Kini tersedia input **Tanggal Aktivasi** (`activation_date`, default hari ini) pada Step 6.

---

## 3. Boundary Domain & Kepemilikan SSOT (Target)

```
┌──────────────────────────────────────────────────────────────────────┐
│ PRESENTATION (Thin UI — Livewire)                                     │
│  A. Wizard Komersial  (Admin ≡ Reseller, 1 basis)                     │
│  B. Wizard Teknisi    (SPK-driven, jaringan fisik)                    │
│  → hanya mount/render/dispatch & validasi langkah (UI)                │
└───────────────┬───────────────────────────────────────────────────────┘
                │ memanggil (bukan menulis DB)
┌───────────────▼───────────────────────────────────────────────────────┐
│ DOMAIN SERVICE (SSOT)                                                 │
│  CustomerRegistrationService  ← resolusi & ciptaan pelanggan (BARU/ekstraksi)│
│  ProvisioningService        ← aktivasi layanan PPPoE/Hotspot (SUDAH ADA)  │
│  WifiConfigurationService / GenieAcsProvisioningService (TR-069)          │
│  StockMutationService       ← mutasi custody PSB (SUDAH ADA)              │
└───────────────────────────────────────────────────────────────────────┘
```

**Aturan kepemilikan:**
- Siapa pun yang butuh pelanggan (baru/lama) → **hanya** lewat `CustomerRegistrationService`. Dilarang ada `Customer::create` di dalam komponen Livewire.
- Aktivasi layanan → tetap `ProvisioningService::activate*Service()` (SSOT yang sudah ada).
- Konfigurasi perangkat fisik (WAN/WiFi/ONT) hanya di wizard Teknisi via service TR-069.

---

## 4. Desain Target

### 4.1 Ekstraksi SSOT: `CustomerRegistrationService` (BARU)

Ekstrak `findOrCreateCustomer()` yang saat ini `protected` di `ProvisioningService` menjadi service tunggal:

```php
namespace App\Services\CRM;

final class CustomerRegistrationService
{
    /**
     * Resolusi tunggal pelanggan untuk seluruh wizard.
     * Menggabungkan: dedup nomor HP (0/62), guard akun staf, generate kode,
     * pembuatan user portal + role customer, retry duplikasi kode.
     *
     * @return array{customer: Customer, portal_created: bool, portal_password: ?string}
     */
    public function resolveOrCreate(array $data, int $actorId): array;
}
```

- `ProvisioningService::findOrCreateCustomer()` di-*delegate* ke service ini (menjaga kontrak `activate*Service` tetap utuh).
- Wizard Teknisi mengganti blok inline (L1003–L1068) dengan pemanggilan `resolveOrCreate()`.
- **Manfaat:** satu tempat untuk aturan dedup/validasi/portal-account; TestID yang sudah ada (`PsbWizard*Test`) berlaku lintas portal.

### 4.2 Wizard Komersial (Admin ≡ Reseller)

- Pertahankan pola *thin subclass* (SSOT tak berubah).
- Tidak ada perubahan pada langkah 1–7.
- `showOwnershipFields` **hanya** boleh true dengan jaminan otorisasi (lihat §4.4).

### 4.3 Wizard Teknisi

- Pertahankan struktur 6+1 langkah dan fitur unik (Smart Skip, autofind OLT, deteksi vendor SN, TR-069).
- Ganti blok resolusi pelanggan inline → `CustomerRegistrationService::resolveOrCreate()`.
- Sisipkan **input tanggal bisnis** (opsional, default hari ini) untuk `activation_date` demi akurasi historis.
- Setelah aktivasi sukses, panggil SSOT custody yang sama dengan jalur Reseller bila relevan (lihat §4.5).

### 4.4 RBAC & Route (tanpa role baru — sesuai `UserRole`)

| Route group | Middleware saat ini | Usulan |
|---|---|---|
| `crm.*` | `auth` | `auth` + `role:administrator,manager,customer_service,marketing` |
| `reseller-portal.*` | `role:reseller,administrator,manager` | tetap |
| `technician.*` | `role:…,teknisi` + `job_function:TECHNICIAN` + `workforce.checked_in` | tetap |

Guard tambahan di komponen: `showOwnershipFields` hanya aktif bila `auth()->user()->isSuperAdmin() || hasRole(['administrator','manager'])`; selain itu field ownership disembunyikan dan `resolveOwnerId()` jatuh ke `getEffectiveResellerId()`.

### 4.5 Mutasi Stok Custody PSB (SSOT tunggal)

- Tetapkan satu pintu: `StockMutationService::recordPsbConsumption()` dipanggil dari jalur mana pun yang mengeksekusi PSB dengan perangkat/material.
- Eksplisitkan kebijakan: Admin tidak memutasi custody tangan *(karena Admin tidak memegang stok)* — didokumentasikan sebagai aturan, bukan efek samping `!showOwnershipFields`.

---

## 5. Rencana Skema (Additif saja)

**Tidak ada tabel/kolom baru yang wajib.** Konsolidasi adalah refactor service + route; skema tetap.

Opsional (bila §4.3 disetujui): tidak perlu kolom baru — `activation_date` sudah tersedia pada payload aktivasi.

> Prinsip: 100% aditif, tanpa `drop`/`rename`, `down()` reversible (bila ada migrasi).

---

## 6. Alur Eksekusi (setelah desain disetujui)

```
Wizard Komersial (Admin/Reseller)          Wizard Teknisi
        │                                        │
        │ validate step (UI)                     │ validate step (UI) + pilih SPK
        ▼                                        ▼
   ProvisioningService::activate*Service    CustomerRegistrationService::resolveOrCreate
        │                                        │
        └──────────► CustomerRegistrationService ◄─┘   (SSOT pelanggan)
                             │
                             ▼
                    ProvisioningService::activate*Service
                             │
                             ▼
                    StockMutationService (custody)  +  (Teknisi) TR-069 WiFi/WAN
```

---

## 7. Roadmap Implementasi (fase)

| Fase | Lingkup | Risiko | Deliverable | Status |
|---|---|---|---|---|
| **P0** | Perketat middleware `crm.*` + guard `showOwnershipFields` (§4.4) | Rendah | Route + guard | ✅ Selesai |
| **P1** | Ekstraksi `CustomerRegistrationService`; delegate dari `ProvisioningService`; migrasikan Wizard Teknisi (§4.1, §4.3) | Sedang | Service baru + refactor komponen | ✅ Selesai |
| **P2** | Satukan SSOT custody PSB lintas portal (§4.5) | Sedang | Pemanggilan konsisten | ✅ Terverifikasi (kode sudah konsisten; §2.3) |
| **P3** | Input tanggal bisnis opsional pada Wizard Teknisi (§4.3) | Rendah | Field + validasi | ✅ Selesai |

Setiap fase diverifikasi dengan: `php artisan test --filter=PsbWizard` dan `--filter=WizardSubmission`, plus `psb_wizard` branch-isolation test.

> **Hasil verifikasi akhir:** `PsbWizard*` → **30 passed (235 assertions)**. `WizardSubmission` → 2 passed; 3 gagal **pre-existing** pada `HEAD` (lookup `phone` mentah vs nilai ternormalisasi `cleanPhone`, tidak terkait konsolidasi ini — direproduksi identik di baseline `f9c2d076`).

---

## 8. Quality Gates

- [x] Tidak ada `Customer::create` / `CustomerCodeGenerator` di dalam komponen Livewire (semua lewat service).
- [x] Role assignment hanya memakai `UserRole` enum; tanpa role baru.
- [x] Route `crm.*` terproteksi `role:`.
- [x] Scoping (`branch_id`/`reseller_id`) dipertahankan pada semua entitas terkait.
- [x] Efek samping stok custody terdokumentasi & konsisten (§2.3).
- [~] Semua test `PsbWizard*` hijau (30/30); `WizardSubmission` menyisakan 3 kegagalan *pre-existing* di luar ruang lingkup (lihat §7).

---

## 9. Risiko & Mitigasi

| Risiko | Mitigasi |
|---|---|
| Memperketat `crm.*` memutus akses internal sah | Sertakan `customer_service`/`marketing`; uji per-role sebelum rilis |
| Ekstraksi service memecah `activate*Service` | Delegate tipis; jaga signature `findOrCreateCustomer` tetap ada |
| Refactor Wizard Teknisi mengganggu Smart Skip | Uji regresi `SmartSkip` + `hydrateNetworkFromRegisteredOnu` |
| Perubahan menyentuh produksi PSB | Fase bertahap, rilis per-fase, rollback = revert refactor (tanpa migrasi) |

---

## 10. Handoff

- ke `03-dsbilling-design` — bila perlu penyesuaian wireframe (indikator langkah bersama).
- ke `05-dsbilling-backend` — implementasi `CustomerRegistrationService` + guard route.
- ke `07-dsbilling-test` — test RBAC `crm.*` & regresi `PsbWizard*`.
