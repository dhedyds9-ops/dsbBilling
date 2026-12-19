<div>
    @section('page_title')
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-500/10 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                <span class="material-symbols-outlined notranslate" translate="no">confirmation_number</span>
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 dark:text-white leading-tight">Voucher</h1>
            </div>
        </div>
    @endsection

    

    <div class="space-y-4">
        @if(session('success'))
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 rounded-xl text-emerald-700 dark:text-emerald-400 text-sm font-medium">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">check_circle</span>
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="flex items-center gap-3 px-4 py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-xl text-red-700 dark:text-red-400 text-sm font-medium">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">error</span>
                {{ session('error') }}
            </div>
        @endif
        {{-- KPI CARDS --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            {{-- Total --}}
            <div wire:click="filterByStatus('')" class="relative overflow-x-auto rounded-xl border {{ $activeTab === 'all' && empty($filters['status']) ? 'border-indigo-500 ring-2 ring-indigo-500' : 'border-indigo-200 dark:border-indigo-800/60' }} shadow-md bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-indigo-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">confirmation_number</span>
                </div>
                <div class="p-4 pt-5">
                    <h3 class="text-xs font-bold text-indigo-500 uppercase tracking-widest mb-2">Total Voucher</h3>
                    <div class="text-3xl lg:text-4xl font-black text-indigo-700 dark:text-indigo-300 mb-3">{{ number_format($stats['total'] ?? 0) }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk melihat semua</div>
                </div>
            </div>

            {{-- Available --}}
            <div wire:click="filterByStatus('available')" class="relative overflow-x-auto rounded-xl border {{ $activeTab === 'active' && ($filters['status'] ?? '') === 'available' ? 'border-emerald-500 ring-2 ring-emerald-500' : 'border-emerald-200 dark:border-emerald-800/60' }} shadow-md bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-emerald-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">check_circle</span>
                </div>
                <div class="p-4 pt-5">
                    <h3 class="text-xs font-bold text-emerald-500 uppercase tracking-widest mb-2">Tersedia</h3>
                    <div class="text-3xl lg:text-4xl font-black text-emerald-700 dark:text-emerald-300 mb-3">{{ number_format($stats['available'] ?? 0) }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk memfilter</div>
                </div>
            </div>

            {{-- Online --}}
            <div wire:click="filterByStatus('online')" class="relative overflow-x-auto rounded-xl border {{ $activeTab === 'active' && ($filters['status'] ?? '') === 'online' ? 'border-blue-500 ring-2 ring-blue-500' : 'border-blue-200 dark:border-blue-800/60' }} shadow-md bg-gradient-to-br from-blue-50 to-white dark:from-blue-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-cyan-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-blue-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">wifi_tethering</span>
                </div>
                <div class="p-4 pt-5">
                    <div class="flex items-center gap-1.5 mb-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h3 class="text-xs font-bold text-blue-600 uppercase tracking-widest">Online</h3>
                    </div>
                    <div class="text-3xl lg:text-4xl font-black text-blue-700 dark:text-blue-300 mb-3">{{ number_format($stats['online'] ?? 0) }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk memfilter</div>
                </div>
            </div>

            {{-- Used --}}
            <div wire:click="filterByStatus('used')" class="relative overflow-x-auto rounded-xl border {{ $activeTab === 'active' && ($filters['status'] ?? '') === 'used' ? 'border-amber-500 ring-2 ring-amber-500' : 'border-amber-200 dark:border-amber-800/60' }} shadow-md bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-500 to-orange-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-amber-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">person_check</span>
                </div>
                <div class="p-4 pt-5">
                    <h3 class="text-xs font-bold text-amber-500 uppercase tracking-widest mb-2">Terpakai</h3>
                    <div class="text-3xl lg:text-4xl font-black text-amber-700 dark:text-amber-300 mb-3">{{ number_format($stats['used'] ?? 0) }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk memfilter</div>
                </div>
            </div>

            {{-- Expired --}}
            <div wire:click="filterByStatus('expired')" class="relative overflow-x-auto rounded-xl border {{ $activeTab === 'expired' ? 'border-red-500 ring-2 ring-red-500' : 'border-red-200 dark:border-red-800/60' }} shadow-md bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-rose-400 rounded-t-xl"></div>
                <div class="absolute top-3 right-3 opacity-10 text-red-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">hourglass_disabled</span>
                </div>
                <div class="p-4 pt-5">
                    <h3 class="text-xs font-bold text-red-500 uppercase tracking-widest mb-2">Kedaluwarsa</h3>
                    <div class="text-3xl lg:text-4xl font-black text-red-700 dark:text-red-300 mb-3">{{ number_format($stats['expired'] ?? 0) }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk buka arsip</div>
                </div>
            </div>
        </div>


        @if($activeTab === 'expired')
            <div class="p-3.5 rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-sm">
                <div class="flex items-center gap-2.5 text-red-700 dark:text-red-300">
                    <span class="material-symbols-outlined notranslate shrink-0" translate="no" style="font-size: 20px">info</span>
                    <span>Voucher kedaluwarsa dipisahkan di tab arsip ini agar <strong>tidak menumpuk</strong> di daftar aktif. Penghapusan dari UI menggunakan <strong>Soft Delete</strong> sehingga data di database & pembukuan keuangan tetap 100% aman.</span>
                </div>
                @if(($stats['expired'] ?? 0) > 0)
                    <button wire:click="clearExpiredFromUi" wire:confirm="Bersihkan semua voucher kedaluwarsa dari tampilan UI? Data fisik di database & laporan keuangan tetap tersimpan aman." type="button" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-red-600 hover:bg-red-700 text-white shadow-sm transition-colors">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">delete_sweep</span>
                        Bersihkan Expired dari UI
                    </button>
                @endif
            </div>
        @endif

        {{-- TOOLBAR --}}
        <div class="flex items-center justify-between gap-2.5 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-x-auto">
            <div class="flex items-center gap-2 flex-1 min-w-0">
                <div class="relative w-48 sm:w-56 shrink-0">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 18px">search</span>
                    </span>
                    <input type="search" name="voucher_table_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore
                           wire:model.live.debounce.300ms="search" placeholder="Cari kode / pelanggan..." class="w-full pl-9 pr-3 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all dark:bg-slate-900 dark:text-slate-100">
                </div>
                <select wire:model.live="filters.voucher_pool_id" class="w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100 shrink-0">
                    <option value="">Semua Tanggal Buat</option>
                    @foreach($voucherPools as $pool)
                        <option value="{{ $pool->id }}">vc-{{ $pool->created_at->format('d-m-Y-H:i:s') }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filters.status" class="w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100 shrink-0">
                    @if($activeTab === 'active')
                        <option value="">Semua Voucher Aktif</option>
                        <option value="available">Tersedia</option>
                        <option value="online">Online</option>
                        <option value="used">Terpakai (Offline)</option>
                    @elseif($activeTab === 'expired')
                        <option value="">Semua Kedaluwarsa</option>
                    @else
                        <option value="">Semua Status</option>
                        <option value="available">Tersedia</option>
                        <option value="online">Online</option>
                        <option value="used">Terpakai (Offline)</option>
                        <option value="expired">Kedaluwarsa</option>
                    @endif
                </select>
                <select wire:model.live="filters.reseller_id" class="w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100 shrink-0">
                    <option value="">Semua Owner/Reseller</option>
                    <option value="owner">Owner (Pusat)</option>
                    <option value="reseller">Semua Reseller</option>
                    @if(isset($resellers) && count($resellers) > 0)
                        <optgroup label="Pilih Reseller">
                            @foreach($resellers as $reseller)
                                <option value="{{ $reseller->id }}">Reseller: {{ $reseller->name }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                <select wire:model.live="perPage" class="w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100 shrink-0">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                </select>
                @if($search || $filters['status'] || $filters['voucher_pool_id'] || !empty($filters['reseller_id']))
                <button wire:click="resetFilters"
                        title="Reset Filter"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:bg-red-900/50 dark:hover:bg-red-800/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap shrink-0">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">filter_alt_off</span>
                    <span class="hidden sm:inline">Reset</span>
                </button>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                @if(count($selectedIds) > 0)
                    <button wire:click="bulkMarkAsExpired" wire:confirm="Tandai {{ count($selectedIds) }} voucher sebagai Expired?" class="inline-flex items-center justify-center px-3 py-2 bg-amber-50 dark:bg-amber-900/30 hover:bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 text-sm font-medium rounded-lg border border-amber-200 dark:border-amber-700 transition-colors whitespace-nowrap shrink-0" title="Tandai Expired ({{ count($selectedIds) }})">
                        <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size: 18px">timer_off</span>
                        <span class="hidden sm:inline">Tandai Expired ({{ count($selectedIds) }})</span>
                    </button>
                    <button wire:confirm="Yakin ingin menghapus {{ count($selectedIds) }} voucher?" wire:click="confirmBulkDelete" class="inline-flex items-center justify-center px-3.5 py-2 bg-rose-50 dark:bg-rose-900/30 hover:bg-rose-100 dark:bg-rose-900/50 text-rose-600 dark:text-rose-400 text-sm font-medium rounded-lg transition-colors whitespace-nowrap cursor-pointer shrink-0" title="Hapus ({{ count($selectedIds) }})">
                        <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size: 18px">delete</span>
                        <span class="hidden sm:inline">Hapus ({{ count($selectedIds) }})</span>
                    </button>
                    <button wire:click="printSelected" class="inline-flex items-center justify-center px-3.5 py-2 bg-slate-50 dark:bg-slate-900/50 hover:bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-sm font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors whitespace-nowrap shrink-0" title="Cetak ({{ count($selectedIds) }})">
                        <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size: 18px">print</span>
                        <span class="hidden sm:inline">Cetak ({{ count($selectedIds) }})</span>
                    </button>
                @endif
                <button wire:click="export" class="inline-flex items-center justify-center px-3.5 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0 cursor-pointer" title="Export Voucher">
                    <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size: 18px">download</span>
                    <span class="hidden sm:inline">Export</span>
                </button>
                <button wire:click="openImportModal" class="inline-flex items-center justify-center px-3.5 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0 cursor-pointer" title="Import Voucher">
                    <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size: 18px">upload</span>
                    <span class="hidden sm:inline">Import</span>
                </button>
                <button wire:click="$set('showGenerateModal', true)" class="inline-flex items-center justify-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0 cursor-pointer" title="Generate Voucher">
                    <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size: 18px">add</span>
                    <span>Generate</span>
                </button>
            </div>
        </div>


        {{-- DATA TABLE --}}
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/80">
                            <th class="px-4 py-3 text-left font-semibold">
                                <input type="checkbox" wire:model.live="selectAll" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:text-indigo-400 shadow-sm focus:ring-indigo-500 dark:bg-slate-900 dark:text-slate-100">
                            </th>
                            <th class="px-4 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
                            <th class="px-4 py-3 text-center font-semibold whitespace-nowrap">Status</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Id</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Username</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Password</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Nama Profil</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Harga Jual</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Nama Server</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Service</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Tanggal Dibuat</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Tanggal Aktif</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Tanggal Kadaluarsa</th>
                            <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Owner Data</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($vouchers as $voucher)
                            @php
                                $now = now();
                                $hasExpiredTime = $voucher->expires_at && $voucher->expires_at <= $now;
                                $isExpired = $voucher->status === 'expired' || $hasExpiredTime;
                                
                                $isCodeOnline = isset($onlineLookup[$voucher->code]) || ($voucher->hotspotUser && isset($onlineLookup[$voucher->hotspotUser->username]));
                                $isOnline = !$isExpired && $isCodeOnline;
                                
                                $isUsed = !$isExpired && !$isOnline && ($voucher->status === 'used' || !empty($voucher->activated_at));
                                $isAvailable = !$isExpired && !$isOnline && !$isUsed;
                                
                                $rowBg = 'hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors';
                                $textPrimary = 'text-slate-900 dark:text-slate-100 font-medium';
                                $textSecondary = 'text-slate-600 dark:text-slate-400';
                                $idColor = 'text-slate-700 dark:text-slate-300';
                                
                                if ($isExpired) {
                                    $rowBg = 'bg-rose-50/20 hover:bg-rose-100/40 dark:bg-rose-900/10 dark:hover:bg-rose-900/20 transition-colors';
                                    $textPrimary = 'text-rose-900 dark:text-rose-100 font-semibold';
                                    $textSecondary = 'text-rose-700 dark:text-rose-300';
                                    $idColor = 'text-rose-800 dark:text-rose-400';
                                }
                            @endphp
                            <tr class="{{ $rowBg }}">
                                <td class="px-4 py-3">
                                    <input type="checkbox" wire:model.live="selectedIds" value="{{ $voucher->id }}" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:text-indigo-400 shadow-sm focus:ring-indigo-500">
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1">
                                        <button wire:click="printSingle({{ $voucher->id }})" class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:hover:bg-emerald-900/50 text-emerald-600 dark:text-emerald-400 transition-colors" title="Cetak Voucher & Batch">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">print</span>
                                        </button>
                                        @if(!$isExpired)
                                            <button wire:click="markAsExpired({{ $voucher->id }})" wire:confirm="Tandai voucher ini sebagai Expired?" class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-amber-50 hover:bg-amber-100 dark:bg-amber-900/30 dark:hover:bg-amber-900/50 text-amber-600 dark:text-amber-400 transition-colors" title="Tandai Expired">
                                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">timer_off</span>
                                            </button>
                                        @endif
                                        <button wire:click="delete({{ $voucher->id }})" wire:confirm="Yakin ingin menghapus voucher ini?" class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer" title="Hapus">
                                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">delete</span>
                                        </button>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if($isExpired)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            Expired
                                        </span>
                                    @elseif($isOnline)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Online
                                        </span>
                                    @elseif($isUsed)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                            Terpakai
                                        </span>
                                    @elseif($isAvailable)
                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-slate-100 text-slate-700 dark:bg-slate-700/50 dark:text-slate-300">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                            Tersedia
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} font-mono text-xs">
                                    {{ $voucher->id }}
                                </td>
                                <td class="px-4 py-3 {{ $textPrimary }} font-mono text-base tracking-wider">
                                    {{ $voucher->login_method === 'username_password' ? ($voucher->hotspotUser?->username ?? $voucher->code) : $voucher->code }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} font-mono tracking-wider">
                                    {{ $voucher->login_method === 'username_password' ? ($voucher->hotspotUser?->cleartext_password ?? '***') : $voucher->code }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }}">
                                    {{ $voucher->serviceProfile?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} font-mono text-xs">
                                    Rp {{ number_format(($voucher->price > 0 ? $voucher->price : ($voucher->serviceProfile?->base_price ?? $voucher->serviceProfile?->price ?? 0)), 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs">
                                    {{ $voucher->nasDevice?->name ?? 'Semua Server' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs uppercase">
                                    {{ $voucher->type ?? 'HOTSPOT' }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono">
                                    @if($voucher->created_at)
                                        <button type="button" wire:click="printSingle({{ $voucher->id }})" class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 hover:underline transition-colors text-left font-medium" title="Cetak Batch ini">
                                            vc-{{ $voucher->created_at->format('d-m-Y-H:i:s') }}
                                        </button>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs font-mono whitespace-nowrap">
                                    {{ $voucher->activated_at ? $voucher->activated_at->format('d-m-Y H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 {{ $isExpired ? 'text-rose-700 dark:text-rose-300 font-semibold' : 'text-slate-800 dark:text-slate-200 font-medium' }} text-xs font-mono whitespace-nowrap">
                                    {{ $voucher->expires_at ? $voucher->expires_at->format('d-m-Y H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }}">
                                    {{ $voucher->reseller?->name ?? 'Pusat (HQ)' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="14" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">
                                    <div class="flex flex-col items-center justify-center">
                                        <span class="material-symbols-outlined notranslate mb-2 text-slate-300" translate="no" style="font-size:48px">confirmation_number</span>
                                        <p>Belum ada data Voucher</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($vouchers->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    </div>

<!-- Modal Generate Voucher -->
    <div x-data="{ show: @entangle('showGenerateModal') }" x-show="show" class="relative z-50" aria-labelledby="modal-title" role="dialog" aria-modal="true" style="display: none;">
        <div x-show="show" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm transition-opacity"></div>
        <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div x-show="show" x-transition.scale.origin.bottom sm.origin.center class="relative transform overflow-x-auto rounded-xl bg-white dark:bg-slate-800 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-2xl border border-slate-200 dark:border-slate-700">
                    <form wire:submit.prevent="generate">
                        <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 flex justify-between items-center">
                            <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100" id="modal-title">Generate Voucher</h3>
                            <button type="button" x-on:click="show = false" class="text-slate-400 hover:text-slate-500 dark:text-slate-400 dark:hover:text-slate-300">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 24px">close</span>
                            </button>
                        </div>
                        <div class="px-6 py-6 space-y-4">
                            <!-- Paket -->
                            <div>
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Paket Internet</label>
                                <select wire:model="service_profile_id" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                    <option value="">Pilih Paket</option>
                                    @foreach($serviceProfiles as $profile)
                                        <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                                    @endforeach
                                </select>
                                @error('service_profile_id') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Owner -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Owner / Reseller</label>
                                    <select wire:model="reseller_id" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                        <option value="">Pusat (HQ)</option>
                                        @foreach($resellers as $reseller)
                                            <option value="{{ $reseller->id }}">{{ $reseller->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <!-- Server -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Server / Router</label>
                                    <select wire:model="nas_device_id" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                        <option value="">Semua Server</option>
                                        @foreach($nasDevices as $nas)
                                            <option value="{{ $nas->id }}">{{ $nas->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <!-- Kombinasi Kode -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Kombinasi Kode</label>
                                    <select wire:model="code_combination" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                        <option value="uppercase_alphanumeric">Huruf Besar & Angka</option>
                                        <option value="uppercase">Hanya Huruf Besar</option>
                                        <option value="lowercase">Hanya Huruf Kecil</option>
                                        <option value="numbers">Hanya Angka</option>
                                        <option value="alphanumeric">Huruf Besar, Kecil & Angka</option>
                                    </select>
                                </div>
                                <!-- Metode Login -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Metode Login</label>
                                    <select wire:model="login_method" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                        <option value="voucher_code">Kode Voucher (Otomatis)</option>
                                        <option value="username_password">Username & Password</option>
                                    </select>
                                </div>
                                <!-- Jumlah -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Jumlah Voucher</label>
                                    <input type="number" wire:model="quantity" min="1" max="5000" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <!-- Panjang -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Panjang Karakter</label>
                                    <input type="number" wire:model="length" min="4" max="32" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                </div>
                                <!-- Prefix -->
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Awalan (Prefix)</label>
                                    <input type="text" wire:model="prefix" placeholder="VC-" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                </div>
                            </div>
                        </div>
                        <div class="bg-slate-50 dark:bg-slate-900/50 px-6 py-4 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2 rounded-b-xl">
                            <button type="button" x-on:click="show = false" class="px-4 py-2 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 rounded-lg hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 font-medium transition-colors">Batal</button>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium transition-colors flex items-center gap-1.5">
                                <span class="material-symbols-outlined notranslate text-sm" translate="no">magic_button</span> Generate
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- IMPORT MODAL --}}
    @if($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm transition-opacity">
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xl w-full max-w-md overflow-hidden transform transition-all">
                <div class="p-4 sm:p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-600 dark:text-indigo-400" translate="no" style="font-size:22px">upload_file</span>
                            Import Voucher Hotspot
                        </h3>
                        <button wire:click="closeImportModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">close</span>
                        </button>
                    </div>

                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Unggah file Excel (.xlsx, .csv) untuk impor data voucher secara massal.</p>
                    
                    {{-- Download Template Section --}}
                    <div class="p-3 mb-4 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 flex items-center justify-between gap-3">
                        <div class="text-xs text-indigo-900 dark:text-indigo-200">
                            <p class="font-semibold">Format kolom voucher</p>
                            <p class="text-slate-500 dark:text-slate-400 mt-0.5">Gunakan nama paket & pool, tidak butuh ID database.</p>
                        </div>
                        <button type="button" wire:click="downloadTemplate" class="inline-flex items-center px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0">
                            <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size:16px">download</span>
                            Template (.xlsx)
                        </button>
                    </div>

                    {{-- Panduan Kolom Ringkas --}}
                    <div class="mb-4 text-xs space-y-1 bg-slate-50 dark:bg-slate-900/50 p-3 rounded-lg border border-slate-200 dark:border-slate-700">
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Panduan Kolom Excel:</p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-emerald-600 dark:text-emerald-400">Wajib:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">kode_voucher</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">service_profile</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">voucher_pool</code></p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-slate-500">Opsional:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">router</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">reseller</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">validity_days</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">status</code></p>
                    </div>

                    <div class="mb-6">
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">Pilih File Excel</label>
                        <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv" class="w-full text-sm text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 dark:bg-indigo-900/30 file:text-indigo-700 hover:file:bg-indigo-100 dark:bg-indigo-900/50 dark:file:bg-indigo-900/30 dark:file:text-indigo-400 transition-all cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                        @error('importFile') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 mt-6">
                        <button wire:click="closeImportModal" class="px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 rounded-lg transition-colors">
                            Batal
                        </button>
                        <button wire:click="import" wire:loading.attr="disabled" class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm transition-colors">
                            <span wire:loading.remove wire:target="import" class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">upload</span>
                            <span wire:loading wire:target="import" class="material-symbols-outlined notranslate mr-1.5 animate-spin" translate="no" style="font-size:18px">sync</span>
                            <span wire:loading.remove wire:target="import">Proses Import</span>
                            <span wire:loading wire:target="import">Memproses...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('livewire:init', () => {
                Livewire.on('voucher-generated-sweetalert', (data) => {
            const count = data && data.count ? data.count : (data[0] ? data[0].count : 0);
            const ids = data && data.ids ? data.ids : (data[0] ? data[0].ids : '');
            const isDark = document.documentElement.classList.contains('dark');
            Swal.fire({
                title: 'Berhasil!',
                width: '25rem',
                background: isDark ? '#1e293b' : '#fff',
                color: isDark ? '#f8fafc' : '#0f172a',
                text: count + ' voucher berhasil dibuat. Apakah Anda ingin langsung mencetaknya?',
                icon: 'success',
                showCancelButton: true,
                confirmButtonText: '<span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size: 18px; vertical-align: text-bottom;">print</span> Cetak Sekarang',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#4f46e5',
            }).then((result) => {
                if (result.isConfirmed) {
                    Livewire.dispatch('open-print-window', [{ ids: ids }]);
                }
            });
        });

        Livewire.on('open-print-window', (data) => {
            console.log("Print Event Triggered", data);
            
            let ids = "";
            if (data && data.ids) ids = data.ids;
            else if (data && data[0] && data[0].ids) ids = data[0].ids;
            else if (data && data[0] && typeof data[0] === "string") ids = data[0];
            else if (typeof data === "string") ids = data;
            
            if (!ids) {
                console.error("Could not find ids in data:", data);
                ids = Array.isArray(data) ? data.join(",") : data;
            }
            
            const isDark = document.documentElement.classList.contains('dark');
            Swal.fire({
                title: 'Cetak Voucher',
                width: '25rem',
                background: isDark ? '#1e293b' : '#fff',
                color: isDark ? '#f8fafc' : '#0f172a',
                html: `
                    <form id="printVoucherForm" method="POST" action="{{ route('isp.vouchers.print') }}" target="_blank">
                        @csrf
                        <input type="hidden" name="ids_string" value="${ids}">
                        <div class="mb-4 text-left">
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1">Pilih Template</label>
                            <select name="template_id" class="w-full border-slate-300 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 rounded-lg focus:ring-indigo-500 focus:border-indigo-500 p-2 border outline-none dark:bg-slate-900 dark:text-slate-100">
                                <option value="">Gunakan Default Template</option>
                                @foreach(\App\Models\ISP\VoucherTemplate::where('is_active', true)->get() as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->name }} {{ $tpl->is_default ? '(Default)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="preview-container"></div>
                    </form>
                `,
                showCancelButton: true,
                confirmButtonText: '<span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size: 18px; vertical-align: text-bottom;">print</span> Cetak Sekarang',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#4f46e5',
                didOpen: () => {
                    const select = Swal.getPopup().querySelector('select[name="template_id"]');
                    select.addEventListener('change', (e) => {
                        const templateId = e.target.value;
                        if(templateId) {
                            fetch(`/isp/vouchers/preview-template/${templateId}`)
                                .then(res => res.json())
                                .then(htmlData => {
                                    document.getElementById('preview-container').innerHTML = htmlData.html;
                                });
                        } else {
                            document.getElementById('preview-container').innerHTML = '';
                        }
                    });
                },
                preConfirm: () => {
                    document.getElementById('printVoucherForm').submit();
                    return true;
                }
            });
        });
    });
</script>
@endpush
</div>
