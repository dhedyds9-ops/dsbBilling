@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">dialpad</span>
    <span class="text-lg">Daftar PPPoE</span>
@endsection

<div class="space-y-5 pb-10"
     x-data="{
         quickModalOpen: false,
         activeItem: {},
         openQuickModal(item) {
             this.activeItem = item;
             this.quickModalOpen = true;
         },
         closeQuickModal() {
             this.quickModalOpen = false;
         }
     }"
     @open-wa-url.window="if ($event.detail?.url) window.open($event.detail.url, '_blank')"
     @portal-password-updated.window="if (activeItem && Number(activeItem.id) === Number($event.detail?.id)) { activeItem.portal_password = $event.detail.portal_password ?? activeItem.portal_password; activeItem.portal_username = $event.detail.portal_username ?? activeItem.portal_username; }"
     @service-credentials-updated.window="if (activeItem && Number(activeItem.id) === Number($event.detail?.id)) { activeItem.service_username = $event.detail.service_username ?? activeItem.service_username; activeItem.service_password = $event.detail.service_password ?? activeItem.service_password; activeItem.code = $event.detail.service_username ?? activeItem.code; }">
    {{-- SESSION FLASH --}}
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
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
        {{-- Total --}}
        <div class="relative overflow-x-auto rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-md bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-indigo-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">dialpad</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-widest mb-2">Total PPPoE</h3>
                <div class="text-4xl font-black text-indigo-700 dark:text-indigo-300 mb-3">{{ number_format($stats['total'] ?? 0) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Semua User PPPoE</div>
            </div>
        </div>
        
        {{-- Aktif --}}
        <div wire:click="$set('filters.status', 'active')" class="relative overflow-x-auto rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-md bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-emerald-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">wifi</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-emerald-500 dark:text-emerald-400 uppercase tracking-widest mb-2">Aktif (Berlangganan)</h3>
                <div class="text-4xl font-black text-emerald-700 dark:text-emerald-300 mb-3">{{ number_format($stats['active'] ?? 0) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk memfilter</div>
            </div>
        </div>

        {{-- Online (Jaringan) --}}
        <div wire:click="$set('filters.status', 'online')" class="relative overflow-x-auto rounded-xl border border-cyan-200 cursor-pointer dark:border-cyan-800/60 shadow-md bg-gradient-to-br from-cyan-50 to-white dark:from-cyan-950/50 dark:to-slate-800 group transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-cyan-500 to-blue-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-cyan-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">rss_feed</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-cyan-500 dark:text-cyan-400 uppercase tracking-widest mb-2">Online (Jaringan)</h3>
                <div class="text-4xl font-black text-cyan-700 dark:text-cyan-300 mb-3">{{ number_format($stats['online'] ?? 0) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Live dari Mikrotik</div>
            </div>
        </div>

        {{-- Offline (Jaringan) --}}
        <div wire:click="$set('filters.status', 'offline')" class="relative overflow-x-auto rounded-xl border border-slate-200 cursor-pointer dark:border-slate-700/60 shadow-md bg-gradient-to-br from-slate-50 to-white dark:from-slate-900/50 dark:to-slate-800 group transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-slate-400 to-slate-500 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-slate-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">wifi_off</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Offline (Jaringan)</h3>
                <div class="text-4xl font-black text-slate-700 dark:text-slate-300 mb-3">{{ number_format(max(0, ($stats['active'] ?? 0) - ($stats['online'] ?? 0))) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Live dari Mikrotik</div>
            </div>
        </div>
        


        {{-- Suspend --}}
        <div wire:click="$set('filters.status', 'suspended')" class="relative overflow-x-auto rounded-xl border border-red-200 dark:border-red-800/60 shadow-md bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-rose-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-red-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">gpp_bad</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-red-500 dark:text-red-400 uppercase tracking-widest mb-2">Suspend / Isolir</h3>
                <div class="text-4xl font-black text-red-700 dark:text-red-300 mb-3">{{ number_format($stats['suspended'] ?? 0) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Klik untuk memfilter</div>
            </div>
        </div>
    </div>

    {{-- TOOLBAR & FILTER --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0 w-full lg:w-auto shrink-0">
            <a href="{{ route('isp.pppoe-users.create') }}" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all whitespace-nowrap" title="Tambah PPPoE User">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">add</span>
                <span class="hidden sm:inline">Tambah</span>
            </a>
            <button wire:click="export" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap" title="Export">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">download</span>
                <span class="hidden sm:inline">Export</span>
            </button>
            <button wire:click="openImportModal" class="inline-flex items-center justify-center p-2 sm:px-4 sm:py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg shadow-sm transition-all whitespace-nowrap" title="Import">
                <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:18px">upload</span>
                <span class="hidden sm:inline">Import</span>
            </button>
        </div>
        
        <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 w-full lg:w-auto">
            <div class="relative w-full sm:w-64">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                </span>
                <input type="search" name="pppoe_table_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore
                       wire:model.live.debounce.300ms="search"
                       placeholder="Cari username..."
                       class="w-full pl-9 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
            </div>
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                <select wire:model.live="filters.status"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif (Semua)</option>
                    <option value="online">Aktif & Online</option>
                    <option value="offline">Aktif & Offline</option>
                    <option value="suspended">Suspend / Isolir</option>
                </select>
                <select wire:model.live="filters.reseller_id"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100">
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
                <select wire:model.live="perPage"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="500">500 / hal</option>
                    <option value="999999">Semua</option>
                </select>
                @if($search || $filters['status'] || !empty($filters['reseller_id']))
                <button wire:click="resetFilters"
                        title="Reset Filter"
                        class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:bg-red-900/50 dark:hover:bg-red-800/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">filter_alt_off</span>
                    <span class="hidden sm:inline">Reset</span>
                </button>
                @endif
            </div>
        </div>
    </div>

    {{-- DATA TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80">
                        <th class="px-4 py-3 text-left font-semibold">
                            <input type="checkbox" wire:model.live="selectAll" class="rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:bg-slate-700 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                        </th>
                        <th class="w-[95px] px-2 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3 text-center font-semibold whitespace-nowrap">Status</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">
                            <button wire:click="sortBy('id')" class="flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer">
                                ID
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">unfold_more</span>
                            </button>
                        </th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Nama</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Username</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Password</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Layanan</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Paket</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Ip Address</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Owner/Reseller</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">WhatsApp</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">
                            <button wire:click="sortBy('created_at')" class="flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer">
                                Tgl Register
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">unfold_more</span>
                            </button>
                        </th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Tgl Login</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Tgl Logout</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Jatuh Tempo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($pppoeUsers as $user)
                        @php
                            $cust = $user->real_customer;
                            $cs = $user->customerService;
                            $custUser = $cust?->user;
                            $portalUsername = $custUser?->username ?: ($cust?->code ?: $user->username);
                            $portalPassword = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($custUser, $cust, $cs) ?? '';
                            $isOnline = $user->is_online ?? false;
                            $isSuspend = in_array($user->status, ['suspended', 'suspend']) || $user->suspended_at !== null;
                            $dynamicId = $cust ? $cust->display_id : '-';
                            $layanan = 'PPPoE';
                            $loginDate = $user->latestAccounting?->acct_start_time ?? $user->activeSession?->session_started_at;
                            $displayTimezone = config('app.timezone', 'Asia/Jakarta');
                            $tglLogin = $loginDate ? $loginDate->copy()->setTimezone($displayTimezone)->format('d-m-Y H:i') : '-';
                            $tglLogout = $user->latestAccounting?->acct_stop_time
                                ? $user->latestAccounting->acct_stop_time->copy()->setTimezone($displayTimezone)->format('d-m-Y H:i')
                                : '-';
                            $onuDevice = $user->onu_device;
                            $currentIp = $user->ip_address ?? $user->static_ip;
                            $packageName = $user->resolved_service_profile?->name ?? $user->serviceProfile?->name;
                            
                            $rowBg = 'hover:bg-slate-50 dark:hover:bg-slate-800/50 transition-colors';
                            $textPrimary = 'text-slate-900 dark:text-slate-100 font-medium';
                            $textSecondary = 'text-slate-600 dark:text-slate-300';
                            $idColor = 'text-slate-700 dark:text-slate-300';
                            
                            if ($isSuspend) {
                                $rowBg = 'bg-rose-50/20 hover:bg-rose-100/40 dark:bg-rose-900/10 dark:hover:bg-rose-900/20 transition-colors';
                                $textPrimary = 'text-rose-900 dark:text-rose-100 font-semibold';
                                $textSecondary = 'text-rose-700 dark:text-rose-300';
                                $idColor = 'text-rose-800 dark:text-rose-400';
                            }
                        @endphp
                        <tr class="{{ $rowBg }}">
                            <td class="px-4 py-3">
                                <input type="checkbox" wire:model.live="selectedIds" value="{{ $user->id }}" class="rounded border-slate-300 text-indigo-600 shadow-sm focus:ring-indigo-500 dark:bg-slate-700 dark:border-slate-600">
                            </td>
                            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $user->id }},
                                            code: '{{ addslashes($user->username) }}',
                                            title: '{{ addslashes($cust->name ?? $user->username) }}',
                                            customer_id: '{{ $cust->id ?? '' }}',
                                            phone: '{{ addslashes((string) ($cust?->phone ?? '')) }}',
                                            portal_username: '{{ addslashes((string) $portalUsername) }}',
                                            portal_password: '{{ addslashes((string) $portalPassword) }}',
                                            customer_url: '{{ isset($cust->id) ? route('crm.customers.show', $cust->id) : '' }}',
                                            edit_url: '{{ route('isp.pppoe-users.edit', $user->id) }}',
                                            onu_url: '{{ ($onuDevice && !empty($onuDevice['sn'])) ? route('acs.devices.show', $onuDevice['acs_device_id'] ?? $onuDevice['sn']) : '' }}',
                                            onu_sn: '{{ $onuDevice['sn'] ?? '' }}',
                                            package_name: '{{ addslashes($packageName ?? '-') }}',
                                            service_type: 'pppoe',
                                            service_username: '{{ addslashes((string) ($user->username ?? '')) }}',
                                            service_password: '{{ addslashes((string) ($user->password ?? '')) }}',
                                            ip_address: '{{ $currentIp ? ($currentIp . (empty($user->static_ip) ? ' (Dynamic)' : ' (Static)')) : ($isOnline ? 'Dynamic (Online)' : 'Dynamic (Offline)') }}',
                                            router_name: '{{ addslashes($user->resolved_router?->name ?? $user->router?->name ?? '-') }}',
                                            is_online: {{ $isOnline ? 'true' : 'false' }},
                                            is_suspended: {{ $isSuspend ? 'true' : 'false' }},
                                            status_label: '{{ $isSuspend ? 'Suspend' : ($isOnline ? 'Online' : 'Offline') }}',
                                            status_badge_class: '{{ $isSuspend ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400' : ($isOnline ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300') }}',
                                            status_class: '{{ $isSuspend ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400' : ($isOnline ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300') }}',
                                            status_dot_class: '{{ $isSuspend ? 'bg-rose-500' : ($isOnline ? 'bg-emerald-500' : 'bg-slate-400') }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if($isSuspend)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold uppercase tracking-wider bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        Suspend
                                    </span>
                                @elseif($isOnline)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold uppercase tracking-wider bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Online
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold uppercase tracking-wider bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Offline
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-xs {{ $idColor }}">
                                  @php
                                      $custServicesCount = ($cust && $cust->relationLoaded('customerServices'))
                                          ? $cust->customerServices->count()
                                          : 0;
                                  @endphp
                                  <div class="flex items-center gap-2">
                                      <input type="checkbox" wire:change="toggleStatus({{ $user->id }})" 
                                             class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                             {{ $user->status === 'active' ? 'checked' : '' }}
                                             title="Toggle Aktif/Suspend">
                                      <span>{{ $dynamicId }}</span>
                                      @if($custServicesCount > 1)
                                          <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-sans font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" title="ID Pelanggan ini dipakai bersama oleh {{ $custServicesCount }} layanan. Edit PPPoE untuk memisahkan jika ini pelanggan berbeda.">
                                              {{ $custServicesCount }} akun
                                          </span>
                                      @endif
                                  </div>
                              </td>
                            <td class="px-4 py-3 {{ $textPrimary }}">
                                @if(isset($cust->id))
                                    <a href="{{ route('crm.customers.show', $cust->id) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline transition-colors">
                                        {{ $cust->name ?? '-' }}
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-semibold {{ $isSuspend ? 'text-red-700 dark:text-red-400' : 'text-indigo-600 dark:text-indigo-400' }} font-mono">{{ $user->username }}</span>
                                    <button type="button" onclick="window.copyToClipboard('{{ $user->username }}', 'Username disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Username">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3" x-data="{ showPw: false }">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-mono text-slate-500 dark:text-slate-400" x-show="!showPw">••••••••</span>
                                    <span class="text-xs font-mono {{ $textSecondary }}" x-show="showPw" x-cloak>{{ $user->password }}</span>
                                    <button type="button" @click="showPw = !showPw" class="text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-300 transition-colors" title="Lihat/Sembunyikan Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px" x-text="showPw ? 'visibility_off' : 'visibility'"></span>
                                    </button>
                                    <button type="button" onclick="window.copyToClipboard('{{ $user->password }}', 'Password disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold {{ $layanan === 'PPPoE' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400' }}">
                                    {{ $layanan }}
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($packageName)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        {{ $packageName }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs text-slate-400 bg-slate-100 dark:bg-slate-800 dark:text-slate-500">
                                        -
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs" style="text-decoration: none !important;">
                                @if($currentIp)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-medium {{ $isOnline ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $isOnline ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        <x-ui.ip-link :ip="$currentIp" />
                                        @if(empty($user->static_ip))
                                            <span class="text-[10px] font-sans opacity-70">(dyn)</span>
                                        @else
                                            <span class="text-[10px] font-sans opacity-70">(stat)</span>
                                        @endif
                                    </span>
                                @elseif($isOnline)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-sans font-medium text-amber-700 bg-amber-50 border border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Dynamic (Online)
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-sans font-medium text-slate-500 bg-slate-100 border border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Dynamic
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @php
                                    $ownerName = $user->reseller?->name
                                        ?? $cs?->reseller?->name
                                        ?? ($custServicesCount > 1 ? null : $user->customer?->reseller?->name);
                                @endphp
                                @if($ownerName)
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-400">
                                        {{ $ownerName }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400">
                                        Pusat (HQ)
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 {{ $textSecondary }}">
                                {{ $user->customer->phone ?? '-' }}
                            </td>
                            <td class="px-4 py-3 {{ $textSecondary }} text-xs">
                                {{ $user->created_at ? $user->created_at->format('d-m-Y') : '-' }}
                            </td>
                            <td class="px-4 py-3 {{ $textSecondary }} text-xs font-mono">
                                {{ $tglLogin }}
                            </td>
                            <td class="px-4 py-3 {{ $textSecondary }} text-xs font-mono">
                                {{ $tglLogout }}
                            </td>
                            <td class="px-4 py-3 {{ $textSecondary }} text-xs">
                                @php
                                    $displayDueDate = $user->due_date ?: ($user->subscription?->next_billing_date ? \Carbon\Carbon::parse($user->subscription->next_billing_date)->format('Y-m-d') : null);
                                @endphp
                                {{ $displayDueDate ? \Carbon\Carbon::parse($displayDueDate)->format('d-m-Y') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="17" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <span class="material-symbols-outlined notranslate mb-2 text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:48px">folder_open</span>
                                    <p>Belum ada data PPPoE User</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($pppoeUsers->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50">
                {{ $pppoeUsers->links() }}
            </div>
        @endif
    </div>

    {{-- IMPORT MODAL --}}
    @if($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm transition-opacity">
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xl w-full max-w-md overflow-hidden transform transition-all">
                <div class="p-4 sm:p-5">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <span class="material-symbols-outlined notranslate text-indigo-600 dark:text-indigo-400" translate="no" style="font-size:22px">upload_file</span>
                            Import Data PPPoE
                        </h3>
                        <button wire:click="closeImportModal" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">close</span>
                        </button>
                    </div>

                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Unggah file Excel (.xlsx, .csv) untuk impor data pelanggan PPPoE secara massal.</p>
                    
                    {{-- Download Template Section --}}
                    <div class="p-3 mb-4 rounded-xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/50 flex items-center justify-between gap-3">
                        <div class="text-xs text-indigo-900 dark:text-indigo-200">
                            <p class="font-semibold">Butuh format kolom yang benar?</p>
                            <p class="text-slate-500 dark:text-slate-400 mt-0.5">Gunakan template resmi agar tidak salah heading.</p>
                        </div>
                        <button type="button" wire:click="downloadTemplate" class="inline-flex items-center px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all whitespace-nowrap shrink-0">
                            <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size:16px">download</span>
                            Template (.xlsx)
                        </button>
                    </div>

                    {{-- Panduan Kolom Ringkas --}}
                    <div class="mb-4 text-xs space-y-1 bg-slate-50 dark:bg-slate-900/50 p-3 rounded-lg border border-slate-200 dark:border-slate-700">
                        <p class="font-semibold text-slate-700 dark:text-slate-200 mb-1">Panduan Kolom Excel:</p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-emerald-600 dark:text-emerald-400">Wajib:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">username</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">nama_pelanggan</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">paket_langganan</code></p>
                        <p class="text-slate-600 dark:text-slate-400"><span class="font-semibold text-slate-500">Opsional:</span> <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">password</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">phone</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">router</code>, <code class="bg-white dark:bg-slate-800 px-1 py-0.5 rounded border border-slate-200 dark:border-slate-700">address</code></p>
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

    {{-- Quick Action Modal PPPoE --}}
    <x-quick-action-modal
        model="quickModalOpen"
        badge-code="activeItem.code"
        status-pill="activeItem.status_label"
        status-class="activeItem.status_class"
        title="activeItem.title"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3">
            <div class="p-3.5 bg-slate-50 dark:bg-slate-900/60 rounded-xl border border-slate-200 dark:border-slate-800 text-xs space-y-2.5">
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Paket Layanan:</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                        <span x-text="activeItem.package_name"></span>
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">IP Address:</span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-medium border"
                          :class="activeItem.is_online ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'">
                        <span class="w-1.5 h-1.5 rounded-full" :class="activeItem.is_online ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                        <span x-text="activeItem.ip_address"></span>
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Router / NAS:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.router_name"></span>
                </div>
            </div>

            @include('livewire.isp.partials.quick-modal-service-credentials')
            @include('livewire.isp.partials.quick-modal-portal-actions')

            <div class="space-y-2">
                <button type="button" 
                        @click="$wire.toggleStatus(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs text-white"
                        :class="activeItem.is_suspended ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-amber-600 hover:bg-amber-700'">
                    <span x-text="activeItem.is_suspended ? '🔓 Buka Isolir / Aktifkan Layanan' : '🔒 Isolir / Suspend Layanan'"></span>
                </button>

                <div x-show="activeItem.is_online" class="pt-1">
                    <button type="button" 
                            @click="$wire.kickSession(activeItem.id); closeQuickModal()" 
                            class="w-full py-2.5 px-3 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                        🔌 Kick Session MikroTik
                    </button>
                </div>

                @include('livewire.isp.partials.quick-modal-cash-renew-button')

                <button type="button" 
                        @click="$wire.renew(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                    🔄 Terbitkan Invoice Renew
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a x-show="activeItem.customer_url" :href="activeItem.customer_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👤 Profil
            </a>
            <a :href="activeItem.edit_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit
            </a>
            <a x-show="activeItem.onu_url" :href="activeItem.onu_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                📟 ONU
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    @click="if(confirm('Yakin ingin menghapus user PPPoE ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>

    @include('livewire.isp.partials.cash-renewal-modal')
</div>
