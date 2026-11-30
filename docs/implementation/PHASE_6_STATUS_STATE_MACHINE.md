# DOKUMEN IMPLEMENTASI — PHASE 6
## dsBilling Enterprise Unified Field Service
### Standard Operating Procedure (SOP) — State Machine & Operational Lifecycle Standardization

> **Status Dokumen:** SELESAI & TERVERIFIKASI  
> **Versi:** 1.0.0  
> **Author:** Antigravity System Architect  
> **Tanggal Implementasi:** 30 November 2026  
> **Target Repositori:**  
> - Backend: `D:\dsBilling` (Laravel 12, Livewire 4, SQLite Multi-Tenant)  
> - Android Client: `D:\dsbilling-mobile` (Kotlin Native, Material Design 3, SDK 35)  

---

## 1. Eksekutif Ringkasan

Sesuai arahan Master Prompt **PHASE 6 — STATUS STATE MACHINE STANDARDIZATION & TRANSITION VALIDATION**, seluruh siklus hidup penanganan pekerjaan lapangan (Unified Field Service Management) pada dsBilling telah distandardisasi menjadi **15 status operasional tunggal** yang mengikat tiket gangguan, instalasi PSB, maupun maintenance rutin/korektif.

Implementasi ini menghilangkan celah integritas operasional lama di mana teknisi lapangan dapat menandai sendiri pekerjaan sebagai selesai tanpa validasi, mencegah modifikasi pada status terminal (`CLOSED` & `CANCELLED`), serta memberlakukan validasi alasan wajib (*mandatory reason*) untuk penundaan (`PENDING`), pengembalian revisi (`REVISION`), dan pembatalan (`CANCELLED`).

---

## 2. Definisi 15 Status Operasional Standar

Berikut adalah 15 status operasional resmi dsBilling berserta semantika, label tampilan bahasa Indonesia, dan kode warna badge UI:

| No | Kode Status (`WorkOrderStateMachine`) | Label Indonesia | Badge Color | Keterangan & Batasan |
|:---|:---|:---|:---|:---|
| 1 | `STATUS_DRAFT` (`draft`) | Draft / Konsep | `gray` | SPK baru dibuat, belum dipublikasikan atau diterbitkan. |
| 2 | `STATUS_OPEN` (`open`) | Terbuka / Menunggu Penugasan | `blue` | SPK resmi siap ditugaskan ke teknisi / regu. |
| 3 | `STATUS_VERIFIED` (`verified`) | Terverifikasi | `indigo` | Opsional: Verifikasi kelayakan teknis/port/ODP oleh NOC/Admin sebelum penugasan. |
| 4 | `STATUS_ASSIGNED` (`assigned`) | Ditugaskan | `amber` | SPK telah dialokasikan kepada teknisi utama (`assigned_to`) atau regu teknisi. |
| 5 | `STATUS_ACCEPTED` (`accepted`) | Diterima Teknisi | `teal` | Teknisi telah mengonfirmasi penerimaan tugas melalui aplikasi mobile / portal. |
| 6 | `STATUS_ON_THE_WAY` (`on_the_way`) | Dalam Perjalanan (OTW) | `sky` | Teknisi sedang dalam perjalanan menuju lokasi pelanggan/aset. |
| 7 | `STATUS_CHECKED_IN` (`checked_in`) | Tiba di Lokasi (Check-In) | `cyan` | Teknisi tiba di lokasi fisik dan mencatat koordinat GPS kehadiran. |
| 8 | `STATUS_IN_PROGRESS` (`in_progress`) | Sedang Dikerjakan | `yellow` | Teknisi sedang melakukan penanganan fisik / instalasi / penarikan kabel. |
| 9 | `STATUS_PENDING` (`pending`) | Tertunda (Pending) | `orange` | Pekerjaan tertunda sementara di lapangan (**wajib mengisi alasan penundaan**). |
| 10 | `STATUS_SUBMITTED` (`submitted`) | Laporan Diserahkan (Submitted) | `purple` | Teknisi telah menyelesaikan pekerjaan fisik dan mengirimkan bukti laporan. |
| 11 | `STATUS_QC_REVIEW` (`qc_review`) | Menunggu QC Review | `violet` | SPK menunggu audit kualitas (QC Approval) oleh NOC/Supervisor. |
| 12 | `STATUS_REVISION` (`revision`) | Perlu Revisi | `rose` | Pekerjaan ditolak QC dan dikembalikan ke teknisi (**wajib catatan revisi**). |
| 13 | `STATUS_AUTO_CLOSED` (`auto_closed`) | Selesai Otomatis (Auto-Closed) | `emerald` | SPK selesai melalui validasi otomatis rule engine tanpa intervensi manual. |
| 14 | `STATUS_COMPLETED` (`completed`) | Selesai (Completed) | `emerald` | Pekerjaan disetujui supervisor QC atau validasi Auto-Close aktif. |
| 15 | `STATUS_CLOSED` (`closed`) | Ditutup Permanen (Closed) | `slate` | **Terminal State:** SPK ditutup resmi dan permanen. Tidak dapat diubah lagi. |
| 16 | `STATUS_CANCELLED` (`cancelled`) | Dibatalkan (Cancelled) | `red` | **Terminal State:** SPK dibatalkan oleh supervisor (**wajib alasan pembatalan**). |

