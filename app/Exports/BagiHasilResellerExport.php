<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel untuk laporan Bagi Hasil & Konsolidasi Reseller.
 * Baris dibangun langsung dari hasil kalkulasi (SSOT: ResellerProfitSharingService::calculate()).
 */
class BagiHasilResellerExport implements FromArray, ShouldAutoSize, WithStyles
{
    public function __construct(
        protected array $calc,
        protected string $startDate,
        protected string $endDate,
        protected string $periodTitle = '',
    ) {
    }

    public function array(): array
    {
        $calc = $this->calc;
        $rows = [];

        $rows[] = ['DATA PENDAPATAN DAN PENGELUARAN RESELLER'];
        $rows[] = ['Periode', $this->startDate . ' s/d ' . $this->endDate];
        $rows[] = ['Judul Periode', $this->periodTitle ?: '-'];
        $rows[] = ['Basis Nilai', ($calc['settings']['revenue_basis'] ?? 'net_setoran') === 'gross'
            ? 'Omzet Kotor (Sebelum Komisi Reseller)'
            : 'Net Setoran (Setelah Komisi Reseller)'];
        $rows[] = ['Persen Manajemen', number_format((float) ($calc['settings']['management_percent'] ?? 0), 2, ',', '.') . '%'];
        $rows[] = [];

        // Pendapatan
        $rows[] = ['PENDAPATAN (+) MEMBER & PPPoE DAN VOUCHER'];
        $rows[] = ['No', 'Nama Reseller', 'Member & PPPoE', 'Voucher', 'Jumlah Pendapatan'];
        foreach (($calc['rows'] ?? []) as $i => $row) {
            $rows[] = [
                $i + 1,
                $row['reseller_name'],
                (float) $row['member_revenue'],
                (float) $row['voucher_revenue'],
                (float) $row['total_revenue'],
            ];
        }
        $rows[] = ['', 'TOTAL', (float) $calc['totals']['member_revenue'], (float) $calc['totals']['voucher_revenue'], (float) $calc['totals']['total_revenue']];
        $rows[] = [];

        // Pembagian persen & beban
        $rows[] = ['PEMBAGIAN PERSEN (%) & BEBAN PENGELUARAN'];
        $rows[] = ['No', 'Nama Reseller', 'Pendapatan', 'Persen (%)', 'Beban Pengeluaran'];
        foreach (($calc['rows'] ?? []) as $i => $row) {
            $rows[] = [
                $i + 1,
                $row['reseller_name'],
                (float) $row['total_revenue'],
                round((float) $row['share_percent'], 2),
                (float) $row['expense_share'],
            ];
        }
        $rows[] = ['', 'TOTAL', (float) $calc['totals']['total_revenue'], round((float) $calc['totals']['total_share_percent'], 2), (float) $calc['totals']['total_expense_distributed']];
        $rows[] = [];

        // Pengeluaran periode
        $rows[] = ['PENGELUARAN (-) PER PERIODE'];
        $rows[] = ['No', 'Kategori', 'Tanggal', 'Jumlah', 'Keterangan'];
        foreach (($calc['expenses_period'] ?? []) as $i => $exp) {
            $rows[] = [$i + 1, $exp['category'], $exp['expense_date'] ?? '-', (float) $exp['amount'], $exp['notes'] ?? ''];
        }
        $rows[] = ['', 'TOTAL PENGELUARAN PERIODE', '', (float) ($calc['totals']['total_expense_period'] ?? 0), ''];
        $rows[] = [];

        // Pengeluaran manajemen
        $rows[] = ['PENGELUARAN MANAJEMEN'];
        $rows[] = ['No', 'Kategori', 'Tanggal', 'Jumlah', 'Keterangan'];
        foreach (($calc['expenses_management'] ?? []) as $i => $exp) {
            $rows[] = [$i + 1, $exp['category'], $exp['expense_date'] ?? '-', (float) $exp['amount'], $exp['notes'] ?? ''];
        }
        $rows[] = ['', 'TOTAL PENGELUARAN MANAJEMEN', '', (float) ($calc['totals']['total_expense_management'] ?? 0), ''];
        $rows[] = ['', 'TOTAL PENGELUARAN', '', (float) $calc['totals']['total_expense'], ''];
        $rows[] = [];

        // Sub total
        $rows[] = ['SUB TOTAL PENDAPATAN DAN PENGELUARAN (SISA BERSIH PER RESELLER)'];
        $rows[] = ['No', 'Nama', 'Pendapatan', 'Pengeluaran', 'Sisa Bersih', 'Keterangan'];
        foreach (($calc['rows'] ?? []) as $i => $row) {
            $rows[] = [
                $i + 1,
                $row['reseller_name'],
                (float) $row['total_revenue'],
                (float) $row['expense_share'],
                (float) $row['net_amount'],
                $row['destination_label'] ?? 'MASUK KE INVESTOR',
            ];
        }
        $rows[] = ['', 'TOTAL', (float) $calc['totals']['total_revenue'], (float) $calc['totals']['total_expense_distributed'], (float) $calc['totals']['total_net'], ''];

        return $rows;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 13]],
        ];
    }
}
