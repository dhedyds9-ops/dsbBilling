# IMPLEMENTASI PHASE 3 — STANDARD SOP INSTALASI PASANG BARU (PSB)
## dsBilling Enterprise & dsBilling Mobile
### Standard Operating Procedure ISP — Order Calon Pelanggan, Survey & Validasi ODP, SPK PSB Lapangan, Provisioning ONT, Redaman Optik, Material Custody & QC Approval

> **Status:** IMPLEMENTED & FULLY VERIFIED  
> **Tanggal:** 29 November 2026  
> **Referensi SSOT:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md), [`docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md`](file:///D:/dsBilling/docs/audit/UNIFIED_FIELD_SERVICE_AUDIT.md), [`docs/implementation/PHASE_1_LIFECYCLE_ENGINE.md`](file:///D:/dsBilling/docs/implementation/PHASE_1_LIFECYCLE_ENGINE.md)  
> **Repository Terkait:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin, Material Design 3, Retrofit / OkHttp, SDK 35)  

---

## 1. Ringkasan Eksekutif & Tujuan Phase 3

Phase 3 menstandarkan seluruh siklus operasional **Instalasi Pasang Baru (PSB)** ISP Enterprise dari hulu ke hilir. Mengintegrasikan pencatatan pesanan calon pelanggan oleh Sales/Admin, pengecekan coverage & kapasitas port ODP, penerbitan SPK Lapangan terpadu (`WorkOrder`), penugasan teknisi berbasis kehadiran aktif & kuota beban kerja, instalasi dropcore & roset, registrasi ONT ke OLT & GenieACS TR-069 via Mobile Wizard Android, pemotongan material dari bagasi teknisi, validasi foto bukti fisik, hingga QC Approval / Auto-Close.

### Capaian Inti:
1. **Skema Basis Data PSB Non-Destruktif:**
   - Menambahkan kolom operasional SOP pada tabel `installations`: `odp_id`, `odp_port`, `dropcore_length_meters`, `rejection_reason`, `acknowledged_at`, `acknowledged_by`.
   - Menambahkan kolom koordinat geospasial langsung pada tabel `work_orders`: `latitude`, `longitude`.
2. **Standard Alur Admin / Sales Lead:**
   - Validasi data identitas, nomor telepon, dan sanitasi alamat calon pelanggan melalui `CustomerFieldSanitizer`.
   - Integrasi hasil survey lapangan (`Survey`) ke dalam pesanan PSB tanpa duplikasi data.
   - Pengecekan kapasitas port ODP secara terprogram (`Odp::hasAvailablePort()`, `reservePort()`, `releaseReservedPort()`) untuk mencegah *oversubscription*.
   - Penerbitan SPK Lapangan terpadu 1:1 (`UnifiedFieldService::syncInstallationToWorkOrder`) secara otomatis dengan pewarisan SLA target dan snapshot durasi.
   - Penugasan teknisi multi-personil (Lead + Tim Partner) dengan validasi kehadiran aktif (`Attendance::CHECKED_IN`) dan pembatasan beban maksimal 2 tugas aktif.
3. **Standard Alur Teknisi Lapangan (Android Native):**
   - Penerimaan (*accept*) atau penolakan (*reject*) penugasan secara eksplisit dengan pencatatan alasan resmi.
   - Check-in GPS dan pencatatan koordinat titik awal penarikan kabel.
   - 7-Step ONT Provisioning Wizard pada Android Native (`ProvisionOntActivity.kt`) yang mengonfigurasi OLT (PON Port, OMCI WAN, VLAN, PPPoE/Hotspot) dan GenieACS TR-069 NBI Proxy melalui endpoint backend `POST /api/mobile/network/onu/provision`.
   - Pemotongan stok kabel dropcore optik (meter) dan fast connector (pcs) langsung dari bagasi/custody teknisi secara atomik (`StockMutationService::recordPsbConsumption`).
   - Gerbang Dokumentasi Foto (*Multi-Photo Gate*) yang mewajibkan minimal 2 foto bukti fisik (sebelum/jalur kabel & sesudah/redaman/ONT) sebelum pekerjaan dapat diserahkan ke supervisor.
