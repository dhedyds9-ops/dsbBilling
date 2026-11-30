# DOKUMEN IMPLEMENTASI — PHASE 7
## dsBilling Enterprise Unified Field Service
### Standard Operating Procedure (SOP) — Inventory, Warehouse, Custody & Installed Asset Management

> **Status Dokumen:** SELESAI & TERVERIFIKASI  
> **Versi:** 1.0.0  
> **Author:** Antigravity System Architect  
> **Tanggal Implementasi:** 30 November 2026  
> **Target Repositori:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin Native, Material Design 3, SDK 35)  

---

## 1. Eksekutif Ringkasan

Sesuai arahan Master Prompt **PHASE 7 — INVENTORY DAN GUDANG**, sistem pengelolaan inventaris lapangan telah distandardisasi menjadi arsitektur mutasi material tertutup (*closed-loop material custody*) yang terintegrasi penuh dengan siklus hidup SPK Lapangan (*Unified Field Service Management*).

Implementasi ini menyelesaikan tantangan integritas stok ISP:
1. **Material Reservation:** Pembuatan SPK atau kebutuhan material mereservasi stok (`reserved_quantity`) di gudang tanpa memotong stok fisik (`quantity`), sehingga ketersediaan barang untuk SPK lain tetap akurat tanpa menyebabkan pencatatan fiktif.
2. **Material Issue (Dispatch) & Custody:** Pengeluaran barang dari gudang ke teknisi secara bersamaan memotong kuantitas fisik gudang, melepaskan kuantitas reservasi, dan memindahkan tanggung jawab ke saldo bagasi teknisi (`InventoryCustody`).
3. **Acknowledgment:** Teknisi wajib mengonfirmasi penerimaan material di bagasi melalui aplikasi Android/Web (`acknowledged_at`, `acknowledged_by`).
4. **Auto-Registration Installed Asset:** Pemakaian perangkat aktif/bernomor seri (ONT, ONU, Router, Switch, ODP) di lapangan otomatis meregistrasikan atau memperbarui model `Asset` berstatus `installed`, menautkan lokasi GPS, nomor pelanggan, dan riwayat SPK.
5. **Material Return (Anti-Overreturn):** Pengembalian material sisa atau rusak dari bagasi ke gudang dengan validasi batas saldo riil, mencegah pencatatan pengembalian fiktif yang melebihi saldo bagasi.
6. **Custody Reconciliation:** Rekonsiliasi matematis $\text{Issued} = \text{Consumed} + \text{Returned} + \text{Remaining}$, mendeteksi anomali jika pencatatan mutasi tidak sesuai dengan baris pemakaian aktual (`MaterialUsage`).
7. **Opening Installed Asset Inventory:** Kemampuan pendaftaran aset terpasang saldo awal (ODC, Joint Closure, ODP, Splitter, ONT) bagi ISP eksisting tanpa memotong stok gudang.
8. **Network Topology Hierarchy:** Penelusuran hierarki fisik berjenjang $\text{OLT} \rightarrow \text{ODC} \rightarrow \text{ODP} \rightarrow \text{Splitter} \rightarrow \text{ONU}$.

---

## 2. Alur Siklus Hidup Material Lapangan

```mermaid
flowchart TD
    subgraph Warehouse["1. Gudang (Warehouse)"]
        WS["Stok Fisik (quantity)"]
        WR["Stok Direservasi (reserved_quantity)"]
        WA["Stok Bebas (available_quantity)"]
    end

    subgraph Reservation["2. Reservasi SPK"]
        REQ["InventoryRequisition (approved)"]
        WS ---|Kuantitas tetap utuh| WR
    end

    subgraph Dispatch["3. Pengeluaran (Dispatch)"]
        DSP["InventoryDispatch"]
        MUT["InventoryStockMutation (outbound)"]
    end

    subgraph Bagasi["4. Bagasi Teknisi (Custody)"]
        CUST["InventoryCustody (in_custody)"]
        ACK["Konfirmasi Masuk Bagasi (acknowledged_at)"]
    end

    subgraph Field["5. Pelaksanaan Lapangan"]
        USAGE["MaterialUsage (SSOT)"]
        ASSET["Asset (status: installed)"]
        RET["InventoryReturn (good / damaged)"]
    end

    WA -->|reserveWorkOrderMaterials| REQ
    REQ -->|Batal SPK: releaseWorkOrderReservation| WA
    REQ -->|issueWorkOrderMaterials| DSP
    DSP --> MUT
    DSP --> CUST
    CUST --> ACK
    ACK -->|recordWorkOrderMaterialUsage| USAGE
    USAGE -->|Perangkat Serial/Aktif| ASSET
    ACK -->|returnCustodyToWarehouse| RET
    RET -->|Kondisi Good: Restock| WS
```

---

## 3. Komponen & Perubahan Kode

### 3.1 Skema Database (`database/migrations/2026_11_30_170000_add_field_service_columns_to_inventory_tables.php`)
Menambahkan kolom relasi audit non-destruktif ke tabel-tabel inventaris:
- **`assets`**:
  - `branch_id` (foreignId, nullable, index)
  - `work_order_id` (foreignId, nullable, index)
  - `customer_id` (foreignId, nullable, index)
- **`inventory_custodies`**:
  - `work_order_id` (foreignId, nullable, index)
  - `acknowledged_at` (dateTime, nullable)
  - `acknowledged_by` (foreignId, nullable)
- **`inventory_requisitions`**:
  - `work_order_id` (foreignId, nullable, index)
