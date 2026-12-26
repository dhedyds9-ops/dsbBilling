<div class="min-w-0 max-w-full overflow-x-hidden" x-data="{
    quickModalOpen: false,
    activeItem: {},
    openQuickModal(item) { this.activeItem = item; this.quickModalOpen = true; },
    closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; }
}">
    @section('page_title')
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-500/10 flex items-center justify-center text-blue-600 dark:text-blue-400">
                <span class="material-symbols-outlined notranslate" translate="no">receipt_long</span>
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 leading-tight">Data Tagihan</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Kelola semua tagihan pelanggan (Invoice)</p>
            </div>
        </div>
    @endsection

    <div class="space-y-4">
        @if(session()->has('success'))
            <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined notranslate text-base" translate="no">check_circle</span>
                    <span>{{ session('success') }}</span>
                </div>
                @if($lastPaidInvoiceId)
                    <a href="{{ $this->isReseller ? route('reseller-portal.billing.invoices.show', $lastPaidInvoiceId) : route('billing.invoices.show', $lastPaidInvoiceId) }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition">
                        <span class="material-symbols-outlined notranslate text-sm" translate="no">print</span>
                        <span>Lihat / Cetak {{ $lastPaidInvoiceNumber ?? 'Invoice' }}</span>
                    </a>
                @endif
            </div>
        @endif
        @if(session()->has('error'))
            <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-base" translate="no">error</span>
                <span>{{ session('error') }}</span>
            </div>
        @endif
        @if(session()->has('warning'))
            <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-700 dark:text-amber-300 text-sm flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-base" translate="no">warning</span>
                <span>{{ session('warning') }}</span>
            </div>
        @endif

        {{-- KPI CARDS --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 sm:gap-4">
            {{-- Outstanding / Belum Lunas --}}
            <div wire:click="$set('filters.status', 'unpaid')" class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-sm bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-500 to-orange-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-amber-500 group-hover:opacity-20 group-hover:scale-110 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[36px] sm:text-[56px]" translate="no">pending_actions</span>
                </div>
                <div class="p-3 sm:p-4 pt-4 sm:pt-5">
                    <h3 class="text-[10px] sm:text-xs font-bold text-amber-600 dark:text-amber-500 uppercase tracking-wider sm:tracking-widest mb-1 sm:mb-2 truncate">Belum Dibayar</h3>
                    <div class="flex items-baseline gap-2">
                        <span class="text-base sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($stats['outstanding'], 0, ',', '.') }}</span>
                    </div>
                    <p class="text-[10px] sm:text-xs text-slate-500 dark:text-slate-400 mt-1 truncate">{{ number_format($stats['pending']) }} Invoice</p>
                </div>
            </div>

            {{-- Overdue --}}
            <div wire:click="$set('filters.status', 'overdue')" class="relative overflow-hidden min-w-0 rounded-xl border border-red-200 dark:border-red-800/60 shadow-sm bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-rose-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-red-500 group-hover:opacity-20 group-hover:scale-110 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[36px] sm:text-[56px]" translate="no">warning</span>
                </div>
                <div class="p-3 sm:p-4 pt-4 sm:pt-5">
                    <h3 class="text-[10px] sm:text-xs font-bold text-red-600 dark:text-red-500 uppercase tracking-wider sm:tracking-widest mb-1 sm:mb-2 truncate">Jatuh Tempo</h3>
                    <div class="flex items-baseline gap-1.5 sm:gap-2 flex-wrap">
                        <span class="text-base sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight">{{ number_format($stats['overdue']) }}</span>
                        <span class="text-[11px] sm:text-sm font-medium text-slate-500 dark:text-slate-400">Invoice</span>
                    </div>
                </div>
            </div>

            {{-- Lunas --}}
            <div wire:click="$set('filters.status', 'paid')" class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-green-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-emerald-500 group-hover:opacity-20 group-hover:scale-110 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[36px] sm:text-[56px]" translate="no">check_circle</span>
                </div>
                <div class="p-3 sm:p-4 pt-4 sm:pt-5">
                    <h3 class="text-[10px] sm:text-xs font-bold text-emerald-600 dark:text-emerald-500 uppercase tracking-wider sm:tracking-widest mb-1 sm:mb-2 truncate">Terbayar Lunas</h3>
                    <div class="flex items-baseline gap-2">
                        <span class="text-base sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}</span>
                    </div>
                    <p class="text-[10px] sm:text-xs text-slate-500 dark:text-slate-400 mt-1 truncate">{{ number_format($stats['paid']) }} Invoice</p>
                </div>
            </div>

            {{-- Total Tagihan --}}
            <div wire:click="$set('filters.status', '')" class="relative overflow-hidden min-w-0 rounded-xl border border-blue-200 dark:border-blue-800/60 shadow-sm bg-gradient-to-br from-blue-50 to-white dark:from-blue-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-cyan-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-blue-500 group-hover:opacity-20 group-hover:scale-110 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[36px] sm:text-[56px]" translate="no">account_balance_wallet</span>
                </div>
                <div class="p-3 sm:p-4 pt-4 sm:pt-5">
                    <h3 class="text-[10px] sm:text-xs font-bold text-blue-600 dark:text-blue-500 uppercase tracking-wider sm:tracking-widest mb-1 sm:mb-2 truncate">Total Tagihan</h3>
                    <div class="flex items-baseline gap-2">
                        <span class="text-base sm:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}</span>
                    </div>
                    <p class="text-[10px] sm:text-xs text-slate-500 dark:text-slate-400 mt-1 truncate">{{ number_format($stats['total']) }} Keseluruhan</p>
                </div>
            </div>
        </div>

        {{-- TOOLBAR --}}
        <div class="flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="flex-1 w-full relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 20px">search</span>
                </span>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari No. Invoice atau Pelanggan..." class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all dark:bg-slate-900 dark:text-slate-100">
            </div>
            <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2">
                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                    <select wire:model.live="filters.status" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                        <option value="">Semua Status</option>
                        <option value="unpaid">Belum Dibayar</option>
                        <option value="paid">Lunas</option>
                        <option value="overdue">Jatuh Tempo</option>
                    </select>
                    @if(!$this->isReseller && (auth()->user()->hasAnyRole(['administrator', 'superadmin', 'manager']) || !auth()->user()->hasRole('reseller')))
                    <select wire:model.live="filters.reseller_id" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100">
                        <option value="">Semua Reseller</option>
                        @foreach($resellers as $res)
                            <option value="{{ $res->id }}">{{ $res->name }}</option>
                        @endforeach
                    </select>
                    @endif
                    <select wire:model.live="perPage" aria-label="Jumlah data per halaman" class="w-full sm:w-auto bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block pl-3 pr-8 py-2 dark:bg-slate-900 dark:text-slate-100 cursor-pointer">
                        <option value="20">20 / hal</option>
                        <option value="50">50 / hal</option>
                        <option value="100">100 / hal</option>
                        <option value="999999">Semua</option>
                    </select>
                </div>
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <button wire:click="export" wire:loading.attr="disabled" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-lg text-sm font-medium hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 transition-colors whitespace-nowrap disabled:opacity-50" title="Export Excel">
                        <span wire:loading.remove wire:target="export" class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">download</span>
                        <svg wire:loading wire:target="export" class="animate-spin -ml-1 mr-2 h-4 w-4 text-slate-700 dark:text-slate-300" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span wire:loading.remove wire:target="export" class="hidden sm:inline">Export</span>
                        <span wire:loading wire:target="export" class="hidden sm:inline">Mengunduh...</span>
                    </button>
                    @if(!$this->isReseller)
                    <a href="{{ route('billing.invoices.create') }}" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-medium transition-colors whitespace-nowrap" title="Buat Manual">
                        <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">add</span>
                        <span class="hidden sm:inline">Buat Manual</span>
                    </a>
                    @endif
                </div>
            </div>
        </div>

        {{-- BULK ACTIONS BAR --}}
        @if(count($selected) > 0)
        <div class="flex items-center justify-between p-4 bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-800 rounded-xl mb-4 mt-2 transition-all">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center w-8 h-8 rounded-full bg-indigo-200 dark:bg-indigo-800 text-indigo-700 dark:text-indigo-300 font-bold">
                    {{ count($selected) }}
                </span>
                <span class="text-sm font-medium text-indigo-900 dark:text-indigo-200">Invoice terpilih</span>
            </div>
            <div class="flex items-center gap-2">
                <button wire:click="bulkPaymentModal" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-sm font-medium transition-colors shadow-sm" title="Bayar Semua">
                    <span class="material-symbols-outlined sm:mr-1.5" style="font-size:18px">payments</span>
                    <span class="hidden sm:inline">Bayar Semua</span>
                </button>
                <button wire:click="bulkDelete" wire:confirm="Yakin ingin menghapus {{ count($selected) }} invoice? Hanya invoice yang belum dibayar yang akan dihapus secara permanen." class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors shadow-sm" title="Hapus ({{ count($selected) }})">
                    <span class="material-symbols-outlined sm:mr-1.5" style="font-size:18px">delete</span>
                    <span class="hidden sm:inline">Hapus ({{ count($selected) }})</span>
                </button>
            </div>
        </div>
        @endif

        {{-- DATA TABLE --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/80">
                        <th class="px-4 py-3 w-10 text-center">
                            <input type="checkbox" wire:model.live="selectAll" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer bg-white dark:bg-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        </th>
                        <th class="w-[95px] px-2 py-3 font-semibold whitespace-nowrap text-center">Aksi</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">No. Invoice</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">ID Pelanggan</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Nama Pelanggan</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Layanan / Paket</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Periode</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Tgl Terbit</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Jatuh Tempo</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Status</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Total Tagihan</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Terbayar</th>
                        <th class="px-4 py-3 font-semibold whitespace-nowrap text-right">Sisa Tagihan</th>
                        @if(!$this->isReseller)
                        <th class="px-4 py-3 font-semibold whitespace-nowrap">Reseller / Mitra</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse($invoices as $invoice)
                        @php
                            $planName = $invoice->customerService?->serviceProfile?->name
                                ?? $invoice->customer?->customerServices?->first()?->serviceProfile?->name
                                ?? $invoice->items?->first()?->description
                                ?? '-';
                            $sisaTagihan = max(0, (float)($invoice->total_amount ?? 0) - (float)($invoice->paid_amount ?? 0));
                            $cleanPhone = $invoice->customer?->phone ? preg_replace('/[^0-9]/', '', $invoice->customer->phone) : null;
                            if ($cleanPhone && str_starts_with($cleanPhone, '0')) {
                                $cleanPhone = '62' . substr($cleanPhone, 1);
                            }
                        @endphp
                        <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-800/50 transition-colors">
                            <td class="px-4 py-3 whitespace-nowrap text-center">
                                <input type="checkbox" wire:model.live="selected" value="{{ $invoice->id }}" 
                                       class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer bg-white dark:bg-slate-900 dark:border-slate-600">
                            </td>
                            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $invoice->id }},
                                            code: '{{ $invoice->invoice_number }}',
                                            title: '{{ addslashes($invoice->customer?->name ?? 'Pelanggan') }}',
                                            subtitle: '{{ addslashes($planName) }} • Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}',
                                            status: '{{ $invoice->status }}',
                                            status_label: '{{ $invoice->status === 'paid' ? 'Lunas' : ($invoice->status === 'overdue' ? 'Jatuh Tempo' : ($invoice->status === 'partial' ? 'Parsial' : 'Belum Lunas')) }}',
                                            status_badge_class: '{{ $invoice->status === 'paid' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : ($invoice->status === 'overdue' ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300') }}',
                                            detail_url: '{{ $this->isReseller ? route('reseller-portal.billing.invoices.show', $invoice->id) : route('billing.invoices.show', $invoice->id) }}',
                                            print_url: '{{ $this->isReseller ? route('reseller-portal.billing.invoices.show', $invoice->id) : route('billing.invoices.show', $invoice->id) }}',
                                            wa_url: '{{ $waUrl ?? '' }}',
                                            can_pay: {{ in_array($invoice->status, ['unpaid', 'partial', 'overdue', 'pending']) ? 'true' : 'false' }},
                                            can_delete: {{ auth()->user()->can('delete', $invoice) ? 'true' : 'false' }}
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                <a href="{{ $this->isReseller ? route('reseller-portal.billing.invoices.show', $invoice->id) : route('billing.invoices.show', $invoice->id) }}" class="text-blue-600 dark:text-blue-400 hover:underline">
                                    {{ $invoice->invoice_number }}
                                </a>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono font-medium bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200">
                                    {{ $invoice->customer?->code ?? '-' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                <div class="font-medium text-slate-900 dark:text-slate-100">{{ $invoice->customer?->name ?? '-' }}</div>
                                @if($invoice->customer?->phone)
                                    <div class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $invoice->customer->phone }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                                <div class="font-medium text-slate-800 dark:text-slate-200 text-xs sm:text-sm">{{ $planName }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300">
                                    {{ $invoice->issue_date ? $invoice->issue_date->translatedFormat('M Y') : '-' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap text-xs">
                                {{ $invoice->issue_date?->format('d M Y') ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap text-xs">
                                {{ $invoice->due_date?->format('d M Y') ?? '-' }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($invoice->status === 'paid')
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-400"><span class="material-symbols-outlined notranslate" style="font-size:14px" translate="no">check_circle</span> Lunas</span>
                                @elseif($invoice->status === 'unpaid' || $invoice->status === 'pending')
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-400"><span class="material-symbols-outlined notranslate" style="font-size:14px" translate="no">schedule</span> Belum Lunas</span>
                                @elseif($invoice->status === 'overdue')
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-400"><span class="material-symbols-outlined notranslate" style="font-size:14px" translate="no">warning</span> Jatuh Tempo</span>
                                @elseif($invoice->status === 'partial')
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-400"><span class="material-symbols-outlined notranslate" style="font-size:14px" translate="no">pie_chart</span> Parsial</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs font-medium bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400">{{ ucfirst($invoice->status) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-medium text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-medium whitespace-nowrap {{ $sisaTagihan > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-400' }}">
                                Rp {{ number_format($sisaTagihan, 0, ',', '.') }}
                            </td>
                            @if(!$this->isReseller)
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400 whitespace-nowrap">
                                @php
                                    $resellerName = $invoice->reseller?->name ?? ($invoice->customer?->reseller?->name ?? null);
                                @endphp
                                @if($resellerName)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                                        <span class="material-symbols-outlined notranslate text-[12px]">store</span> {{ $resellerName }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                                        Direct / ISP
                                    </span>
                                @endif
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $this->isReseller ? 13 : 14 }}" class="px-4 py-12 text-center text-slate-500 dark:text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <span class="material-symbols-outlined notranslate mb-2 text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:48px">receipt_long</span>
                                    <p class="text-lg font-medium text-slate-900 dark:text-slate-100 mt-2">Tidak Ada Data</p>
                                    <p class="text-sm mt-1">Belum ada tagihan yang ditemukan.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($invoices->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                    {{ $invoices->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- PAYMENT MODAL --}}
    @if($showPaymentModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto overflow-x-hidden bg-slate-900/50 backdrop-blur-sm">
            <div class="relative w-full max-w-md p-4">
                <form wire:submit.prevent="submitPayment" class="relative bg-white dark:bg-slate-800 rounded-xl shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100">Proses Pembayaran Cepat</h3>
                        <button type="button" wire:click="closePaymentModal" wire:loading.attr="disabled" wire:target="submitPayment" class="text-slate-400 hover:text-slate-500 dark:text-slate-400 dark:hover:text-slate-300 disabled:opacity-40 cursor-pointer">
                            <span class="material-symbols-outlined notranslate" translate="no">close</span>
                        </button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div class="bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-400 p-3 rounded-lg text-sm border border-blue-100 dark:border-blue-800">
                            Sisa tagihan yang harus dibayar: <strong>Rp {{ number_format($paymentInvoiceTotal, 0, ',', '.') }}</strong>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Jumlah Bayar (Rp)</label>
                            <input type="number" wire:model="paymentAmount" min="1" step="any" class="w-full rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 focus:border-blue-500 focus:ring-blue-500 dark:bg-slate-900 dark:text-slate-100">
                            @error('paymentAmount') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Metode Pembayaran</label>
                            <select wire:model="paymentMethod" class="w-full rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 dark:bg-slate-700 text-slate-900 dark:text-slate-100 focus:border-blue-500 focus:ring-blue-500 dark:bg-slate-900 dark:text-slate-100">
                                <option value="cash">Tunai / Cash</option>
                                <option value="bank_transfer">Transfer Bank</option>
                            </select>
                            @error('paymentMethod') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 flex justify-end gap-2">
                        <button type="button" wire:click="closePaymentModal" wire:loading.attr="disabled" wire:target="submitPayment" class="px-4 py-2 border border-slate-300 dark:border-slate-600 rounded-lg text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-700 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-600 transition-colors disabled:opacity-50 cursor-pointer">Batal</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="submitPayment" class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-sm font-medium transition-colors disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer">
                            <svg wire:loading wire:target="submitPayment" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span wire:loading.remove wire:target="submitPayment">Simpan Pembayaran</span>
                            <span wire:loading wire:target="submitPayment">Memproses...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- QUICK ACTION MODAL --}}
    <x-quick-action-modal>
        <div class="space-y-3">
            <template x-if="activeItem.can_pay">
                <button type="button" @click="$wire.openPaymentModal(activeItem.id); closeQuickModal();" class="w-full flex items-center justify-center gap-2 py-2.5 px-4 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition shadow-sm cursor-pointer">
                    <span class="material-symbols-outlined notranslate text-base" translate="no">payments</span>
                    <span>💵 Tandai Lunas / Bayar</span>
                </button>
            </template>
            <template x-if="activeItem.wa_url">
                <a :href="activeItem.wa_url" target="_blank" rel="noopener noreferrer" class="w-full flex items-center justify-center gap-2 py-2.5 px-4 text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 border border-emerald-200 dark:border-emerald-800 rounded-lg transition cursor-pointer">
                    <svg class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                    </svg>
                    <span>💬 Kirim Tagihan WhatsApp</span>
                </a>
            </template>
        </div>

        <x-slot:utility>
            <a :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1">
                <span>👁️ Detail</span>
            </a>
            <a :href="activeItem.detail_url" class="text-slate-600 dark:text-slate-300 hover:underline font-medium inline-flex items-center gap-1">
                <span>🖨️ Cetak PDF</span>
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <template x-if="activeItem.can_delete">
                <button type="button" 
                        @click="if(confirm('Yakin ingin menghapus invoice ' + activeItem.code + '?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                        class="text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                    <span>🗑️ Hapus</span>
                </button>
            </template>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>