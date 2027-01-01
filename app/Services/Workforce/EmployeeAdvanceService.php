<?php

namespace App\Services\Workforce;

use App\Models\Employee;
use App\Models\Finance\ChartOfAccount;
use App\Models\Payroll;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workforce\EmployeeAdvance;
use App\Models\Workforce\EmployeeAdvancePayment;
use App\Services\GeneralLedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Src\Domain\Workforce\Enums\AdvanceStatus;

/**
 * EmployeeAdvanceService — SSOT untuk seluruh mutasi Kasbon Karyawan.
 *
 * Semua operasi tulis dibungkus DB::transaction. Pencairan & pelunasan
 * menghasilkan jurnal double-entry melalui GeneralLedgerService.
 */
class EmployeeAdvanceService
{
    /** Kode akun COA (SSOT akuntansi). */
    private const COA_RECEIVABLE = '1110'; // Piutang Karyawan
    private const COA_CASH       = '1000'; // Kas Operasional
    private const COA_SALARY     = '5020'; // Beban Gaji

    public function __construct(private GeneralLedgerService $ledger)
    {
    }

    /* ============================================================
     |  WORKFLOW
     * ============================================================ */

    /**
     * Buat pengajuan kasbon baru (status: pending).
     */
    public function createAdvance(array $data, User $actor): EmployeeAdvance
    {
        return DB::transaction(function () use ($data, $actor) {
            /** @var Employee $employee */
            $employee = Employee::findOrFail($data['employee_id']);

            if ($employee->status !== 'active') {
                throw new RuntimeException('Kasbon hanya dapat diajukan untuk pegawai berstatus aktif.');
            }

            // Maksimal 1 kasbon terbuka per pegawai.
            $hasOpen = EmployeeAdvance::withoutGlobalScope('branch_isolation')
                ->where('employee_id', $employee->id)
                ->open()
                ->exists();
            if ($hasOpen) {
                throw new RuntimeException('Pegawai ini masih memiliki kasbon yang belum selesai.');
            }

            $principal = round((float) $data['principal_amount'], 2);
            if ($principal <= 0) {
                throw new RuntimeException('Nominal kasbon harus lebih besar dari nol.');
            }

            $maxAllowed = $this->maxAllowed($employee);
            if ($maxAllowed > 0 && $principal > $maxAllowed) {
                throw new RuntimeException(
                    'Nominal kasbon melebihi plafon. Maksimum: Rp ' . number_format($maxAllowed, 0, ',', '.')
                );
            }

            $installment = isset($data['installment_amount']) && (float) $data['installment_amount'] > 0
                ? round((float) $data['installment_amount'], 2)
                : null;

            $totalInstallments = $installment
                ? (int) max(1, ceil($principal / $installment))
                : 1;

            return EmployeeAdvance::create([
                'employee_id'        => $employee->id,
                'code'               => $this->generateCode(),
                'principal_amount'   => $principal,
                'installment_amount' => $installment,
                'total_installments' => $totalInstallments,
                'paid_installments'  => 0,
                'outstanding_amount' => $principal,
                'request_date'       => $data['request_date'] ?? now()->toDateString(),
                'reason'             => $data['reason'] ?? null,
                'status'             => AdvanceStatus::PENDING->value,
                'branch_id'          => $employee->branch_id ?: $actor->branch_id,
                'reseller_id'        => $employee->reseller_id ?: $actor->getEffectiveResellerId(),
                'notes'              => $data['notes'] ?? null,
                'created_by'         => $actor->id,
            ]);
        });
    }