- **`inventory_dispatches`**:
  - `work_order_id` (foreignId, nullable, index)
- **`inventory_returns`**:
  - `work_order_id` (foreignId, nullable, index)

### 3.2 Model Eloquent
- **`App\Models\Inventory\Asset`**:
  - Mengimplementasikan `HasBranchScope` untuk isolasi multi-tenant.
  - Relasi baru: `branch()`, `workOrder()`, `customer()`, `installation()`.
  - Helper metode: `getTopologyChain(): array` untuk melacak rantai aset hingga ke root (OLT).
- **`App\Models\Inventory\InventoryCustody`**:
  - Menambahkan relasi `workOrder()`, fillables `work_order_id`, `acknowledged_at`, `acknowledged_by`.
- **`App\Models\Inventory\InventoryRequisition`**, **`InventoryDispatch`**, **`InventoryReturn`**:
  - Menambahkan fillable `work_order_id` dan relasi `workOrder()`.

### 3.3 Layanan Domain (`App\Services\Inventory\StockMutationService`)
Menambahkan 8 metode inti berstandar enterprise dengan *row-level locking* (`lockForUpdate()`) dan *database transactions*:
1. `reserveWorkOrderMaterials(WorkOrder $workOrder, int $warehouseId, array $items, ?int $actorId = null): InventoryRequisition`
2. `releaseWorkOrderReservation(WorkOrder $workOrder, ?int $actorId = null): void`
3. `issueWorkOrderMaterials(WorkOrder $workOrder, int $warehouseId, array $items, int $technicianId, ?int $actorId = null, ?string $notes = null): InventoryDispatch`
4. `acknowledgeCustodyReceipt(array|int $custodyIds, int $technicianId): array`
5. `returnCustodyToWarehouse(int $custodyId, float $quantity, int $warehouseId, ?string $notes = null, ?int $actorId = null, string $condition = 'good'): InventoryReturn`
6. `reconcileTechnicianCustody(int $technicianId, ?int $branchId = null): array`
7. `registerInstalledAsset(array $data, ?WorkOrder $workOrder = null): Asset`
8. `registerOpeningInstalledAsset(array $data, ?int $actorId = null): Asset`
9. Integrasi otomatis pada `recordWorkOrderMaterialUsage`: Jika barang memiliki serial number atau tipe serial, otomatis memanggil `registerInstalledAsset` tanpa interupsi transaksi pemakaian.

### 3.4 API Mobile & Routing (`routes/api.php` & `MobileInventoryApiController.php`)
- `POST /api/mobile/inventory/custody/acknowledge`: Teknisi mengonfirmasi material masuk bagasi.
- `GET /api/mobile/inventory/reconciliation`: Teknisi / supervisor memeriksa keseimbangan saldo bagasi.
- `POST /api/mobile/inventory/assets/register`: Pendaftaran aset perangkat terpasang di lapangan dari Android.
- `POST /api/mobile/workforce/custody/acknowledge` & `POST /api/mobile/workforce/custody/return`: Rute alias operasional di bawah prefix `workforce`.

---

## 4. Keamanan & Multi-Tenant Isolasi

1. **Company & Branch Isolation:** Seluruh entitas `Asset`, `InventoryCustody`, `InventoryStock`, `InventoryRequisition`, dan `InventoryDispatch` mematuhi `HasBranchScope` dan validasi cabang teknisi pelaksana.
2. **Workforce Attendance Gate:** Seluruh endpoint mobile dilindungi middleware `workforce.checked_in`, memastikan teknisi wajib melakukan absensi sebelum mengelola material atau SPK.
3. **Anti-Negative Stock:** Setiap operasi reservasi, pengeluaran, pemakaian, dan retur memvalidasi batas saldo fisik sebelum commit database.
4. **Anti-Overreturn:** Pengembalian barang dari bagasi teknisi divalidasi ketat terhadap rumus $(quantity - used\_quantity - returned\_quantity)$.

---

## 5. Ringkasan File Terdampak

| File Path | Jenis Perubahan | Deskripsi |
|:---|:---|:---|
| `database/migrations/2026_11_30_170000_add_field_service_columns_to_inventory_tables.php` | Migrasi Baru | Kolom relasi SPK, customer, branch, dan ack di tabel inventory. |
| `app/Models/Inventory/Asset.php` | Modifikasi | Relasi SPK, customer, branch, HasBranchScope, topology chain. |
| `app/Models/Inventory/InventoryCustody.php` | Modifikasi | Fillable, casts, relasi workOrder. |
| `app/Models/Inventory/InventoryRequisition.php` | Modifikasi | Fillable work_order_id dan relasi workOrder. |
| `app/Models/Inventory/InventoryDispatch.php` | Modifikasi | Fillable work_order_id dan relasi workOrder. |
| `app/Models/Inventory/InventoryReturn.php` | Modifikasi | Fillable work_order_id dan relasi workOrder. |
| `app/Services/Inventory/StockMutationService.php` | Modifikasi | 8 metode baru mutasi material SPK + auto-register asset. |
| `app/Http/Controllers/Api/Mobile/MobileInventoryApiController.php` | Modifikasi | Controller endpoint acknowledge, reconciliation, registerAsset. |
| `routes/api.php` | Modifikasi | Pendaftaran rute inventory custody dan asset registration. |
| `tests/Feature/Inventory/FieldServiceInventoryStandardizationTest.php` | Pengujian Baru | 12 skenario pengujian komprehensif Phase 7 (100% Pass). |
