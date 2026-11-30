# IMPLEMENTASI PHASE 5 — AUTO-CLOSE ENGINE & AUTOMATED INTEGRATION VALIDATION
## dsBilling Enterprise & dsBilling Mobile
### Standard Operating Procedure ISP — Rule-Based Auto-Close Engine, Shadow Mode vs Active Mode, Profil Redaman Optik Dinamis, Anti-Auto-Close Guards, Fail-Safe Hardware Telemetry & QC Approval

> **Status:** IMPLEMENTED & FULLY VERIFIED  
> **Tanggal:** 30 November 2026  
> **Referensi SSOT:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md), [`docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md`](file:///D:/dsBilling/docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md), [`config/autoclose.php`](file:///D:/dsBilling/config/autoclose.php)  
> **Repository Terkait:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin, Material Design 3, Retrofit / OkHttp, SDK 35)  

---

## 1. Ringkasan Eksekutif & Tujuan Phase 5

Phase 5 menyempurnakan dan menstandarisasi **Auto-Close Engine** terpadu untuk ketiga jenis pekerjaan lapangan (*Ticket Gangguan*, *Instalasi PSB*, dan *Maintenance Jaringan*). Sesuai arahan Master Prompt, teknisi di lapangan **hanya melakukan SUBMIT**. Sistem di backend yang menentukan secara otomatis apakah pekerjaan memenuhi syarat untuk ditutup secara otomatis (Auto-Close) atau harus dialihkan ke peninjauan manual (QC Approval supervisor).

### Capaian Inti:
1. **SSOT Konfigurasi Auto-Close (`config/autoclose.php`):**
   - Mode operasional bertahap: `shadow` (default aman untuk evaluasi dan logging) dan `active` (eksekusi mutasi status otomatis dalam transaksi database).
   - Kamus Anti-Auto-Close Guards (kategori kritis, perangkat core, gangguan massal, dan prioritas emergency yang wajib melalui QC manusia).
   - Ambang Redaman Optik Non-Universal (Dinamis berdasarkan teknologi GPON Class B+, GPON Class C+, EPON PX20+, XGS-PON, dan profil vendor SFP Huawei/ZTE/FiberHome/HSGQ/VSOL/C-Data).
   - Penanganan kegagalan hardware integrasi (`on_integration_failure = 'PENDING'`): Tidak pernah menganggap kegagalan koneksi/timeout sebagai hasil validasi `PASS`.
2. **Skema Basis Data Transparan (`auto_close_results`):**
   - Migration `2026_11_30_120000_add_auto_close_results_to_work_orders_table.php` menambahkan kolom `auto_close_results` (json, nullable) pada tabel `work_orders`.
   - Menyimpan seluruh aturan yang dievaluasi secara terperinci: status (`PASSED`, `FAILED`, `PENDING`, `NOT_APPLICABLE`), nilai aktual (`actual_value`), ambang toleransi (`threshold`), sumber data (`source`), dan waktu pemeriksaan (`checked_at`).
3. **Penyempurnaan Domain Service (`AutoCloseRuleEngine.php`):**
   - **Ticket Gangguan:** Validasi check-in GPS, dokumentasi foto, `root_cause` & `resolution_code`, pemulihan layanan (sesi PPPoE / status ONT online / redaman optik), rekonsiliasi material bagasi, dan konfirmasi pelanggan.
   - **Instalasi PSB:** Validasi data profil pelanggan, serial number ONT terikat dan online di GenieACS/OLT, redaman optik RX sesuai batas desain jaringan, autentikasi PPPoE aktif pada RADIUS, dan tanda tangan digital pelanggan.
   - **Maintenance:** Validasi check-in GPS, checklist inspeksi lengkap, pengukuran redaman optik, dokumentasi foto sebelum & sesudah, ketiadaan kerusakan kritis (`has_critical_issue != true`), dan hasil akhir lulus (`inspection_result === 'pass'`).