---

## 3. Matriks Graf Transisi Status (`getAllowedTransitions`)

Graf transisi memastikan tidak ada "lompatan status liar" (*illegal transition*). Alur maju dan mundur diatur secara ketat:

```mermaid
stateDiagram-v2
    [*] --> DRAFT
    DRAFT --> OPEN
    DRAFT --> VERIFIED
    DRAFT --> CANCELLED

    OPEN --> VERIFIED
    OPEN --> ASSIGNED
    OPEN --> CANCELLED

    VERIFIED --> OPEN
    VERIFIED --> ASSIGNED
    VERIFIED --> CANCELLED

    ASSIGNED --> ACCEPTED
    ASSIGNED --> ON_THE_WAY
    ASSIGNED --> CHECKED_IN
    ASSIGNED --> IN_PROGRESS
    ASSIGNED --> PENDING
    ASSIGNED --> ASSIGNED: Reassign
    ASSIGNED --> OPEN: Unassign
    ASSIGNED --> CANCELLED

    ACCEPTED --> ON_THE_WAY
    ACCEPTED --> CHECKED_IN
    ACCEPTED --> IN_PROGRESS
    ACCEPTED --> PENDING
    ACCEPTED --> ASSIGNED: Reject/Reassign
    ACCEPTED --> CANCELLED

    ON_THE_WAY --> CHECKED_IN
    ON_THE_WAY --> IN_PROGRESS
    ON_THE_WAY --> PENDING
    ON_THE_WAY --> CANCELLED

    CHECKED_IN --> IN_PROGRESS
    CHECKED_IN --> PENDING
    CHECKED_IN --> CANCELLED

    IN_PROGRESS --> SUBMITTED
    IN_PROGRESS --> QC_REVIEW
    IN_PROGRESS --> PENDING
    IN_PROGRESS --> CANCELLED

    PENDING --> IN_PROGRESS: Resume
    PENDING --> CHECKED_IN
    PENDING --> ON_THE_WAY
    PENDING --> ASSIGNED: Reassign
    PENDING --> CANCELLED

    SUBMITTED --> QC_REVIEW
    SUBMITTED --> AUTO_CLOSED: Auto-Close Pass
    SUBMITTED --> COMPLETED: QC Approve
    SUBMITTED --> CLOSED: Direct Close
    SUBMITTED --> REVISION: QC Reject
    SUBMITTED --> CANCELLED

    QC_REVIEW --> AUTO_CLOSED
    QC_REVIEW --> COMPLETED
    QC_REVIEW --> CLOSED
    QC_REVIEW --> REVISION
    QC_REVIEW --> CANCELLED

    REVISION --> ON_THE_WAY
    REVISION --> CHECKED_IN
    REVISION --> IN_PROGRESS
    REVISION --> SUBMITTED
    REVISION --> CANCELLED

    AUTO_CLOSED --> COMPLETED
    AUTO_CLOSED --> CLOSED
    AUTO_CLOSED --> REVISION: Audit Anomaly

    COMPLETED --> CLOSED: Final Close
    COMPLETED --> REVISION: Warranty Complaint

    CLOSED --> [*]: Terminal State
    CANCELLED --> [*]: Terminal State
```

---

## 4. Aturan Otorisasi Peran & Guardrails Keamanan

### A. Proteksi Peran Teknisi Lapangan
1. **Dilarang Menutup Sendiri (`COMPLETED` & `CLOSED`):**
   - Teknisi yang mencoba menandai SPK sebagai `completed` atau `closed` via API atau form langsung ditolak dengan `ValidationException` / HTTP 422:
     > *"Status SUBMITTED pekerjaan lapangan tidak dapat langsung ditandai CLOSED/COMPLETED oleh teknisi. Pekerjaan harus melalui evaluasi Auto-Close atau QC Approval supervisor."*
   - Permintaan penyelesaian oleh teknisi secara otomatis dialihkan ke status `submitted` atau antrian `qc_review`.
2. **Dilarang Membatalkan Sepihak (`CANCELLED`):**
   - Teknisi tidak memiliki hak membatalkan SPK. Upaya pembatalan ditolak:
     > *"Teknisi tidak memiliki kewenangan membatalkan SPK. Silakan koordinasi dengan Admin/NOC."*
3. **Isolasi Kepemilikan Penugasan:**
   - Teknisi hanya berhak mengubah status SPK yang ditugaskan kepada dirinya (`assigned_to`) atau SPK di mana dirinya terdaftar dalam regu (`technician_ids`).
   - Upaya pengubahan oleh teknisi lain ditolak:
     > *"Anda tidak memiliki hak untuk mengubah status SPK ini karena ditugaskan ke teknisi lain."*

