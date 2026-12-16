<div class="space-y-4 pb-10 min-w-0 max-w-full overflow-x-hidden">

    <!-- Page Header -->
    @section('page_title')
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 w-full">
        <div>
            <h1 class="text-base sm:text-xl font-bold text-slate-900 dark:text-white">Dashboard Reseller</h1>
            <div class="flex items-center gap-1.5 mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                <span>Update Terakhir:</span>
                <span class="font-semibold text-slate-700 dark:text-slate-300">{{ now()->format('d/m/Y H:i') }}</span>
            </div>
        </div>
        <div class="flex items-center gap-1.5 w-full sm:w-auto">
            <a href="{{ route('reseller-portal.finance.expenses') }}" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[11px] sm:text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors shadow-xs whitespace-nowrap">
                <span class="material-symbols-outlined notranslate text-sm text-rose-500" translate="no">receipt_long</span>
                <span>Pengeluaran</span>
            </a>
            <a href="{{ route('reseller-portal.finance.topup') }}" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] sm:text-xs font-semibold transition-colors shadow-xs whitespace-nowrap">
                <span class="material-symbols-outlined notranslate text-sm" translate="no">add_card</span>
                <span>Top Up</span>
            </a>
        </div>
    </div>
    @endsection

    <!-- Tab Navigation -->
    <div class="flex items-center gap-1 bg-white dark:bg-slate-800 p-1 rounded-lg border border-slate-200 dark:border-slate-700 overflow-x-auto shadow-sm w-full sm:w-auto">
        <button wire:click="setTab('ringkasan')" type="button"
                class="flex-1 sm:flex-initial px-3 py-1.5 rounded-md text-xs font-semibold transition-colors whitespace-nowrap text-center
                       {{ $activeTab === 'ringkasan' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
            Ringkasan
        </button>
        <button wire:click="setTab('tagihan')" type="button"
                class="flex-1 sm:flex-initial px-3 py-1.5 rounded-md text-xs font-semibold transition-colors whitespace-nowrap text-center
                       {{ $activeTab === 'tagihan' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
            Tagihan
        </button>
        <button wire:click="setTab('aktivitas')" type="button"
                class="flex-1 sm:flex-initial px-3 py-1.5 rounded-md text-xs font-semibold transition-colors whitespace-nowrap text-center
                       {{ $activeTab === 'aktivitas' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' }}">
            Aktivitas
        </button>
    </div>

    <!-- Top Stat Cards (Compact 2-kolom Mobile, 6 Simetris) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-3">
        <!-- Pendapatan Pelanggan -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-indigo-500 to-blue-500"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider truncate">
                        Omset Pelanggan
                    </span>
                    <p class="text-sm sm:text-base font-extrabold text-indigo-700 dark:text-indigo-300 mt-0.5 truncate" title="Pendapatan pelanggan hari ini">
                        Rp {{ number_format($mixData['income_pelanggan_hari_ini'] ?? 0, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                        Hari ini · Bln: <b class="text-slate-700 dark:text-slate-200">{{ number_format($mixData['income_pelanggan_bulan_ini'] ?? 0, 0, ',', '.') }}</b>
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">supervised_user_circle</span>
                </div>
            </div>
        </div>

        <!-- Pendapatan Voucher -->
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider truncate">
                        Omset Voucher
                    </span>
                    <p class="text-sm sm:text-base font-extrabold text-emerald-600 dark:text-emerald-400 mt-0.5 truncate" title="Pendapatan voucher hari ini">
                        Rp {{ number_format($mixData['income_voucher_hari_ini'] ?? 0, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                        Hari ini · Bln: <b class="text-slate-700 dark:text-slate-200">{{ number_format($mixData['income_voucher_bulan_ini'] ?? 0, 0, ',', '.') }}</b>
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">confirmation_number</span>
                </div>
            </div>
        </div>

        <!-- Tagihan Tertunggak -->
        <a href="{{ route('reseller-portal.billing.invoices') }}" class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all block">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-amber-500 to-orange-500"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider truncate">
                        Tagihan
                    </span>
                    <p class="text-base sm:text-lg font-extrabold text-amber-600 dark:text-amber-400 mt-0.5 leading-tight">
                        {{ number_format($mixData['invoice_data_tagihan'] ?? 0, 0, ',', '.') }}
                        <span class="text-[10px] font-medium text-slate-400">unit</span>
                    </p>
                    <p class="text-[10px] text-amber-500 mt-0.5 font-semibold truncate">
                        Tempo: {{ number_format($mixData['jatuh_tempo'] ?? 0, 0, ',', '.') }}
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-amber-50 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">receipt_long</span>
                </div>
            </div>
        </a>

        <!-- Total Pelanggan -->
        <a href="{{ route('reseller-portal.customers.index') }}" class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all block">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-sky-500 to-cyan-500"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-sky-600 dark:text-sky-400 uppercase tracking-wider truncate">
                        Pelanggan
                    </span>
                    <p class="text-base sm:text-lg font-extrabold text-sky-600 dark:text-sky-400 mt-0.5 leading-tight">
                        {{ number_format($mixData['customer_total'] ?? 0, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate">
                        P:<b>{{ number_format($mixData['pppoe_user'] ?? 0) }}</b> · H:<b>{{ number_format($mixData['hotspot_user'] ?? 0) }}</b>
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-sky-50 dark:bg-sky-900/40 text-sky-600 dark:text-sky-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">lan</span>
                </div>
            </div>
        </a>

        <!-- Pelanggan Baru Bulan Ini -->
        <a href="{{ route('reseller-portal.customers.index') }}" class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all block">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-teal-500 to-cyan-400"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-teal-600 dark:text-teal-400 uppercase tracking-wider truncate">
                        Baru Bln Ini
                    </span>
                    <p class="text-base sm:text-lg font-extrabold text-teal-600 dark:text-teal-400 mt-0.5 leading-tight">
                        {{ number_format($mixData['new_customers_this_month'] ?? 0, 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate">
                        Pelanggan baru
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-teal-50 dark:bg-teal-900/40 text-teal-600 dark:text-teal-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">person_add</span>
                </div>
            </div>
        </a>

        <!-- Expired / Suspended -->
        <a href="{{ route('reseller-portal.customers.isolated') }}" class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-700 p-2.5 sm:p-3.5 relative overflow-hidden min-w-0 group hover:shadow-md transition-all block">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-rose-500 to-pink-500"></div>
            <div class="flex items-start justify-between gap-1.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-bold text-rose-600 dark:text-rose-400 uppercase tracking-wider truncate">
                        Exp / Isolir
                    </span>
                    <p class="text-base sm:text-lg font-extrabold text-rose-600 dark:text-rose-400 mt-0.5 leading-tight">
                        {{ number_format(($mixData['exp_voucher'] ?? 0) + ($mixData['exp_customer'] ?? 0), 0, ',', '.') }}
                    </p>
                    <p class="text-[10px] text-slate-500 mt-0.5 truncate">
                        Voucher exp: <b>{{ number_format($mixData['exp_voucher'] ?? 0) }}</b> · Pelanggan: <b>{{ number_format($mixData['exp_customer'] ?? 0) }}</b>
                    </p>
                </div>
                <div class="p-1.5 rounded-lg bg-rose-50 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 shrink-0">
                    <span class="material-symbols-outlined notranslate text-base sm:text-xl" translate="no">warning</span>
                </div>
            </div>
        </a>
    </div>

    <!-- Voucher Grid (Compact 3 Kolom di Mobile) -->
    <div class="grid grid-cols-3 gap-2 sm:gap-3">
        <div class="bg-white dark:bg-slate-800 rounded-xl p-2.5 sm:p-3.5 flex items-center gap-2 sm:gap-3 border border-slate-200/80 dark:border-slate-700 shadow-sm min-w-0 overflow-hidden">
            <div class="p-1.5 sm:p-2 bg-indigo-100 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 rounded-lg shrink-0 hidden sm:flex">
                <span class="material-symbols-outlined notranslate text-xl" translate="no">confirmation_number</span>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide truncate">Total Voucher</p>
                <p class="text-sm sm:text-lg font-extrabold text-slate-900 dark:text-white mt-0.5 leading-tight">
                    {{ number_format($mixData['total_voucher'] ?? 0, 0, ',', '.') }}
                </p>
            </div>
        </div>
        <div class="bg-white dark:bg-slate-800 rounded-xl p-2.5 sm:p-3.5 flex items-center gap-2 sm:gap-3 border border-slate-200/80 dark:border-slate-700 shadow-sm min-w-0 overflow-hidden">
            <div class="p-1.5 sm:p-2 bg-amber-100 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 rounded-lg shrink-0 hidden sm:flex">
                <span class="material-symbols-outlined notranslate text-xl" translate="no">print</span>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide truncate">Dibuat Hari Ini</p>
                <p class="text-sm sm:text-lg font-extrabold text-slate-900 dark:text-white mt-0.5 leading-tight">
                    {{ number_format($mixData['vc_created_today'] ?? 0, 0, ',', '.') }}
                </p>
            </div>
        </div>
        <div class="bg-white dark:bg-slate-800 rounded-xl p-2.5 sm:p-3.5 flex items-center gap-2 sm:gap-3 border border-slate-200/80 dark:border-slate-700 shadow-sm min-w-0 overflow-hidden">
            <div class="p-1.5 sm:p-2 bg-emerald-100 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 rounded-lg shrink-0 hidden sm:flex">
                <span class="material-symbols-outlined notranslate text-xl" translate="no">login</span>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wide truncate">Voucher Aktif</p>
                <p class="text-sm sm:text-lg font-extrabold text-emerald-600 dark:text-emerald-400 mt-0.5 leading-tight">
                    {{ number_format($mixData['vc_online'] ?? 0, 0, ',', '.') }}
                </p>
                <p class="text-[9px] text-slate-400 dark:text-slate-500 truncate">Sedang online</p>
            </div>
        </div>
    </div>

    <!-- Tab Content -->
    @if($activeTab === 'ringkasan')
    <!-- Ringkasan: Recent Incomes -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700">
            <div class="p-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800 dark:text-white">Pendapatan Terbaru</h2>
                <span class="text-[11px] px-2 py-1 rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 font-semibold">
                    Paid / Success
                </span>
            </div>
            <div class="max-h-[420px] overflow-y-auto">
                @if($recentIncomes && $recentIncomes->count() > 0)
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 dark:bg-slate-700/40 sticky top-0">
                            <tr>
                                <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Waktu</th>
                                <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Pelanggan</th>
                                <th class="text-right px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @foreach($recentIncomes as $p)
                                @php
                                    $isVoucher = in_array($p->id, $voucherPaymentIds ?? []);
                                    $svcFirst = $p->customer?->customerServices?->first();
                                    $svcType = strtoupper((string) (
                                        $svcFirst?->serviceProfile?->service_type
                                        ?? ($svcFirst?->pppoeUser ? 'PPPOE' : ($svcFirst?->hotspotUser ? 'HOTSPOT' : ($isVoucher ? 'VOUCHER' : 'INTERNET')))
                                    ));
                                @endphp
                                <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                    <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                        {{ $p->paid_at?->format('d M, H:i') ?? $p->created_at?->format('d M, H:i') }}
                                    </td>
                                    <td class="px-4 py-3 min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <p class="text-sm font-semibold text-slate-800 dark:text-white truncate">
                                                {{ $p->customer?->name ?? ($isVoucher ? 'Voucher Hotspot' : '-') }}
                                            </p>
                                            @if($isVoucher)
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300">Voucher</span>
                                            @else
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">Pelanggan</span>
                                            @endif
                                        </div>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                            #{{ $p->reference_number ?? ($p->customer?->display_id ?? '-') }} · {{ $svcType }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3 text-sm font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap text-right">
                                        Rp {{ number_format($p->amount ?? 0, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="p-10 text-center">
                        <span class="material-symbols-outlined notranslate text-5xl text-slate-300 dark:text-slate-600" translate="no">inbox</span>
                        <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-400">Belum ada pendapatan yang tercatat</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700">
            <div class="p-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800 dark:text-white">Aktivitas Terbaru</h2>
                <span class="text-[11px] px-2 py-1 rounded-full bg-primary-100 text-primary-700 dark:bg-primary-900/30 dark:text-primary-400 font-semibold">
                    Live Feed
                </span>
            </div>
            <div class="max-h-[420px] overflow-y-auto p-4 space-y-3">
                @if($activities && count($activities) > 0)
                    @foreach($activities as $act)
                        <div class="flex gap-3">
                            <div class="mt-0.5 w-8 h-8 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined notranslate text-base" translate="no">check_circle</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm text-slate-700 dark:text-slate-300 leading-relaxed">{!! $act['message'] !!}</p>
                                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">{{ $act['time'] }}</p>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="py-10 text-center">
                        <span class="material-symbols-outlined notranslate text-5xl text-slate-300 dark:text-slate-600" translate="no">hourglass_empty</span>
                        <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-400">Belum ada aktivitas pelanggan</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endif

    @if($activeTab === 'tagihan')
    <!-- Tagihan: Recent Unpaid Invoices -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700">
        <div class="p-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-800 dark:text-white">Tagihan Belum Dibayar</h2>
            <span class="text-[11px] px-2 py-1 rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400 font-semibold">
                {{ number_format($recentInvoices?->count() ?? 0, 0, ',', '.') }} Unit
            </span>
        </div>
        <div class="overflow-x-auto">
            @if($recentInvoices && $recentInvoices->count() > 0)
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-700/40">
                        <tr>
                            <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Invoice</th>
                            <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Pelanggan</th>
                            <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Periode</th>
                            <th class="text-left px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Jatuh Tempo</th>
                            <th class="text-right px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Total</th>
                            <th class="text-center px-4 py-2.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @foreach($recentInvoices as $inv)
                            @php
                                $isOverdue = $inv->due_date && $inv->due_date->isPast();
                            @endphp
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/30">
                                <td class="px-4 py-3 font-mono text-xs font-bold text-slate-700 dark:text-slate-200 whitespace-nowrap">
                                    {{ $inv->invoice_number ?? '-' }}
                                </td>
                                <td class="px-4 py-3 min-w-0">
                                    <p class="text-sm font-semibold text-slate-800 dark:text-white truncate">
                                        {{ $inv->customer?->name ?? '-' }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                        #{{ $inv->customer?->display_id ?? '-' }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                    {{ $inv->period_start?->format('M Y') ?? '-' }}
                                </td>
                                <td class="px-4 py-3 text-xs whitespace-nowrap">
                                    <span class="{{ $isOverdue ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-600 dark:text-slate-300' }}">
                                        {{ $inv->due_date?->format('d M Y') ?? '-' }}
                                    </span>
                                    @if($isOverdue)
                                        <p class="text-[10px] font-bold text-rose-500 mt-0.5">TERLAMBAT</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm font-bold text-slate-800 dark:text-white whitespace-nowrap text-right">
                                    Rp {{ number_format($inv->total_amount ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-center">
                                    <span class="inline-flex text-[11px] px-2 py-1 rounded-full font-bold
                                        {{ $isOverdue ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400' }}">
                                        {{ ucfirst($inv->status ?? 'unpaid') }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="p-12 text-center">
                    <span class="material-symbols-outlined notranslate text-5xl text-slate-300 dark:text-slate-600" translate="no">verified</span>
                    <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-400">Tidak ada tagihan tertunggak. Semua lunas!</p>
                </div>
            @endif
        </div>
    </div>
    @endif

    @if($activeTab === 'aktivitas')
    <!-- Aktivitas: Full activity feed -->
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-100 dark:border-slate-700">
        <div class="p-4 border-b border-slate-100 dark:border-slate-700">
            <h2 class="text-sm font-bold text-slate-800 dark:text-white">Feed Aktivitas Pelanggan</h2>
        </div>
        <div class="p-4 max-h-[600px] overflow-y-auto space-y-4">
            @if($activities && count($activities) > 0)
                @foreach($activities as $act)
                    <div class="flex gap-4 p-3 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors">
                        <div class="w-10 h-10 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined notranslate text-xl" translate="no">wifi</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-slate-800 dark:text-slate-200 leading-relaxed">{!! $act['message'] !!}</p>
                            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">{{ $act['time'] }}</p>
                        </div>
                    </div>
                @endforeach
            @else
                <div class="py-12 text-center">
                    <span class="material-symbols-outlined notranslate text-5xl text-slate-300 dark:text-slate-600" translate="no">history</span>
                    <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-400">Belum ada aktivitas yang tercatat</p>
                </div>
            @endif
        </div>
    </div>
    @endif

</div>