4. **Anti-Auto-Close Guards (Mandatory Human QC):**
   - Memblokir auto-close secara mutlak jika:
     - Gangguan massal (`is_mass_outage = true`).
     - Pekerjaan infrastruktur kritis (`backbone`, `core`, `olt`, `odc`, `server`, `security`).
     - Pemeliharaan objek inti jaringan (`olt`, `odc`, `backbone`, `network_infrastructure`).
     - Berprioritas `emergency` atau `critical`.
     - Ditemukan kerusakan kritis atau hasil inspeksi gagal (`has_critical_issue = true` / `inspection_result = 'fail'`).
5. **Eksekusi Active Mode yang Aman (Database Transaction & Row-Level Locking):**
   - `executeAutoClose()` mengeksekusi transisi status menggunakan `WorkOrderStateMachine::validateTransition()` bertindak atas otoritas sistem/supervisor.
   - Menggunakan row-level locking (`lockForUpdate()`) dan proteksi idempotensi untuk mencegah race condition.
   - Melakukan sinkronisasi dua arah otomatis ke model sumber:
     - Ticket -> `status = 'resolved'`, `resolved_at = now()`.
     - Installation -> `status = 'verified'`, `completed_at = now()`.
     - Maintenance -> `status = 'completed'`, `completed_at = now()`, dan auto-spawn siklus berkala lanjutan jika `is_recurring = true`.
   - Mencatat jejak audit `AuditLog::record(..., 'auto_close_executed', ...)` dan mendispatch `WorkOrderOperationalEvent::dispatch('approved', ...)`.

---

## 2. Diagram Alur Evaluasi & Eksekusi Auto-Close

```mermaid
flowchart TD
    Start(["Teknisi Submit Hasil Pekerjaan<br/>(Status: SUBMITTED / QC_REVIEW)"]) --> Eval["AutoCloseRuleEngine::evaluate()"]
    
    Eval --> Guard{"Anti-Auto-Close Guards<br/>Mass Outage? Backbone? Core OLT?<br/>Critical Issue? Emergency?"}
    Guard -- "Ya (Kritis)" --> FailGuard["Tandai FAILED / Wajib QC Manual<br/>Status Tetap qc_review / pending_approval"]
    
    Guard -- "Tidak (Rutin)" --> Checks["Evaluasi Aturan Teknis:<br/>1. Check-In & Koordinat GPS<br/>2. Kelengkapan Dokumentasi Foto & Tanda Tangan<br/>3. Rekonsiliasi Saldo Material Bagasi<br/>4. Ambang Redaman Optik Dinamis<br/>5. Status ONT Online di GenieACS / OLT<br/>6. Sesi Autentikasi PPPoE / FreeRADIUS"]
    
    Checks --> IntCheck{"Integrasi Hardware<br/>Timeout / Error?"}
    IntCheck -- "Ya (Timeout/Error)" --> Pending["Tandai PENDING<br/>(Jangan Pernah Jadikan PASS!)<br/>Menunggu Telemetri Ulang"]
    
    IntCheck -- "Normal" --> RuleMatch{"Seluruh Aturan Lulus?<br/>(Semua Checks = PASSED)"}
    RuleMatch -- "Tidak" --> FailRule["Tandai FAILED<br/>Catat Alasan Spesifik di auto_close_results<br/>Status Tetap Menunggu QC Manual"]
    
    RuleMatch -- "Ya" --> Mode{"Mode Operasional<br/>(config: autoclose.mode)"}
    
    Mode -- "SHADOW MODE" --> Shadow["Simpan auto_close_status = 'shadow_pass'<br/>Simpan auto_close_results & AuditLog<br/>STATUS PEKERJAAN TIDAK BERUBAH"]
    
    Mode -- "ACTIVE MODE" --> Active["DB::transaction() & lockForUpdate()<br/>1. StateMachine -> COMPLETED<br/>2. Update Model Sumber (Ticket/PSB/Maint)<br/>3. Spawn Recurring jika Maintenance Berkala<br/>4. Catat AuditLog & Dispatch Operational Event"]
    
    Active --> Done(["Selesai (Auto-Closed)"])
    Shadow --> Supervisor(["Menunggu Review Supervisor"])
    FailGuard --> Supervisor
    FailRule --> Supervisor
    Pending --> Retry(["Menunggu Sinkronisasi Hardware"])
```

---

## 3. Spesifikasi Profil Redaman Optik Dinamis (Non-Universal)