### B. Proteksi Peran Supervisor / NOC / Admin
1. **Otoritas Pembatalan (`CANCELLED`):**
   - Wajib menyertakan parameter `cancellation_reason`, `rejection_reason`, atau catatan pada `notes`.
2. **Otoritas Penolakan QC (`REVISION`):**
   - Wajib menyertakan catatan revisi (`rejection_reason` atau `notes`).
3. **Otoritas Penutupan Permanen (`CLOSED`):**
   - Dilakukan setelah pekerjaan berstatus `COMPLETED` atau melalui Auto-Close validasi final.

### C. Immutabilitas Status Terminal
- Status `CLOSED` dan `CANCELLED` bersifat permanen.
- Method `isTerminal(string $status): bool` memeriksa status terhadap `TERMINAL_STATUSES`.
- Setiap percobaan transisi keluar dari status terminal melempar pesan kesalahan tegas:
  > *"Status '[status]' merupakan status terminal (akhir). Pekerjaan tidak dapat diubah ke status lain."*

---

## 5. Standardisasi Alasan Wajib (Mandatory Reasons)

Untuk mencegah data operasional kosong yang menyulitkan audit SLA dan investigasi kendala:

1. **Penundaan Pekerjaan (`PENDING`):**
   - **Trigger:** Pelanggan tidak di tempat, cuaca ekstrem/badai, material habis di lapangan, izin lokasi belum keluar.
   - **Validasi:** `notes` atau `pending_reason` tidak boleh kosong atau hanya berisi spasi.
   - **Pesan Validasi:** `"Penundaan SPK (Pending) wajib menyertakan alasan penundaan pada catatan (notes)."`

2. **Pengembalian Revisi (`REVISION`):**
   - **Trigger:** Foto bukti tidak jelas, redaman optik di luar ambang batas, pemasangan belum rapi.
   - **Validasi:** `rejection_reason` atau `notes` tidak boleh kosong.
   - **Pesan Validasi:** `"Pengembalian revisi SPK (Revision) wajib menyertakan catatan revisi / alasan penolakan."`

3. **Pembatalan SPK (`CANCELLED`):**
   - **Trigger:** Pelanggan membatalkan pesanan, tidak ada coverage ODP, duplikasi laporan.
   - **Validasi:** `cancellation_reason`, `rejection_reason`, atau `notes` tidak boleh kosong.
   - **Pesan Validasi:** `"Pembatalan SPK (Cancelled) wajib menyertakan alasan pembatalan."`

---

## 6. Integrasi Mobile API & Endpoint

1. **`POST /api/mobile/workforce/work-orders/{id}/status`**
   - Mendukung 15 status operasional standar.
   - Menerima parameter opsional: `notes`, `pending_reason`, `cancellation_reason`, `rejection_reason`, `root_cause`, `resolution_code`.
   - Melakukan validasi state machine dengan melewatkan payload context penuh.
   - Memperbarui timestamp `completed_at`, `approved_at`, `approved_by` secara konsisten.
2. **`POST /api/mobile/workforce/work-orders/{id}/close`**
   - Endpoint khusus supervisor/admin untuk melakukan penutupan permanen pekerjaan (status `closed`).
   - Menyinkronkan status penutupan pada tiket CRM / support maintenance secara idempotent.

---

## 7. Berkas yang Diubah & Ditambahkan

1. `app/Services/Workforce/WorkOrderStateMachine.php`:
   - Penambahan konstanta `TERMINAL_STATUSES`.
   - Penambahan method `getStatuses()`, `isTerminal()`, `getStatusLabel()`, `getBadgeColor()`.
   - Pemutakhiran `normalizeStatus()` untuk memetakan `pending` ke `STATUS_PENDING` dan `unassigned`/`new` ke `STATUS_OPEN`.
   - Pemutakhiran `getAllowedTransitions()` untuk 15 status secara lengkap.
   - Penambahan parameter `$context = []` pada `canTransition()` dan `validateTransition()`.
   - Validasi ketat peran teknisi, terminal state, dan alasan wajib.
2. `app/Http/Controllers/Api/Mobile/MobileWorkforceApiController.php`:
   - Validasi request `status` mendukung 15 status standar plus `closed`.
   - Menerima `pending_reason` dan `cancellation_reason`.
   - Menghubungkan context alasan ke `WorkOrderStateMachine::validateTransition()`.
   - Menambahkan penanganan status `closed` dan `pending` pada mutasi model.
   - Menambahkan endpoint `closeWorkOrder()`.
3. `routes/api.php`:
   - Pendaftaran route `POST /work-orders/{id}/close`.
   - Pendaftaran alias route `POST /{id}/close`.
4. `tests/Feature/Workforce/WorkOrderStateMachineStandardizationTest.php`:
   - Test suite komprehensif 12 feature test menguji seluruh transisi, batasan teknisi, supervisor closure, terminal immutability, dan mobile API behavior.
5. `tests/Unit/Workforce/WorkOrderStateMachineTest.php`:
   - Pembaruan unit test baseline agar selaras dengan 15 status operasional standar.
