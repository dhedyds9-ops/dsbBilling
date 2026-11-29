# DSBILLING ENTERPRISE — PHASE 1 IMPLEMENTATION SPECIFICATION
## Unified Field Service Lifecycle Engine (SPK Lapangan)

> **Document Version:** 1.0.0 (Phase 1 Official Release)  
> **Status:** IMPLEMENTED & VERIFIED  
> **Authority:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md)  
> **Target Subsystems:** Backend Laravel 12 & Mobile Workforce API (`D:\dsbilling-mobile`)  

---

## 1. Executive Summary & Problem Resolution

Pada Phase 0 Audit ([`docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md`](file:///D:/dsBilling/docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md)), ditemukan bahwa pembentukan Surat Perintah Kerja (SPK) di aplikasi mobile sangat bergantung pada *lazy-sync* di `MobileWorkforceApiController::syncActiveTasksToWorkOrders()`. Mekanisme tersebut menjalankan query berat `limit(50)` setiap kali teknisi membuka aplikasi, berisiko tinggi menghasilkan duplikasi data, dan tidak terintegrasi secara event-driven.

Pada **Phase 1**, dsBilling Enterprise menerapkan **Unified Field Service Lifecycle Engine**:
1. **Pemusatan 3 Sumber Pekerjaan ke 1 SPK:**
   - **Ticket Gangguan** (CRM/Helpdesk/NOC) $\rightarrow$ `WorkOrder` (`source_type = 'ticket'`)
   - **Instalasi PSB** (Pasang Baru CRM) $\rightarrow$ `WorkOrder` (`source_type = 'installation'`)
   - **Maintenance Jaringan** (Preventif/Korektif) $\rightarrow$ `WorkOrder` (`source_type = 'maintenance'`)
2. **Event-Driven & Atomic Synchronization:** Menghilangkan lazy polling destruktif, digantikan oleh model lifecycle observers (`TicketLifecycleObserver`, `InstallationLifecycleObserver`, `SupportMaintenanceLifecycleObserver`) dan service terpusat [`UnifiedFieldService.php`](file:///D:/dsBilling/app/Services/Workforce/UnifiedFieldService.php).
3. **Idempotensi & Row-Level Locking:** Menggunakan `lockForUpdate()`, penanda `idempotency_key`, dan `source_type + source_id` sebagai SSOT relasi 1:1.

---

## 2. Arsitektur Komponen & Alur Data

```mermaid
flowchart TD
    subgraph Trigger["Event Triggers"]
        T1["Ticket Created / Updated"]
        T2["Installation Created / Updated"]
        T3["Maintenance Created / Updated"]
    end

    subgraph Observers["Lifecycle Observers"]
        O1["TicketLifecycleObserver"]
        O2["InstallationLifecycleObserver"]
        O3["SupportMaintenanceLifecycleObserver"]
    end

    subgraph Core["Unified Field Service Core"]
        UFS["UnifiedFieldService<br/>(Transaction + Lock)"]
        SM["WorkOrderStateMachine<br/>(Validation & Gate)"]
    end

    subgraph Storage["Database (SQLite Multi-Tenant)"]
        WO[("work_orders Table<br/>(1:1 Unique Mapping)")]
        AL[("audit_logs Table")]
    end

    subgraph Consumers["Downstream Consumers"]
        API["Mobile Workforce API<br/>/api/mobile/workforce/*"]
        WEB["NOC / Field Service Web Portal"]
    end

    T1 --> O1 --> UFS
    T2 --> O2 --> UFS
    T3 --> O3 --> UFS

    UFS --> SM --> WO
    UFS -.-> AL
    WO --> API
    WO --> WEB
```

---

## 3. Detail Implementasi Kelas & Skema

### 3.1 Skema Database (`database/migrations/2026_11_29_170000_enhance_field_service_lifecycle_and_auto_close.php`)
- **`work_orders.idempotency_key`**: String unik `VARCHAR(100)` bernilai `TICKET-{id}`, `INSTALLATION-{id}`, atau `MAINTENANCE-{id}` untuk mencegah race condition.
- **`work_orders.auto_close_status`**: Enum/string status evaluasi (`shadow_pass`, `shadow_fail`, `pending`, `auto_closed`, `manual_qc`).
- **`work_orders.auto_close_notes`**: Ringkasan evaluasi auto-close rule engine.
- **`work_orders.auto_close_evaluated_at`**: Timestamp evaluasi otomatis.

### 3.2 Service SSOT: [`UnifiedFieldService.php`](file:///D:/dsBilling/app/Services/Workforce/UnifiedFieldService.php)
- **`syncTicket(Ticket $ticket, ?int $actorId = null): WorkOrder`**  
  Menjaga konsistensi data tiket gangguan. Mengonversi status tiket:
  - `open` $\rightarrow$ `open` (atau `assigned` bila ada teknisi)
  - `in_progress` $\rightarrow$ `in_progress`
  - `resolved` / `closed` $\rightarrow$ `completed`
- **`syncInstallation(Installation $installation, ?int $actorId = null): WorkOrder`**  
  Menjaga konsistensi data order pasang baru. Menyinkronkan SLA, daya optik RX, tanda tangan pelanggan, dan lokasi koordinat ODP.
- **`syncMaintenance(SupportMaintenance $maintenance, ?int $actorId = null): WorkOrder`**  
  Menyinkronkan pemeliharaan rutin perangkat POP, OLT, dan server.
- **`reconcileAllActiveJobs(User $user): void`**  
  Fungsi rekonsiliasi non-destruktif latar belakang yang memulihkan pesanan aktif yang belum terhubung tanpa menghapus atau merusak data existing.

### 3.3 State Machine SOP: [`WorkOrderStateMachine.php`](file:///D:/dsBilling/app/Services/Workforce/WorkOrderStateMachine.php)
Siklus hidup tervalidasi yang melarang lompatan status ilegal:
$$\text{DRAFT} \rightarrow \text{OPEN} \rightarrow \text{VERIFIED} \rightarrow \text{ASSIGNED} \rightarrow \text{ACCEPTED} \rightarrow \text{ON\_THE\_WAY} \rightarrow \text{CHECKED\_IN} \rightarrow \text{IN\_PROGRESS} \rightarrow \text{SUBMITTED} \rightarrow \begin{cases} \text{QC\_REVIEW} \rightarrow \text{COMPLETED} \rightarrow \text{CLOSED} \\ \text{REVISION} \rightarrow \text{IN\_PROGRESS} \\ \text{AUTO\_CLOSED} \rightarrow \text{CLOSED} \end{cases}$$

- **Guardrail Teknisi:** Teknisi dilarang menandai pekerjaan langsung menjadi `COMPLETED`, `CLOSED`, atau `CANCELLED`. Teknisi hanya dapat berpindah hingga `SUBMITTED` / `QC_REVIEW`.
- **Guardrail Supervisor:** Hanya akun dengan kewenangan manajemen/NOC yang dapat menyetujui (`COMPLETED`), mengembalikan perbaikan (`REVISION`), atau membatalkan (`CANCELLED`).

---

## 4. Verifikasi & Pengujian

Implementasi diverifikasi melalui test suite:
- [`tests/Unit/Workforce/WorkOrderStateMachineTest.php`](file:///D:/dsBilling/tests/Unit/Workforce/WorkOrderStateMachineTest.php): **7/7 passing** (29 assertions).
- [`tests/Feature/Workforce/UnifiedFieldServiceLifecycleTest.php`](file:///D:/dsBilling/tests/Feature/Workforce/UnifiedFieldServiceLifecycleTest.php): **4/4 passing** (28 assertions).

Seluruh pengujian mencakup verifikasi idempotensi, non-duplikasi SPK, transisi status tervalidasi, dan isolasi tenant.