    /**
     * Setujui kasbon (pending → approved).
     */
    public function approve(EmployeeAdvance $advance, User $approver): void
    {
        DB::transaction(function () use ($advance, $approver) {
            $this->assertStatus($advance, [AdvanceStatus::PENDING]);

            // Segregation of duties: approver tidak boleh pengaju (kecuali superadmin).
            if ((int) $advance->created_by === (int) $approver->id && ! $approver->isSuperAdmin()) {
                throw new RuntimeException('Pengaju kasbon tidak boleh menyetujui pengajuannya sendiri.');
            }

            $advance->update([
                'status'      => AdvanceStatus::APPROVED->value,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);
        });
    }

    /**
     * Tolak kasbon (pending → rejected).
     */
    public function reject(EmployeeAdvance $advance, User $actor, string $reason): void
    {
        DB::transaction(function () use ($advance, $actor, $reason) {
            $this->assertStatus($advance, [AdvanceStatus::PENDING]);

            $advance->update([
                'status'      => AdvanceStatus::REJECTED->value,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'notes'       => trim(($advance->notes ? $advance->notes . "\n" : '') . 'Ditolak: ' . $reason),
            ]);
        });
    }

    /**
     * Batalkan kasbon sebelum dana cair (pending/approved → cancelled).
     */
    public function cancel(EmployeeAdvance $advance, User $actor): void
    {
        DB::transaction(function () use ($advance) {
            $current = $advance->status instanceof AdvanceStatus
                ? $advance->status
                : AdvanceStatus::tryFrom((string) $advance->status);

            if ($current === AdvanceStatus::DISBURSED) {
                throw new RuntimeException('Kasbon yang sudah cair tidak dapat dibatalkan. Lakukan pelunasan penuh.');
            }
            if (! in_array($current, [AdvanceStatus::PENDING, AdvanceStatus::APPROVED], true)) {
                throw new RuntimeException('Status kasbon tidak dapat dibatalkan.');
            }

            $advance->update(['status' => AdvanceStatus::CANCELLED]);
        });
    }

    /**
     * Cairkan kasbon (approved → disbursed) + jurnal:
     *   Debit  Piutang Karyawan
     *   Credit Kas Operasional
     */
    public function disburse(EmployeeAdvance $advance, User $actor, array $opts = []): void
    {
        DB::transaction(function () use ($advance, $actor, $opts) {
            $this->assertStatus($advance, [AdvanceStatus::APPROVED]);

            $advance->update([
                'status'       => AdvanceStatus::DISBURSED->value,
                'disbursed_at' => now(),
                'method'       => $opts['method'] ?? 'cash',
                'notes'        => $opts['notes'] ?? $advance->notes,
            ]);

            $this->ledger->createJournalEntry([
                'date'                 => now(),
                'journal_code'         => 'JRN-GENERAL',
                'description'          => "Pencairan kasbon {$advance->code} — {$advance->employee?->name}",
                'transactionable_type' => EmployeeAdvance::class,
                'transactionable_id'   => $advance->id,
                'lines'                => [
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_RECEIVABLE),
                        'type'                => 'debit',
                        'amount'              => (float) $advance->principal_amount,
                        'description'         => 'Piutang karyawan — kasbon cair',
                    ],
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_CASH),
                        'type'                => 'credit',
                        'amount'              => (float) $advance->principal_amount,
                        'description'         => 'Kas keluar untuk kasbon',
                    ],
                ],
            ], $actor);
        });
    }

    /**
     * Catat pelunasan tunai / transfer + jurnal:
     *   Debit  Kas Operasional
     *   Credit Piutang Karyawan
     */
    public function recordCashRepayment(EmployeeAdvance $advance, float $amount, User $actor, array $opts = []): EmployeeAdvancePayment
    {
        return DB::transaction(function () use ($advance, $amount, $actor, $opts) {
            $this->assertStatus($advance, [AdvanceStatus::DISBURSED]);

            $amount    = round($amount, 2);
            $outstanding = $this->outstanding($advance);

            if ($amount <= 0) {
                throw new RuntimeException('Nominal pelunasan harus lebih besar dari nol.');
            }
            if ($amount > $outstanding + 0.01) {
                throw new RuntimeException('Nominal pelunasan melebihi sisa kasbon (Rp ' . number_format($outstanding, 0, ',', '.') . ').');
            }

            $journal = $this->ledger->createJournalEntry([
                'date'                 => now(),
                'journal_code'         => 'JRN-GENERAL',
                'description'          => "Pelunasan kasbon {$advance->code} — {$advance->employee?->name}",
                'transactionable_type' => EmployeeAdvance::class,
                'transactionable_id'   => $advance->id,
                'lines'                => [
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_CASH),
                        'type'                => 'debit',
                        'amount'              => $amount,
                        'description'         => 'Kas masuk pelunasan kasbon',
                    ],
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_RECEIVABLE),
                        'type'                => 'credit',
                        'amount'              => $amount,
                        'description'         => 'Pengurangan piutang karyawan',
                    ],
                ],
            ], $actor);

            $payment = $advance->payments()->create([
                'installment_no'   => (int) $advance->paid_installments + 1,
                'amount'           => $amount,
                'method'           => $opts['method'] ?? 'cash',
                'paid_at'          => $opts['paid_at'] ?? now()->toDateString(),
                'journal_entry_id' => $journal->id,
                'notes'            => $opts['notes'] ?? null,
                'created_by'       => $actor->id,
            ]);

            $this->recalc($advance);

            return $payment;
        });
    }

    /**
     * Tarik cicilan kasbon dari slip gaji (idempotent per payroll_id) + jurnal:
     *   Debit  Beban Gaji (net + potongan kasbon)
     *   Credit Kas (net)
     *   Credit Piutang Karyawan (potongan kasbon)
     */
    public function recordPayrollDeduction(EmployeeAdvance $advance, Payroll $payroll, float $amount, User $actor): ?EmployeeAdvancePayment
    {
        return DB::transaction(function () use ($advance, $payroll, $amount, $actor) {
            // Idempotency: satu slip gaji hanya boleh memotong satu kali.
            if ($payroll->advancePayments()->exists()) {
                return null;
            }

            $amount = round($amount, 2);
            $amount = min($amount, $this->outstanding($advance));

            if ($amount <= 0) {
                return null;
            }

            $net = round((float) $payroll->net_salary, 2);

            $journal = $this->ledger->createJournalEntry([
                'date'                 => now(),
                'journal_code'         => 'JRN-GENERAL',
                'description'          => "Potongan kasbon {$advance->code} dari gaji periode {$payroll->period_month}/{$payroll->period_year}",
                'transactionable_type' => EmployeeAdvance::class,
                'transactionable_id'   => $advance->id,
                'lines'                => [
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_SALARY),
                        'type'                => 'debit',
                        'amount'              => $net + $amount,
                        'description'         => 'Beban gaji (kas + pelunasan kasbon)',
                    ],
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_CASH),
                        'type'                => 'credit',
                        'amount'              => $net,
                        'description'         => 'Kas dibayarkan ke karyawan (net)',
                    ],
                    [
                        'chart_of_account_id' => $this->coaId(self::COA_RECEIVABLE),
                        'type'                => 'credit',
                        'amount'              => $amount,
                        'description'         => 'Pengurangan piutang karyawan via potong gaji',
                    ],
                ],
            ], $actor);

            $payment = $advance->payments()->create([
                'payroll_id'       => $payroll->id,
                'installment_no'   => (int) $advance->paid_installments + 1,
                'amount'           => $amount,
                'method'           => 'payroll_deduction',
                'paid_at'          => now()->toDateString(),
                'journal_entry_id' => $journal->id,
                'notes'            => "Potong gaji {$payroll->period_month}/{$payroll->period_year}",
                'created_by'       => $actor->id,
            ]);

            $this->recalc($advance);

            return $payment;
        });
    }

    /* ============================================================
     |  KALKULASI (SSOT)
     * ============================================================ */

    /**
     * Sisa utang kasbon = pokok − total pelunasan.
     */
    public function outstanding(EmployeeAdvance $advance): float
    {
        $paid = (float) $advance->payments()->sum('amount');

        return round((float) $advance->principal_amount - $paid, 2);
    }

    /**
     * Hitung ulang field turunan dari sumber kebenaran (Σ payments).
     */
    public function recalc(EmployeeAdvance $advance): void
    {
        $paid        = (float) $advance->payments()->sum('amount');
        $count       = (int) $advance->payments()->count();
        $outstanding = round((float) $advance->principal_amount - $paid, 2);

        $current = $advance->status instanceof AdvanceStatus
            ? $advance->status
            : AdvanceStatus::tryFrom((string) $advance->status);

        $status = $current;
        if ($outstanding <= 0.01 && $current === AdvanceStatus::DISBURSED) {
            $status = AdvanceStatus::PAID;
        }

        $advance->update([
            'paid_installments'  => $count,
            'outstanding_amount' => max(0, $outstanding),
            'status'             => $status,
        ]);
    }

    /**
     * Plafon kasbon maksimum berdasarkan persentase gaji pokok.
     */
    public function maxAllowed(Employee $employee): float
    {
        $percent = (float) Setting::getValue('payroll.advance_max_percent', 50);

        return round((float) $employee->base_salary * $percent / 100, 2);
    }

    /**
     * Saran cicilan untuk satu periode = min(cicilan ditetapkan, sisa utang).
     */
    public function suggestedInstallment(EmployeeAdvance $advance): float
    {
        $outstanding = $this->outstanding($advance);
        $installment = (float) ($advance->installment_amount ?? $outstanding);

        return round(min($installment, $outstanding), 2);
    }

    /**
     * Kasbon aktif (cair & bersisa) milik seorang pegawai.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, EmployeeAdvance>
     */
    public function activeAdvancesForEmployee(int $employeeId)
    {
        return EmployeeAdvance::withoutGlobalScope('branch_isolation')
            ->with('employee')
            ->where('employee_id', $employeeId)
            ->active()
            ->get();
    }

    /* ============================================================
     |  INTERNAL HELPERS
     * ============================================================ */

    private function assertStatus(EmployeeAdvance $advance, array $allowed): void
    {
        $current = $advance->status instanceof AdvanceStatus ? $advance->status->value : (string) $advance->status;

        if (! in_array($current, array_map(fn ($s) => $s->value, $allowed), true)) {
            throw new RuntimeException('Status kasbon tidak valid untuk aksi ini (status saat ini: ' . $current . ').');
        }
    }

    private function coaId(string $code): int
    {
        $id = ChartOfAccount::where('code', $code)->value('id');

        if (! $id && $code === self::COA_RECEIVABLE) {
            // Fallback: gunakan akun Piutang generik bila akun khusus belum ada.
            $id = ChartOfAccount::where('code', '1100')->value('id');
        }

        if (! $id) {
            throw new RuntimeException("Akun COA {$code} tidak ditemukan. Jalankan seeder chart of accounts.");
        }

        return (int) $id;
    }

    private function generateCode(): string
    {
        $prefix = 'KSB-' . now()->format('Ym') . '-';
        $last   = EmployeeAdvance::withoutGlobalScope('branch_isolation')
            ->where('code', 'like', $prefix . '%')
            ->orderByDesc('code')
            ->value('code');

        $seq = $last ? ((int) Str::afterLast($last, '-')) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
