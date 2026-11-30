# IMPLEMENTASI PHASE 4 — STANDARD SOP MAINTENANCE / PEMELIHARAAN JARINGAN
## dsBilling Enterprise & dsBilling Mobile
### Standard Operating Procedure ISP — 4 Tipe Maintenance, 9 Objek Jaringan, Siklus Berkala (Recurring), Checklist & Pengukuran Optik, Eskalasi Korektif Kritis, Riwayat Aset & QC Approval

> **Status:** IMPLEMENTED & FULLY VERIFIED  
> **Tanggal:** 30 November 2026  
> **Referensi SSOT:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md), [`docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md`](file:///D:/dsBilling/docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md), [`docs/implementation/PHASE_1_LIFECYCLE_ENGINE.md`](file:///D:/dsBilling/docs/implementation/PHASE_1_LIFECYCLE_ENGINE.md)  
> **Repository Terkait:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin, Material Design 3, Retrofit / OkHttp, SDK 35)  

---

## 1. Ringkasan Eksekutif & Tujuan Phase 4

Phase 4 menstandarisasi seluruh siklus operasional **Maintenance & Pemeliharaan Jaringan** ISP Enterprise. Menyediakan integrasi menyeluruh dari penjadwalan pemeliharaan berkala, penugasan teknisi berbasis presensi aktif, inspeksi terstandarisasi berbasis checklist per objek jaringan, perekaman redaman optik / parameter teknis, gerbang dokumentasi foto sebelum & sesudah, eskalasi kerusakan kritis secara idempoten menjadi Tiket Korektif & SPK Lapangan, penelusuran riwayat pemeliharaan aset, hingga penutupan terverifikasi (QC Approval) atau Auto-Close.

### Capaian Inti:
1. **Skema Basis Data Maintenance Non-Destruktif:**
   - Migration `2026_11_29_200000_enhance_maintenance_sop_fields.php`:
     - Tabel `support_maintenances`: Menambahkan `asset_id`, `device_id`, `is_recurring`, `recurrence_interval_days`, `recurrence_period`, `last_recurring_run_at`, `next_scheduled_date`, `parent_maintenance_id`, `checklist`, `checklist_results`, `measurements`, `inspection_result`, `has_critical_issue`, `corrective_ticket_id`, `corrective_work_order_id`, `recommendations`, `latitude`, `longitude`, `before_photos`, `after_photos`, `rejection_reason`, `acknowledged_at`, `acknowledged_by`.
     - Tabel `work_orders`: Menambahkan `checklist`, `checklist_results`, `measurements`, `inspection_result`, `has_critical_issue`, `corrective_ticket_id`, `corrective_work_order_id`, `recommendations`, `before_photos`, `after_photos`.
   - Migration `2026_11_29_210000_add_source_and_parent_id_to_tickets_table.php`:
     - Tabel `tickets`: Menambahkan `source` (e.g. `'maintenance_escalation'`, `'monitoring'`, `'whatsapp'`) dan `parent_id` untuk menjaga garis keturunan (lineage) antar-entitas operasional tanpa duplikasi.
