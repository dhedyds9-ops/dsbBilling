# IMPLEMENTASI PHASE 2 — STANDARD SOP TICKET GANGGUAN
## dsBilling Enterprise & dsBilling Mobile
### Standard Operating Procedure ISP — Penanganan Gangguan, Diagnosa NOC, SPK Lapangan, Custody Material, Auto-Close, dan Kesetaraan Android Native

> **Status:** IMPLEMENTED & FULLY VERIFIED  
> **Tanggal:** 29 November 2026  
> **Referensi SSOT:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md), [`config/ticket.php`](file:///D:/dsBilling/config/ticket.php), [`docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md`](file:///D:/dsBilling/docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md)  
> **Repository Terkait:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin, Material Design 3, Retrofit / OkHttp, SDK 35)  

---

## 1. Ringkasan Eksekutif & Tujuan Phase 2

Phase 2 menstandarkan seluruh alur penanganan tiket gangguan (Troubleshooting Ticket) berbasis Standar Operasional Prosedur (SOP) ISP Enterprise. Fase ini menjamin integrasi tanpa celah antara pemantauan NOC di Web Portal dsBilling dengan pelaksanaan teknisi di lapangan melalui aplikasi Android Native dsBilling Mobile.

### Capaian Inti:
1. **SSOT Presets & Kategorisasi Standar:**
   Menghilangkan magic strings dan mengonsolidasikan 13 kategori gangguan standar, 15 akar masalah (*root causes*), 13 kode resolusi (*resolution codes*), dan preset prioritas SLA ke dalam [`config/ticket.php`](file:///D:/dsBilling/config/ticket.php).
2. **Skema Basis Data Non-Destruktif:**
   Menambahkan kolom penunjang SOP pada tabel `tickets` dan `work_orders`: `root_cause`, `resolution_code`, `is_mass_outage`, `affected_odp_id`, `affected_onu_count`, `preliminary_diagnosis`, `remote_troubleshoot_result`, `rejection_reason`, `acknowledged_at`, dan `acknowledged_by`.
3. **Alur Kerja Terpadu NOC / Admin Lead:**
   - Diagnosa awal terstruktur (*preliminary diagnosis*) terhadap ONT, status optik, dan PPPoE sebelum SPK diterbitkan.
   - Deteksi dan agregasi gangguan massal (*mass outage*) dengan eskalasi otomatis ke prioritas `urgent` dan SLA 2 jam.
   - Sinkronisasi otomatis ke SPK Lapangan (`UnifiedFieldService`) tanpa duplikasi data.
4. **Alur Kerja Teknisi Lapangan (Android Native):**
   - Penerimaan (*accept*) dan penolakan (*reject*) penugasan secara eksplisit dengan alasan wajib (*mandatory reason*).
   - Validasi kehadiran aktif (*active attendance*) sebelum aksi mutasi operasional.
   - Penggunaan material bagasi (*inventory custody ledger*) dengan kunci atomik.
   - Dokumentasi foto bukti pekerjaan (*evidence photos*) wajib sesuai kategori.
   - Pelaporan akar masalah (*root cause*) dan tindakan perbaikan (*resolution code*) yang langsung tersinkronisasi 2 arah ke tiket gangguan.

---

## 2. Struktur Konfigurasi SSOT (`config/ticket.php`)

Didefinisikan secara deklaratif di [`config/ticket.php`](file:///D:/dsBilling/config/ticket.php):

### A. 13 Kategori Gangguan Standar
| Kategori Key | Label & Deskripsi | Tingkat Keparahan | Default SLA | Critical Flag |
| :--- | :--- | :--- | :--- | :--- |
| `internet_down` | Internet Mati Total | `high` | 4 Jam | Ya |
| `los` | Indikator LOS Merah / Redaman Putus | `high` | 4 Jam | Ya |
| `onu_offline` | Modem / ONT Tidak Terdeteksi | `high` | 4 Jam | Tidak |
| `pppoe_auth` | PPPoE Authentication / User Password Gagal | `medium` | 8 Jam | Tidak |
| `slow_internet` | Internet Lambat / Tingginya Latensi RTO | `medium` | 8 Jam | Tidak |
| `wifi` | Gangguan Jangkauan Wi-Fi / Sandi | `low` | 24 Jam | Tidak |
| `dropcore` | Kabel Dropcore Putus / Terjepit / Rusak Fisik | `high` | 4 Jam | Ya |
| `odp` | Kendala Port / Splitter ODP | `high` | 4 Jam | Ya |
| `odc` | Kendala ODC / Kabel Feeder | `critical` | 2 Jam | Ya |
| `olt` | Kendala Port PON OLT / Modul SFP | `critical` | 2 Jam | Ya |
| `backbone` | Putusnya Jalur Distribusi Utama / Backbone | `critical` | 2 Jam | Ya |
| `mass_outage` | Gangguan Massal Area / Wilayah | `critical` | 2 Jam | Ya |
| `lainnya` | Kendala Khusus / Non-Standar | `low` | 24 Jam | Tidak |

### B. Standard Root Causes & Resolution Codes
- **Root Causes:** `fiber_cut_dropcore`, `fiber_cut_feeder`, `fiber_cut_backbone`, `connector_broken`, `onu_hardware_damaged`, `onu_power_adapter_dead`, `power_outage_area`, `splitter_failure_odp`, `vlan_misconfigured`, `pppoe_profile_error`, `ip_conflict`, `high_optical_attenuation`, `macro_bending`, `wifi_interference`, `other`.
- **Resolution Codes:** `spliced_fiber`, `replaced_dropcore`, `cleaned_connector`, `replaced_connector`, `swapped_onu`, `replaced_power_adapter`, `rebooted_ont_remotely`, `reconfigured_pppoe`, `reallocated_odp_port`, `fixed_optical_budget`, `adjusted_wifi_channel`, `restored_backbone`, `escalated_to_tier3`.

---

## 3. Skema Basis Data Non-Destruktif

Migration: [`database/migrations/2026_11_29_180000_enhance_ticket_sop_fields.php`](file:///D:/dsBilling/database/migrations/2026_11_29_180000_enhance_ticket_sop_fields.php)

```php
Schema::table('tickets', function (Blueprint $table) {
    $table->string('root_cause', 100)->nullable();
    $table->string('resolution_code', 100)->nullable();
    $table->boolean('is_mass_outage')->default(false);
    $table->unsignedBigInteger('affected_odp_id')->nullable();
    $table->unsignedInteger('affected_onu_count')->default(0);
    $table->json('preliminary_diagnosis')->nullable();
    $table->string('remote_troubleshoot_result', 255)->nullable();
    $table->text('rejection_reason')->nullable();
    $table->timestamp('acknowledged_at')->nullable();
    $table->unsignedBigInteger('acknowledged_by')->nullable();
});

Schema::table('work_orders', function (Blueprint $table) {
    $table->string('root_cause', 100)->nullable();
    $table->string('resolution_code', 100)->nullable();
    $table->text('rejection_reason')->nullable();
    $table->timestamp('acknowledged_at')->nullable();
    $table->unsignedBigInteger('acknowledged_by')->nullable();
});
```

---

## 4. Alur Kerja Standar (SOP Implementation)

```mermaid
sequenceDiagram
    autonumber
    actor Customer as Pelanggan
    actor NOC as NOC / Admin Desk
    actor Tech as Teknisi Lapangan
    participant Core as Backend dsBilling
    participant OLT as OLT / GenieACS
    participant DB as Multi-Tenant DB

    Customer->>NOC: Lapor Gangguan (WhatsApp / Web / NOC Monitor)
    NOC->>Core: Diagnosa Awal (preliminaryDiagnosis)
    Core->>OLT: Query Optical RX & PPPoE Status (Proxy Safe)
    OLT-->>Core: RX Power, Uptime, Status
    alt Gangguan Massal
        NOC->>Core: markMassOutage(tickets, reason)
        Core->>DB: Set is_mass_outage=1, Urgent, SLA 2 Jam
    end
    NOC->>Core: Terbitkan / Tugaskan SPK (UnifiedFieldService)
    Core->>DB: WorkOrder syncTicket (1:1 SPK)
    Tech->>Core: GET /api/mobile/workforce/work-orders/{id}
    alt Teknisi Menolak (Berhalangan / Luar Site)
        Tech->>Core: POST /api/mobile/workforce/work-orders/{id}/reject (reason)
        Core->>DB: WorkOrder status=open, assigned_to=null, simpan rejection_reason
        Core->>DB: Ticket sync rejection_reason, unassigned
        Core-->>NOC: Notifikasi Penolakan untuk Dispatch Ulang
    else Teknisi Menerima
        Tech->>Core: POST /api/mobile/workforce/work-orders/{id}/accept
        Core->>DB: WorkOrder status=accepted, acknowledged_at=now()
        Core->>DB: Ticket acknowledged_at=now()
        Tech->>Core: POST /status (in_progress) + GPS Check-in
        Tech->>Core: Unggah Foto Awal (Evidence)
        Tech->>Core: Konsumsi Material Bagasi (/materials - Custody Lock)
        Tech->>Core: Simpan Pengukuran Optik (/measurements)
        Tech->>Core: Unggah Foto Hasil & Tanda Tangan Pelanggan (/sign)
        Tech->>Core: POST /status (completed/pending_approval) + root_cause & resolution_code
        Core->>DB: Evaluasi Auto-Close (Shadow Mode) / QC Review
        Core->>DB: Ticket sync status, root_cause, resolution_code
    end
```

---

## 5. Kesetaraan Android Native (`D:\dsbilling-mobile`)

Aplikasi Android dsBilling Mobile diperbarui untuk mendukung seluruh alur Phase 2 tanpa dependensi pihak ketiga:
1. **Model Penunjang (`DsBillingModels.kt`):**
   - Ditambahkan field `root_cause`, `root_cause_label`, `resolution_code`, `resolution_code_label`, `rejection_reason`, `acknowledged_at`, `auto_close_status`, `auto_close_notes`, `auto_close_evaluated_at` pada data class `DsBillingWorkOrder`.
   - Ditambahkan izin `can_accept: Boolean` dan `can_reject: Boolean` pada data class `DsBillingWorkOrderPermissions`.
2. **Network Service (`DsBillingApiService.kt`):**
   - Ditambahkan deserializer kustom untuk `can_accept` dan `can_reject`.
   - Ditambahkan fungsi suspend:
     - `acceptWorkOrder(id: Long, notes: String? = null): Result<DsBillingWorkOrder>`
     - `rejectWorkOrder(id: Long, reason: String): Result<DsBillingWorkOrder>`
     - `getTicketOptions(): Result<Map<String, Any>>`
3. **Verifikasi Kompilasi & Unit Test Android:**
   - Menjalankan `testDebugUnitTest` via Gradle: `BUILD SUCCESSFUL in 1m 31s` (28 actionable tasks, all test cases passed).

---

## 6. Tenant Isolation & Keamanan Sistem

1. **Company & Branch Isolation:**
   Seluruh mutasi status tiket dan penugasan SPK memvalidasi keselarasan `branch_id` antara teknisi dan SPK melalui `authorizeWorkOrderAccess`. Upaya manipulasi lintas cabang ditolak dengan status HTTP 403 Forbidden.
2. **Attendance Access Control:**
   Middleware `workforce.checked_in` secara ketat memverifikasi bahwa staf lapangan telah memiliki presensi masuk aktif sebelum diizinkan menerima, mengerjakan, atau menyelesaikan SPK.
3. **No Direct Hardware Access:**
   Seluruh diagnosis perangkat (GenieACS / OLT) dieksekusi melalui safe backend proxy controller tanpa mengekspos port 7557 ke perangkat mobile.
