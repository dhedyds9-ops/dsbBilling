@php
    $fmt = fn ($n) => 'Rp ' . number_format((float) ($n ?? 0), 0, ',', '.');
    $pct = fn ($n) => number_format((float) ($n ?? 0), 2, ',', '.') . '%';
    $calc = $this->isModuleEnabled ? $this->calculation : null;
    $isResellerView = $this->isReseller;
    $isSelfOnly = $this->portalVisibility === 'self_only';
@endphp

<div class="space-y-4 pb-10 min-w-0 max-w-full overflow-x-hidden">
    @section('page_title')
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 flex items-center justify-center text-emerald-600 dark:text-emerald-400">
                <span class="material-symbols-outlined notranslate" translate="no">pie_chart</span>
            </div>
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-slate-100 leading-tight">
                    Bagi Hasil &amp; Konsolidasi Reseller
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    Rekapitulasi pendapatan Member/PPPoE &amp; Voucher per Reseller serta pembagian beban pengeluaran bersama
                </p>
            </div>
        </div>
    @endsection

    @if (!$this->isModuleEnabled)
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-6 sm:p-8 text-center max-w-2xl mx-auto shadow-sm">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-700 flex items-center justify-center text-slate-500 dark:text-slate-300 mb-4">
                <span class="material-symbols-outlined notranslate" style="font-size:28px">toggle_off</span>
            </div>
            <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100 mb-2">
                Modul Bagi Hasil Reseller Sedang Nonaktif
            </h2>
            <p class="text-sm text-slate-500 dark:text-slate-400 mb-6 leading-relaxed">
                Modul ini bersifat opsional dan terisolasi agar tidak mempengaruhi laporan keuangan standar yang sudah berjalan.
                Aktifkan modul ini untuk mulai menggunakan perhitungan bagi hasil proporsional per Reseller.
            </p>
            @if ($this->isManager)
                <button type="button" wire:click="enableModule"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-sm font-semibold shadow-sm transition-colors">
                    <span class="material-symbols-outlined notranslate" style="font-size:18px">power_settings_new</span>
                    Aktifkan Modul Sekarang
                </button>
            @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 text-xs font-medium">
                    Hubungi Administrator untuk mengaktifkan modul ini.
                </span>
            @endif
        </div>
    @else
        {{-- TOP NAVIGATION TABS --}}
        <div class="print:hidden bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-2.5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 shadow-sm">
            <div class="flex items-center gap-1.5 overflow-x-auto max-w-full pb-0.5 lg:pb-0">
                <button type="button" wire:click="setActiveTab('calculator')"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs sm:text-sm font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'calculator' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">calculate</span>
                    Perhitungan Aktif
                </button>
                @if ($this->canViewMonthlyCash || $this->canViewOfficeLedger)
                    <button type="button" wire:click="setActiveTab('ledgers')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs sm:text-sm font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'ledgers' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">account_balance_wallet</span>
                        Kas Bulanan &amp; Kantor
                    </button>
                @endif
                <button type="button" wire:click="setActiveTab('history')"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs sm:text-sm font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'history' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">history</span>
                    Arsip Periode ({{ $this->savedPeriods->count() }})
                </button>
                @if ($this->isManager)
                    <button type="button" wire:click="setActiveTab('settings')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs sm:text-sm font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'settings' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">tune</span>
                        Pengaturan Persentase &amp; Modul
                    </button>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-100 dark:border-slate-700/60 lg:pt-0 lg:border-t-0 lg:justify-end">
                @if ($isResellerView)
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] sm:text-xs font-semibold whitespace-nowrap bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:14px">visibility</span>
                        {{ $isSelfOnly ? 'Read-Only (Privat)' : 'Read-Only (Transparan)' }}
                    </span>
                @endif
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] sm:text-xs font-semibold whitespace-nowrap bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                    {{ $calc['settings']['revenue_basis'] === 'gross' ? 'Gross Omzet' : 'Net Setoran Reseller' }}
                </span>
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] sm:text-xs font-medium whitespace-nowrap bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                    {{ $calc['settings']['allocation_mode'] === 'custom_percent' ? 'Persen Tetap Custom' : 'Proporsional Otomatis' }}
                </span>
            </div>
        </div>

        {{-- ============ TAB 1: CALCULATOR ============ --}}
        @if ($activeTab === 'calculator' && $calc)
            {{-- Filter & Action Toolbar --}}
            <div class="print:hidden bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-3 sm:p-4 shadow-sm space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-3">
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Tanggal Mulai Cut-off</label>
                        <input type="date" wire:model.live="startDate"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Tanggal Akhir Cut-off</label>
                        <input type="date" wire:model.live="endDate"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div class="min-w-0">
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Judul / Label Periode</label>
                        <input type="text" wire:model="periodTitle" placeholder="Periode 26 Mei - 25 Juni"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center sm:justify-end gap-2 pt-2.5 border-t border-slate-100 dark:border-slate-700/60">
                    <button type="button" wire:click="applyDefaultCutoff" title="Gunakan cut-off tanggal {{ $cfgCutoffStartDay }} s/d {{ $cfgCutoffEndDay }}"
                        class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-medium transition-colors whitespace-nowrap cursor-pointer">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">date_range</span>
                        Cut-off ({{ $cfgCutoffStartDay }}-{{ $cfgCutoffEndDay }})
                    </button>
                    <button type="button" wire:click="exportCsv"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-medium transition-colors whitespace-nowrap cursor-pointer">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">description</span>
                        CSV
                    </button>
                    <button type="button" wire:click="exportExcel"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap cursor-pointer">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">table_view</span>
                        Excel
                    </button>
                    <button type="button" wire:click="exportPdf"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap cursor-pointer">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">picture_as_pdf</span>
                        PDF
                    </button>
                    <button type="button" onclick="window.print()"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-white hover:bg-slate-50 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-medium transition-colors whitespace-nowrap cursor-pointer">
                        <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">print</span>
                        Cetak
                    </button>
                    @if ($this->isManager)
                        <button type="button" wire:click="lockCurrentPeriod"
                            wire:confirm="Simpan & kunci snapshot perhitungan periode ini ke Arsip?"
                            class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold shadow-sm transition-colors whitespace-nowrap cursor-pointer">
                            <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size:16px">lock</span>
                            Kunci &amp; Simpan
                        </button>
                    @endif
                </div>

                @if (($calc['unassigned']['total'] ?? 0) > 0 || ($calc['excluded_resellers_revenue']['total'] ?? 0) > 0)
                    <div class="flex flex-wrap items-center gap-3 px-3 py-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300">
                        <span class="material-symbols-outlined notranslate" style="font-size:16px">info</span>
                        @if (($calc['unassigned']['total'] ?? 0) > 0)
                            <span>
                                Transaksi non-reseller / Pusat pada rentang tanggal ini (tidak masuk pembagian Reseller):
                                <strong>{{ $fmt($calc['unassigned']['total']) }}</strong>
                                (Member: {{ $fmt($calc['unassigned']['member']) }}, Voucher: {{ $fmt($calc['unassigned']['voucher']) }})
                            </span>
                        @endif
                        @if (($calc['excluded_resellers_revenue']['total'] ?? 0) > 0)
                            <span>
                                | Reseller di luar daftar peserta: <strong>{{ $fmt($calc['excluded_resellers_revenue']['total']) }}</strong>
                            </span>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Summary KPI Strip --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3">
                <div class="min-w-0 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-3 sm:p-4">
                    <div class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">{{ $isSelfOnly ? 'Member & PPPoE Anda' : 'Member & PPPoE' }}</div>
                    <div class="text-sm sm:text-lg lg:text-xl font-bold font-mono text-slate-900 dark:text-slate-100 mt-1 truncate">{{ $fmt($calc['totals']['member_revenue']) }}</div>
                </div>
                <div class="min-w-0 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-3 sm:p-4">
                    <div class="text-[11px] sm:text-xs text-slate-500 dark:text-slate-400 truncate">{{ $isSelfOnly ? 'Voucher Anda' : 'Voucher' }}</div>
                    <div class="text-sm sm:text-lg lg:text-xl font-bold font-mono text-slate-900 dark:text-slate-100 mt-1 truncate">{{ $fmt($calc['totals']['voucher_revenue']) }}</div>
                </div>
                <div class="min-w-0 bg-white dark:bg-slate-800 rounded-xl border border-rose-200 dark:border-rose-800/60 p-3 sm:p-4">
                    <div class="text-[11px] sm:text-xs text-rose-600 dark:text-rose-400 truncate">
                        {{ $isSelfOnly ? 'Porsi Beban Anda (' . $pct($calc['totals']['total_share_percent']) . ')' : 'Total Pengeluaran (-)' }}
                    </div>
                    <div class="text-sm sm:text-lg lg:text-xl font-bold font-mono text-rose-700 dark:text-rose-300 mt-1 truncate">
                        {{ $fmt($isSelfOnly ? $calc['totals']['total_expense_distributed'] : $calc['totals']['total_expense']) }}
                    </div>
                </div>
                <div class="min-w-0 bg-emerald-50 dark:bg-emerald-900/20 rounded-xl border border-emerald-200 dark:border-emerald-800 p-3 sm:p-4">
                    <div class="text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400 font-semibold truncate">{{ $isSelfOnly ? 'Sisa Bersih Anda' : 'Total Sisa Bersih' }}</div>
                    <div class="text-sm sm:text-lg lg:text-xl font-bold font-mono text-emerald-800 dark:text-emerald-200 mt-1 truncate">{{ $fmt($calc['totals']['total_net']) }}</div>
                </div>
            </div>

            @php
                $periodExpenses = $calc['expenses_period'] ?? array_values(array_filter($calc['expenses'], fn ($e) => ($e['expense_group'] ?? 'period') === 'period'));
                $mgmtExpenses = $calc['expenses_management'] ?? array_values(array_filter($calc['expenses'], fn ($e) => ($e['expense_group'] ?? 'period') === 'management'));
            @endphp

            {{-- SECTION 1: PENDAPATAN (+) MEMBER DAN VOUCHER PER RESELLER --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wide">
                            1. Pendapatan (+) Member &amp; PPPoE dan Voucher
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Periode {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}
                            ({{ $calc['settings']['revenue_basis'] === 'gross' ? 'Omzet Kotor' : 'Net Setoran Setelah Komisi Reseller' }})
                        </p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="px-4 py-2.5 text-left w-12">No</th>
                                <th class="px-4 py-2.5 text-left">Nama Reseller</th>
                                <th class="px-4 py-2.5 text-right">Member &amp; PPPoE</th>
                                <th class="px-4 py-2.5 text-right">Voucher</th>
                                <th class="px-4 py-2.5 text-right">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @forelse ($calc['rows'] as $i => $row)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-700/20">
                                    <td class="px-4 py-2.5 text-slate-500">{{ $i + 1 }}</td>
                                    <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-100">{{ $row['reseller_name'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-slate-700 dark:text-slate-200">{{ $fmt($row['member_revenue']) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-slate-700 dark:text-slate-200">{{ $fmt($row['voucher_revenue']) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-semibold text-indigo-700 dark:text-indigo-300">{{ $fmt($row['total_revenue']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">
                                        Belum ada akun User dengan role Reseller yang dipilih. Atur peserta di tab Pengaturan Persentase &amp; Modul.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if (!$isSelfOnly)
                        <tfoot class="bg-slate-100/80 dark:bg-slate-900/70 border-t-2 border-slate-300 dark:border-slate-600 font-bold text-sm">
                            <tr>
                                <td class="px-4 py-3" colspan="2">TOTAL</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-900 dark:text-slate-100">{{ $fmt($calc['totals']['member_revenue']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-slate-900 dark:text-slate-100">{{ $fmt($calc['totals']['voucher_revenue']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-indigo-700 dark:text-indigo-300">{{ $fmt($calc['totals']['total_revenue']) }}</td>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            {{-- SECTION 2 & 3: PEMBAGIAN PERSEN % AND PENGELUARAN (-) --}}
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                {{-- SECTION 2: PEMBAGIAN PERSEN % --}}
                <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wide">
                            2. Pembagian Persen (%) Beban Pengeluaran
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ $calc['settings']['allocation_mode'] === 'custom_percent' ? 'Menggunakan persentase tetap yang dikonfigurasi di Pengaturan' : 'Pendapatan Reseller ÷ Total Pendapatan × 100%' }}
                        </p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                                <tr>
                                    <th class="px-4 py-2.5 text-left w-10">No</th>
                                    <th class="px-4 py-2.5 text-left">Nama</th>
                                    <th class="px-4 py-2.5 text-right">Pendapatan</th>
                                    <th class="px-4 py-2.5 text-right">Persen</th>
                                    <th class="px-4 py-2.5 text-right">Pengeluaran</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                @foreach ($calc['rows'] as $i => $row)
                                    <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-700/20">
                                        <td class="px-4 py-2.5 text-slate-500">{{ $i + 1 }}</td>
                                        <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-100">{{ $row['reseller_name'] }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono text-slate-700 dark:text-slate-200">{{ $fmt($row['total_revenue']) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono font-semibold text-amber-700 dark:text-amber-300">{{ $pct($row['share_percent']) }}</td>
                                        <td class="px-4 py-2.5 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($row['expense_share']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @if (!$isSelfOnly)
                            <tfoot class="bg-slate-100/80 dark:bg-slate-900/70 border-t-2 border-slate-300 dark:border-slate-600 font-bold text-sm">
                                <tr>
                                    <td class="px-4 py-3" colspan="2">TOTAL</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ $fmt($calc['totals']['total_revenue']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-amber-700 dark:text-amber-300">{{ $pct($calc['totals']['total_share_percent']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['total_expense_distributed']) }}</td>
                                </tr>
                            </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                {{-- SECTION 3: PENGELUARAN (-) PER PERIODE --}}
                <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm flex flex-col">
                    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wide">
                            3. Pengeluaran (-) Per Periode
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Beban bersama per periode: Pembayaran ISP, Manajemen (otomatis {{ $pct($calc['settings']['management_percent'] ?? 0) }} dari Omzet Kotor) &amp; Pembayaran Lainnya s/d {{ \Carbon\Carbon::parse($calc['expense_window_end'] ?? $endDate)->format('d M Y') }}
                        </p>
                    </div>
                    <div class="overflow-x-auto flex-1">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                                <tr>
                                    <th class="px-3 py-2.5 text-left w-10">No</th>
                                    <th class="px-3 py-2.5 text-left">Kategori</th>
                                    <th class="px-3 py-2.5 text-left">Tgl</th>
                                    <th class="px-3 py-2.5 text-right">Jumlah</th>
                                    <th class="px-3 py-2.5 text-left">Keterangan</th>
                                    @if ($this->isManager)
                                        <th class="print:hidden px-3 py-2.5 text-center w-10"></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                @forelse ($periodExpenses as $i => $exp)
                                    <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-700/20">
                                        <td class="px-3 py-2.5 text-slate-500">{{ $i + 1 }}</td>
                                        <td class="px-3 py-2.5 font-semibold text-slate-800 dark:text-slate-100">
                                            {{ $exp['category'] }}
                                            @if (($exp['expense_role'] ?? 'general') === 'management')
                                                <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300">Manajemen</span>
                                            @elseif (($exp['expense_role'] ?? 'general') === 'isp')
                                                <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">ISP</span>
                                            @endif
                                            @if ($exp['source_type'] === 'expense_table')
                                                <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">Pengeluaran</span>
                                            @elseif ($exp['source_type'] === 'percent_rule')
                                                <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300">%</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                            {{ $exp['expense_date'] ? \Carbon\Carbon::parse($exp['expense_date'])->format('d/m/Y') : '-' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($exp['amount']) }}</td>
                                        <td class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400">{{ $exp['notes'] ?: '-' }}</td>
                                        @if ($this->isManager)
                                            <td class="print:hidden px-3 py-2.5 text-center">
                                                @if (!empty($exp['editable']) && !empty($exp['id']))
                                                    <button type="button" wire:click="removeManualExpense({{ $exp['id'] }})"
                                                        class="text-rose-500 hover:text-rose-700" title="Hapus item">
                                                        <span class="material-symbols-outlined notranslate" style="font-size:17px">delete</span>
                                                    </button>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $this->isManager ? 6 : 5 }}" class="px-4 py-5 text-center text-xs text-slate-500 dark:text-slate-400">
                                            Belum ada item pengeluaran pada periode ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-slate-100/80 dark:bg-slate-900/70 border-t-2 border-slate-300 dark:border-slate-600 font-bold text-sm">
                                <tr>
                                    <td class="px-3 py-3" colspan="3">TOTAL PENGELUARAN PERIODE</td>
                                    <td class="px-3 py-3 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['total_expense_period'] ?? 0) }}</td>
                                    <td colspan="{{ $this->isManager ? 2 : 1 }}"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    @if ($this->isManager && in_array($calc['settings']['expense_source'], ['manual_only', 'manual_and_approved'], true))
                        <form wire:submit.prevent="addManualExpense" class="print:hidden p-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-medium text-slate-500 mb-1">Jenis Pos</label>
                                <select wire:model="expRole"
                                    class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                    <option value="isp">Pembayaran ISP</option>
                                    <option value="management">Manajemen</option>
                                    <option value="general">Pembayaran Lainnya</option>
                                </select>
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-medium text-slate-500 mb-1">Kategori / Pos</label>
                                <input type="text" wire:model="expCategory" placeholder="Misal: ISP CMD"
                                    class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-500 mb-1">Tanggal</label>
                                <input type="date" wire:model="expDate"
                                    class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-medium text-slate-500 mb-1">Jumlah (Rp)</label>
                                <input type="number" step="any" min="0" wire:model="expAmount" placeholder="12000000"
                                    class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit"
                                    class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold transition-colors">
                                    <span class="material-symbols-outlined notranslate" style="font-size:15px">add</span>
                                    Tambah
                                </button>
                            </div>
                            <div class="sm:col-span-12">
                                <input type="text" wire:model="expNotes" placeholder="Keterangan (opsional)"
                                    class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            @error('expCategory') <p class="sm:col-span-12 text-xs text-rose-600">{{ $message }}</p> @enderror
                            @error('expAmount') <p class="sm:col-span-12 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </div>
            </div>

            {{-- SECTION 3B: PENGELUARAN MANAJEMEN --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                @php
                    $mgRoleLabels = [
                        'payroll' => 'Gaji Karyawan',
                        'bps' => 'Bayar BPS',
                        'server' => 'Bayar Server',
                        'kas_bulanan' => 'Stor Kas Bulanan',
                        'management_other' => 'Lainnya',
                    ];
                @endphp
                <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wide">
                        3B. Pengeluaran Manajemen
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Beban manajemen internal (Gaji Karyawan, Bayar BPS, Bayar Server, Stor Kas Bulanan, Lainnya). Tetap dibebankan proporsional ke bagi hasil Reseller.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="px-3 py-2.5 text-left w-10">No</th>
                                <th class="px-3 py-2.5 text-left">Jenis Pos</th>
                                <th class="px-3 py-2.5 text-left">Tgl</th>
                                <th class="px-3 py-2.5 text-right">Jumlah</th>
                                <th class="px-3 py-2.5 text-left">Keterangan</th>
                                @if ($this->isManager)
                                    <th class="print:hidden px-3 py-2.5 text-center w-10"></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @forelse ($mgmtExpenses as $i => $exp)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-700/20">
                                    <td class="px-3 py-2.5 text-slate-500">{{ $i + 1 }}</td>
                                    <td class="px-3 py-2.5 font-semibold text-slate-800 dark:text-slate-100">
                                        {{ $exp['category'] }}
                                        <span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                                            {{ $mgRoleLabels[$exp['expense_role'] ?? 'management_other'] ?? 'Lainnya' }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                        {{ $exp['expense_date'] ? \Carbon\Carbon::parse($exp['expense_date'])->format('d/m/Y') : '-' }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($exp['amount']) }}</td>
                                    <td class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400">{{ $exp['notes'] ?: '-' }}</td>
                                    @if ($this->isManager)
                                        <td class="print:hidden px-3 py-2.5 text-center">
                                            @if (!empty($exp['editable']) && !empty($exp['id']))
                                                <button type="button" wire:click="removeManualExpense({{ $exp['id'] }})"
                                                    class="text-rose-500 hover:text-rose-700" title="Hapus item">
                                                    <span class="material-symbols-outlined notranslate" style="font-size:17px">delete</span>
                                                </button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $this->isManager ? 6 : 5 }}" class="px-4 py-5 text-center text-xs text-slate-500 dark:text-slate-400">
                                        Belum ada pengeluaran manajemen pada periode ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-slate-100/80 dark:bg-slate-900/70 border-t-2 border-slate-300 dark:border-slate-600 font-bold text-sm">
                            <tr>
                                <td class="px-3 py-3" colspan="3">TOTAL PENGELUARAN MANAJEMEN</td>
                                <td class="px-3 py-3 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['total_expense_management'] ?? 0) }}</td>
                                <td colspan="{{ $this->isManager ? 2 : 1 }}"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                @if ($this->isManager)
                    <form wire:submit.prevent="addManagementExpense" class="print:hidden p-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                        <div class="sm:col-span-3">
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Jenis Pos</label>
                            <select wire:model="mgPos"
                                class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                <option value="payroll">Gaji Karyawan</option>
                                <option value="bps">Bayar BPS</option>
                                <option value="server">Bayar Server</option>
                                <option value="kas_bulanan">Stor Kas Bulanan</option>
                                <option value="management_other">Lainnya</option>
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Kategori / Pos</label>
                            <input type="text" wire:model="mgCategory" placeholder="Misal: Gaji Teknisi Desember"
                                class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Tanggal</label>
                            <input type="date" wire:model="mgDate"
                                class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Jumlah (Rp)</label>
                            <input type="number" step="any" min="0" wire:model="mgAmount" placeholder="5000000"
                                class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold transition-colors">
                                <span class="material-symbols-outlined notranslate" style="font-size:15px">add</span>
                                Tambah
                            </button>
                        </div>
                        <div class="sm:col-span-12">
                            <input type="text" wire:model="mgNotes" placeholder="Keterangan (opsional)"
                                class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        @error('mgCategory') <p class="sm:col-span-12 text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('mgAmount') <p class="sm:col-span-12 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </form>
                @endif
            </div>

            {{-- SECTION 4: SUB TOTAL PENDAPATAN DAN PENGELUARAN --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl border-2 border-emerald-200 dark:border-emerald-800/70 overflow-hidden shadow-sm">
                <div class="px-4 py-3 border-b border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/70 dark:bg-emerald-900/20">
                    <h3 class="text-sm font-bold text-emerald-900 dark:text-emerald-100 uppercase tracking-wide">
                        4. Sub Total Pendapatan dan Pengeluaran (Sisa Bersih per Reseller)
                    </h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="px-4 py-2.5 text-left w-12">No</th>
                                <th class="px-4 py-2.5 text-left">Nama</th>
                                <th class="px-4 py-2.5 text-right">Pendapatan (+)</th>
                                <th class="px-4 py-2.5 text-right">Pengeluaran (-)</th>
                                <th class="px-4 py-2.5 text-right">Sisa Bersih</th>
                                <th class="px-4 py-2.5 text-left">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @foreach ($calc['rows'] as $i => $row)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-700/20">
                                    <td class="px-4 py-2.5 text-slate-500">{{ $i + 1 }}</td>
                                    <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-100">{{ $row['reseller_name'] }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-slate-700 dark:text-slate-200">{{ $fmt($row['total_revenue']) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($row['expense_share']) }}</td>
                                    <td class="px-4 py-2.5 text-right font-mono font-bold {{ $row['net_amount'] < 0 ? 'text-rose-600' : 'text-emerald-700 dark:text-emerald-300' }}">
                                        {{ $fmt($row['net_amount']) }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold {{ ($row['line_type'] ?? 'reseller') === 'office' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' }}">
                                            {{ $row['destination_label'] ?? 'MASUK KE INVESTOR' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        @if (!$isSelfOnly)
                        <tfoot class="bg-emerald-50 dark:bg-emerald-900/30 border-t-2 border-emerald-300 dark:border-emerald-700 font-bold text-sm">
                            @if (!empty($calc['settings']['include_office_row']))
                                <tr class="bg-white/70 dark:bg-slate-800/70 text-xs text-slate-600 dark:text-slate-300 border-b border-emerald-200 dark:border-emerald-800">
                                    <td class="px-4 py-2" colspan="2">SUBTOTAL INVESTOR / RESELLER</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ $fmt($calc['totals']['investor_revenue']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['investor_expense_share']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $fmt($calc['totals']['investor_net']) }}</td>
                                    <td class="px-4 py-2 text-xs">MASUK KE INVESTOR</td>
                                </tr>
                                <tr class="bg-white/70 dark:bg-slate-800/70 text-xs text-slate-600 dark:text-slate-300 border-b border-emerald-200 dark:border-emerald-800">
                                    <td class="px-4 py-2" colspan="2">SUBTOTAL {{ strtoupper($calc['settings']['office_label'] ?? 'KANTOR') }}</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ $fmt($calc['totals']['office_revenue']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['office_expense_share']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-indigo-700 dark:text-indigo-300">{{ $fmt($calc['totals']['office_net']) }}</td>
                                    <td class="px-4 py-2 text-xs">MASUK KE KANTOR</td>
                                </tr>
                            @endif
                            <tr>
                                <td class="px-4 py-3" colspan="2">TOTAL KESELURUHAN</td>
                                <td class="px-4 py-3 text-right font-mono">{{ $fmt($calc['totals']['total_revenue']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-rose-700 dark:text-rose-300">{{ $fmt($calc['totals']['total_expense_distributed']) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-base text-emerald-800 dark:text-emerald-200">{{ $fmt($calc['totals']['total_net']) }}</td>
                                <td class="px-4 py-3"></td>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>
            </div>

        {{-- ============ TAB 1B: KAS BULANAN & PENDAPATAN KANTOR ============ --}}
        @elseif ($activeTab === 'ledgers' && ($this->canViewMonthlyCash || $this->canViewOfficeLedger))
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                @if ($this->canViewMonthlyCash)
                    @php $mc = $this->monthlyCashSummary; @endphp
                    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm flex flex-col">
                        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase">DATA KAS BULANAN</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Setoran Kas Bulanan otomatis masuk saat periode dikunci</p>
                            </div>
                            <span class="font-mono text-sm font-bold text-emerald-700 dark:text-emerald-300">Saldo: {{ $fmt($mc['totals']['final_balance']) }}</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 border-b border-slate-200 dark:border-slate-700">
                                    <tr>
                                        <th class="px-3 py-2 text-left w-10">No</th>
                                        <th class="px-3 py-2 text-left">Keterangan</th>
                                        <th class="px-3 py-2 text-right">Pendapatan (+)</th>
                                        <th class="px-3 py-2 text-right">Pengeluaran (-)</th>
                                        <th class="px-3 py-2 text-right">Sisa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                    @forelse ($mc['monthly_rows'] as $i => $mr)
                                        <tr>
                                            <td class="px-3 py-2 text-slate-500">{{ $i + 1 }}</td>
                                            <td class="px-3 py-2 font-semibold">{{ $mr['period_label'] }}</td>
                                            <td class="px-3 py-2 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $fmt($mr['income']) }}</td>
                                            <td class="px-3 py-2 text-right font-mono text-rose-600 dark:text-rose-300">{{ $fmt($mr['expense']) }}</td>
                                            <td class="px-3 py-2 text-right font-mono font-bold">{{ $fmt($mr['net']) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="px-4 py-4 text-center text-xs text-slate-500">Belum ada mutasi Kas Bulanan.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot class="bg-slate-100 dark:bg-slate-900/70 font-bold border-t-2 border-slate-300 dark:border-slate-600 text-sm">
                                    <tr>
                                        <td class="px-3 py-2.5" colspan="2">TOTAL</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ $fmt($mc['totals']['total_income']) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-600">{{ $fmt($mc['totals']['total_expense']) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $fmt($mc['totals']['final_balance']) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        @if (!empty($mc['entries']))
                            <div class="px-4 py-2 bg-slate-50/50 dark:bg-slate-900/30 border-t border-slate-200 dark:border-slate-700 text-xs">
                                <div class="font-semibold text-slate-600 dark:text-slate-400 mb-1.5">Rincian Transaksi Kas Bulanan</div>
                                <div class="space-y-1 max-h-48 overflow-y-auto">
                                    @foreach ($mc['entries'] as $entry)
                                        <div class="flex items-center justify-between gap-2 py-1 border-b border-slate-100 dark:border-slate-800">
                                            <div class="min-w-0 truncate">
                                                <span class="text-slate-400">{{ $entry['entry_date'] ? \Carbon\Carbon::parse($entry['entry_date'])->format('d/m/y') : '-' }}</span>
                                                <span class="font-medium text-slate-700 dark:text-slate-200 ml-1">{{ $entry['description'] }}</span>
                                            </div>
                                            <div class="flex items-center gap-2 shrink-0">
                                                <span class="font-mono font-semibold {{ $entry['entry_type'] === 'income' ? 'text-emerald-600' : 'text-rose-600' }}">
                                                    {{ $entry['entry_type'] === 'income' ? '+' : '-' }}{{ $fmt($entry['entry_type'] === 'income' ? $entry['income'] : $entry['expense']) }}
                                                </span>
                                                @if ($this->isManager && !empty($entry['editable']))
                                                    <button type="button" wire:click="removeMonthlyCashEntry({{ $entry['id'] }})" class="text-rose-500 hover:text-rose-700">
                                                        <span class="material-symbols-outlined notranslate" style="font-size:15px">delete</span>
                                                    </button>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if ($this->isManager)
                            <form wire:submit.prevent="addMonthlyCashEntry" class="print:hidden mt-auto p-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Jenis</label>
                                    <select wire:model="mcEntryType" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                        <option value="expense">Pengeluaran (-)</option>
                                        <option value="income">Pendapatan (+)</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Tanggal</label>
                                    <input type="date" wire:model="mcEntryDate" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Bulan / Label</label>
                                    <input type="text" wire:model="mcPeriodLabel" placeholder="BULAN NOVEMBER" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Jumlah (Rp)</label>
                                    <input type="number" step="any" min="1" wire:model="mcAmount" placeholder="205000" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-9">
                                    <input type="text" wire:model="mcDescription" placeholder="Keterangan pemakaian/pemasukan kas bulanan" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold">
                                        <span class="material-symbols-outlined notranslate" style="font-size:15px">add</span>
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endif

                @if ($this->canViewOfficeLedger)
                    @php $of = $this->officeLedgerSummary; @endphp
                    <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm flex flex-col">
                        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100 uppercase">DATA PENDAPATAN KANTOR</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Sisa bersih baris Kantor otomatis masuk saat periode dikunci</p>
                            </div>
                            <span class="font-mono text-sm font-bold text-indigo-700 dark:text-indigo-300">Saldo: {{ $fmt($of['totals']['final_balance']) }}</span>
                        </div>

                        <div class="overflow-x-auto flex-1">
                            <table class="w-full text-sm">
                                <thead class="bg-slate-50 dark:bg-slate-900/60 text-xs uppercase text-slate-500 border-b border-slate-200 dark:border-slate-700">
                                    <tr>
                                        <th class="px-3 py-2 text-left w-10">No</th>
                                        <th class="px-3 py-2 text-left">Keterangan</th>
                                        <th class="px-3 py-2 text-right">Pendapatan (+)</th>
                                        <th class="px-3 py-2 text-right">Pengeluaran (-)</th>
                                        <th class="px-3 py-2 text-right">Sisa Saldo</th>
                                        @if ($this->isManager)<th class="print:hidden px-2 py-2 w-8"></th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                    @forelse ($of['entries'] as $i => $oe)
                                        <tr>
                                            <td class="px-3 py-2 text-slate-500">{{ $i + 1 }}</td>
                                            <td class="px-3 py-2">
                                                <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $oe['description'] }}</div>
                                                <div class="text-[11px] text-slate-400">{{ $oe['entry_date'] ? \Carbon\Carbon::parse($oe['entry_date'])->format('d/m/Y') : '-' }}</div>
                                            </td>
                                            <td class="px-3 py-2 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $oe['income'] > 0 ? $fmt($oe['income']) : '' }}</td>
                                            <td class="px-3 py-2 text-right font-mono text-rose-600 dark:text-rose-300">{{ $oe['expense'] > 0 ? $fmt($oe['expense']) : '' }}</td>
                                            <td class="px-3 py-2 text-right font-mono font-bold">{{ $fmt($oe['running_balance']) }}</td>
                                            @if ($this->isManager)
                                                <td class="print:hidden px-2 py-2 text-center">
                                                    @if (!empty($oe['editable']))
                                                        <button type="button" wire:click="removeOfficeLedgerEntry({{ $oe['id'] }})" class="text-rose-500 hover:text-rose-700">
                                                            <span class="material-symbols-outlined notranslate" style="font-size:15px">delete</span>
                                                        </button>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="{{ $this->isManager ? 6 : 5 }}" class="px-4 py-4 text-center text-xs text-slate-500">Belum ada transaksi Pendapatan Kantor.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot class="bg-slate-100 dark:bg-slate-900/70 font-bold border-t-2 border-slate-300 dark:border-slate-600 text-sm">
                                    <tr>
                                        <td class="px-3 py-2.5" colspan="2">TOTAL (Pendapatan - Pengeluaran)</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ $fmt($of['totals']['total_income']) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-rose-600">{{ $fmt($of['totals']['total_expense']) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono text-indigo-700 dark:text-indigo-300">{{ $fmt($of['totals']['final_balance']) }}</td>
                                        @if ($this->isManager)<td class="print:hidden"></td>@endif
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        @if ($this->isManager)
                            <form wire:submit.prevent="addOfficeLedgerEntry" class="print:hidden mt-auto p-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Jenis</label>
                                    <select wire:model="ofEntryType" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                        <option value="expense">Pengeluaran (-)</option>
                                        <option value="income">Pendapatan (+)</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Tanggal</label>
                                    <input type="date" wire:model="ofEntryDate" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Label Periode</label>
                                    <input type="text" wire:model="ofPeriodLabel" placeholder="NOVEMBER 2026" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-[11px] font-medium text-slate-500 mb-1">Jumlah (Rp)</label>
                                    <input type="number" step="any" min="1" wire:model="ofAmount" placeholder="500000" class="w-full px-2 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-9">
                                    <input type="text" wire:model="ofDescription" placeholder="Misal: BELI MATRIAL" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-lg bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <div class="sm:col-span-3">
                                    <button type="submit" class="w-full inline-flex items-center justify-center gap-1 px-2.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold">
                                        <span class="material-symbols-outlined notranslate" style="font-size:15px">add</span>
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endif
            </div>

        {{-- ============ TAB 2: ARSIP / HISTORY ============ --}}
        @elseif ($activeTab === 'history')
            <div class="grid grid-cols-1 {{ $this->viewedPeriod ? 'xl:grid-cols-12' : '' }} gap-4">
                <div class="{{ $this->viewedPeriod ? 'xl:col-span-5' : '' }} bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Riwayat Snapshot Terkunci</h3>
                    </div>
                    <div class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse ($this->savedPeriods as $item)
                            <div class="p-4 flex items-start justify-between gap-3 {{ $viewingPeriodId === $item->id ? 'bg-indigo-50/70 dark:bg-indigo-900/20' : 'hover:bg-slate-50 dark:hover:bg-slate-700/20' }}">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-sm text-slate-900 dark:text-slate-100 truncate">{{ $item->title }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">Terkunci</span>
                                    </div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        @php
                                            $historyNet = $isSelfOnly
                                                ? ($item->lines->firstWhere('reseller_id', $this->effectiveResellerId)?->net_amount ?? 0)
                                                : $item->total_net;
                                        @endphp
                                        {{ $item->start_date->format('d/m/Y') }} – {{ $item->end_date->format('d/m/Y') }} | {{ $isSelfOnly ? 'Sisa Bersih Anda' : 'Net' }}: <strong class="font-mono text-emerald-700 dark:text-emerald-300">{{ $fmt($historyNet) }}</strong>
                                    </p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">Kode: {{ $item->code }}</p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" wire:click="viewSavedPeriod({{ $item->id }})"
                                        class="px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300 text-xs font-semibold">
                                        Lihat
                                    </button>
                                    @if ($this->isManager)
                                        <button type="button" wire:click="deleteSavedPeriod({{ $item->id }})" wire:confirm="Hapus arsip periode ini?"
                                            class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-900/20">
                                            <span class="material-symbols-outlined notranslate" style="font-size:17px">delete</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                Belum ada arsip periode yang dikunci.
                            </div>
                        @endforelse
                    </div>
                </div>

                @if ($this->viewedPeriod)
                    @php $vp = $this->viewedPeriod; @endphp
                    <div class="xl:col-span-7 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden shadow-sm">
                        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ $vp->title }}</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ $vp->start_date->format('d M Y') }} – {{ $vp->end_date->format('d M Y') }} | Dikunci oleh {{ $vp->lockedBy?->name ?? '-' }}
                                </p>
                            </div>
                            <button type="button" wire:click="closeSavedPeriod" class="text-xs text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">Tutup</button>
                        </div>
                        <div class="p-4 space-y-4">
                            <div class="overflow-x-auto">
                                <table class="w-full text-xs sm:text-sm">
                                    <thead class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 uppercase text-[11px] border-b border-slate-200 dark:border-slate-700">
                                        <tr>
                                            <th class="px-3 py-2 text-left">Reseller</th>
                                            <th class="px-3 py-2 text-right">Member</th>
                                            <th class="px-3 py-2 text-right">Voucher</th>
                                            <th class="px-3 py-2 text-right">Total</th>
                                            <th class="px-3 py-2 text-right">Persen</th>
                                            <th class="px-3 py-2 text-right">Beban</th>
                                            <th class="px-3 py-2 text-right">Sisa</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                                        @foreach ($vp->lines as $line)
                                            <tr>
                                                <td class="px-3 py-2 font-semibold">{{ $line->reseller_name }}</td>
                                                <td class="px-3 py-2 text-right font-mono">{{ $fmt($line->member_revenue) }}</td>
                                                <td class="px-3 py-2 text-right font-mono">{{ $fmt($line->voucher_revenue) }}</td>
                                                <td class="px-3 py-2 text-right font-mono font-semibold">{{ $fmt($line->total_revenue) }}</td>
                                                <td class="px-3 py-2 text-right font-mono">{{ $pct($line->share_percent) }}</td>
                                                <td class="px-3 py-2 text-right font-mono text-rose-600">{{ $fmt($line->expense_share) }}</td>
                                                <td class="px-3 py-2 text-right font-mono font-bold text-emerald-700 dark:text-emerald-300">{{ $fmt($line->net_amount) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    @if (!$isSelfOnly)
                                    <tfoot class="bg-slate-100 dark:bg-slate-900/70 font-bold border-t border-slate-300 dark:border-slate-600">
                                        <tr>
                                            <td class="px-3 py-2">TOTAL</td>
                                            <td class="px-3 py-2 text-right font-mono">{{ $fmt($vp->total_member_revenue) }}</td>
                                            <td class="px-3 py-2 text-right font-mono">{{ $fmt($vp->total_voucher_revenue) }}</td>
                                            <td class="px-3 py-2 text-right font-mono">{{ $fmt($vp->total_revenue) }}</td>
                                            <td class="px-3 py-2 text-right font-mono">100,00%</td>
                                            <td class="px-3 py-2 text-right font-mono text-rose-600">{{ $fmt($vp->total_expense) }}</td>
                                            <td class="px-3 py-2 text-right font-mono text-emerald-700 dark:text-emerald-300">{{ $fmt($vp->total_net) }}</td>
                                        </tr>
                                    </tfoot>
                                    @endif
                                </table>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

        {{-- ============ TAB 3: SETTINGS ============ --}}
        @elseif ($activeTab === 'settings' && $this->isManager)
            <form wire:submit.prevent="saveConfiguration" class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-5 space-y-6 shadow-sm">
                <div class="flex items-center justify-between gap-4 pb-4 border-b border-slate-200 dark:border-slate-700">
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Pengaturan Sistem &amp; Persentase Bagi Hasil</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Sesuaikan saklar aktif/nonaktif modul, rentang cut-off, metode pembagian persentase, peserta reseller, dan sumber data.
                        </p>
                    </div>
                    <label class="inline-flex items-center gap-2.5 cursor-pointer px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700">
                        <input type="checkbox" wire:model="cfgEnabled" class="w-4 h-4 text-emerald-600 rounded">
                        <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">Aktifkan Modul</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Tgl Mulai Cut-off Default</label>
                        <input type="number" min="1" max="31" wire:model="cfgCutoffStartDay"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                        <p class="text-[11px] text-slate-400 mt-1">Default: 26 (tanggal 26 bulan lalu)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Tgl Akhir Cut-off Default</label>
                        <input type="number" min="1" max="31" wire:model="cfgCutoffEndDay"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                        <p class="text-[11px] text-slate-400 mt-1">Default: 25 (tanggal 25 bulan berjalan)</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Basis Nilai Pendapatan</label>
                        <select wire:model="cfgRevenueBasis"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                            <option value="net_setoran">Net Setoran (Setelah Komisi Reseller)</option>
                            <option value="gross">Omzet Kotor (Sebelum Komisi Reseller)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Persen Manajemen (%)</label>
                        <input type="number" step="0.01" min="0" max="100" wire:model="cfgManagementPercent"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                        <p class="text-[11px] text-slate-400 mt-1">Beban Manajemen otomatis dari Omzet Kotor (default 10%)</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Sistem Pembagian Persen (%)</label>
                        <select wire:model.live="cfgAllocationMode"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                            <option value="proportional">Proporsional Otomatis (Pendapatan ÷ Total)</option>
                            <option value="custom_percent">Persentase Tetap per Reseller (Setting Manual)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Sumber Data Pengeluaran</label>
                        <select wire:model="cfgExpenseSource"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                            <option value="manual_and_approved">Input Manual Modul + Menu Pengeluaran (Approved)</option>
                            <option value="manual_only">Hanya Input Manual di Modul Ini</option>
                            <option value="approved_only">Hanya Tarik dari Menu Pengeluaran (Approved)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Pembulatan Selisih Rp 1</label>
                        <select wire:model="cfgRoundingMode"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                            <option value="largest_remainder">Seimbangkan Otomatis (Total Pasti Cocok)</option>
                            <option value="standard_round">Pembulatan Biasa per Baris</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Toleransi Tutup Buku Pengeluaran (Hari)</label>
                        <input type="number" min="0" max="31" wire:model="cfgExpenseGraceDays"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                        <p class="text-[11px] text-slate-400 mt-1">Misal 5 hari: bayar ISP/Gaji tgl 27 setelah cut-off tgl 25 tetap masuk periode ini</p>
                    </div>
                    <div class="flex items-center pt-5">
                        <label class="inline-flex items-center gap-2.5 cursor-pointer">
                            <input type="checkbox" wire:model="cfgIncludePayrollExpenses" class="w-4 h-4 text-indigo-600 rounded">
                            <span class="text-xs sm:text-sm font-medium text-slate-800 dark:text-slate-200">Tarik Otomatis Gaji Karyawan (Payroll Paid)</span>
                        </label>
                    </div>
                    <div class="md:col-span-3">
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 uppercase mb-1">Akses &amp; Privasi Portal Reseller (Read-Only)</label>
                        <select wire:model="cfgResellerPortalVisibility"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-slate-50 dark:bg-slate-900 dark:text-slate-100">
                            <option value="self_only">Tampil di Portal Reseller — Khusus Data Reseller Sendiri (Privat)</option>
                            <option value="transparent">Tampil di Portal Reseller — Transparan Semua Peserta (Read-Only)</option>
                            <option value="hidden">Admin Saja (Tidak Tampil di Portal Reseller)</option>
                        </select>
                        <p class="text-[11px] text-slate-400 mt-1">
                            Mengatur apakah akun Reseller dapat melihat menu Bagi Hasil di Portal Reseller serta tingkat privasi datanya.
                        </p>
                        <div class="mt-3 flex flex-wrap gap-5">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs text-slate-700 dark:text-slate-300">
                                <input type="checkbox" wire:model="cfgShowMonthlyCashToReseller" class="w-4 h-4 text-emerald-600 rounded">
                                Tampilkan Data Kas Bulanan ke Portal Reseller (Read-Only)
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs text-slate-700 dark:text-slate-300">
                                <input type="checkbox" wire:model="cfgShowOfficeLedgerToReseller" class="w-4 h-4 text-emerald-600 rounded">
                                Tampilkan Data Pendapatan Kantor ke Portal Reseller (Read-Only)
                            </label>
                        </div>
                    </div>
                </div>

                {{-- Kantor / Pusat Row Settings --}}
                <div class="pt-4 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Entitas KANTOR / Pusat dalam Pembagian Beban</h4>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Aktifkan jika transaksi Pusat/Non-Reseller atau akun Staff/Admin tertentu ikut menanggung beban pengeluaran secara proporsional &amp; masuk ke Data Pendapatan Kantor.
                            </p>
                        </div>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model.live="cfgIncludeOfficeRow" class="w-4 h-4 text-indigo-600 rounded">
                            <span class="text-xs sm:text-sm font-semibold text-slate-800 dark:text-slate-200">Sertakan Baris Kantor</span>
                        </label>
                    </div>
                    @if ($cfgIncludeOfficeRow)
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 p-3 rounded-lg bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Nama Baris Kantor</label>
                                <input type="text" wire:model="cfgOfficeLabel" placeholder="KANTOR"
                                    class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-white dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            <div class="flex items-center pt-5">
                                <label class="inline-flex items-center gap-2 text-xs cursor-pointer text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" wire:model="cfgOfficeIncludeUnassigned" class="w-4 h-4 text-indigo-600 rounded">
                                    Masukkan Transaksi Langsung Pusat / Non-Reseller
                                </label>
                            </div>
                            @if ($cfgAllocationMode === 'custom_percent')
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Persentase Kantor (%)</label>
                                    <input type="number" step="0.01" min="0" max="100" wire:model="cfgCustomPercents.office"
                                        class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-white dark:bg-slate-900 dark:text-slate-100">
                                </div>
                            @endif
                            <div class="md:col-span-3">
                                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">Atau Pilih Akun User Khusus sebagai Sumber Kantor (Opsional)</label>
                                <div class="flex flex-wrap gap-3">
                                    @foreach ($this->eligibleOfficeUsers as $ou)
                                        <label class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 cursor-pointer">
                                            <input type="checkbox" value="{{ $ou->id }}" wire:model="cfgOfficeUserIds" class="rounded text-indigo-600">
                                            <span>{{ $ou->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Participants & Optional Custom Percentages --}}
                <div class="pt-4 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <div>
                        <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Peserta Akun User Reseller</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Kosongkan semua centang untuk mengikutsertakan <strong>seluruh Reseller aktif</strong> secara otomatis, atau pilih Reseller tertentu saja.
                        </p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach ($this->eligibleResellers as $reseller)
                            <div class="flex items-center justify-between gap-2 p-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40">
                                <label class="flex items-center gap-2.5 cursor-pointer min-w-0">
                                    <input type="checkbox" value="{{ $reseller->id }}" wire:model="cfgParticipantIds" class="w-4 h-4 text-indigo-600 rounded">
                                    <span class="text-sm font-medium text-slate-800 dark:text-slate-200 truncate">{{ $reseller->name }}</span>
                                </label>
                                @if ($cfgAllocationMode === 'custom_percent')
                                    <div class="flex items-center gap-1 shrink-0">
                                        <input type="number" step="0.01" min="0" max="100" wire:model="cfgCustomPercents.{{ $reseller->id }}"
                                            class="w-20 px-2 py-1 text-xs text-right border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 dark:text-slate-100">
                                        <span class="text-xs text-slate-500">%</span>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Optional Percentage Deduction Rules (Default Empty / Unused) --}}
                <div class="pt-4 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100">Aturan Potongan Persentase Tambahan (Opsional)</h4>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Secara default kosong (tidak dipakai). Tambahkan hanya jika suatu saat ingin memotong persentase tertentu dari Total Pendapatan sebagai pengeluaran.
                            </p>
                        </div>
                        <button type="button" wire:click="addDeductionRule"
                            class="inline-flex items-center gap-1 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 rounded-lg text-xs font-semibold">
                            <span class="material-symbols-outlined notranslate" style="font-size:15px">add</span>
                            Tambah Aturan %
                        </button>
                    </div>
                    @if (!empty($cfgDeductionRules))
                        <div class="space-y-2">
                            @foreach ($cfgDeductionRules as $idx => $rule)
                                <div class="grid grid-cols-12 gap-2 items-center p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40">
                                    <div class="col-span-5">
                                        <input type="text" wire:model="cfgDeductionRules.{{ $idx }}.name" placeholder="Nama potongan (misal: Kas / BHP)"
                                            class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 dark:text-slate-100">
                                    </div>
                                    <div class="col-span-3 flex items-center gap-1">
                                        <input type="number" step="0.01" min="0" max="100" wire:model="cfgDeductionRules.{{ $idx }}.percent"
                                            class="w-full px-2.5 py-1.5 text-xs text-right border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 dark:text-slate-100">
                                        <span class="text-xs text-slate-500">%</span>
                                    </div>
                                    <div class="col-span-3 flex items-center justify-center">
                                        <label class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                                            <input type="checkbox" wire:model="cfgDeductionRules.{{ $idx }}.active" class="rounded text-emerald-600">
                                            Aktif
                                        </label>
                                    </div>
                                    <div class="col-span-1 text-right">
                                        <button type="button" wire:click="removeDeductionRule({{ $idx }})" class="text-rose-500 hover:text-rose-700">
                                            <span class="material-symbols-outlined notranslate" style="font-size:17px">delete</span>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex justify-end pt-3 border-t border-slate-200 dark:border-slate-700">
                    <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold shadow-sm transition-colors">
                        <span class="material-symbols-outlined notranslate" style="font-size:18px">save</span>
                        Simpan Pengaturan Modul
                    </button>
                </div>
            </form>
        @endif
    @endif
</div>
