@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">group</span>
    <span class="text-lg">Data Pelanggan</span>
@endsection

<div class="space-y-5 pb-10 min-w-0 max-w-full overflow-x-hidden"
     x-data="{ quickModalOpen: false, activeItem: {}, closeQuickModal() { this.quickModalOpen = false; this.activeItem = {}; } }"
     @open-wa-url.window="if ($event.detail?.url) window.open($event.detail.url, '_blank')"
     @portal-password-updated.window="if (activeItem && Number(activeItem.id) === Number($event.detail?.id)) { activeItem.portal_password = $event.detail.portal_password ?? activeItem.portal_password; activeItem.portal_username = $event.detail.portal_username ?? activeItem.portal_username; }"
     @service-credentials-updated.window="if (activeItem && Number(activeItem.id) === Number($event.detail?.id)) { activeItem.service_username = $event.detail.service_username ?? activeItem.service_username; activeItem.service_password = $event.detail.service_password ?? activeItem.service_password; activeItem.subtitle = (activeItem.service_username || '-') + ' • ' + (activeItem.layanan || '-') + (activeItem.paket && activeItem.paket !== '-' ? ' (' + activeItem.paket + ')' : ''); }">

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
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
        {{-- Total --}}
        <div wire:click="$set('statusFilter','')" class="relative overflow-hidden min-w-0 rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-sm bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-indigo-500 to-blue-400"></div>
            <div class="absolute top-2 right-2 opacity-10 text-indigo-400 group-hover:opacity-20 transition-all pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">group</span>
            </div>
            <div class="p-2.5 sm:p-3.5 pt-3 sm:pt-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-wider truncate">Total</h3>
                <div class="text-lg sm:text-2xl font-extrabold text-indigo-700 dark:text-indigo-300 mt-0.5 leading-tight">{{ number_format($totalCustomers) }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Semua pelanggan</div>
            </div>
        </div>
        
        {{-- Aktif --}}
        <div wire:click="$set('statusFilter','active')" class="relative overflow-hidden min-w-0 rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-sm bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-emerald-500 to-teal-400"></div>
            <div class="absolute top-2 right-2 opacity-10 text-emerald-400 group-hover:opacity-20 transition-all pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">person_check</span>
            </div>
            <div class="p-2.5 sm:p-3.5 pt-3 sm:pt-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-emerald-500 dark:text-emerald-400 uppercase tracking-wider truncate">Aktif</h3>
                <div class="text-lg sm:text-2xl font-extrabold text-emerald-700 dark:text-emerald-300 mt-0.5 leading-tight">{{ number_format($activeCustomers) }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Klik untuk filter</div>
            </div>
        </div>

        {{-- Suspend --}}
        <div wire:click="$set('statusFilter','suspend')" class="relative overflow-hidden min-w-0 rounded-xl border border-red-200 dark:border-red-800/60 shadow-sm bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-md transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-red-500 to-rose-400"></div>
            <div class="absolute top-2 right-2 opacity-10 text-red-400 group-hover:opacity-20 transition-all pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">person_off</span>
            </div>
            <div class="p-2.5 sm:p-3.5 pt-3 sm:pt-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-red-500 dark:text-red-400 uppercase tracking-wider truncate">Suspend</h3>
                <div class="text-lg sm:text-2xl font-extrabold text-red-700 dark:text-red-300 mt-0.5 leading-tight">{{ number_format($suspendCustomers) }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Klik untuk filter</div>
            </div>
        </div>

        {{-- Pelanggan Baru Bulan Ini --}}
        <div class="relative overflow-hidden min-w-0 rounded-xl border border-sky-200 dark:border-sky-800/60 shadow-sm bg-gradient-to-br from-sky-50 to-white dark:from-sky-950/50 dark:to-slate-800 group hover:shadow-md transition-all">
            <div class="absolute top-0 left-0 right-0 h-0.5 sm:h-1 bg-gradient-to-r from-sky-500 to-cyan-400"></div>
            <div class="absolute top-2 right-2 opacity-10 text-sky-400 group-hover:opacity-20 transition-all pointer-events-none">
                <span class="material-symbols-outlined notranslate text-[28px] sm:text-[42px]" translate="no">person_add</span>
            </div>
            <div class="p-2.5 sm:p-3.5 pt-3 sm:pt-4">
                <h3 class="text-[10px] sm:text-xs font-bold text-sky-500 dark:text-sky-400 uppercase tracking-wider truncate">Baru Bulan Ini</h3>
                <div class="text-lg sm:text-2xl font-extrabold text-sky-700 dark:text-sky-300 mt-0.5 leading-tight">{{ number_format($newCustomers) }}</div>
                <div class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Pelanggan baru</div>
            </div>
        </div>
    </div>

    {{-- SEARCH & FILTER BAR --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm p-2.5 sm:p-3.5">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2 sm:gap-3">
            {{-- Search --}}
            <div class="relative w-full lg:w-72">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:17px">search</span>
                </span>
                <input type="search" name="reseller_customer_table_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore
                       wire:model.live.debounce.300ms="search"
                       placeholder="Cari nama, email, telepon..."
                       class="w-full pl-8 pr-3 py-1.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
            </div>
            
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full lg:w-auto">
                {{-- Status Filter --}}
                <select wire:model.live="statusFilter"
                        class="w-full sm:w-auto pl-2.5 pr-7 py-1.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="suspend">Suspend</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                {{-- Per Page --}}
                <select wire:model.live="perPage"
                        class="w-full sm:w-auto pl-2.5 pr-7 py-1.5 sm:py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-xs sm:text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
                    <option value="20">20 / hal</option>
                    <option value="50">50 / hal</option>
                    <option value="100">100 / hal</option>
                    <option value="500">500 / hal</option>
                    <option value="999999">Semua</option>
                </select>
                {{-- Reset --}}
                @if($search || $statusFilter)
                <button wire:click="resetFilters"
                        class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1 px-2.5 py-1.5 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:hover:bg-red-900/50 text-red-600 dark:text-red-400 rounded-lg text-xs font-medium transition-colors cursor-pointer whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px">filter_alt_off</span>
                    <span>Reset</span>
                </button>
                @endif
            </div>
        </div>
    </div>

    {{-- DATA TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto w-full">
            <table class="w-full text-sm min-w-[950px]">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80">
                        <th class="w-[95px] px-2 py-3 text-center font-semibold whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3 text-center font-semibold whitespace-nowrap">Status</th>
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">
                            <button wire:click="sortBy('id')" class="flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer">
                                Id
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
                        <th class="px-4 py-3 text-left font-semibold whitespace-nowrap">Jatuh Tempo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($customers as $customer)
                        @php
                            $svc = $customer->customerServices->firstWhere('status', 'active') 
                                ?? $customer->customerServices->first(fn($s) => $s->pppoeUser || $s->hotspotUser) 
                                ?? $customer->customerServices->first();
                            $isOnline = false;
                            $ipAddress = '-';
                            $username = '-';
                            $password = '-';
                            $layanan = '-';
                            if ($svc && $svc->pppoeUser) {
                                $isOnline = $svc->pppoeUser->is_online ?? false;
                                $ipAddress = $svc->pppoeUser->ip_address ?? $svc->pppoeUser->static_ip ?? 'Dynamic';
                                $username = $svc->pppoeUser->username ?? '-';
                                $password = $svc->pppoeUser->password ?? '-';
                                $layanan = 'PPPoE';
                            } elseif ($svc && $svc->hotspotUser) {
                                $isOnline = $svc->hotspotUser->is_online ?? false;
                                $ipAddress = $svc->hotspotUser->ip_address ?? $svc->hotspotUser->static_ip ?? 'Dynamic';
                                $username = $svc->hotspotUser->username ?? '-';
                                $password = $svc->hotspotUser->password ?? '-';
                                $layanan = 'Hotspot';
                            } elseif ($svc) {
                                $username = $svc->username ?? '-';
                                $password = $svc->password ?? '-';
                                $rawSvcType = strtolower($svc->serviceProfile?->service_type ?? '');
                                $isHs = in_array($rawSvcType, ['hotspot', 'member_hotspot', 'voucher']);
                                $layanan = $isHs ? 'Hotspot' : 'PPPoE';
                            }

                            // Fallback online detection if $isOnline is false but username is known
                            if (!$isOnline && !empty($username) && $username !== '-') {
                                $rawUname = trim($username);
                                $stripped = str_contains($rawUname, '@') ? explode('@', $rawUname)[0] : $rawUname;
                                $isOnline = \App\Models\ISP\PppActiveSession::where('name', 'like', $rawUname)
                                    ->orWhere('name', 'like', $stripped)
                                    ->exists()
                                    || \App\Models\ISP\RadiusAccounting::where(function($q) use ($rawUname, $stripped) {
                                        $q->where('username', 'like', $rawUname)->orWhere('username', 'like', $stripped);
                                    })->whereNull('acct_stop_time')->exists()
                                    || \App\Models\ISP\HotspotActiveSession::where('user', 'like', $rawUname)->exists();
                            }
                            
                            $paket = $svc?->serviceProfile?->name ?? '-';
                            $tglRegister = $customer->created_at?->format('d-m-Y');
                            // SSOT: tampilkan due_date (jatuh tempo) bukan suspended_at agar konsisten dengan halaman ISP
                            $tglIsolir = $svc?->due_date
                                ? \Carbon\Carbon::parse($svc->due_date)->format('d-m-Y')
                                : '-';
                            $reseller = $customer->reseller->name ?? 'Default';
                            $dynamicId = $customer->display_id;

                            $isSuspended = in_array($customer->status, ['suspend', 'suspended'])
                                || ($svc && ($svc->status === 'suspended' || $svc->suspended_at !== null))
                                || ($svc?->pppoeUser && in_array($svc->pppoeUser->status, ['suspend', 'suspended']))
                                || ($svc?->hotspotUser && in_array($svc->hotspotUser->status, ['suspend', 'suspended']));

                            $isInactive = $isSuspended || $customer->status !== 'active';
                            
                            if ($isInactive) {
                                $rowBg = 'bg-slate-50/60 dark:bg-slate-800/40 opacity-75 hover:bg-slate-100 dark:hover:bg-slate-800/60';
                                $textPrimary = 'text-slate-500 dark:text-slate-400 line-through decoration-slate-300 dark:decoration-slate-600';
                                $textSecondary = 'text-slate-400 dark:text-slate-500';
                                $idColor = 'text-slate-500 dark:text-slate-400';
                            } else {
                                $rowBg = 'hover:bg-slate-50 dark:hover:bg-slate-800/50';
                                $textPrimary = 'text-slate-800 dark:text-slate-100 font-medium';
                                $textSecondary = 'text-slate-500 dark:text-slate-400';
                                $idColor = 'text-slate-600 dark:text-slate-400';
                            }
                            $onuDevice = $customer->onu_device;
                            $onuUrl = null;
                            if ($onuDevice && !empty($onuDevice['sn'])) {
                                $deviceId = $onuDevice['acs_device_id'] ?? $onuDevice['sn'];
                                if (\Illuminate\Support\Facades\Route::has('reseller-portal.network.acs-devices.show')) {
                                    $onuUrl = route('reseller-portal.network.acs-devices.show', $deviceId);
                                } elseif (\Illuminate\Support\Facades\Route::has('reseller-portal.acs-devices.show')) {
                                    $onuUrl = route('reseller-portal.acs-devices.show', $deviceId);
                                } else {
                                    $onuUrl = route('acs.devices.show', $deviceId);
                                }
                            }
                            $custUser = $customer->user;
                            $portalUsername = $custUser?->username ?: ($customer->code ?: ($dynamicId ?: $username));
                            $portalPassword = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($custUser, $customer, $svc) ?? '';
                            $quickStatusBadge = $isSuspended
                                ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400'
                                : ($isOnline ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300');
                            $quickStatusDot = $isSuspended ? 'bg-rose-500' : ($isOnline ? 'bg-emerald-500' : 'bg-slate-400');
                            $quickStatusLabel = $isSuspended ? 'Suspend' : ($isOnline ? 'Online' : 'Offline');
                            $quickPayload = [
                                'id' => $customer->id,
                                'code' => $dynamicId ?: ('#' . $customer->id),
                                'title' => $customer->name ?? '-',
                                'subtitle' => ($username ?: '-') . ' • ' . $layanan . ($paket !== '-' ? ' (' . $paket . ')' : ''),
                                'status_badge_class' => $quickStatusBadge,
                                'status_dot_class' => $quickStatusDot,
                                'status_label' => $quickStatusLabel,
                                'is_active' => !$isInactive && !$isSuspended,
                                'layanan' => $layanan,
                                'service_type' => strtolower($layanan) === 'hotspot' ? 'hotspot' : 'pppoe',
                                'service_username' => (string) ($username !== '-' ? $username : ''),
                                'service_password' => (string) ($password !== '-' ? $password : ''),
                                'paket' => $paket,
                                'ip_address' => $ipAddress,
                                'owner' => $reseller !== 'Default' ? $reseller : 'Pusat (HQ)',
                                'whatsapp' => $customer->phone ?? '-',
                                'phone' => (string) ($customer->phone ?? ''),
                                'portal_username' => (string) $portalUsername,
                                'portal_password' => (string) $portalPassword,
                                'tgl_register' => $tglRegister ?? '-',
                                'tgl_isolir' => $tglIsolir,
                                'onu_url' => $onuUrl,
                                'onu_sn' => $onuDevice['sn'] ?? null,
                                'edit_url' => route('reseller-portal.customers.edit', $customer->id),
                                'show_url' => route('reseller-portal.customers.show', $customer->id),
                            ];
                        @endphp
                        <tr wire:key="customer-{{ $customer->id }}" class="{{ $rowBg }} transition-colors group">
                            {{-- Aksi --}}
                            <td class="w-[95px] px-2 py-3 whitespace-nowrap text-center">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>

                            {{-- Status Online/Offline/Suspend --}}
                            <td class="px-4 py-3 whitespace-nowrap text-center">
                                @if($isSuspended)
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        Suspend
                                    </span>
                                @elseif($isOnline)
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Online
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-medium uppercase tracking-wider bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Offline
                                    </span>
                                @endif
                            </td>

                            {{-- Id + Checkbox --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $idColor }} font-mono text-xs flex items-center gap-2">
                                <input type="checkbox" wire:change="toggleStatus({{ $customer->id }})" 
                                       class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                       @if(!$isInactive && !$isSuspended) checked @endif
                                       title="Toggle Aktif/Nonaktif">
                                {{ $dynamicId }}
                            </td>
                            
                            {{-- Nama --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textPrimary }}">
                                <a href="{{ route('reseller-portal.customers.show', $customer->id) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400 hover:underline transition-colors">
                                    {{ $customer->name ?? '-' }}
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-semibold text-indigo-600 dark:text-indigo-400 font-mono">{{ $username }}</span>
                                    <button type="button" onclick="window.copyToClipboard('{{ $username }}', 'Username disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Username">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3" x-data="{ showPw: false }">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-mono text-slate-500 dark:text-slate-400" x-show="!showPw">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                                    <span class="text-xs font-mono text-slate-700 dark:text-slate-300" x-show="showPw" x-cloak>{{ $password }}</span>
                                    <button type="button" @click="showPw = !showPw" class="text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-300 transition-colors" title="Lihat/Sembunyikan Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px" x-text="showPw ? 'visibility_off' : 'visibility'"></span>
                                    </button>
                                    <button type="button" onclick="window.copyToClipboard('{{ $password }}', 'Password disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                                    </button>
                                </div>
                            </td>
                            
                            {{-- Layanan --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold {{ $layanan === 'PPPoE' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400' }}">
                                    {{ $layanan }}
                                </span>
                            </td>
                            
                            {{-- Paket --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textSecondary }}">
                                {{ $paket }}
                            </td>
                            
                            {{-- Ip Address --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textSecondary }} font-mono text-xs" style="text-decoration: none !important;">
                                <x-ui.ip-link :ip="$ipAddress" :icon="true" />
                            </td>
                            
                            {{-- Owner/Reseller --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($reseller !== 'Default')
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-400">
                                        {{ $reseller }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400">
                                        Pusat (HQ)
                                    </span>
                                @endif
                            </td>
                            
                            {{-- WhatsApp --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textSecondary }}">
                                {{ $customer->phone ?? '-' }}
                            </td>
                            
                            {{-- Tgl Register --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textSecondary }}">
                                {{ $tglRegister }}
                            </td>
                            
                            {{-- Jatuh Tempo --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $textSecondary }}">
                                <button type="button" 
                                        wire:click="openEditIsolirModal({{ $customer->id }})"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold transition-all group {{ $tglIsolir !== '-' ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:hover:bg-rose-900/50 dark:text-rose-400' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-400' }}"
                                        title="Klik untuk ubah tanggal isolir / beri janji bayar">
                                    <span class="material-symbols-outlined notranslate text-xs {{ $tglIsolir !== '-' ? 'text-rose-500' : 'text-slate-400' }}" style="font-size:14px">calendar_month</span>
                                    <span>{{ $tglIsolir }}</span>
                                    <span class="material-symbols-outlined notranslate text-[10px] opacity-0 group-hover:opacity-100 transition-opacity" style="font-size:12px">edit</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-4 py-10 text-center">
                                <div class="flex flex-col items-center gap-2 text-slate-400 dark:text-slate-500 dark:text-slate-400">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:48px">manage_search</span>
                                    <p class="font-semibold text-slate-500 dark:text-slate-400">Tidak ada data pelanggan</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Pagination --}}
        @if($customers->hasPages())
        <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50 flex justify-center sm:justify-start overflow-x-auto">
            {{ $customers->links() }}
        </div>
        @endif
    </div>

    {{-- MODAL UBAH TANGGAL ISOLIR & JANJI BAYAR --}}
    @if($showEditIsolirModal)
    <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center overflow-y-auto p-2 sm:p-4 bg-slate-900/60 backdrop-blur-sm animate-fade-in"
         wire:keydown.escape="closeEditIsolirModal">
        <div class="my-auto bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 w-full max-w-md max-h-[calc(100dvh-1rem)] sm:max-h-[90vh] flex flex-col overflow-hidden animate-scale-up">
            {{-- Modal Header --}}
            <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-100 dark:border-slate-700/60 bg-slate-50/50 dark:bg-slate-900/50 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-8 h-8 shrink-0 rounded-lg bg-rose-100 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                        <span class="material-symbols-outlined notranslate" style="font-size:20px">event_busy</span>
                    </span>
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-bold text-slate-800 dark:text-slate-100 truncate">Atur Tanggal Isolir & Dispensasi</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ $selectedCustomerName }} ({{ $selectedCustomerUsername }})</p>
                    </div>
                </div>
                <button type="button" wire:click="closeEditIsolirModal" class="shrink-0 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                    <span class="material-symbols-outlined notranslate">close</span>
                </button>
            </div>

            {{-- Tabs --}}
            <div class="flex border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40 text-xs sm:text-sm font-medium shrink-0">
                <button type="button" 
                        wire:click="$set('isolirModalTab', 'date')" 
                        class="flex-1 px-2 py-2.5 text-center leading-tight border-b-2 transition-all {{ $isolirModalTab === 'date' ? 'border-rose-600 text-rose-600 dark:text-rose-400 font-bold bg-white dark:bg-slate-800' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400' }}">
                    Ubah Tanggal Isolir
                </button>
                <button type="button" 
                        wire:click="$set('isolirModalTab', 'grace')" 
                        class="flex-1 px-2 py-2.5 text-center leading-tight border-b-2 transition-all {{ $isolirModalTab === 'grace' ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400 font-bold bg-white dark:bg-slate-800' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400' }}">
                    Janji Bayar (Dispensasi)
                </button>
            </div>

            {{-- Modal Body --}}
            <div class="p-4 sm:p-6 min-h-0 flex-1 overflow-y-auto">
                @if($isolirModalTab === 'date')
                    <div class="space-y-4">
                        <p class="text-xs text-slate-600 dark:text-slate-400">
                            Atur tanggal kapan pelanggan ini diisolir. Sistem akan menandai layanan berstatus suspend dan memblokir internet pelanggan pada router.
                        </p>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                Tanggal Isolir
                            </label>
                            <input type="date" wire:model="editIsolirDate"
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500">
                            @error('editIsolirDate') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="pt-2 grid grid-cols-2 sm:flex sm:justify-end gap-2">
                            <button type="button" wire:click="closeEditIsolirModal" class="min-h-11 px-3 sm:px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 transition-colors text-center">
                                Batal
                            </button>
                            <button type="button" wire:click="saveIsolirDate" class="min-h-11 px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-rose-600 hover:bg-rose-700 text-white shadow-md shadow-rose-200 dark:shadow-none transition-all text-center leading-tight">
                                Simpan Tanggal
                            </button>
                        </div>
                    </div>
                @else
                    <div class="space-y-4">
                        <p class="text-xs text-slate-600 dark:text-slate-400">
                            Berikan masa tenggang / janji bayar. Layanan pelanggan akan <strong>diaktifkan kembali</strong> secara instan di MikroTik selama masa dispensasi.
                        </p>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                Tambahan Hari Dispensasi
                            </label>
                            <div class="grid grid-cols-4 gap-2 mb-3">
                                @foreach([1, 3, 7, 14] as $d)
                                <button type="button" 
                                        wire:click="$set('graceDays', {{ $d }})"
                                        class="py-2 text-xs font-bold rounded-lg border transition-all {{ $graceDays == $d ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100' }}">
                                    +{{ $d }} Hari
                                </button>
                                @endforeach
                            </div>
                            <input type="number" wire:model="graceDays" min="1" max="30"
                                   class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                   placeholder="Jumlah hari custom (1 - 30)">
                            @error('graceDays') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="pt-2 grid grid-cols-2 sm:flex sm:justify-end gap-2">
                            <button type="button" wire:click="closeEditIsolirModal" class="min-h-11 px-3 sm:px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs sm:text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700 transition-colors text-center">
                                Batal
                            </button>
                            <button type="button" wire:click="applyJanjiBayar" class="min-h-11 px-3 sm:px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold bg-indigo-600 hover:bg-indigo-700 text-white shadow-md shadow-indigo-200 dark:shadow-none transition-all text-center leading-tight">
                                Aktifkan Janji Bayar
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3">
            @include('livewire.isp.partials.quick-modal-cash-renew-button')

            <div class="grid grid-cols-2 gap-2">
                <button type="button"
                        @click="$wire.toggleStatus(activeItem.id); closeQuickModal();"
                        :class="activeItem.is_active ? 'bg-amber-600 hover:bg-amber-700' : 'bg-emerald-600 hover:bg-emerald-700'"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2.5 text-xs font-semibold text-white rounded-xl shadow-sm transition cursor-pointer">
                    <span x-text="activeItem.is_active ? '⏸️' : '▶️'"></span>
                    <span x-text="activeItem.is_active ? 'Suspend' : 'Aktifkan'"></span>
                </button>
                <button type="button"
                        @click="$wire.openEditIsolirModal(activeItem.id); closeQuickModal();"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2.5 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl shadow-sm transition cursor-pointer">
                    <span>📅</span>
                    <span>Tgl Isolir / Janji</span>
                </button>
            </div>

            <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700/80 rounded-xl p-3">
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Layanan / Paket</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="(activeItem.layanan || '-') + ' • ' + (activeItem.paket || '-')"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">IP Address</div>
                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.ip_address || 'Dynamic'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">WhatsApp</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.whatsapp || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Owner / Reseller</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.owner || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Tgl Register</div>
                    <div class="text-slate-700 dark:text-slate-200 mt-0.5" x-text="activeItem.tgl_register || '-'"></div>
                </div>
                <div>
                    <div class="text-[10px] uppercase tracking-wider text-slate-400">Jatuh Tempo</div>
                    <div class="font-semibold text-slate-800 dark:text-slate-100 mt-0.5" x-text="activeItem.tgl_isolir || '-'"></div>
                </div>
            </div>

            @include('livewire.isp.partials.quick-modal-service-credentials')
            @include('livewire.isp.partials.quick-modal-portal-actions')
        </div>

        <x-slot:utility>
            <a :href="activeItem.show_url"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-sky-700 bg-sky-50 border border-sky-200 rounded-xl hover:bg-sky-100 transition dark:text-sky-300 dark:bg-sky-900/30 dark:border-sky-800/60">
                <span>👤</span>
                <span>Detail 360</span>
            </a>
            <a :href="activeItem.edit_url"
               class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-xl hover:bg-amber-100 transition dark:text-amber-300 dark:bg-amber-900/30 dark:border-amber-800/60">
                <span>✏️</span>
                <span>Edit</span>
            </a>
            <template x-if="activeItem.onu_url">
                <a :href="activeItem.onu_url" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition dark:text-emerald-300 dark:bg-emerald-900/30 dark:border-emerald-800/60">
                    <span>📟</span>
                    <span>ONU</span>
                </a>
            </template>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button"
                    @click="if (confirm('Yakin ingin menghapus pelanggan ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl hover:bg-rose-100 transition dark:text-rose-300 dark:bg-rose-900/30 dark:border-rose-800/60 cursor-pointer">
                <span>🗑️</span>
                <span>Hapus</span>
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>

    @include('livewire.isp.partials.cash-renewal-modal')
</div>
