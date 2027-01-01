# ARCH — Fitur Kasbon Karyawan & Pengurus (Employee Advance)

Status: **DRAFT — menunggu review sebelum implementasi**
Modul: Kepegawaian (Pegawai / Payroll)
Penulis: dsbilling-architect
Bahasa kode: English identifier · Prosa: Bahasa Indonesia

---

## 1. Ringkasan & Keputusan Bisnis

Fitur **Kasbon** menambahkan entitas pinjaman karyawan yang mengikat tiga hal yang saat ini masih terpisah: pengajuan, persetujuan, pencairan dana, dan pelunasan (potong gaji / tunai), lengkap dengan jejak pembukuan double-entry.

Keputusan yang **sudah dikonfirmasi user**:

| # | Pertanyaan | Keputusan |
|---|-----------|-----------|
| 1 | Sasaran fitur | **Internal (semua pegawai) + Pengurus Reseller** |
| 2 | Mekanisme pelunasan | **Kombinasi**: potong gaji (cicilan) + tunai manual |
| 3 | Alur persetujuan | **Ya**: `pending → approved → disbursed` (cair) |
| 4 | Integrasi pembukuan | **Ya**: jurnal double-entry via `GeneralLedgerService` |

### 1.1 Masalah saat ini (gap teridentifikasi)

Konsep "kasbon" **sudah dipakai di UI** tetapi **tidak punya sumber data**:

