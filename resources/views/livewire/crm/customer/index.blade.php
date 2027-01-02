@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">group</span>
    <span class="text-lg">Data Pelanggan</span>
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
     @service-credentials-updated.window="if (activeItem && Number(activeItem.id) === Number($event.detail?.id)) { activeItem.service_username = $event.detail.service_username ?? activeItem.service_username; activeItem.service_password = $event.detail.service_password ?? activeItem.service_password; activeItem.username = $event.detail.service_username ?? activeItem.username; }">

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
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Total --}}
        <div class="relative overflow-x-auto rounded-xl border border-indigo-200 dark:border-indigo-800/60 shadow-md bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-blue-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-indigo-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">group</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-indigo-500 dark:text-indigo-400 uppercase tracking-widest mb-2">Total</h3>
                <div class="text-4xl font-black text-indigo-700 dark:text-indigo-300 mb-3">{{ number_format($totalCustomers) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">semua pelanggan</div>
            </div>
        </div>
        
        {{-- Aktif --}}
        <div wire:click="$set('statusFilter','active')" class="relative overflow-x-auto rounded-xl border border-emerald-200 dark:border-emerald-800/60 shadow-md bg-gradient-to-br from-emerald-50 to-white dark:from-emerald-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-emerald-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">person_check</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-emerald-500 dark:text-emerald-400 uppercase tracking-widest mb-2">Aktif</h3>
                <div class="text-4xl font-black text-emerald-700 dark:text-emerald-300 mb-3">{{ number_format($activeCustomers) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">klik untuk filter</div>
            </div>
        </div>

        {{-- Suspend --}}
        <div wire:click="$set('statusFilter','suspend')" class="relative overflow-x-auto rounded-xl border border-red-200 dark:border-red-800/60 shadow-md bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 group hover:shadow-lg transition-all cursor-pointer">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-rose-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-red-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">person_off</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-red-500 dark:text-red-400 uppercase tracking-widest mb-2">Suspend</h3>
                <div class="text-4xl font-black text-red-700 dark:text-red-300 mb-3">{{ number_format($suspendCustomers) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">klik untuk filter</div>
            </div>
        </div>

        {{-- Baru --}}
        <div class="relative overflow-x-auto rounded-xl border border-sky-200 dark:border-sky-800/60 shadow-md bg-gradient-to-br from-sky-50 to-white dark:from-sky-950/50 dark:to-slate-800 group hover:shadow-lg transition-all">
            <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-sky-500 to-cyan-400 rounded-t-xl"></div>
            <div class="absolute top-3 right-3 opacity-10 text-sky-400 group-hover:opacity-20 group-hover:scale-110 transition-all">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:56px">person_add</span>
            </div>
            <div class="p-4 pt-5">
                <h3 class="text-xs font-bold text-sky-500 dark:text-sky-400 uppercase tracking-widest mb-2">Baru Bulan Ini</h3>
                <div class="text-4xl font-black text-sky-700 dark:text-sky-300 mb-3">{{ number_format($newCustomers) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">pelanggan baru</div>
            </div>
        </div>
    </div>

    {{-- SEARCH & FILTER BAR --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm p-3 sm:p-4">
        <div class="flex flex-col lg:flex-row gap-2.5 sm:gap-3 items-stretch lg:items-center">
            {{-- Search --}}
            <div class="flex-1 w-full relative">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">search</span>
                </span>
                <input type="search" name="customer_table_search" autocomplete="off" autocapitalize="off" spellcheck="false" data-lpignore="true" data-1p-ignore
                       wire:model.live.debounce.300ms="search"
                       placeholder="Cari nama, email, telepon..."
                       class="w-full pl-10 pr-4 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
            </div>
            {{-- Filters & PerPage --}}
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full lg:w-auto">
                <select wire:model.live="statusFilter"
                        class="w-full sm:w-auto pl-3 pr-8 py-2 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="suspend">Suspend</option>
                    <option value="inactive">Nonaktif</option>
                </select>
                <select wire:model.live="resellerFilter"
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
                </select>
                @can('customer.create')
                <a href="{{ route('crm.customers.wizard') }}"
                   title="Tambah Pelanggan via Wizard"
                   class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition-colors cursor-pointer whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">auto_awesome</span>
                    <span>Tambah Pelanggan</span>
                </a>
                @endcan
                @if($search || $statusFilter || $resellerFilter || $packageFilter || $serviceTypeFilter)
                <button wire:click="resetFilters"
                        title="Reset Filter"
                        class="col-span-2 sm:col-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:bg-red-900/50 dark:hover:bg-red-800/50 text-red-600 dark:text-red-400 rounded-lg text-sm font-medium transition-colors cursor-pointer whitespace-nowrap">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">filter_alt_off</span>
                    <span class="hidden sm:inline">Reset</span>
                </button>
                @endif
            </div>
            
            {{-- Bulk Delete Button --}}
            @if(count($selectedCustomers) > 0)
                <button wire:click="bulkDelete" wire:confirm="Anda akan menghapus secara permanen {{ count($selectedCustomers) }} pelanggan terpilih beserta layanannya. Tindakan ini tidak dapat dibatalkan." type="button"
                        title="Hapus Terpilih ({{ count($selectedCustomers) }})"
                        class="inline-flex items-center justify-center p-2 sm:px-3 sm:py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors cursor-pointer shadow-sm">
                    <span class="material-symbols-outlined notranslate sm:mr-1.5" translate="no" style="font-size:16px">delete_sweep</span>
                    <span class="hidden sm:inline">Hapus Terpilih ({{ count($selectedCustomers) }})</span>
                    <span class="sm:hidden text-xs">({{ count($selectedCustomers) }})</span>
                </button>
            @endif
        </div>
    </div>

    {{-- DATA TABLE --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400 bg-slate-50/80 dark:bg-slate-800/80">
                        <th class="px-4 py-3 w-10 text-center">
                            <input type="checkbox" wire:model.live="selectAll" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-900/50 dark:border-slate-600 cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                        </th>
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
                            // Ambil layanan utama: prioritaskan yang statusnya active, atau yang terbaru
                            $svc = $customer->customerServices->firstWhere('status', 'active') 
                                ?? $customer->customerServices->sortByDesc('updated_at')->first();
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
                            
                            $paket = $svc?->serviceProfile?->name ?? '-';
                            $tglRegister = $customer->created_at?->format('d-m-Y');
                            // SSOT: tampilkan due_date (jatuh tempo) bukan suspended_at agar konsisten dengan halaman ISP
                            $tglIsolir = $svc?->due_date
                                ? \Carbon\Carbon::parse($svc->due_date)->format('d-m-Y')
                                : '-';
                            $reseller = $customer->reseller->name 
                                ?? ($svc?->reseller?->name ?? 'Default');
                            $dynamicId = $customer->display_id;
                            $onuDevice = $customer->onu_device;
                            $custUser = $customer->user;
                            $portalUsername = $custUser?->username ?: ($customer->code ?: ($dynamicId ?: $username));
                            $portalPassword = \App\Services\CustomerPortal\CustomerCredentialService::getPlainPortalPassword($custUser, $customer, $svc) ?? '';

                            $isSuspended = in_array($customer->status, ['suspend', 'suspended'])
                                || ($svc && ($svc->status === 'suspended' || $svc->suspended_at !== null))
                                || ($svc?->pppoeUser && $svc->pppoeUser->status === 'suspended')
                                || ($svc?->hotspotUser && $svc->hotspotUser->status === 'suspended');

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
                        @endphp
                        <tr wire:key="customer-{{ $customer->id }}" class="{{ $rowBg }} transition-colors group">
                            {{-- Bulk Checkbox --}}
                            <td class="px-4 py-3 whitespace-nowrap text-center">
                                <input type="checkbox" wire:model.live="selectedCustomers" value="{{ $customer->id }}" 
                                       class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer bg-white dark:bg-slate-900 dark:border-slate-600">
                            </td>

                            {{-- Aksi --}}
                            <td class="w-[95px] px-2 py-3 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $customer->id }},
                                            code: '{{ addslashes($dynamicId) }}',
                                            title: '{{ addslashes($customer->name) }}',
                                            detail_url: '{{ route('crm.customers.show', $customer->id) }}',
                                            onu_url: '{{ ($onuDevice && !empty($onuDevice['sn'])) ? route('acs.devices.show', $onuDevice['acs_device_id'] ?? $onuDevice['sn']) : '' }}',
                                            onu_sn: '{{ $onuDevice['sn'] ?? '' }}',
                                            layanan: '{{ $layanan }}',
                                            service_type: '{{ strtolower($layanan) === 'hotspot' ? 'hotspot' : 'pppoe' }}',
                                            service_username: '{{ addslashes($username !== '-' ? (string) $username : '') }}',
                                            service_password: '{{ addslashes($password !== '-' ? (string) $password : '') }}',
                                            paket: '{{ addslashes($paket) }}',
                                            username: '{{ addslashes($username) }}',
                                            phone: '{{ addslashes((string) ($customer->phone ?? '')) }}',
                                            portal_username: '{{ addslashes((string) $portalUsername) }}',
                                            portal_password: '{{ addslashes((string) $portalPassword) }}',
                                            ip_address: '{{ $ipAddress }}',
                                            reseller: '{{ addslashes($reseller) }}',
                                            is_suspended: {{ $isSuspended ? 'true' : 'false' }},
                                            status_label: '{{ $isSuspended ? 'Suspended' : ucfirst($customer->status) }}',
                                            status_class: '{{ $isSuspended ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400' : ($customer->status === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300') }}'
                                        })"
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

                            {{-- Id + Checkbox Toggle --}}
                            <td class="px-4 py-3 whitespace-nowrap {{ $idColor }} font-mono text-xs flex items-center gap-2">
                                <input type="checkbox" wire:change="toggleStatus({{ $customer->id }})" 
                                       class="rounded border-slate-300 dark:border-slate-600 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                       @if(!$isInactive && !$isSuspended) checked @endif
                                       title="Toggle Aktif/Suspend">
                                {{ $dynamicId }}
                            </td>
                            
                            {{-- Nama --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('crm.customers.show', $customer->id) }}" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline transition-colors">
                                    {{ $customer->name ?? '-' }}
                                </a>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-semibold text-indigo-600 dark:text-indigo-400 font-mono">{{ $username }}</span>
                                    <button type="button" onclick="navigator.clipboard.writeText('{{ $username }}'); alert('Username disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Username">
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
                                    <button type="button" onclick="navigator.clipboard.writeText('{{ $password }}'); alert('Password disalin!')" class="text-slate-400 hover:text-indigo-500 transition-colors" title="Salin Password">
                                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">content_copy</span>
                                    </button>
                                </div>
                            </td>
                            
                            {{-- Layanan --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold {{ $layanan === 'PPPoE' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400' : ($layanan === 'Hotspot' ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400') }}">
                                    {{ $layanan }}
                                    @if($customer->customerServices->count() > 1)
                                        <span class="ml-1 text-[10px] px-1 bg-white/60 dark:bg-black/30 rounded" title="{{ $customer->customerServices->count() }} total layanan">+{{ $customer->customerServices->count() }}</span>
                                    @endif
                                </span>
                            </td>
                            
                            {{-- Paket --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if(!empty($paket) && $paket !== '-')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        {{ $paket }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs text-slate-400 bg-slate-100 dark:bg-slate-800 dark:text-slate-500">
                                        -
                                    </span>
                                @endif
                            </td>
                            
                            {{-- Ip Address --}}
                            <td class="px-4 py-3 whitespace-nowrap font-mono text-xs" style="text-decoration: none !important;">
                                @if(!empty($ipAddress) && $ipAddress !== '-' && $ipAddress !== 'Dynamic')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-mono font-medium {{ $isOnline ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $isOnline ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                        <x-ui.ip-link :ip="$ipAddress" />
                                    </span>
                                @elseif($isOnline)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-sans font-medium bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Dynamic (Online)
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-sans text-slate-400 bg-slate-100 border border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Dynamic
                                    </span>
                                @endif
                            </td>
                            
                            {{-- Owner/Reseller --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($reseller !== 'Default')
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-400" title="Reseller: {{ $reseller }}">
                                        {{ $reseller }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-400" title="Kantor Pusat">
                                        {{ $customer->branch?->name ? 'Pusat (' . $customer->branch->name . ')' : 'Pusat (HQ)' }}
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
                                {{ $tglIsolir }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="px-4 py-10 text-center">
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
        <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/50">
            {{ $customers->links() }}
        </div>
        @endif
    </div>

    {{-- MODAL KONFIRMASI HAPUS PAKSA (JIKA ADA TAGIHAN BELUM LUNAS) --}}
    @if($showForceDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm animate-fadeIn">
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full p-5 shadow-2xl border border-rose-200 dark:border-rose-900/50 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-full bg-rose-100 dark:bg-rose-950 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-xl">warning</span>
                    </div>
                    <div>
                        <h3 class="text-sm font-black text-slate-900 dark:text-white">Ada Tagihan Belum Lunas!</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Pelanggan <strong class="text-slate-800 dark:text-slate-200">{{ $forceDeleteCustomerName }}</strong> memiliki {{ count($forceDeleteInvoices) }} tagihan yang belum dibayar:
                        </p>
                    </div>
                </div>

                <div class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700 bg-slate-50 dark:bg-slate-900 rounded-xl p-2.5 border border-slate-200 dark:border-slate-700 text-xs">
                    @foreach($forceDeleteInvoices as $inv)
                        <div class="py-2 flex items-center justify-between gap-2">
                            <div>
                                <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $inv['invoice_number'] }}</span>
                                <span class="text-[10px] text-slate-400 block">Periode: {{ $inv['period'] }} &bull; Jatuh Tempo: {{ $inv['due_date'] }}</span>
                            </div>
                            <div class="text-right">
                                <span class="font-bold text-rose-600 dark:text-rose-400">Rp {{ number_format($inv['total_amount'], 0, ',', '.') }}</span>
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-bold uppercase bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 block mt-0.5">{{ $inv['status'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    Apakah Anda ingin membatalkan (*cancel*) tagihan di atas dan tetap menghapus pelanggan ini dari sistem?
                </p>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button wire:click="cancelForceDelete" type="button"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
                        Batal
                    </button>
                    <button wire:click="confirmForceDelete" type="button"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-sm transition-colors flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm">delete_forever</span>
                        <span>Hapus Paksa & Batalkan Tagihan</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal Customer --}}
    <x-quick-action-modal
        model="quickModalOpen"
        badge-code="activeItem.code"
        status-pill="activeItem.status_label"
        status-class="activeItem.status_class"
        title="activeItem.title"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3">
            <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Layanan & Paket:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200"><span x-text="activeItem.layanan"></span> &bull; <span x-text="activeItem.paket"></span></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Username:</span>
                    <span class="font-mono text-slate-700 dark:text-slate-300" x-text="activeItem.username"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">IP Address:</span>
                    <span class="font-mono text-slate-700 dark:text-slate-300" x-text="activeItem.ip_address"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Owner / Reseller:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.reseller"></span>
                </div>
            </div>

            @include('livewire.isp.partials.quick-modal-service-credentials')
            @include('livewire.isp.partials.quick-modal-portal-actions')

            <div class="space-y-2">
                @include('livewire.isp.partials.quick-modal-cash-renew-button')

                <button type="button" 
                        @click="$wire.toggleStatus(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs text-white"
                        :class="activeItem.is_suspended ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-amber-600 hover:bg-amber-700'">
                    <span x-text="activeItem.is_suspended ? '🔓 Buka Isolir / Aktifkan Layanan' : '🔒 Isolir / Suspend Layanan'"></span>
                </button>

                <button type="button" 
                        @click="$wire.impersonate(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                    🌐 Buka Portal Pelanggan (Impersonate)
                </button>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.detail_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Detail 360
            </a>
            <a :href="activeItem.detail_url" class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit
            </a>
            <a x-show="activeItem.onu_url" :href="activeItem.onu_url" target="_blank" class="text-emerald-600 dark:text-emerald-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                📟 ONU
            </a>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    @click="if(confirm('Yakin ingin menghapus pelanggan ini?')) { $wire.delete(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>

    @include('livewire.isp.partials.cash-renewal-modal')
</div>

