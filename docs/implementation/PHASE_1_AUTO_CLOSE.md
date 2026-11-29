# DSBILLING ENTERPRISE — PHASE 1 IMPLEMENTATION SPECIFICATION
## Auto-Close Rule Engine (Shadow Mode)

> **Document Version:** 1.0.0 (Phase 1 Official Release)  
> **Status:** IMPLEMENTED & VERIFIED IN SHADOW MODE  
> **Authority:** [`docs/SSOT.md`](file:///D:/dsBilling/docs/SSOT.md)  
> **Target Subsystems:** Workforce Operations, Network Monitoring, QC Engine  

---

## 1. Filosofi & Pendekatan Shadow Mode

Penutupan tiket/SPK secara otomatis tanpa kehadiran fisik supervisor memiliki risiko operasional tinggi di industri ISP jika dijalankan prematur. Oleh karena itu, Phase 1 menerapkan Auto-Close dalam **SHADOW MODE**:
- **Evaluasi Penuh:** Sistem mengevaluasi 6 parameter teknis dan operasional secara riil.
- **Pencatatan Hasil:** Hasil evaluasi disimpan ke basis data (`work_orders.auto_close_status = 'shadow_pass' | 'shadow_fail'`) beserta alasan detail di `work_orders.auto_close_notes`.
- **Zero Premature Closure:** Status utama SPK (`status`) **TIDAK diubah secara otomatis** menjadi `completed` atau `closed`. Pekerjaan tetap wajib melalui verifikasi Quality Control (QC) manusia di web portal NOC/Helpdesk.

---

## 2. Matriks 6 Aturan Evaluasi (Rule Engine)

| Aturan | Parameter Evaluasi | Logika Keputusan | Toleransi & Batasan |
| :--- | :--- | :--- | :--- |
| **Rule 1: Kategori** | Jenis Pekerjaan | Pekerjaan kritis **WAJIB QC manusia** | `backbone`, `odc`, `olt`, `mass_outage`, `core` *(dengan word-boundary regex `\b` agar kabel dropcore tidak salah terdeteksi)* |
| **Rule 2: Daya Optik** | Redaman RX OPM | Nilai redaman harus berada di rentang ideal teknologi PON | GPON: **-27.00 s.d. -8.00 dBm**<br/>EPON: **-26.00 s.d. -7.00 dBm**<br/>*(Hardware timeout / null = FAIL)* |
| **Rule 3: TR-069** | GenieACS Telemetri | ONT terdaftar dan aktif secara real-time | `is_online = true` atau `last_inform <= 15 menit`. Jika modem belum terikat, aturan diluluskan secara kondisional |
| **Rule 4: Sesi PPPoE** | RADIUS / MikroTik | Sesi pppoe aktif di tabel akuntansi | Sesi online aktif (`acctstoptime IS NULL`). Pelanggan IP Static/Hotspot dilewati |
| **Rule 5: Dokumentasi** | Foto & Tanda Tangan | Kelengkapan bukti fisik lapangan | Minimal 1 foto (gangguan) atau 2 foto + tanda tangan digital (instalasi PSB) |
| **Rule 6: Material** | Rekonsiliasi Bagasi | Validitas kuantitas material | Seluruh pemakaian material tercatat dengan kuantitas $> 0$ |

---

## 3. Alur Eksekusi Evaluasi Shadow Mode

```mermaid
flowchart TD
    Start["Teknisi Submit Pekerjaan<br/>(status: submitted / in_progress)"] --> Eval["AutoCloseRuleEngine::evaluate()"]
    
    subgraph Rules["Evaluasi 6 Parameter"]
        R1{"1. Kategori Kritis?"}
        R2{"2. Redaman RX Ideal?"}
        R3{"3. ONT TR-069 Online?"}
        R4{"4. Sesi PPPoE Aktif?"}
        R5{"5. Foto & TTD Lengkap?"}
        R6{"6. Material Valid?"}
    end

    Eval --> R1
    R1 -- Ya --> Fail["Overall: FAIL"]
    R1 -- Tidak --> R2
    R2 -- Tidak / Timeout --> Fail
    R2 -- Ya --> R3
    R3 -- Offline --> Fail
    R3 -- Online / N/A --> R4
    R4 -- Tidak Aktif --> Fail
    R4 -- Aktif / N/A --> R5
    R5 -- Kurang --> Fail
    R5 -- Lengkap --> R6
    R6 -- Anomali --> Fail
    R6 -- Valid --> Pass["Overall: PASS"]

    subgraph Persistence["Shadow Persistence & Security Gate"]
        Fail --> SaveFail["Set auto_close_status = 'shadow_fail'<br/>Catat alasan penolakan di auto_close_notes"]
        Pass --> SavePass["Set auto_close_status = 'shadow_pass'<br/>Catat parameter valid di auto_close_notes"]
        SaveFail --> Audit["AuditLog::record('auto_close_shadow_eval')"]
        SavePass --> Audit
        Audit --> Gate["Status SPK Tetap: 'submitted' / 'qc_review'<br/>(Menunggu Approval Manual Supervisor)"]
    end
```

---

## 4. Keamanan & Pencegahan False Alarms

1. **Word-Boundary Regex pada Kategori Kritis:**  
   Pencarian kategori `core` menggunakan pola `/\bcore\b/i` untuk memastikan istilah rutin seperti `dropcore` tidak salah dikategorikan sebagai insiden core network.
2. **Hardware Timeout Protection:**  
   Jika perangkat OLT atau GenieACS tidak merespons (nilai RX `null` atau koneksi timeout), sistem **menolak** auto-close (`FAIL`). Sistem dilarang menganggap kegagalan jaringan atau timeout sebagai validasi lulus.
3. **Audit Trail Lengkap:**  
   Setiap evaluasi mencatat ringkasan lengkap ke tabel `audit_logs` untuk ditinjau oleh tim NOC sebelum fitur mode aktif (`active`) diizinkan untuk diaktifkan di masa mendatang.

---

## 5. Hasil Verifikasi Pengujian

Verifikasi otomatis dilakukan melalui test suite:
[`tests/Feature/Workforce/AutoCloseRuleEngineShadowModeTest.php`](file:///D:/dsBilling/tests/Feature/Workforce/AutoCloseRuleEngineShadowModeTest.php)

- **`test_critical_category_fails_auto_close_eligibility`**: PASS
- **`test_optical_power_outside_threshold_fails_evaluation`**: PASS
- **`test_missing_hardware_optical_reading_fails_evaluation`**: PASS
- **`test_missing_evidence_photos_fails_evaluation`**: PASS
- **`test_routine_work_with_valid_parameters_evaluates_to_shadow_pass`**: PASS

**Status Pengujian:** 5/5 tests passing (25 assertions, 0 errors, 0 failures).
