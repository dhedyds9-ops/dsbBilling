<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Bagi Hasil &amp; Konsolidasi Reseller</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 10px; color: #1f2937; }
        .header { text-align: center; margin-bottom: 14px; border-bottom: 2px solid #4F46E5; padding-bottom: 8px; }
        .header h2 { margin: 0; font-size: 16px; color: #111827; }
        .header p { margin: 4px 0 0 0; color: #6b7280; font-size: 11px; }
        .meta { margin-bottom: 12px; font-size: 10px; color: #374151; }
        .meta span { display: inline-block; margin-right: 18px; }
        .section-title { background: #eef2ff; color: #3730a3; font-weight: bold; padding: 5px 8px; font-size: 11px; margin: 12px 0 0 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        th, td { border: 1px solid #d1d5db; padding: 5px; text-align: left; }
        th { background-color: #4F46E5; color: #fff; font-size: 10px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        tfoot td { background: #f3f4f6; font-weight: bold; }
        .muted { color: #9ca3af; }
    </style>
</head>
<body>
    @php
        $rp = fn ($n) => 'Rp' . number_format((float) ($n ?? 0), 0, ',', '.');
        $settings = $calc['settings'] ?? [];
        $totals = $calc['totals'] ?? [];
        $rows = $calc['rows'] ?? [];
    @endphp

    <div class="header">
        <h2>Laporan Bagi Hasil &amp; Konsolidasi Reseller</h2>
        <p>
            Periode: {{ \Carbon\Carbon::parse($startDate)->translatedFormat('d F Y') }}
            s/d {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d F Y') }}
            @if (!empty($periodTitle)) &middot; {{ $periodTitle }} @endif
        </p>
    </div>

    <div class="meta">
        <span>Basis Nilai: <strong>{{ ($settings['revenue_basis'] ?? 'net_setoran') === 'gross' ? 'Omzet Kotor' : 'Net Setoran' }}</strong></span>
        <span>Persen Manajemen: <strong>{{ number_format((float) ($settings['management_percent'] ?? 0), 2, ',', '.') }}%</strong></span>
        <span>Dicetak: {{ now()->translatedFormat('d F Y H:i') }}</span>
    </div>

    {{-- SECTION 1: PENDAPATAN --}}
    <div class="section-title">1. PENDAPATAN (+) MEMBER &amp; PPPoE DAN VOUCHER</div>
    <table>
        <thead>
            <tr>
                <th style="width:30px" class="text-center">No</th>
                <th>Nama Reseller</th>
                <th class="text-right">Member &amp; PPPoE</th>
                <th class="text-right">Voucher</th>
                <th class="text-right">Jumlah Pendapatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['reseller_name'] }}</td>
                    <td class="text-right">{{ $rp($row['member_revenue']) }}</td>
                    <td class="text-right">{{ $rp($row['voucher_revenue']) }}</td>
                    <td class="text-right">{{ $rp($row['total_revenue']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center muted">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right">TOTAL</td>
                <td class="text-right">{{ $rp($totals['member_revenue'] ?? 0) }}</td>
                <td class="text-right">{{ $rp($totals['voucher_revenue'] ?? 0) }}</td>
                <td class="text-right">{{ $rp($totals['total_revenue'] ?? 0) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- SECTION 2: PEMBAGIAN PERSEN --}}
    <div class="section-title">2. PEMBAGIAN PERSEN (%) &amp; BEBAN PENGELUARAN</div>
    <table>
        <thead>
            <tr>
                <th style="width:30px" class="text-center">No</th>
                <th>Nama Reseller</th>
                <th class="text-right">Pendapatan</th>
                <th class="text-right">Persen (%)</th>
                <th class="text-right">Beban Pengeluaran</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['reseller_name'] }}</td>
                    <td class="text-right">{{ $rp($row['total_revenue']) }}</td>
                    <td class="text-right">{{ number_format((float) $row['share_percent'], 2, ',', '.') }}%</td>
                    <td class="text-right">{{ $rp($row['expense_share']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center muted">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right">TOTAL</td>
                <td class="text-right">{{ $rp($totals['total_revenue'] ?? 0) }}</td>
                <td class="text-right">{{ number_format((float) ($totals['total_share_percent'] ?? 0), 2, ',', '.') }}%</td>
                <td class="text-right">{{ $rp($totals['total_expense_distributed'] ?? 0) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- SECTION 3: PENGELUARAN PER PERIODE --}}
    <div class="section-title">3. PENGELUARAN (-) PER PERIODE</div>
    <table>
        <thead>
            <tr>
                <th style="width:30px" class="text-center">No</th>
                <th>Kategori</th>
                <th>Tanggal</th>
                <th class="text-right">Jumlah</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($calc['expenses_period'] ?? []) as $i => $exp)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $exp['category'] }}</td>
                    <td>{{ $exp['expense_date'] ? \Carbon\Carbon::parse($exp['expense_date'])->format('d/m/Y') : '-' }}</td>
                    <td class="text-right">{{ $rp($exp['amount']) }}</td>
                    <td>{{ $exp['notes'] ?: '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center muted">Tidak ada pengeluaran periode.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">TOTAL PENGELUARAN PERIODE</td>
                <td class="text-right">{{ $rp($totals['total_expense_period'] ?? 0) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    {{-- SECTION 3B: PENGELUARAN MANAJEMEN --}}
    <div class="section-title">3B. PENGELUARAN MANAJEMEN</div>
    <table>
        <thead>
            <tr>
                <th style="width:30px" class="text-center">No</th>
                <th>Jenis Pos / Kategori</th>
                <th>Tanggal</th>
                <th class="text-right">Jumlah</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($calc['expenses_management'] ?? []) as $i => $exp)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $exp['category'] }}</td>
                    <td>{{ $exp['expense_date'] ? \Carbon\Carbon::parse($exp['expense_date'])->format('d/m/Y') : '-' }}</td>
                    <td class="text-right">{{ $rp($exp['amount']) }}</td>
                    <td>{{ $exp['notes'] ?: '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center muted">Tidak ada pengeluaran manajemen.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">TOTAL PENGELUARAN MANAJEMEN</td>
                <td class="text-right">{{ $rp($totals['total_expense_management'] ?? 0) }}</td>
                <td></td>
            </tr>
            <tr>
                <td colspan="3" class="text-right">TOTAL PENGELUARAN (PERIODE + MANAJEMEN)</td>
                <td class="text-right">{{ $rp($totals['total_expense'] ?? 0) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    {{-- SECTION 4: SUB TOTAL --}}
    <div class="section-title">4. SUB TOTAL PENDAPATAN DAN PENGELUARAN (SISA BERSIH PER RESELLER)</div>
    <table>
        <thead>
            <tr>
                <th style="width:30px" class="text-center">No</th>
                <th>Nama</th>
                <th class="text-right">Pendapatan</th>
                <th class="text-right">Pengeluaran</th>
                <th class="text-right">Sisa Bersih</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>{{ $row['reseller_name'] }}</td>
                    <td class="text-right">{{ $rp($row['total_revenue']) }}</td>
                    <td class="text-right">{{ $rp($row['expense_share']) }}</td>
                    <td class="text-right">{{ $rp($row['net_amount']) }}</td>
                    <td>{{ $row['destination_label'] ?? 'MASUK KE INVESTOR' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center muted">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right">TOTAL</td>
                <td class="text-right">{{ $rp($totals['total_revenue'] ?? 0) }}</td>
                <td class="text-right">{{ $rp($totals['total_expense_distributed'] ?? 0) }}</td>
                <td class="text-right">{{ $rp($totals['total_net'] ?? 0) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    @if (!empty($monthlyCash))
        <div class="section-title">DATA KAS BULANAN</div>
        <table>
            <thead>
                <tr>
                    <th style="width:30px" class="text-center">No</th>
                    <th>Keterangan / Bulan</th>
                    <th class="text-right">Pendapatan</th>
                    <th class="text-right">Pengeluaran</th>
                    <th class="text-right">Sisa</th>
                </tr>
            </thead>
            <tbody>
                @foreach (($monthlyCash['monthly_rows'] ?? []) as $i => $mr)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $mr['period_label'] }}</td>
                        <td class="text-right">{{ $rp($mr['income']) }}</td>
                        <td class="text-right">{{ $rp($mr['expense']) }}</td>
                        <td class="text-right">{{ $rp($mr['net']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-right">TOTAL KAS BULANAN</td>
                    <td class="text-right">{{ $rp($monthlyCash['totals']['total_income'] ?? 0) }}</td>
                    <td class="text-right">{{ $rp($monthlyCash['totals']['total_expense'] ?? 0) }}</td>
                    <td class="text-right">{{ $rp($monthlyCash['totals']['final_balance'] ?? 0) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if (!empty($officeLedger))
        <div class="section-title">DATA PENDAPATAN KANTOR</div>
        <table>
            <thead>
                <tr>
                    <th style="width:30px" class="text-center">No</th>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th class="text-right">Pendapatan</th>
                    <th class="text-right">Pengeluaran</th>
                    <th class="text-right">Saldo Berjalan</th>
                </tr>
            </thead>
            <tbody>
                @foreach (($officeLedger['entries'] ?? []) as $i => $oe)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $oe['entry_date'] ?? '-' }}</td>
                        <td>{{ $oe['description'] }}</td>
                        <td class="text-right">{{ $rp($oe['income']) }}</td>
                        <td class="text-right">{{ $rp($oe['expense']) }}</td>
                        <td class="text-right">{{ $rp($oe['running_balance']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-right">TOTAL SALDO KANTOR</td>
                    <td class="text-right">{{ $rp($officeLedger['totals']['total_income'] ?? 0) }}</td>
                    <td class="text-right">{{ $rp($officeLedger['totals']['total_expense'] ?? 0) }}</td>
                    <td class="text-right">{{ $rp($officeLedger['totals']['final_balance'] ?? 0) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
</body>
</html>
