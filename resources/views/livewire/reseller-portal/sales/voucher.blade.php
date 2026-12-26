<div x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }" class="min-w-0 max-w-full overflow-x-hidden">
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

    

    <div class="space-y-3 sm:space-y-4 min-w-0 max-w-full overflow-x-hidden">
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
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3.5">
            {{-- Total --}}
            <div wire:click="$set('filters.status', '')" class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-indigo-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">confirmation_number</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-indigo-500 uppercase tracking-wider mb-1 truncate">Total Voucher</h3>
                    <div class="text-lg sm:text-2xl font-black text-indigo-700 dark:text-indigo-300 leading-tight">{{ number_format($stats['total'] ?? 0) }}</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Ketuk untuk filter</div>
                </div>
            </div>

            {{-- Available --}}
            <div wire:click="$set('filters.status', 'available')" class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-emerald-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">check_circle</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-emerald-500 uppercase tracking-wider mb-1 truncate">Tersedia</h3>
                    <div class="text-lg sm:text-2xl font-black text-emerald-700 dark:text-emerald-300 leading-tight">{{ number_format($stats['available'] ?? 0) }}</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Ketuk untuk filter</div>
                </div>
            </div>

            {{-- Used --}}
            <div wire:click="$set('filters.status', 'used')" class="relative overflow-hidden min-w-0 rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-sm bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-500 to-orange-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-amber-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">person_check</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-amber-500 uppercase tracking-wider mb-1 truncate">Terpakai</h3>
                    <div class="text-lg sm:text-2xl font-black text-amber-700 dark:text-amber-300 leading-tight">{{ number_format($stats['used'] ?? 0) }}</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Ketuk untuk filter</div>
                </div>
            </div>

            {{-- Expired --}}
            <div wire:click="$set('filters.status', 'expired')" class="relative overflow-hidden min-w-0 rounded-xl border border-red-200 dark:border-red-800/60 shadow-sm bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
                <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-rose-400 rounded-t-xl"></div>
                <div class="absolute top-2 right-2 opacity-10 text-red-400 group-hover:opacity-20 transition-all pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">hourglass_disabled</span>
                </div>
                <div class="p-2.5 sm:p-3.5 pt-3">
                    <h3 class="text-[10px] sm:text-xs font-bold text-red-500 uppercase tracking-wider mb-1 truncate">Kedaluwarsa</h3>
                    <div class="text-lg sm:text-2xl font-black text-red-700 dark:text-red-300 leading-tight">{{ number_format($stats['expired'] ?? 0) }}</div>
                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Ketuk untuk filter</div>
                </div>
            </div>
        </div>

        {{-- TOOLBAR --}}
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 bg-white dark:bg-slate-800 p-2.5 sm:p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
            <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 sm:gap-2 w-full lg:w-auto shrink-0">
                @if(count($selectedIds) > 0)
                    <button wire:confirm="Yakin ingin menghapus {{ count($selectedIds) }} voucher?" wire:click="confirmBulkDelete" class="inline-flex items-center justify-center px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 text-red-600 dark:text-red-400 text-xs sm:text-sm font-medium rounded-lg transition-colors whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size: 16px">delete</span>
                        Hapus ({{ count($selectedIds) }})
                    </button>
                    <button wire:click="printSelected" class="inline-flex items-center justify-center px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 hover:bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-xs sm:text-sm font-medium rounded-lg border border-slate-200 dark:border-slate-700 transition-colors whitespace-nowrap">
                        <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size: 16px">print</span>
                        Cetak ({{ count($selectedIds) }})
                    </button>
                @endif
                <button wire:click="export" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors whitespace-nowrap" title="Export Voucher">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">download</span>
                    <span>Export</span>
                </button>
                <button wire:click="openImportModal" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors whitespace-nowrap" title="Import Voucher">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">upload</span>
                    <span>Import</span>
                </button>
                <button wire:click="$set('showGenerateModal', true)" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">add</span>
                    <span>Generate</span>
                </button>
                <a href="{{ route('reseller-portal.voucher-requests.index') }}" class="inline-flex items-center justify-center gap-1 px-2.5 py-1.5 sm:px-3.5 sm:py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 16px">local_printshop</span>
                    <span>Minta Cetak</span>
                </a>
            </div>
            
            <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 w-full lg:w-auto flex-1 lg:justify-end">
                <div class="relative w-full sm:w-60">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 18px">search</span>
                    </span>
                    <input type="search" name="reseller_sales_voucher_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore wire:model.live.debounce.300ms="search" placeholder="Cari kode voucher..." class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition-all">
                </div>
                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                    <select wire:model.live="filters.voucher_pool_id" class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="">Semua Batch</option>
                        @foreach($voucherPools as $pool)
                            <option value="{{ $pool->id }}">vc-{{ $pool->created_at->format('d-m-Y-H:i:s') }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="filters.status" class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="">Semua Status</option>
                        <option value="available">Tersedia</option>
                        <option value="used">Sudah Dipakai</option>
                        <option value="expired">Kedaluwarsa</option>
                    </select>
                    <select wire:model.live="perPage" aria-label="Jumlah data per halaman" class="col-span-2 sm:col-auto w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                        <option value="20">20 / hal</option>
                        <option value="50">50 / hal</option>
                        <option value="100">100 / hal</option>
                        <option value="999999">Semua</option>
                    </select>
                </div>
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
                            <th class="w-[95px] px-2 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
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
                            <th class="px-4 py-3 text-center font-semibold whitespace-nowrap">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse($vouchers as $voucher)
                            @php
                                // Status lifecycle-aware: voucher yang sudah melewati jatuh tempo selalu dianggap kedaluwarsa.
                                $hasExpiredTime = $voucher->expires_at && $voucher->expires_at <= now();
                                $isExpired = $voucher->status === 'expired' || $hasExpiredTime;
                                $isUsed = !$isExpired && ($voucher->status === 'used' || !empty($voucher->activated_at));
                                $isAvailable = !$isExpired && !$isUsed;
                                
                                $rowBg = 'hover:bg-slate-50 dark:bg-slate-800/50 transition-colors';
                                $textPrimary = 'text-slate-900 dark:text-slate-100 font-medium';
                                $textSecondary = 'text-slate-600 dark:text-slate-400';
                                $idColor = 'text-slate-700 dark:text-slate-300';
                                
                                if ($isUsed) {
                                    $rowBg = 'bg-amber-50/30 dark:bg-amber-900/10 hover:bg-amber-100 dark:bg-amber-900/50/50 dark:hover:bg-amber-900/20 transition-colors';
                                    $textPrimary = 'text-amber-900 dark:text-amber-100 font-semibold';
                                    $textSecondary = 'text-amber-700 dark:text-amber-300';
                                    $idColor = 'text-amber-800 dark:text-amber-200';
                                } elseif ($isExpired) {
                                    $rowBg = 'bg-red-50/40 dark:bg-red-900/10 hover:bg-red-100 dark:bg-red-900/50/60 dark:hover:bg-red-900/20 transition-colors grayscale-[20%]';
                                    $textPrimary = 'text-red-900 dark:text-red-100 font-semibold';
                                    $textSecondary = 'text-red-700 dark:text-red-300';
                                    $idColor = 'text-red-800 dark:text-red-200';
                                } elseif ($isAvailable) {
                                    $rowBg = 'bg-emerald-50/30 dark:bg-emerald-900/10 hover:bg-emerald-100 dark:bg-emerald-900/50/50 dark:hover:bg-emerald-900/20 transition-colors';
                                    $textPrimary = 'text-emerald-900 dark:text-emerald-100 font-semibold';
                                    $textSecondary = 'text-emerald-700 dark:text-emerald-300';
                                    $idColor = 'text-emerald-800 dark:text-emerald-200';
                                }

                                $vcUsername = $voucher->login_method === 'username_password' ? ($voucher->hotspotUser?->username ?? $voucher->code) : $voucher->code;
                                $vcStatusBadge = $isAvailable
                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                    : ($isUsed ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300');
                                $vcStatusDot = $isAvailable ? 'bg-emerald-500' : ($isUsed ? 'bg-amber-500' : 'bg-rose-500');
                                $vcStatusLabel = $isAvailable ? 'Tersedia' : ($isUsed ? 'Terpakai' : 'Expired');

                                $quickPayload = [
                                    'id' => $voucher->id,
                                    'code' => '#' . $voucher->id,
                                    'title' => $vcUsername,
                                    'subtitle' => ($voucher->serviceProfile?->name ?? 'Voucher') . ' • Rp ' . number_format($voucher->serviceProfile?->price ?? 0, 0, ',', '.'),
                                    'status_badge_class' => $vcStatusBadge,
                                    'status_dot_class' => $vcStatusDot,
                                    'status_label' => $vcStatusLabel,
                                    'profile' => $voucher->serviceProfile?->name ?? '-',
                                    'price' => 'Rp ' . number_format($voucher->serviceProfile?->price ?? 0, 0, ',', '.'),
                                    'server' => $voucher->nasDevice?->name ?? 'Semua Server',
                                    'service' => strtoupper((string) ($voucher->type ?? 'HOTSPOT')),
                                    'created_at' => $voucher->created_at ? 'vc-' . $voucher->created_at->format('d-m-Y-H:i:s') : '-',
                                    'activated_at' => $voucher->activated_at ? $voucher->activated_at->format('d-m-Y H:i:s') : '-',
                                    'expires_at' => $voucher->expires_at ? $voucher->expires_at->format('d-m-Y H:i:s') : '-',
                                    'owner' => $voucher->reseller?->name ?? 'Pusat (HQ)',
                                ];
                            @endphp
                            <tr class="{{ $rowBg }}">
                                <td class="px-4 py-3">
                                    <input type="checkbox" wire:model.live="selectedIds" value="{{ $voucher->id }}" class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 dark:text-indigo-400 shadow-sm focus:ring-indigo-500">
                                </td>
                                <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                    <button type="button"
                                            @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                            class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                        ⚡ Kelola
                                    </button>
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
                                    Rp {{ number_format($voucher->serviceProfile?->price ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs">
                                    {{ $voucher->nasDevice?->name ?? 'Semua Server' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs uppercase">
                                    {{ $voucher->type ?? 'HOTSPOT' }}
                                </td>
                                <td class="px-4 py-3 text-xs font-mono">
                                    @if($voucher->created_at)
                                        <button type="button" wire:click="printBatch({{ $voucher->id }})" class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 hover:underline transition-colors text-left font-medium" title="Cetak Batch ini">
                                            vc-{{ $voucher->created_at->format('d-m-Y-H:i:s') }}
                                        </button>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs font-mono whitespace-nowrap">
                                    {{ $voucher->activated_at ? $voucher->activated_at->format('d-m-Y H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }} text-xs font-mono font-medium whitespace-nowrap">
                                    {{ $voucher->expires_at ? $voucher->expires_at->format('d-m-Y H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 {{ $textSecondary }}">
                                    {{ $voucher->reseller?->name ?? 'Pusat (HQ)' }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if($isAvailable)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-green-500 text-white shadow-sm">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white dark:bg-slate-800"></span>
                                            Tersedia
                                        </span>
                                    @elseif($isUsed)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-amber-500 text-white shadow-sm">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-200"></span>
                                            Terpakai
                                        </span>
                                    @elseif($isExpired)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-red-500 text-white shadow-sm">
                                            <span class="w-1.5 h-1.5 rounded-full bg-red-200"></span>
                                            Expired
                                        </span>
                                    @endif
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
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex justify-center sm:justify-start overflow-x-auto">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    </div>

<!-- Modal Generate Voucher -->
    <div x-data="{ show: @entangle('showGenerateModal') }" x-show="show" class="relative z-50" aria-labelledby="modal-title" role="dialog" aria-modal="true" style="display: none;">
        <div x-show="show" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm transition-opacity"></div>
        <div class="fixed inset-0 z-10 w-screen overflow-y-auto p-2 sm:p-4">
            <div class="flex min-h-full items-center justify-center">
                <div x-show="show" x-transition.scale.origin.bottom sm:origin-center class="relative w-full max-w-2xl max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col overflow-hidden rounded-xl bg-white dark:bg-slate-800 text-left shadow-xl transition-all border border-slate-200 dark:border-slate-700">
                    <form wire:submit.prevent="generate" class="min-h-0 flex-1 flex flex-col">
                        <div class="px-4 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 flex justify-between items-center gap-3 shrink-0">
                            <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100" id="modal-title">Generate Voucher</h3>
                            <button type="button" x-on:click="show = false" class="text-slate-400 hover:text-slate-500 dark:text-slate-400 dark:hover:text-slate-300">
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size: 24px">close</span>
                            </button>
                        </div>
                        <div class="px-4 sm:px-6 py-5 sm:py-6 space-y-4 min-h-0 flex-1 overflow-y-auto">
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
                        <div class="bg-slate-50 dark:bg-slate-900/50 px-4 sm:px-6 py-4 border-t border-slate-200 dark:border-slate-700 grid grid-cols-2 gap-2 rounded-b-xl shrink-0">
                            <button type="button" x-on:click="show = false" class="min-h-11 px-3 py-2 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 rounded-lg hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 font-medium transition-colors">Batal</button>
                            <button type="submit" class="min-h-11 px-3 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium transition-colors flex items-center justify-center gap-1.5">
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
        <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/50 backdrop-blur-sm transition-opacity">
            <div class="my-auto bg-white dark:bg-slate-800 rounded-2xl shadow-xl w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] min-h-0 flex flex-col overflow-hidden transform transition-all border border-slate-200 dark:border-slate-700">
                <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 shrink-0">
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2 min-w-0">
                        <span class="material-symbols-outlined notranslate text-indigo-600 dark:text-indigo-400 shrink-0" translate="no" style="font-size:22px">upload_file</span>
                        <span class="truncate">Import Voucher Hotspot</span>
                    </h3>
                    <button wire:click="closeImportModal" class="shrink-0 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">close</span>
                    </button>
                </div>

                <div class="p-4 sm:p-5 min-h-0 flex-1 overflow-y-auto">
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mb-4">Unggah file Excel (.xlsx, .csv) untuk impor data voucher ke akun reseller Anda.</p>
                    
                    {{-- Download Template Section --}}
                    <div class="p-3 mb-4 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
                        <div class="text-xs text-indigo-900 dark:text-indigo-200 min-w-0">
                            <p class="font-semibold">Format kolom voucher</p>
                            <p class="text-slate-500 dark:text-slate-400 mt-0.5">Gunakan nama paket & pool resmi.</p>
                        </div>
                        <button type="button" wire:click="downloadTemplate" class="w-full sm:w-auto inline-flex items-center justify-center px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0">
                            <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size:16px">download</span>
                            Template (.xlsx)
                        </button>
                    </div>

                    {{-- Panduan Kolom Ringkas --}}
                    <div class="mb-4 text-xs space-y-1 bg-slate-50 dark:bg-slate-900/50 p-3 rounded-lg border border-slate-200 dark:border-slate-700 break-words">
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Panduan Kolom Excel:</p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-emerald-600 dark:text-emerald-400">Wajib:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">kode_voucher</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">service_profile</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">voucher_pool</code></p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-slate-500">Opsional:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">router</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">validity_days</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">status</code></p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">Pilih File Excel</label>
                        <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv" class="w-full text-xs sm:text-sm text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 dark:bg-indigo-900/30 file:text-indigo-700 hover:file:bg-indigo-100 dark:file:bg-indigo-900/30 dark:file:text-indigo-400 transition-all cursor-pointer">
                        @error('importFile') <span class="text-xs text-red-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="px-4 sm:px-5 py-3 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-100 dark:border-slate-700 grid grid-cols-2 sm:flex sm:items-center sm:justify-end gap-2 sm:gap-3 shrink-0">
                    <button wire:click="closeImportModal" class="min-h-11 px-3 sm:px-4 py-2 text-xs sm:text-sm font-medium text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-700 rounded-lg transition-colors text-center">
                        Batal
                    </button>
                    <button wire:click="import" wire:loading.attr="disabled" class="min-h-11 inline-flex items-center justify-center px-3 sm:px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-medium rounded-lg shadow-sm transition-colors leading-tight text-center">
                        <span wire:loading.remove wire:target="import" class="material-symbols-outlined notranslate mr-1.5 shrink-0" translate="no" style="font-size:18px">upload</span>
                        <span wire:loading wire:target="import" class="material-symbols-outlined notranslate mr-1.5 animate-spin shrink-0" translate="no" style="font-size:18px">sync</span>
                        <span wire:loading.remove wire:target="import">Proses Import</span>
                        <span wire:loading wire:target="import">Memproses...</span>
                    </button>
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
                width: 'min(25rem, calc(100vw - 2rem))',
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
                width: 'min(25rem, calc(100vw - 2rem))',
                background: isDark ? '#1e293b' : '#fff',
                color: isDark ? '#f8fafc' : '#0f172a',
                html: `
                    <form id="printVoucherForm" method="POST" action="{{ route('reseller-portal.sales.voucher.print') }}" target="_blank">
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
                            fetch(`/reseller-portal/sales/voucher/preview-template/${templateId}`)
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

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            <button type="button"
                    @click="$wire.printSingle(activeItem.id); closeQuickModal();"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-sm transition cursor-pointer">
                <span>🖨️</span>
                <span>Cetak Voucher Ini</span>
            </button>

            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Nama Profil</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.profile || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Harga Jual</div>
                    <div class="font-bold text-slate-900 dark:text-white mt-0.5" x-text="activeItem.price || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Server / Service</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="(activeItem.server || '-') + ' • ' + (activeItem.service || '-')"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Owner Data</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.owner || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Tanggal Dibuat</div>
                    <div class="font-mono text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.created_at || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Jatuh Tempo</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.expires_at || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Jam Login</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.activated_at || '-'"></div>
                </div>
            </div>
        </div>

        <x-slot:destructive>
            <button type="button"
                    @click="if (confirm('Yakin ingin menghapus voucher ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                <span>🗑️</span>
                <span>Hapus Voucher</span>
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