- [Generate.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Generate.php#L133) — komentar `"potongan hanya jika ada kasbon"`, namun `$deductions = 0` hardcoded.
- [Show.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Show.php#L97-L106) — slip WA punya bagian `B. Potongan → Kasbon / Pinjaman` yang membaca `payroll->deductions` (angka manual).
- [Edit.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Edit.php) — field manual "Potongan Kasbon / Pinjaman".
- [show.blade.php](file:///d:/dsBilling/resources/views/livewire/admin/payroll/show.blade.php) — section "B. Potongan" memakai `$kasbonDeductions > 0`.

Akibatnya: angka kasbon hanya teks bebas di kolom `deductions` + `notes`. **Tidak ada**: sisa utang (outstanding), cicilan, approval, tanggal cair, metode, dan jurnal.

### 1.2 Prinsip desain

- **Aditif 100%** — hanya tabel baru + kolom nullable baru. Tidak drop/rename.
- **Service sebagai SSOT** — semua mutasi lewat `EmployeeAdvanceService`, tidak ada logika tersebar di komponen.
- **Idempotent** — potong gaji tidak boleh double-deduct (kunci `payroll_id` unik).
- **Tenant isolation** — `HasBranchScope` (branch + reseller) pada model advance.
- **RBAC tanpa role baru** — tambah permission `workforce.advance.*` di `UserPermission` enum.
- **Uang integer/`decimal(15,2)`**, semua mutasi dibungkus `DB::transaction`.

---

## 2. Diagram Alur

```
[Pengajuan]                [Approval]              [Pencairan]            [Pelunasan]
Employee/HR                Manager/Admin           Finance/Admin          Sistem + Manual
   │                           │                       │                       │
createAdvance()  ──pending──▶ approve() ──approved──▶ disburse() ──disbursed──▶ ├─ potong gaji (Payroll paid)
   │                           │                       │                       └─ tunai (recordCashRepayment)
   │ (maks 1 aktif)            │ (approver≠requester)  │  Jurnal:              │  Jurnal: Debit Kas /
   │                           │                       │  Debit Piutang Karyawan  Credit Piutang Karyawan
   │                        reject()/cancel()           │  Credit Kas
   ▼                           ▼                       ▼
status: pending            rejected/cancelled       outstanding_amount turun tiap cicilan
```

Status akhir: `paid` (outstanding = 0) · `rejected` · `cancelled`.

---

## 3. Skema Database (Aditif)

### 3.1 Migrasi baru: `create_employee_advances_table`

```php
Schema::create('employee_advances', function (Blueprint $table) {
    $table->id();
    $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
    $table->string('code')->unique();                 // KSB-202701-0001
    $table->decimal('principal_amount', 15, 2);       // pokok pinjaman
    $table->decimal('installment_amount', 15, 2)->nullable(); // cicilan per bulan
    $table->unsignedInteger('total_installments')->default(1);
    $table->unsignedInteger('paid_installments')->default(0);
    $table->decimal('outstanding_amount', 15, 2)->default(0); // sisa (denormalized, dikelola service)
    $table->date('request_date');
    $table->text('reason')->nullable();
    $table->string('status')->default('pending');     // AdvanceStatus
    $table->string('method')->nullable();             // disbursement: cash | transfer
    $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('approved_at')->nullable();
    $table->timestamp('disbursed_at')->nullable();
    $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
    $table->foreignId('reseller_id')->nullable()->constrained('users')->nullOnDelete();
    $table->text('notes')->nullable();
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();
    $table->softDeletes();

    $table->index(['employee_id', 'status']);
    $table->index(['branch_id', 'status']);
    $table->index(['reseller_id', 'status']);
});
```

### 3.2 Migrasi baru: `create_employee_advance_payments_table`

```php
Schema::create('employee_advance_payments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('employee_advance_id')->constrained('employee_advances')->cascadeOnDelete();
    $table->foreignId('payroll_id')->nullable()->constrained('payrolls')->nullOnDelete();
    $table->unsignedInteger('installment_no');
    $table->decimal('amount', 15, 2);
    $table->string('method');                          // payroll_deduction | cash | transfer
    $table->date('paid_at');
    $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
    $table->text('notes')->nullable();
    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamps();

    $table->unique(['employee_advance_id', 'installment_no']); // anti duplikasi cicilan
    $table->unique(['payroll_id']);                            // 1 slip gaji → 1 potongan kasbon (idempotent)
});
```

> Catatan: MySQL/SQLite mengizinkan banyak `NULL` pada kolom `UNIQUE`, sehingga `unique(payroll_id)` tetap aman untuk pelunasan tunai.

### 3.3 Migrasi aditif: kolom `branch_id` & `reseller_id` pada `employees`

Dibutuhkan agar isolasi tenant pengurus reseller bisa ditegakkan lewat `HasBranchScope`.

```php
Schema::table('employees', function (Blueprint $table) {
    $table->foreignId('branch_id')->nullable()->after('user_id')->constrained('branches')->nullOnDelete();
    $table->foreignId('reseller_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
    $table->index(['reseller_id', 'status']);
});
```

Backfill (best-effort, di `up()`): untuk tiap employee dengan `user_id`, salin `users.branch_id` dan `users.reseller_id` (via `getEffectiveResellerId`).

### 3.4 Migrasi aditif: kolom pelacak pada `payrolls`

```php
Schema::table('payrolls', function (Blueprint $table) {
    // Porsi potongan yang berasal dari kasbon (sub-set dari `deductions`)
    $table->decimal('advance_deduction', 15, 2)->default(0)->after('deductions');
});
```

> `deductions` tetap = TOTAL potongan (kompatibilitas slip & WA). `advance_deduction` = porsi kasbon, agar jejak bisa dipisah tanpa mengubah semantik lama.

### 3.5 Akun COA baru: Piutang Karyawan

`ChartOfAccountsSeeder` saat ini punya `1000 Kas Operasional` dan `1100 Piutang` ([Seeder](file:///d:/dsBilling/database/seeders/ChartOfAccountsSeeder.php#L19-L23)) tetapi belum ada akun piutang khusus karyawan. Tambah via migrasi (upsert aman, idempotent):

```php
ChartOfAccount::firstOrCreate(
    ['code' => '1110'],
    ['name' => 'Piutang Karyawan', 'account_type' => 'asset', 'normal_balance' => 'debit', 'level' => 1, 'is_active' => true]
);
```

---

## 4. Enum — `Src\Domain\Workforce\Enums\AdvanceStatus`

Mengikuti pola [AttendanceStatus](file:///d:/dsBilling/src/Domain/Workforce/Enums/AttendanceStatus.php).

```php
enum AdvanceStatus: string
{
    case PENDING   = 'pending';
    case APPROVED  = 'approved';
    case DISBURSED = 'disbursed';
    case PAID      = 'paid';
    case REJECTED  = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string;          // "Menunggu Persetujuan", dst.
    public function isOpen(): bool;            // pending|approved|disbursed → blokir pengajuan baru
    public function isActive(): bool;          // disbursed → ada outstanding berjalan
    public function badgeClasses(): string;    // Tailwind kelas badge
}
```

---

## 5. Model

### 5.1 `App\Models\Workforce\EmployeeAdvance`

- `use HasFactory, SoftDeletes, HasBranchScope;`
- `$fillable` sesuai skema (tanpa `outstanding_amount`/`paid_installments` dari input bebas — dikelola service).
- Cast: `request_date:date`, `approved_at/disbursed_at:datetime`, `principal_amount/installment_amount/outstanding_amount:decimal:2`, `status:AdvanceStatus`.
- Relasi: `employee()` belongsTo, `approvedBy()` belongsTo User, `branch()`, `reseller()`, `payments()` hasMany, `creator()`.
- Scopes: `scopeActive()` (`status = disbursed`), `scopeOpen()` (`status in pending,approved,disbursed`).
- Helper: `getRemainingInstallmentAttribute()`.

### 5.2 `App\Models\Workforce\EmployeeAdvancePayment`

- `use HasFactory;`
- Cast: `paid_at:date`, `amount:decimal:2`.
- Relasi: `advance()` belongsTo, `payroll()`, `journalEntry()`, `creator()`.
- Tidak memakai global scope sendiri — isolasi diwarisi dari parent `EmployeeAdvance` (akses selalu lewat parent yang sudah ter-scope).

### 5.3 Penyesuaian model existing

- `App\Models\Payroll` → tambah `advance_deduction` ke `$fillable` + cast `decimal:2`; relasi `advancePayments()` hasMany.
- `App\Models\Employee` → tambah `branch_id`, `reseller_id` ke `$fillable`; tambah `use App\Traits\HasBranchScope` (opsional, lihat §8).

---

## 6. Service SSOT — `App\Services\Workforce\EmployeeAdvanceService`

Semua mutasi di sini, dibungkus `DB::transaction`. Meng-inject `GeneralLedgerService`.

| Method | Tanggung jawab | Guard |
|--------|----------------|-------|
| `createAdvance(array $data, User $actor): EmployeeAdvance` | Buat pengajuan `pending`, generate `code`, hitung `outstanding = principal` | 1 kasbon aktif/pegawai; plafon; pegawai `active` |
| `approve(EmployeeAdvance $a, User $approver): void` | `pending → approved`, set `approved_by/approved_at` | status harus `pending`; **approver ≠ requester** (SoD) |
| `reject(EmployeeAdvance $a, User $actor, string $reason): void` | `pending → rejected` | status `pending` |
| `cancel(EmployeeAdvance $a, User $actor): void` | `pending/approved → cancelled` (belum cair) | belum `disbursed` |
| `disburse(EmployeeAdvance $a, User $actor, array $opts): void` | `approved → disbursed`, set `disbursed_at`, `method`; **post jurnal** | status `approved` |
| `recordCashRepayment(EmployeeAdvance $a, float $amount, User $actor, array $opts): EmployeeAdvancePayment` | Pelunasan tunai/transfer; **post jurnal** | status `disbursed`; `amount ≤ outstanding` |
| `recordPayrollDeduction(EmployeeAdvance $a, Payroll $p, float $amount, User $actor): ?EmployeeAdvancePayment` | Potong dari gaji; **post jurnal**; **idempotent** | skip jika `payments` untuk `payroll_id` sudah ada |
| `recalc(EmployeeAdvance $a): void` | Recompute `paid_installments`, `outstanding_amount`, `status→paid` bila ≤ 0 | idempotent |
| `outstanding(EmployeeAdvance $a): float` | Sisa utang (principal − Σ payments) | — |
| `maxAllowed(Employee $e): float` | `base_salary × payroll.advance_max_percent / 100` | — |
| `suggestedInstallment(EmployeeAdvance $a): float` | `min(installment_amount, outstanding)` | — |
| `activeAdvancesForEmployee(int $employeeId): Collection` | Kasbon `disbursed` outstanding > 0 | — |

`code` generator: `KSB-{Y}{m}-{urut4}` (contoh `KSB-202701-0001`), unik per bulan.

---

## 7. Integrasi Payroll

### 7.1 [Generate.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Generate.php) — auto-deduct saat generate

Ganti `$deductions = 0` (baris 122) dengan perhitungan kasbon:

```
$advance  = service->activeAdvancesForEmployee($employee->id)->first(); // maks 1 aktif
$kasbonDeduction = 0;
if ($advance) {
    $kasbonDeduction = service->suggestedInstallment($advance);
    // lantai net: net_salary tidak boleh negatif
    $maxDeduct = max(0, (float)$employee->base_salary - 0); // pokok gaji; tunjangan = 0 di generate
    $kasbonDeduction = min($kasbonDeduction, $maxDeduct);
}
$netSalary = $employee->base_salary - $kasbonDeduction;
```

- `deductions = $kasbonDeduction`; kolom baru `advance_deduction = $kasbonDeduction`.
- **Belum** mencatat payment & jurnal di sini (slip masih `draft`).
- **Anti overwrite**: pada blok `update($payloadBase)`, jika `$payroll->status === 'paid'`, jangan timpa `deductions`/`net_salary` (skip atau pertahankan nilai paid).

### 7.2 [Index.php `markAsPaid()`](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Index.php#L52-L60) — realisasi pelunasan

Saat status → `paid`:

```
DB::transaction(function () use ($payroll) {
    $payroll->update(['status'=>'paid','payment_date'=>now()]);
    if ((float)$payroll->advance_deduction > 0) {
        $advance = service->activeAdvancesForEmployee($payroll->employee_id)->first();
        if ($advance) {
            service->recordPayrollDeduction($advance, $payroll, (float)$payroll->advance_deduction, auth()->user());
        }
    }
});
```

Idempotensi dijaga `unique(payroll_id)` + cek eksistensi di service.

### 7.3 [Edit.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Edit.php)

- Field "Potongan Kasbon" menjadi **read-only** bila payroll punya `advance_deduction > 0` (sumber = service), tetap editable untuk penyesuaian manual bila `advance_deduction = 0`.
- `calculateNet()` tetap: `net = base + allowance − deductions`.

### 7.4 [Show.php](file:///d:/dsBilling/app/Livewire/Admin/Payroll/Show.php) slip WhatsApp

- Bagian "B. Potongan" memakai `advance_deduction`; tampilkan juga `sisa kasbon: Rp {outstanding}` setelah potongan.
- Logika pembersihan notes denda lama dipertahankan (kompatibilitas).

### 7.5 Portal Teknisi (read-only)

[Index.php teknisi](file:///d:/dsBilling/app/Livewire/Isp/Technician/Payroll/Index.php) tidak berubah selain menyertakan kolom kasbon di detail slip.

---

## 8. RBAC & Tenant Isolation

### 8.1 Permission baru (`App\Enums\UserPermission`)

```php
// ===== KASBON / EMPLOYEE ADVANCE =====
case WorkforceAdvanceView     = 'workforce.advance.view';      // lihat daftar & detail
case WorkforceAdvanceCreate   = 'workforce.advance.create';    // ajukan kasbon
case WorkforceAdvanceApprove  = 'workforce.advance.approve';   // setujui / tolak
case WorkforceAdvanceDisburse = 'workforce.advance.disburse';  // cairkan (post jurnal)
case WorkforceAdvanceManage   = 'workforce.advance.manage';    // edit/cancel + catat pelunasan tunai
```

Assignment ke set default yang ada:

- `defaultManagerPermissions()` → `View, Create, Approve, Disburse, Manage`.
- `defaultResellerPermissions()` → `View, Create, Disburse, Manage` (approve untuk pengurus reseller: **lihat §8.3**).
- Administrator: bypass via superadmin (tanpa assignment eksplisit).

### 8.2 Scoping

- `EmployeeAdvance` memakai `HasBranchScope` → otomatis menegakkan `branch_id` (Manager) dan `reseller_id` (Reseller) sesuai [HasBranchScope](file:///d:/dsBilling/app/Traits/HasBranchScope.php#L37-L57).
- Saat `createAdvance`, isi `branch_id = employee.branch_id ?? auth()->user()->branch_id` dan `reseller_id = employee.reseller_id ?? auth()->user()->getEffectiveResellerId()`.
- Pengurus reseller hanya melihat/mengelola kasbon dengan `reseller_id` miliknya (isolasi data reseller).

### 8.3 Otorisasi

- Komponen Livewire & Policy (`EmployeeAdvancePolicy`) memakai `$user->hasPermission('workforce.advance.*')`.
- **Segregation of Duties**: `approve()` menolak bila `approved_by === created_by` kecuali actor `isSuperAdmin()`.
- Pengurus reseller dapat `approve` **hanya** untuk kasbon dalam scope `reseller_id` miliknya (guard di service + policy).

---

## 9. Persetujuan menu, route, Livewire, view

### 9.1 Menu — [MenuRegistry.php](file:///d:/dsBilling/app/Navigation/MenuRegistry.php#L239-L247)

Tambah ke blok **Kepegawaian**:

```php
['label' => 'Kasbon Karyawan', 'route' => 'admin.advances.index', 'active' => 'admin.advances.*', 'permission' => 'workforce.advance.view'],
```

Menu self-service "Kasbon Saya" pada sidebar teknisi/staff (blok [baris 448](file:///d:/dsBilling/app/Navigation/MenuRegistry.php#L448)):

```php
['label' => 'Kasbon Saya', 'route' => 'technician.advances.index', 'active' => 'technician.advances.*'],
```

### 9.2 Route — [routes/web.php](file:///d:/dsBilling/routes/web.php#L614-L621)

```php
// grup admin (sejajar dengan employee/payroll)
Route::get('/advances',              \App\Livewire\Admin\Advance\Index::class)->name('advances.index');
Route::get('/advances/create',       \App\Livewire\Admin\Advance\Form::class)->name('advances.create');
Route::get('/advances/{id}',         \App\Livewire\Admin\Advance\Show::class)->name('advances.show');
Route::get('/advances/{id}/edit',    \App\Livewire\Admin\Advance\Form::class)->name('advances.edit');

// grup portal teknisi/staff
Route::get('/technician-portal/advances',     \App\Livewire\Isp\Technician\Advance\Index::class)->name('technician.advances.index');
Route::get('/technician-portal/advances/{id}', \App\Livewire\Isp\Technician\Advance\Show::class)->name('technician.advances.show');
```

### 9.3 Komponen & View

- `app/Livewire/Admin/Advance/Index.php` + `resources/views/livewire/admin/advance/index.blade.php` — tabel + filter status + ringkasan (total pokok, outstanding, jumlah aktif).
- `app/Livewire/Admin/Advance/Form.php` + view — buat/edit pengajuan; pilih pegawai, pokok, cicilan, alasan; validasi plafon & 1-aktif.
- `app/Livewire/Admin/Advance/Show.php` + view — detail, riwayat cicilan, tombol aksi (**approve / reject / disburse / catat pelunasan**) memakai komponen `x-quick-action-modal` (SSOT modal).
- `app/Livewire/Isp/Technician/Advance/Index.php` + `Show.php` — read-only "Kasbon Saya".

UI mengikuti token dsBilling (`bg-slate-900`, `text-primary-600`), modal aksi memakai `x-quick-action-modal`.

---

## 10. Aturan Bisnis & Edge Cases

| Aturan | Nilai / Perilaku |
|--------|------------------|
| Plafon kasbon | `base_salary × Setting('payroll.advance_max_percent', 50) / 100` |
| Maks kasbon aktif | 1 per pegawai (`status in pending, approved, disbursed`) |
| Pegawai eligible | `employees.status = 'active'` |
| Net gaji | tidak boleh negatif → cicilan di-clamp saat generate |
| Cicilan default | `installment_amount` bila diisi; jika kosong → `outstanding / sisa bulan` |
| Pelunasan dipercepat | `recordCashRepayment` boleh kapan saja selama `disbursed` |
| Overpay | ditolak (`amount ≤ outstanding`) |
| Outstanding | denormalized; **selalu** dihitung ulang oleh `recalc()` (SSOT = Σ payments) |
| Double-deduct | dicegah `unique(payroll_id)` + cek service |
| Pembatalan | hanya sebelum `disbursed`; setelah cair → pelunasan penuh, bukan cancel |
| Penghapusan | soft delete; jurnal di-*reverse* via `reverseJournalEntry()` bila perlu |

---

## 11. Pembukuan (Double-Entry)

Akun: `1110 Piutang Karyawan` (asset, debit) · `1000 Kas Operasional` (asset, debit) · `5020 Beban Gaji` (expense, debit).

| Kejadian | Debit | Credit |
|----------|-------|--------|
| **Pencairan** (`disburse`) | 1110 Piutang Karyawan | 1000 Kas Operasional |
| **Potong gaji** (saat `markAsPaid`) | 5020 Beban Gaji (bruto) | 1000 Kas (net) + 1110 Piutang Karyawan (potongan) |
| **Pelunasan tunai/transfer** | 1000 Kas Operasional | 1110 Piutang Karyawan |

> Jurnal gaji di atas sekaligus mencatat beban gaji — saat ini **belum ada** posting jurnal payroll, jadi aman (tidak double-count). Bila di masa depan ada posting beban gaji terpisah, sisakan hanya leg piutang/kas agar tidak ganda.

Implementasi via `GeneralLedgerService::createJournalEntry([...])` dengan `transactionable_type/id` = `EmployeeAdvance` / payment. Simpan `journal_entry_id` pada baris payment.

---

## 12. Rencana Implementasi (Checklist)

**Tahap 1 — Database & Domain (aditif)**
- [ ] Migrasi `create_employee_advances_table`
- [ ] Migrasi `create_employee_advance_payments_table`
- [ ] Migrasi aditif kolom `employees` (`branch_id`, `reseller_id`) + backfill
- [ ] Migrasi aditif kolom `payrolls.advance_deduction`
- [ ] Migrasi/seed COA `1110 Piutang Karyawan`
- [ ] Enum `Src\Domain\Workforce\Enums\AdvanceStatus`
- [ ] Model `EmployeeAdvance`, `EmployeeAdvancePayment`; update `Payroll`, `Employee`

**Tahap 2 — SSOT Service**
- [ ] `EmployeeAdvanceService` (semua method §6) + jurnal via `GeneralLedgerService`
- [ ] Unit test service (plafon, 1-aktif, idempotent potong gaji, recalc)

**Tahap 3 — RBAC & Integrasi Payroll**
- [ ] Permission baru + assignment default
- [ ] `EmployeeAdvancePolicy`
- [ ] Integrasi `Generate.php`, `Index::markAsPaid()`, `Edit.php`, `Show.php` (WA)
- [ ] Feature test alur payroll + kasbon

**Tahap 4 — UI & Menu**
- [ ] Menu + route (admin + teknisi)
- [ ] Livewire `Admin\Advance\{Index,Form,Show}` + view (pakai `x-quick-action-modal`)
- [ ] Livewire `Isp\Technician\Advance\{Index,Show}` (read-only)
- [ ] `npm run build` bila ada kelas Tailwind baru

**Tahap 5 — Verifikasi**
- [ ] `php artisan migrate` (dry) & rollback test
- [ ] Test tenant isolation (reseller vs manager vs admin)
- [ ] Uji nyata: ajukan → approve → cair → potong gaji → lunas (outstanding = 0, status `paid`)

---

## 13. Risiko & Mitigasi

| Risiko | Mitigasi |
|--------|----------|
| Double-deduct kasbon saat generate berulang | `unique(payroll_id)` + skip bila payroll sudah `paid` |
| `Generate` menimpa slip yang sudah `paid` | Guard status pada blok update |
| Outstanding tidak sinkron dengan jurnal | `outstanding` selalu `recalc()` dari Σ payments; jurnal terhubung `journal_entry_id` |
| Isolasi reseller bocor | `HasBranchScope` + guard `reseller_id` di service & policy |
| Akun COA `1110` tidak ada di DB existing | `firstOrCreate` idempotent di migrasi; fallback ke `1100` bila gagal |

---

## 14. Keputusan yang Perlu Konfirmasi Saat Review

1. **Plafon default** kasbon: 50% gaji pokok — setuju? (Setting `payroll.advance_max_percent`)
2. **Segregation of duties**: approver tidak boleh sama dengan pengaju — terapkan ketat atau longgar untuk ISP kecil?
3. **Pengurus reseller**: boleh `approve` kasbon stafnya sendiri, atau approve tetap di Admin/Manager ISP?
4. **Kode akun** piutang karyawan: `1110` (rekomendasi) atau pakai `1100 Piutang` existing?
5. **Portal self-service pegawai**: cukup read-only "Kasbon Saya", atau pegawai juga boleh **mengajukan** dari portal?

---

*Dokumen ini adalah spesifikasi arsitektur. Implementasi menunggu persetujuan reviewer.*