4. **Alur Evaluasi & Quality Control (QC):**
   - Penyerahan hasil pekerjaan oleh teknisi otomatis dialihkan ke status `pending_approval` (`WorkOrderStateMachine::STATUS_QC_REVIEW`).
   - Evaluasi kelayakan Auto-Close dalam Shadow Mode (`AutoCloseRuleEngine`).
   - Verifikasi dan persetujuan oleh supervisor/admin melalui `POST /api/mobile/workforce/work-orders/{id}/status` yang memvalidasi hasil pekerjaan dan menandai instalasi berstatus `verified`.

---

## 2. Peta SOP Lengkap Instalasi PSB

```mermaid
sequenceDiagram
    autonumber
    actor Sales as Admin / Sales
    actor Tech as Teknisi Lapangan
    actor Sup as Supervisor / QC
    participant Web as Web Portal (Livewire 4)
    participant Core as Backend Lifecycle & ODP
    participant Mobile as Android Client (dsBilling Mobile)
    participant OLT as OLT / GenieACS Hardware

    Note over Sales,Web: 1. Registrasi Order & Validasi Kapasitas
    Sales->>Web: Input Pesanan PSB (Survey / Pelanggan Baru)
    Web->>Core: Validasi Sanitizer & Kapasitas Port ODP
    Core-->>Web: ODP Valid (Port Tersedia)
    Sales->>Web: Dispatch ke Teknisi Hadir (Max 2 Workload)
    Web->>Core: Simpan Installation & Sync SPK 1:1 (UnifiedFieldService)
    Core-->>Mobile: Push Notifikasi Penugasan SPK PSB

    Note over Tech,Mobile: 2. Eksekusi Lapangan & Mobile Wizard
    Tech->>Mobile: Terima SPK (Accept Assignment)
    Mobile->>Core: POST /work-orders/{id}/accept
    Tech->>Mobile: Check-in GPS di Lokasi Pelanggan
    Mobile->>Core: POST /work-orders/{id}/start (Status IN_PROGRESS)
    Tech->>Mobile: Tarik Dropcore & Buka Provisioning Wizard (Step 1-6)
    Mobile->>Core: POST /api/mobile/network/onu/provision
    Core->>OLT: Binding ONU, OMCI WAN PPPoE & TR-069
    Core->>Core: Potong Custody Bagasi (Dropcore & Fast Connector)
    Core->>Core: Update Installation & WorkOrder (Redaman & Port)
    Core-->>Mobile: Aktivasi Sukses (Step 7: Hasil Selesai)

    Note over Tech,Mobile: 3. Dokumentasi Foto & Submission
    Tech->>Mobile: Unggah Foto ODP & Foto ONT Terpasang
    Mobile->>Core: POST /work-orders/{id}/evidence (2+ Foto)
    Tech->>Mobile: Submit Hasil Pekerjaan
    Mobile->>Core: POST /work-orders/{id}/complete (Status PENDING_APPROVAL)
    Core->>Core: Evaluasi AutoCloseRuleEngine (Shadow Mode)

    Note over Sup,Core: 4. QC Review & Aktivasi Final
    Sup->>Web: Review Hasil Redaman, Foto & Dropcore
    Sup->>Core: Approve SPK (Status COMPLETED)
    Core->>Core: Update Installation Status -> VERIFIED
    Core-->>Mobile: SPK Selesai Resmi & Notifikasi Pelanggan
```

---

## 3. Detail Perubahan Kode & Modul