| Profil Teknologi | Min RX (dBm) | Max RX (dBm) | Warning Min (dBm) | Deskripsi Standar |
|---|:---:|:---:|:---:|---|
| **GPON Class B+ (Default)** | -27.00 | -8.00 | -25.00 | ITU-T G.984 GPON Class B+ |
| **GPON Class C+ High Sensitivity** | -30.00 | -8.00 | -28.00 | ITU-T G.984 GPON Class C+ (Huawei / ZTE) |
| **EPON 1000BASE-PX20** | -24.00 | -3.00 | -22.00 | IEEE 802.3ah Standard EPON |
| **EPON PX20+ Enhanced** | -27.00 | -3.00 | -25.00 | EPON PX20+ (HSGQ / VSOL / C-Data) |
| **XGS-PON N1/N2** | -28.00 | -9.00 | -26.00 | ITU-T G.9807.1 Symmetric 10G PON |

---

## 4. Format Data Transparan `auto_close_results`

```json
{
  "mode": "shadow",
  "source_type": "ticket",
  "decision": "PASS",
  "is_eligible": true,
  "summary": "Seluruh parameter teknis terpenuhi (Redaman Optik, ONT TR-069, Sesi PPPoE, Foto & Tanda Tangan Valid).",
  "checks": {
    "category": {
      "status": "PASSED",
      "passed": true,
      "actual_value": "Routine operational job",
      "threshold": "Passes all anti-auto-close safety guards",
      "source": "work_order_db",
      "reason": "Kategori pekerjaan rutin memenuhi syarat evaluasi otomatis.",
      "checked_at": "2026-11-30T12:15:00+07:00"
    },
    "optical_power": {
      "status": "PASSED",
      "passed": true,
      "actual_value": "-19.5 dBm",
      "threshold": "-27 s.d. -8 dBm (Standard ITU-T G.984 GPON Class B+)",
      "source": "hardware_telemetry",
      "reason": "Redaman RX -19.5 dBm berada dalam rentang ideal (-27 s.d. -8 dBm).",
      "checked_at": "2026-11-30T12:15:00+07:00"
    },
    "tr069_connectivity": {
      "status": "PASSED",
      "passed": true,
      "actual_value": "Online (Last inform: 2026-11-30 12:14:30)",
      "threshold": "is_online = true or inform <= 15m",
      "source": "genieacs_tr069",
      "reason": "Perangkat ONT (ZTEGC1234567) terverifikasi online via GenieACS TR-069.",
      "checked_at": "2026-11-30T12:15:00+07:00"
    },
    "pppoe_session": {
      "status": "PASSED",
      "passed": true,
      "actual_value": "Active session IP: 10.10.10.15",
      "threshold": "Active RADIUS session without stop timestamp",
      "source": "freeradius_radacct",
      "reason": "Sesi PPPoE 'cust001@isp.net' aktif pada RADIUS sejak 2026-11-30 11:30:00.",
      "checked_at": "2026-11-30T12:15:00+07:00"
    },
    "documentation": {
      "status": "PASSED",
      "passed": true,
      "actual_value": { "photos_count": 2, "has_signature": true },
      "threshold": "min 1 photos + customer confirmation",
      "source": "work_order_db",
      "reason": "Dokumentasi lengkap (2 foto terlampir, tanda tangan digital ada).",
      "checked_at": "2026-11-30T12:15:00+07:00"
    },
    "material_reconciliation": {
      "status": "PASSED",
      "passed": true,
      "actual_value": "No materials claimed",
      "threshold": "Zero or positive valid usage records",
      "source" : "material_usages_db",
      "reason": "Tidak ada pemakaian material yang dilaporkan pada SPK ini.",
      "checked_at": "2026-11-30T12:15:00+07:00"
    }
  },
  "evaluated_at": "2026-11-30T12:15:00+07:00"
}
```

---

## 5. Kesimpulan & Kesiapan Menuju Phase 6

Dengan selesainya implementasi Phase 5, seluruh siklus evaluasi otomatis dan eksekusi penutupan pekerjaan lapangan kini beroperasi dengan standar ketat perbankan/enterprise: transparan, dapat diaudit, terhindar dari bias kegagalan hardware, serta terlindungi oleh isolasi multi-tenant yang tangguh.
