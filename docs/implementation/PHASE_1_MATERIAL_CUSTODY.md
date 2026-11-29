# DSBILLING ENTERPRISE — PHASE 1 IMPLEMENTATION SPECIFICATION
## Material Custody & Inventory Ledger Synchronization

> **Document Version:** 1.0.0 (Phase 1 Official Release)  
> **Status:** IMPLEMENTED & VERIFIED  
> **Authority:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md)  
> **Target Subsystems:** Inventory Subsystem, Mobile Workforce API, Field Service Custody  

---

## 1. Konteks Masalah & Audit Temuan (Phase 0)

Sebelum perbaikan Phase 1, audit menemukan inkonsistensi kritis pada pencatatan material lapangan:
1. **Discrepancy Saldo Custody vs Pemakaian:** Endpoint `POST /api/mobile/workforce/work-orders/{id}/materials` hanya membuat baris catatan di tabel `material_usages` tanpa memotong saldo stok titipan teknisi di tabel `inventory_custodies` (`used_quantity` tidak bertambah). Akibatnya, teknisi dapat memakai material tanpa batas (stok hantu).
2. **Duplikasi Model:** Terdapat dua model terpisah:
   - `App\Models\Workforce\MaterialUsage` (Tabel: `material_usages`)
   - `App\Models\CRM\MaterialUsage` (Tabel: `material_usages`)
3. **Risiko Race Condition & Stok Negatif:** Tidak ada baris penguncian (`lockForUpdate`), sehingga dua teknisi atau dua request simultan dapat memotong stok yang sama melebihi saldo fisik.

---

## 2. Solusi Rekayasa & SSOT Terpadu

```mermaid
sequenceDiagram
    autonumber
    actor Tech as Teknisi (Mobile App)
    participant API as MobileWorkforceApiController
    participant SMS as StockMutationService
    participant Custody as inventory_custodies Table
    participant Usage as inventory_usages Table
    participant MatUsage as material_usages Table

    Tech->>API: POST /work-orders/{id}/materials (custody_id, qty, sn)
    API->>SMS: recordWorkOrderMaterialUsage(...)
    activate SMS
    SMS->>SMS: Validate Tenant & Authorization
    SMS->>Custody: lockForUpdate() row by ID/SN/Tech
    Note over SMS,Custody: Anti-Negative Stock Check: (qty <= available)
    alt Stock Kurang / Kosong
        SMS-->>API: Throw InvalidArgumentException (422)
        API-->>Tech: Error: Kuantitas melebihi sisa bagasi
    else Stock Cukup
        SMS->>Custody: Increment used_quantity, update status ('used' / 'in_custody')
        SMS->>Usage: Insert InventoryUsage (work_order_id, branch_id, usage_number)
        SMS->>MatUsage: Create/Update MaterialUsage (SSOT)
        SMS-->>API: Return transaction result payload
        deactivate SMS
        API-->>Tech: 200 OK (Stok bagasi terpotong, tercatat di SPK)
    end
```

---

## 3. Komponen Implementasi Detail

### 3.1 Konsolidasi Model SSOT
- **SSOT Master:** [`app/Models/Workforce/MaterialUsage.php`](file:///D:/dsBilling/app/Models/Workforce/MaterialUsage.php)
  - Kolom lengkap: `uuid`, `work_order_id`, `installation_id`, `ticket_id`, `custody_id`, `item_id`, `inventory_usage_id`, `material_name`, `quantity`, `unit`, `serial_number`, `notes`.
  - Relasi lengkap: `workOrder()`, `installation()`, `ticket()`, `item()`, `custody()`, `inventoryUsage()`.
- **Backward Compatibility:** [`app/Models/CRM/MaterialUsage.php`](file:///D:/dsBilling/app/Models/CRM/MaterialUsage.php) kini mengekstend `App\Models\Workforce\MaterialUsage` sehingga seluruh kode CRM lama tetap berjalan 100% tanpa modifikasi breaking change.

### 3.2 Transaksi Atomik: [`StockMutationService.php`](file:///D:/dsBilling/app/Services/Inventory/StockMutationService.php)
Method `recordWorkOrderMaterialUsage()` menyediakan:
1. **Idempotency Gate:** Memeriksa `idempotencyKey` pada `MaterialUsage::where('uuid', $idempotencyKey)`. Request ganda akan mengembalikan record yang sudah tercatat tanpa memotong saldo ulang.
2. **Multi-Tenant Protection:** Memastikan cabang teknisi sesuai dengan cabang SPK (`$techUser->branch_id === $workOrder->branch_id`).
3. **Row-Level Locking:** Menggunakan `lockForUpdate()` saat membaca saldo `inventory_custodies` untuk mencegah *lost updates*.
4. **Anti-Negative Stock:**
   $$\text{Available Stock} = \max\left(0, \text{quantity} - \text{used\_quantity} - \text{returned\_quantity}\right)$$
   Jika $\text{Requested} > \text{Available}$, sistem langsung membatalkan transaksi dan melempar `InvalidArgumentException`.
5. **Dual Ledger Synchronization:**
   - Memperbarui tabel mutasi gudang teknisi: `inventory_usages` & `inventory_usage_items`.
   - Memperbarui tabel rincian SPK: `material_usages`.
   - Menghubungkan ID mutasi ke SPK melalui `inventory_usages.work_order_id` dan `material_usages.inventory_usage_id`.

---

## 4. Hasil Verifikasi Pengujian

Verifikasi otomatis dilakukan melalui test suite:
[`tests/Feature/Workforce/MaterialCustodyDeductionTest.php`](file:///D:/dsBilling/tests/Feature/Workforce/MaterialCustodyDeductionTest.php)

| Skenario Pengujian | Target Validasi | Hasil |
| :--- | :--- | :--- |
| **Pemotongan Normal** | Saldo custody terpotong, ledger ganda terbuat, link SPK valid | **PASS** |
| **Anti-Negative Stock** | Percobaan pemakaian melebihi sisa bagasi ditolak dengan exception | **PASS** |
| **Barang Tidak Ada di Bagasi** | Percobaan pemakaian barang tanpa custody ditolak | **PASS** |
| **Isolasi Tenant** | Teknisi cabang lain dilarang memotong material SPK cabang berbeda | **PASS** |
| **Idempotency Key** | Request submission berulang dengan key sama tidak memotong stok ganda | **PASS** |

**Status Pengujian:** 5/5 tests passing (21 assertions, 0 errors, 0 failures).