### A. Database Migrations
- **File:** [`database/migrations/2026_11_29_190000_enhance_installation_sop_fields.php`](file:///D:/dsBilling/database/migrations/2026_11_29_190000_enhance_installation_sop_fields.php)
- **Tabel `installations`:**
  - `odp_id`: Unsigned Big Integer (nullable, indexed), tautan ke master ODP.
  - `odp_port`: Unsigned Integer (nullable), port fisik pada splitter ODP.
  - `dropcore_length_meters`: Double(8, 2) (nullable), panjang kabel dropcore aktual.
  - `rejection_reason`: Text (nullable), alasan penolakan jika SPK ditolak.
  - `acknowledged_at`: Timestamp (nullable), waktu konfirmasi penerimaan penugasan.
  - `acknowledged_by`: Unsigned Big Integer (nullable), ID personil yang mengonfirmasi.
- **Tabel `work_orders`:**
  - `latitude`: Decimal(10, 8) (nullable), koordinat garis lintang titik instalasi.
  - `longitude`: Decimal(11, 8) (nullable), koordinat garis bujur titik instalasi.

### B. Eloquent Models
1. **[`App\Models\CRM\Installation.php`](file:///D:/dsBilling/app/Models/CRM\Installation.php):**
   - Menambahkan field baru ke `$fillable` dan `$casts`.
   - Relasi `odp()` (`BelongsTo`) ke `App\Models\ISP\Odp`.
   - Relasi `acknowledgedBy()` (`BelongsTo`) ke `App\Models\User`.
2. **[`App\Models\Workforce\WorkOrder.php`](file:///D:/dsBilling/app/Models/Workforce\WorkOrder.php):**
   - Menambahkan `latitude` dan `longitude` ke `$fillable` dan `$casts`.
3. **[`App\Models\ISP\Odp.php`](file:///D:/dsBilling/app/Models/ISP\Odp.php):**
   - `hasAvailablePort(): bool`: Mengembalikan status ketersediaan port (`available_port_count > 0`).
   - `reservePort(): bool`: Menambah `reserved_port_count` secara aman.
   - `releaseReservedPort(): bool`: Mengurangi `reserved_port_count` jika ada reservasi aktif.

### C. Domain & Integration Services
1. **[`App\Services\Workforce\UnifiedFieldService.php`](file:///D:/dsBilling/app/Services/Workforce\UnifiedFieldService.php):**
   - `syncInstallation`: Otomatis menginisialisasi SLA target (`SlaTrackingService::initializeSla`) jika belum ada, memetakan koordinat geospasial (`latitude`, `longitude`), serta field acknowledgement dan penolakan.
   - `syncInstallationToWorkOrder`: Alias resmi untuk konsistensi penamaan lintas modul.
2. **[`App\Livewire\Support\Installation\Index.php`](file:///D:/dsBilling/app/Livewire/Support\Installation\Index.php):**
   - Validasi kapasitas ODP saat dipilih manual (`hasAvailablePort()`).
   - Integrasi data ODP dari survey (`survey->odp_id`, `survey->port`, `survey->cable_estimation`).
   - Penyimpanan `package_id` dan mapping teknisi multi-personil berbasis kehadiran aktif.
3. **[`App\Http\Controllers\Api\Mobile\MobileNetworkApiController.php`](file:///D:/dsBilling/app/Http/Controllers/Api/Mobile\MobileNetworkApiController.php):**
   - Pada method `provisionOnt` (`POST /api/mobile/network/onu/provision`):
     - Memperbarui `installations`: `onu_serial_number`, `router_model`, `odp_id`, `odp_port`, `optical_power`, `dropcore_length_meters`.
     - Memperbarui `work_orders`: `optical_rx_power`, `status => pending_approval` (untuk teknisi lapangan) atau `completed` (untuk supervisor).
     - Menjalankan evaluasi `AutoCloseRuleEngine::evaluate()` secara otomatis.
     - Memotong inventaris material kabel dropcore dan fast connector dari bagasi teknisi secara atomik.
4. **[`App\Http\Controllers\Api\Mobile\MobileWorkforceApiController.php`](file:///D:/dsBilling/app/Http/Controllers/Api/Mobile\MobileWorkforceApiController.php):**
   - Menambahkan field `'status'` di tingkat root JSON response pada transisi status (`updateStatus`).
   - Menambahkan `ADMIN` dan `NOC` ke dalam definisi supervisor `isManagerOrAdmin()`.
   - Mengintegrasikan gate dokumentasi foto (minimal 2 foto untuk PSB) sebelum pekerjaan dapat diselesaikan.

---

## 4. Kesetaraan & Parity Android Native

- **Activity Wizard:** [`ProvisionOntActivity.kt`](file:///D:/dsbilling-mobile/app/src/main/java/com/genieacs/client/ui/ProvisionOntActivity.kt)
  - Stepper 1: Pemilihan Work Order & Data Pelanggan.
  - Stepper 2: Pemilihan Paket Layanan (PPPoE/Hotspot).
  - Stepper 3: Pemilihan ODP & Nomor Port.
  - Stepper 4: Pemilihan OLT & Nomor Port PON.
  - Stepper 5: Barcode Scanner SN ONT, Model, Wi-Fi SSID, Sandi, & Material.
  - Stepper 6: Pengujian Redaman Optik (OPM dBm) & Akun Otentikasi.
  - Stepper 7: Hasil Aktivasi Sinkron OLT & GenieACS.
- **Model Data:** [`DsBillingModels.kt`](file:///D:/dsbilling-mobile/app/src/main/java/com/genieacs/client/data/model/DsBillingModels.kt)
  - `DsBillingWorkOrder`: Memuat `optical_rx_power`, `opticalQuality`, `slaDisplay`, `statusDisplay`, `permissions`.
  - `DsBillingCustomer`: Memuat `latitude`, `longitude`, `package_name`, `pppoe_username`, `onu_sn`.

---

## 5. Ringkasan Pengujian Otomatis

Test suite baru [`tests/Feature/Crm/InstallationSopStandardizationTest.php`](file:///D:/dsBilling/tests/Feature/Crm/InstallationSopStandardizationTest.php) memvalidasi 8 skenario utama PSB:
1. `test_installation_creation_with_sanitized_customer_info_and_1to1_spk_sync`: Sanitasi nomor telepon/alamat, pewarisan SLA, dan sinkronisasi SPK 1:1 beserta geolokasi.
2. `test_odp_capacity_validation_and_reservation`: Pengecekan ODP penuh, reservasi port, dan pembatalan reservasi port.
3. `test_technician_assignment_quota_and_attendance_check_via_livewire`: Penolakan teknisi yang belum absen hadir dan sukses penugasan teknisi hadir.
4. `test_technician_can_accept_and_checkin_psb_work_order`: Alur terima penugasan (Accept) dan Check-in GPS (Start/In Progress).
5. `test_ont_provisioning_synchronizes_hardware_and_installation_metrics`: Provisioning ONT via API mobile, pemotongan stok custody, dan pembaruan redaman/ODP pada database.
6. `test_psb_completion_enforces_photo_evidence_gate`: Penolakan penyelesaian tanpa bukti foto (422) dan sukses setelah 2 foto diunggah.
7. `test_supervisor_approval_finalizes_installation`: Persetujuan supervisor menyelesaikan SPK dan memverifikasi instalasi (`verified`).
8. `test_branch_isolation_prevents_cross_branch_provisioning`: Pencegahan teknisi cabang Jakarta mengaktivasi SPK cabang Bandung (403 Forbidden).

Hasil pengujian gabungan Phase 2 & Phase 3:
- **Backend PHPUnit:** `OK (17 tests, 109 assertions)` passing 100%.
- **Android Native Unit Tests:** `BUILD SUCCESSFUL in 16s` (28 tasks up-to-date).
