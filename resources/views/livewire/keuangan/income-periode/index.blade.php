
<div class="min-w-0 max-w-full overflow-x-hidden">
    <div x-data="{ subtitle: 'Periode: {{ \Carbon\Carbon::parse($filters['start_date'] ?? now())->translatedFormat('d F Y') }} s/d {{ \Carbon\Carbon::parse($filters['end_date'] ?? now())->translatedFormat('d F Y') }}' }" x-effect="if(document.getElementById('dynamic-subtitle-periode')) document.getElementById('dynamic-subtitle-periode').innerHTML = subtitle"></div>
    <div class="mb-4">
        <h1 class="text-xl font-bold text-slate-800 dark:text-slate-100">Pemasukan Periode</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Periode : <span class="text-emerald-600 font-bold dark:text-emerald-500">{{ \Carbon\Carbon::parse($filters['start_date'] ?? now())->translatedFormat('d F Y') }} s/d {{ \Carbon\Carbon::parse($filters['end_date'] ?? now())->translatedFormat('d F Y') }}</span></p>
    </div>
    <div class="space-y-4">
        @if (session()->has('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                {{ session('success') }}
            </div>
        @endif
        @if (session()->has('error'))
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300">
                {{ session('error') }}
            </div>
        @endif

        {{-- KPI CARDS --}}
        <div class="grid grid-cols-1 {{ $this->isReseller ? 'md:grid-cols-3' : 'md:grid-cols-4' }} gap-2.5 sm:gap-4">
            <div class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-green-400 rounded-t-xl"></div>
                <div class="p-3.5 sm:p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-[11px] sm:text-xs font-bold text-emerald-600 dark:text-emerald-500 uppercase tracking-wider mb-1 truncate">{{ $this->isReseller ? 'SETORAN KE PUSAT (MODAL)' : 'NETT SETELAH RESELLER' }}</h3>
                        <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($summary['profit'] ?? 0, 0, ',', '.') }}</span>
                        <p class="text-[10px] text-slate-400 mt-0.5 truncate">{{ $this->isReseller ? 'Harga modal / setoran ke ISP dsBilling' : 'Bruto dikurangi komisi reseller' }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-full bg-emerald-100 dark:bg-emerald-900/40 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                        <span class="material-symbols-outlined notranslate" translate="no">check_circle</span>
                    </div>
                </div>
            </div>

            <div class="relative overflow-hidden min-w-0 rounded-xl border border-orange-200 dark:border-orange-800/60 shadow-sm bg-gradient-to-br from-orange-50 to-white dark:from-orange-950/50 dark:to-slate-800">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-orange-500 to-amber-400 rounded-t-xl"></div>
                <div class="p-3.5 sm:p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-[11px] sm:text-xs font-bold text-orange-600 dark:text-orange-500 uppercase tracking-wider mb-1 truncate">{{ $this->isReseller ? 'KOMISI / PENDAPATAN ANDA' : 'KOMISI RESELLER' }}</h3>
                        <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($summary['fee_seller'] ?? 0, 0, ',', '.') }}</span>
                        <p class="text-[10px] text-slate-400 mt-0.5 truncate">{{ $this->isReseller ? 'Margin keuntungan bersih reseller' : 'Margin harga jual - harga reseller' }}</p>
                    </div>
                    <div class="w-10 h-10 rounded-full bg-orange-100 dark:bg-orange-900/40 flex items-center justify-center text-orange-600 dark:text-orange-400 shrink-0">
                        <span class="material-symbols-outlined notranslate" translate="no">groups</span>
                    </div>
                </div>
            </div>

            <div class="relative overflow-hidden min-w-0 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm bg-gradient-to-br from-slate-50 to-white dark:from-slate-800 dark:to-slate-900">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-slate-500 to-gray-400 rounded-t-xl"></div>
                <div class="p-3.5 sm:p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-[11px] sm:text-xs font-bold text-slate-600 dark:text-slate-400 uppercase tracking-wider mb-1 truncate">TOTAL BRUTO TERBAYAR</h3>
                        <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($summary['total_ppn'] ?? 0, 0, ',', '.') }}</span>
                        <p class="text-[10px] text-slate-400 mt-0.5 truncate">Total pembayaran yang diterima</p>
                    </div>
                    <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-700/50 flex items-center justify-center text-slate-600 dark:text-slate-300 shrink-0">
                        <span class="material-symbols-outlined notranslate" translate="no">payments</span>
                    </div>
                </div>
            </div>

            @if(!$this->isReseller)
                <div class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800">
                    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-violet-400 rounded-t-xl"></div>
                    <div class="p-3.5 sm:p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-[11px] sm:text-xs font-bold text-indigo-600 dark:text-indigo-500 uppercase tracking-wider mb-1 truncate">KOMISI SALES</h3>
                            <span class="block text-lg sm:text-xl lg:text-2xl font-black text-slate-800 dark:text-slate-100 tracking-tight truncate">Rp {{ number_format($summary['fee_sales'] ?? 0, 0, ',', '.') }}</span>
                            <p class="text-[10px] text-slate-400 mt-0.5 truncate">Persen sales × harga jual paket</p>
                        </div>
                        <div class="w-10 h-10 rounded-full bg-indigo-100 dark:bg-indigo-900/40 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
                            <span class="material-symbols-outlined notranslate" translate="no">handshake</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- MAIN TABLE --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm">
            {{-- Toolbar --}}
            <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20 space-y-2.5 rounded-t-xl">
                {{-- Baris 1: Pencarian, Pilih Periode, & Aksi Export --}}
                <div class="flex flex-col sm:flex-row sm:flex-wrap lg:flex-nowrap sm:items-center gap-2.5">
                    {{-- Pencarian --}}
                    <div class="relative w-full sm:flex-1 sm:min-w-[200px]">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size: 18px">search</span>
                        </div>
                        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari invoice / nama pelanggan..." class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-900 dark:text-slate-100 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full pl-9 pr-3 py-2">
                    </div>

                    <div x-data="{ open: false }" @click.away="open = false" class="relative z-30 w-full sm:w-auto shrink-0">
                        <button @click="open = !open" type="button" class="w-full sm:w-auto px-4 py-2 bg-indigo-500 hover:bg-indigo-600 text-white rounded-lg text-sm font-medium transition-colors flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">calendar_month</span>
                            <span>Pilih Periode</span>
                        </button>
                        
                        <div x-show="open" x-transition style="display: none;" class="absolute top-full left-0 mt-2 w-72 max-w-[calc(100vw-2rem)] bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl p-4">
                            <div class="mb-3">
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Dari</label>
                                <input type="date" wire:model.defer="filters.start_date" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-sm rounded-lg focus:ring-indigo-500 focus:border-indigo-500 block px-3 py-2">
                            </div>
                            <div class="mb-4">
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Sampai</label>
                                <input type="date" wire:model.defer="filters.end_date" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-sm rounded-lg focus:ring-indigo-500 focus:border-indigo-500 block px-3 py-2">
                            </div>
                            <div class="space-y-2">
                                <button @click="open = false; $wire.$refresh()" type="button" class="w-full px-4 py-2 bg-indigo-500 hover:bg-indigo-600 text-white rounded-lg text-sm font-medium transition-colors cursor-pointer">
                                    Terapkan
                                </button>
                                <button @click="open = false; $wire.set('filters.start_date', ''); $wire.set('filters.end_date', '');" type="button" class="w-full px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg text-sm font-medium transition-colors cursor-pointer">
                                    Lihat Semua Data
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 sm:flex sm:items-center gap-2 w-full sm:w-auto shrink-0 sm:ml-auto">
                        <select wire:model.live="perPage" aria-label="Jumlah data per halaman" class="w-full sm:w-auto bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs sm:text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 pl-2.5 sm:pl-3 pr-7 sm:pr-8 py-2 cursor-pointer">
                            <option value="20">20 / hal</option>
                            <option value="50">50 / hal</option>
                            <option value="100">100 / hal</option>
                            <option value="999999">Semua</option>
                        </select>
                        <button wire:click="exportExcel" wire:loading.attr="disabled" type="button" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-emerald-50 text-emerald-600 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 dark:text-emerald-400 rounded-lg text-xs sm:text-sm font-medium hover:bg-emerald-100 dark:hover:bg-emerald-900/40 transition-colors whitespace-nowrap disabled:opacity-50 cursor-pointer">
                            <span wire:loading.remove wire:target="exportExcel" class="material-symbols-outlined notranslate text-[17px]" translate="no">table_view</span>
                            <svg wire:loading wire:target="exportExcel" class="animate-spin h-4 w-4 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span wire:loading.remove wire:target="exportExcel">Excel</span>
                            <span wire:loading wire:target="exportExcel">...</span>
                        </button>
                        <button wire:click="exportPdf" wire:loading.attr="disabled" type="button" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-rose-50 text-rose-600 dark:bg-rose-900/20 border border-rose-200 dark:border-rose-800 dark:text-rose-400 rounded-lg text-xs sm:text-sm font-medium hover:bg-rose-100 dark:hover:bg-rose-900/40 transition-colors whitespace-nowrap disabled:opacity-50 cursor-pointer">
                            <span wire:loading.remove wire:target="exportPdf" class="material-symbols-outlined notranslate text-[17px]" translate="no">picture_as_pdf</span>
                            <svg wire:loading wire:target="exportPdf" class="animate-spin h-4 w-4 text-rose-600 dark:text-rose-400" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span wire:loading.remove wire:target="exportPdf">PDF</span>
                            <span wire:loading wire:target="exportPdf">...</span>
                        </button>
                    </div>
                </div>

                {{-- Baris 2: Filter Kategori --}}
                @if(isset($this->filterConfig) && is_array($this->filterConfig) && count($this->filterConfig) > 0)
                    <div class="grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 pt-2.5 border-t border-slate-100 dark:border-slate-700/60">
                        @foreach($this->filterConfig as $f)
                            @if($f['type'] === 'select')
                                <select wire:model.live="filters.{{ $f['key'] }}" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 text-xs sm:text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full sm:w-auto pl-3 pr-8 py-2 cursor-pointer">
                                    <option value="all">{{ $f['label'] }}</option>
                                    @foreach($f['options'] as $val => $lbl)
                                        <option value="{{ $val }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Table --}}
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[11px] text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 uppercase border-b border-slate-200 dark:border-slate-700 font-semibold tracking-wider">
                        <tr>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Id</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Invoice</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">ID Pelanggan</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Nama</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Tipe Service</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Paket Langganan</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap text-right">Total Bruto</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap text-right">Komisi Reseller</th>
                            @if(!$this->isReseller)
                                <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap text-right">Komisi Sales</th>
                            @endif
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap text-right">{{ $this->isReseller ? 'Setor Pusat' : 'Nett (Stlh Reseller)' }}</th>
                            <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Tanggal Aktif</th>
                            @if(!$this->isReseller)
                                <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap">Owner Data</th>
                            @endif
                            @if($this->canDeleteIncome)
                                <th scope="col" class="px-2.5 py-2.5 whitespace-nowrap text-right">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse ($rows as $r)
                            <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700/30">
                                <td class="px-2.5 py-2 whitespace-nowrap text-slate-700 dark:text-slate-300">{{ $r['id'] ?? '-' }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap font-medium text-slate-900 dark:text-slate-100">{{ $r['invoice_number'] ?? '-' }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-slate-700 dark:text-slate-300">{{ $r['customer_id'] ?? '-' }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap font-medium text-slate-900 dark:text-slate-100">
                                    <div class="flex items-center gap-1">
                                        <span class="material-symbols-outlined notranslate text-slate-400" style="font-size:15px">account_circle</span>
                                        {{ $r['customer_name'] ?? '-' }}
                                    </div>
                                </td>
                                <td class="px-2.5 py-2 whitespace-nowrap">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold tracking-wide {{ str_contains(strtolower($r['service_type'] ?? ''), 'hotspot') ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400' : 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400' }}">
                                        {{ $r['service_type'] ?? '-' }}
                                    </span>
                                </td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-slate-700 dark:text-slate-300">{{ $r['package_name'] ?? '-' }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-right font-medium text-slate-700 dark:text-slate-300">Rp {{ number_format($r['harga_ppn'] ?? 0, 0, ',', '.') }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-right text-slate-700 dark:text-slate-300">Rp {{ number_format($r['fee_seller'] ?? 0, 0, ',', '.') }}</td>
                                @if(!$this->isReseller)
                                    <td class="px-2.5 py-2 whitespace-nowrap text-right text-slate-700 dark:text-slate-300">Rp {{ number_format($r['fee_sales'] ?? 0, 0, ',', '.') }}</td>
                                @endif
                                <td class="px-2.5 py-2 whitespace-nowrap text-right font-semibold text-emerald-700 dark:text-emerald-400">Rp {{ number_format($r['profit'] ?? 0, 0, ',', '.') }}</td>
                                <td class="px-2.5 py-2 whitespace-nowrap text-slate-700 dark:text-slate-300">{{ $r['paid_at'] ?? '-' }}</td>
                                @if(!$this->isReseller)
                                    <td class="px-2.5 py-2 whitespace-nowrap text-slate-700 dark:text-slate-300">{{ $r['reseller_name'] ?? '-' }}</td>
                                @endif
                                @if($this->canDeleteIncome)
                                    @php
                                        $rowType = $r['row_type'] ?? (str_starts_with((string) ($r['id'] ?? ''), 'VCR-') ? 'voucher' : 'invoice');
                                        $recordId = (int) ($r['record_id'] ?? $r['id'] ?? 0);
                                    @endphp
                                    <td class="px-2.5 py-2 whitespace-nowrap text-right">
                                        @if($this->canDeleteRow($rowType) && $recordId > 0)
                                            <button
                                                type="button"
                                                wire:click="deleteTransaction('{{ $rowType }}', {{ $recordId }})"
                                                wire:confirm="Yakin ingin menghapus data pemasukan {{ $r['invoice_number'] ?? '' }}? Untuk invoice lunas, pembayaran terkait juga akan dibatalkan & invoice dihapus."
                                                wire:loading.attr="disabled"
                                                class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-medium rounded border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 dark:border-rose-800/60 dark:bg-rose-900/30 dark:text-rose-300 dark:hover:bg-rose-900/50 transition-colors disabled:opacity-50"
                                                title="Hapus transaksi pemasukan ini"
                                            >
                                                <span class="material-symbols-outlined notranslate" style="font-size:14px">delete</span>
                                                <span>Hapus</span>
                                            </button>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ 10 + ($this->isReseller ? 0 : 1) + ($this->canDeleteIncome ? 1 : 0) }}" class="px-3 py-12 text-center text-slate-500 dark:text-slate-400">
                                    <svg class="mx-auto mb-2 w-10 h-10 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    Tidak ada data untuk periode ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination Placeholder --}}
            <div class="p-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/20 rounded-b-xl">
                @if(method_exists($rows, 'links'))
                    {{ $rows->links('livewire::tailwind') }}
                @endif
            </div>
        </div>
    </div>
</div>