2. **Standardisasi 4 Tipe Pemeliharaan & 9 Objek Jaringan:**
   - File konfigurasi SSOT: [`config/maintenance.php`](file:///D:/dsBilling/config/maintenance.php).
   - **4 Tipe Maintenance:**
     - `preventive`: Pemeliharaan preventif berkala (bulanan/triwulanan/semester).
     - `corrective`: Pemeliharaan korektif akibat anomali minor atau rekomendasi.
     - `emergency`: Pemeliharaan darurat akibat degradasi serius.
     - `scheduled`: Pemeliharaan terjadwal perombakan/rekonfigurasi.
   - **9 Objek Jaringan:**
     - `olt`: Optical Line Terminal (SFP, optic TX/RX, suhu modul, kipas pendingin).
     - `odc`: Optical Distribution Cabinet (konektor pigtail, grounding, kerapian tray).
     - `odp`: Optical Distribution Point (pengunci boks, braket tiang, adapter port, redaman input).
     - `splitter`: PLC / FBT Optical Splitter (keseragaman redaman output antar-port).
     - `closure`: Joint Closure Sambungan FO (seal waterproof, susunan cassette tray).
     - `cable_fo`: Kabel Fiber Optic (feeder/distribution/dropcore, span kawat, kelendutan).
     - `onu`: Optical Network Unit / ONT pelanggan (kondisi adaptor, optical RX dBm, port LAN/Wi-Fi).
     - `mikrotik`: Core & Distribution Router (utilisasi CPU, uptime, integritas interface).
     - `network_infrastructure`: Catu daya UPS, baterai, solar panel, rak server, grounding tiang.
3. **Domain Service Pemeliharaan:**
   - [`App\Services\Support\MaintenanceService`](file:///D:/dsBilling/app/Services/Support/MaintenanceService.php):
     - `getChecklistForObject(string $objectType)`: Mengambil item checklist inspeksi wajib dan opsional sesuai objek.
     - `getMaintenanceOptions()`: Menyajikan kamus lengkap tipe, objek, checklist, periode recur, dan hasil inspeksi untuk UI Web & Mobile.
     - `escalateCriticalIssue(SupportMaintenance $maint, array $issueData, int $actorId)`: Eskalasi idempoten temuan kerusakan kritis di lapangan menjadi Tiket Korektif berprioritas `critical` dan SPK Lapangan terhubung 1:1, dengan audit log andal.
     - `spawnNextRecurringMaintenance(SupportMaintenance $parent)`: Membentuk jadwal pemeliharaan berkala lanjutan secara otomatis dan idempoten saat siklus saat ini berstatus `completed`.
     - `getAssetMaintenanceHistory(string|int $deviceId, ?string $deviceType, ?int $branchId)`: Query riwayat log pemeliharaan per perangkat / aset.
4. **Alur Teknisi Lapangan (Android Native & API REST):**
   - Penerimaan (*accept*) atau penolakan (*reject*) tugas dengan pencatatan `acknowledged_at` dan `acknowledged_by`.
   - Check-in GPS dan pengaktifan status pekerjaan (`POST /work-orders/{id}/start`).
   - Submit checklist inspeksi (`POST /work-orders/{id}/maintenance/checklist`).
   - Submit pengukuran teknis & foto bukti (`POST /work-orders/{id}/maintenance/inspection`).
   - Penanganan otomatis eskalasi kritis jika teknisi menandai `has_critical_issue = true` atau `inspection_result = 'fail'`.
5. **Multi-Tenant & Branch Boundary:**
   - Query dan aksi mutasi terkunci ketat oleh `HasBranchScope` dan validasi presensi aktif teknisi (`EnsureWorkforceCheckedIn`).

---

## 2. Diagram Alur Siklus Standar Maintenance SOP

```mermaid
sequenceDiagram
    autonumber
    actor NOC as Admin NOC / Supervisor
    actor Tech as Teknisi Lapangan
    participant Web as Web Portal (Livewire 4)
    participant Engine as Unified Field Service & Maintenance Engine
    participant App as Android Client (dsBilling Mobile)
    participant Core as Backend DB & Audit Log

    Note over NOC,Web: 1. Penjadwalan & Penerbitan SPK Maintenance
    NOC->>Web: Buat Jadwal Maintenance (Pilih Tipe, Objek, Checklist, Jadwal, Teknisi)
    Web->>Engine: syncMaintenance()
    Engine->>Core: Simpan SupportMaintenance & Terbitkan 1:1 WorkOrder + Inisialisasi SLA
    Core-->>App: Push Notifikasi Penugasan SPK Maintenance

    Note over Tech,App: 2. Konfirmasi & Keberangkatan Teknisi
    Tech->>App: Buka Detail SPK -> Konfirmasi Penerimaan (Accept)
    App->>Core: POST /work-orders/{id}/accept
    Tech->>App: Tiba di Lokasi Objek Jaringan -> Check-in GPS
    App->>Core: POST /work-orders/{id}/start (latitude, longitude)
    Core->>Core: Update status 'in_progress' pada WorkOrder & SupportMaintenance

    Note over Tech,App: 3. Pelaksanaan Checklist & Pengukuran Lapangan
    Tech->>App: Isi Checklist Inspeksi Objek (Boks, SFP, Redaman, Grounding)
    App->>Core: POST /work-orders/{id}/maintenance/checklist
    Tech->>App: Masukkan Redaman Optik (RX/TX), Suhu & Unggah Foto (Sebelum & Sesudah)
    App->>Core: POST /work-orders/{id}/maintenance/inspection

    alt Kasus A: Ditemukan Kerusakan Kritis (Kabel Putus / OLT Port Down)
        Tech->>App: Tandai has_critical_issue = true / inspection_result = 'fail'
        Core->>Engine: escalateCriticalIssue()
        Engine->>Core: Buat Tiket Korektif Kritis & SPK Korektif 1:1 (Idempoten)
        Core-->>NOC: Alert Darurat Pemeliharaan Korektif
    else Kasus B: Inspeksi Normal / Lulus (Pass)
        Tech->>App: Selesaikan Tugas (Submit for QC Review)
        App->>Core: POST /work-orders/{id}/complete (Status 'pending_approval')
        NOC->>Web: QC Review & Persetujuan (Approve)
        Core->>Engine: Jika is_recurring = true -> spawnNextRecurringMaintenance()
        Engine->>Core: Terbitkan Jadwal & SPK Siklus Berikutnya (Idempoten)
    end
```

---

## 3. Spesifikasi API & Kontrak Data

### A. Kamus Opsi Pemeliharaan
- **Endpoint:** `GET /api/mobile/workforce/maintenance/options`
- **Akses:** Teknisi / Admin (Sanctum + Attendance Active)
- **Response:**
```json
{
  "success": true,
  "data": {
    "types": {
      "preventive": "Pemeliharaan Preventif Berkala",
      "corrective": "Pemeliharaan Korektif",
      "emergency": "Pemeliharaan Darurat (Emergency)",
      "scheduled": "Pemeliharaan Terjadwal (Scheduled)"
    },
    "objects": {
      "olt": "Optical Line Terminal (OLT)",
      "odc": "Optical Distribution Cabinet (ODC)",
      "odp": "Optical Distribution Point (ODP)",
      "splitter": "Optical Splitter",
      "closure": "Joint Closure Sambungan FO",
      "cable_fo": "Kabel Fiber Optic (Backbone/Distribution/Dropcore)",
      "onu": "Optical Network Unit (ONT Pelanggan)",
      "mikrotik": "Router MikroTik Core/Distribusi",
      "network_infrastructure": "Infrastruktur Jaringan (Power, UPS, Tiang)"
    },
    "checklists": { ... },
    "recurrence_periods": { ... },
    "inspection_results": { ... }
  }
}
```

### B. Submit Hasil Checklist Inspeksi
- **Endpoint:** `POST /api/mobile/workforce/work-orders/{id}/maintenance/checklist`
- **Request Body:**
```json
{
  "checklist_results": {
    "box_physical": { "status": "pass", "notes": "Kondisi box bersih dan pengunci rapat" },
    "pole_clamp": { "status": "pass", "notes": "Braket kencang di tiang 7m" },
    "adapter_clean": { "status": "pass", "notes": "Dibersihkan dengan alkohol isopropil" },
    "input_rx": { "status": "pass", "notes": "Redaman -19.4 dBm" },
    "port_uniformity": { "status": "pass", "notes": "Seluruh port stabil deviasi < 0.3 dB" }
  }
}
```

### C. Submit Pengukuran Teknis, Foto & Eskalasi Kritis
- **Endpoint:** `POST /api/mobile/workforce/work-orders/{id}/maintenance/inspection`
- **Request Body:**
```json
{
  "inspection_result": "fail",
  "measurements": {
    "optical_power_rx": -32.50,
    "temperature": 45.2,
    "voltage": 48.0
  },
  "recommendations": "Segera lakukan pergantian SFP PON 3 yang mengalami degradasi laser.",
  "before_photos": ["https://storage.dsbilling.test/maint/before.jpg"],
  "after_photos": ["https://storage.dsbilling.test/maint/after.jpg"],
  "has_critical_issue": true,
  "critical_issue_title": "Laser Port PON 3 OLT Redup Abnormal",
  "critical_issue_description": "Output optical TX turun drastis ke -5 dBm sehingga 48 ONU mengalami fluktuasi sinyal."
}
```

### D. Riwayat Pemeliharaan Aset (Asset Maintenance History)
- **Endpoint:** `GET /api/mobile/workforce/maintenance/asset-history?device_id=12&device_type=olt`
- **Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 105,
      "title": "Audit Triwulanan OLT Sentral",
      "type": "preventive",
      "status": "completed",
      "inspection_result": "pass",
      "scheduled_date": "2026-11-01",
      "device_name": "OLT-HUAWEI-01"
    }
  ]
}
```

---

## 4. Kesimpulan Status & Transisi Menuju Phase 5

Phase 4 telah berhasil diimplementasikan secara komprehensif tanpa merusak kode existing (*brownfield preservation*), menerapkan arsitektur satu pintu *Unified Field Service*, menjaga integritas data akuntansi dan multi-tenant, serta lulus 100% pada seluruh pengujian backend dan Android native client.

Sistem dsBilling kini sepenuhnya siap melangkah ke **PHASE 5 — AUTO-CLOSE ENGINE & AUTOMATED INTEGRATION VALIDATION**.
