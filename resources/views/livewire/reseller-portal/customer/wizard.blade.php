@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">auto_awesome</span>
    <span class="text-lg">Wizard Pelanggan Baru</span>
@endsection

@php
    $steps = [
        1 => ['label' => 'Layanan & Pelanggan', 'icon' => 'person_add'],
        2 => ['label' => 'Akun Portal', 'icon' => 'smartphone'],
        3 => ['label' => 'Paket & Kredensial', 'icon' => 'router'],
        4 => ['label' => 'Jaringan', 'icon' => 'settings_ethernet'],
        5 => ['label' => 'Tagihan', 'icon' => 'payments'],
        6 => ['label' => 'Review', 'icon' => 'fact_check'],
    ];
    $inputCls = 'w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:text-slate-100';
    $labelCls = 'block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5';
    $sectionTitleCls = 'text-base font-bold uppercase tracking-wider';
@endphp

<div class="space-y-5 pb-10 w-full min-w-0 max-w-4xl">

    {{-- ========================= STEP INDICATOR ========================= --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-2.5 sm:p-4">
        <ol class="flex items-center gap-1 sm:gap-2 overflow-x-auto">
            @foreach($steps as $i => $meta)
                @php
                    $isDone = $currentStep > $i || $completed;
                    $isActive = $currentStep === $i;
                    $clickable = $i < $currentStep && $currentStep < 7;
                @endphp
                <li class="flex items-center gap-1 sm:gap-2 shrink-0">
                    <button type="button"
                            @if($clickable) wire:click="goToStep({{ $i }})" @endif
                            class="flex items-center gap-2 px-2 py-1.5 rounded-lg transition-colors {{ $isActive ? 'bg-indigo-50 dark:bg-indigo-900/40' : '' }} {{ $clickable ? 'cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-700' : 'cursor-default' }}">
                        <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0 {{ $isActive ? 'bg-indigo-600 text-white' : ($isDone ? 'bg-emerald-500 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-500 dark:text-slate-400') }}">
                            @if($isDone && !$isActive)
                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">check</span>
                            @else
                                {{ $i }}
                            @endif
                        </span>
                        <span class="hidden md:block text-xs font-semibold whitespace-nowrap {{ $isActive ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-500 dark:text-slate-400' }}">{{ $meta['label'] }}</span>
                    </button>
                    @unless($loop->last)
                        <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600" translate="no" style="font-size:18px">chevron_right</span>
                    @endunless
                </li>
            @endforeach
        </ol>
    </div>

    {{-- ========================= CARD ========================= --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="p-4 sm:p-6 space-y-6">

            @error('general')
                <div class="flex items-center gap-3 px-4 py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-xl text-red-700 dark:text-red-400 text-sm font-medium">
                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">error</span>
                    {{ $message }}
                </div>
            @enderror

            {{-- ===== STEP 1: Jenis Layanan & Identitas ===== --}}
            @if($currentStep === 1)
                <div>
                    <div class="flex items-center gap-2 mb-4 text-indigo-600 dark:text-indigo-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">category</span>
                        <h3 class="{{ $sectionTitleCls }}">Jenis Layanan</h3>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <button type="button" wire:click="selectServiceType('pppoe')"
                                class="flex items-start gap-3 p-4 rounded-xl border text-left transition-all cursor-pointer {{ $service_type === 'pppoe' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30 ring-2 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/50' }}">
                            <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:26px">router</span>
                            <span>
                                <span class="block text-sm font-bold text-slate-800 dark:text-slate-100">PPPoE</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 mt-0.5">Layanan internet rumah/kantor via kabel fiber (FTTH).</span>
                            </span>
                        </button>
                        <button type="button" wire:click="selectServiceType('hotspot')"
                                class="flex items-start gap-3 p-4 rounded-xl border text-left transition-all cursor-pointer {{ $service_type === 'hotspot' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30 ring-2 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700/50' }}">
                            <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:26px">wifi</span>
                            <span>
                                <span class="block text-sm font-bold text-slate-800 dark:text-slate-100">Hotspot</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 mt-0.5">Akun hotspot untuk pelanggan area/warung.</span>
                            </span>
                        </button>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-700/50">

                <div>
                    <div class="flex items-center gap-2 mb-4 text-indigo-600 dark:text-indigo-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">badge</span>
                        <h3 class="{{ $sectionTitleCls }}">Identitas Pelanggan</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label class="{{ $labelCls }}">Nama Lengkap <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="name" placeholder="Contoh: Budi Santoso" class="{{ $inputCls }}">
                            @error('name') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Nomor HP <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="phone" placeholder="081234567890" class="{{ $inputCls }}">
                            @error('phone') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Email (Opsional)</label>
                            <input type="email" wire:model="email" placeholder="budi@example.com" class="{{ $inputCls }}">
                            @error('email') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label class="{{ $labelCls }}">Alamat Pemasangan</label>
                            <textarea wire:model="address" placeholder="Masukkan alamat lengkap" rows="2" class="{{ $inputCls }}"></textarea>
                            @error('address') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <x-forms.coordinate-picker latModel="latitude" lngModel="longitude" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="{{ $labelCls }}">Catatan Khusus</label>
                            <textarea wire:model="notes" placeholder="Catatan tambahan (opsional)" rows="2" class="{{ $inputCls }}"></textarea>
                        </div>
                    </div>
                </div>
            @endif

            {{-- ===== STEP 2: Akun Portal & WhatsApp ===== --}}
            @if($currentStep === 2)
                <div>
                    <div class="flex items-center gap-2 mb-4 text-blue-600 dark:text-blue-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">smartphone</span>
                        <h3 class="{{ $sectionTitleCls }}">Akun Portal Pelanggan & WhatsApp</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="{{ $labelCls }} mb-0">Password Portal Pelanggan (App / Web)</label>
                                <button type="button" wire:click="generatePortalPassword" class="inline-flex items-center gap-1 px-2 py-1 bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 text-xs font-medium rounded-md hover:bg-blue-100 dark:hover:bg-blue-900/50 transition-colors cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">autorenew</span>
                                    Generate Acak
                                </button>
                            </div>
                            <input type="text" wire:model="portal_password" id="wizard-portal-password" placeholder="Kosongkan untuk otomatis"
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all font-mono">
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Digunakan pelanggan untuk login ke aplikasi <strong>dsBilling Client</strong> & Web Portal (ID Pelanggan dibuat otomatis saat disimpan).</p>
                            @error('portal_password') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="flex items-center">
                            <label class="flex items-start gap-3 p-3.5 w-full rounded-xl bg-emerald-50/70 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/60 cursor-pointer select-none">
                                <input type="checkbox" wire:model="send_whatsapp" class="mt-0.5 h-4 w-4 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                <div>
                                    <span class="block text-sm font-semibold text-emerald-900 dark:text-emerald-300">Kirim Kredensial ke WhatsApp Pelanggan</span>
                                    <span class="block text-xs text-emerald-700 dark:text-emerald-400/90 mt-0.5">Otomatis mengirim pesan selamat datang beserta ID Pelanggan & Password Portal ke Nomor HP saat disimpan.</span>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            @endif

            {{-- ===== STEP 3: Paket & Kredensial ===== --}}
            @if($currentStep === 3)
                <div>
                    <div class="flex items-center gap-2 mb-4 text-emerald-600 dark:text-emerald-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">router</span>
                        <h3 class="{{ $sectionTitleCls }}">{{ $service_type === 'hotspot' ? 'Paket & Kredensial Hotspot' : 'Paket & Kredensial PPPoE' }}</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label class="{{ $labelCls }}">Metode Login</label>
                            <select wire:model.live="login_method" class="{{ $inputCls }} cursor-pointer">
                                <option value="username_and_password">Username & Password</option>
                                <option value="username_only">Username = Password</option>
                            </select>
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Username <span class="text-red-500">*</span></label>
                            <input type="text" wire:model="username" placeholder="Contoh: budi_net" class="{{ $inputCls }}">
                            @error('username') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        @if($login_method !== 'username_only')
                            <div>
                                <label class="{{ $labelCls }}">Password</label>
                                <input type="text" wire:model="password" placeholder="Minimal 6 karakter" class="{{ $inputCls }}">
                                @error('password') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        @endif
                        <div>
                            <label class="{{ $labelCls }}">Router NAS</label>
                            <select wire:model="router_id" class="{{ $inputCls }} cursor-pointer">
                                <option value="">-- Pilih Router --</option>
                                @foreach($routers as $router)
                                    <option value="{{ $router->id }}">{{ $router->name }}</option>
                                @endforeach
                            </select>
                            @error('router_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Profil / Paket Internet <span class="text-red-500">*</span></label>
                            <select wire:model="service_profile_id" class="{{ $inputCls }} cursor-pointer">
                                <option value="">-- Pilih Profil Paket --</option>
                                @foreach($serviceProfiles as $profile)
                                    <option value="{{ $profile->id }}">{{ $profile->name }} ({{ $profile->download_speed }}/{{ $profile->upload_speed }} Mbps) - {{ $profile->base_price ? 'Rp ' . number_format($profile->base_price, 0, ',', '.') : 'Gratis' }}</option>
                                @endforeach
                            </select>
                            @error('service_profile_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>
            @endif

            {{-- ===== STEP 4: Jaringan & Perangkat ===== --}}
            @if($currentStep === 4)
                @if($service_type === 'pppoe')
                    <div>
                        <div class="flex items-center gap-2 mb-4 text-slate-600 dark:text-slate-300">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">settings_ethernet</span>
                            <h3 class="{{ $sectionTitleCls }}">Jaringan & Perangkat (Opsional)</h3>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="{{ $labelCls }}">IP Address Khusus (Static IP)</label>
                                <input type="text" wire:model="static_ip" placeholder="Kosongkan untuk otomatis dari Pool" class="{{ $inputCls }}">
                                @error('static_ip') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">MAC Address / Caller ID</label>
                                <input type="text" wire:model="mac_address" placeholder="Contoh: 00:11:22:33:44:55" class="{{ $inputCls }}">
                                @error('mac_address') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">Data ODP (Kotak Tiang)</label>
                                <div class="flex gap-2">
                                    <select wire:model.live="odp_id" class="{{ $inputCls }} cursor-pointer">
                                        <option value="">-- Pilih ODP --</option>
                                        @foreach($odps as $odp)
                                            <option value="{{ $odp->id }}">{{ $odp->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" wire:model="port_number" placeholder="Port" title="Port Number"
                                           class="w-24 px-3 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
                                </div>
                                @error('odp_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                @error('port_number') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">ONU / Serial Number Modem</label>
                                <input type="text" wire:model="onu_id" placeholder="Contoh: ZTEG12345678" class="{{ $inputCls }}">
                                @error('onu_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div class="grid grid-cols-2 gap-3 md:col-span-2">
                                <div>
                                    <label class="{{ $labelCls }}">Dropcore (meter)</label>
                                    <input type="number" step="0.01" min="0" wire:model="dropcore_meters" placeholder="0" class="{{ $inputCls }}">
                                    @error('dropcore_meters') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">Fast Connector (pcs)</label>
                                    <input type="number" min="0" wire:model="fast_connector_qty" placeholder="0" class="{{ $inputCls }}">
                                    @error('fast_connector_qty') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 md:col-span-2">Material ini otomatis dipotong dari stok tangan (custody) Anda bila cocok.</p>
                        </div>
                    </div>
                @else
                    <div class="flex flex-col items-center text-center gap-2 py-8">
                        <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600" translate="no" style="font-size:44px">wifi</span>
                        <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">Tidak ada konfigurasi perangkat untuk layanan Hotspot</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md">Akun hotspot cukup menggunakan username &amp; password di langkah sebelumnya. Lanjutkan ke langkah Tagihan.</p>
                    </div>
                @endif
            @endif

            {{-- ===== STEP 5: Tagihan & Aktivasi ===== --}}
            @if($currentStep === 5)
                <div>
                    <div class="flex items-center gap-2 mb-4 text-amber-500 dark:text-amber-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">payments</span>
                        <h3 class="{{ $sectionTitleCls }}">Tagihan & Aktivasi</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="{{ $labelCls }}">Tipe Penagihan (Billing Cycle)</label>
                            <select wire:model="billing_cycle" class="{{ $inputCls }} cursor-pointer">
                                <option value="monthly">Bulanan (Standard)</option>
                                <option value="prepaid">Prabayar (Bayar di Depan)</option>
                                <option value="postpaid">Pascabayar (Pakai Baru Bayar)</option>
                            </select>
                            @error('billing_cycle') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Biaya Instalasi (Setup Fee)</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-500 dark:text-slate-400">Rp</span>
                                <input type="number" wire:model="setup_fee" placeholder="0" class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
                            </div>
                            @error('setup_fee') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Tanggal Aktivasi</label>
                            <input type="date" wire:model="activation_date" class="{{ $inputCls }} cursor-pointer">
                            @error('activation_date') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">Status Awal</label>
                            <select wire:model="status" class="{{ $inputCls }} cursor-pointer">
                                <option value="active">Aktif</option>
                                <option value="inactive">Nonaktif</option>
                            </select>
                            @error('status') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        @if($showOwnershipFields)
                            <div class="md:col-span-2 pt-2 border-t border-slate-100 dark:border-slate-700/50">
                                <div class="flex items-center gap-2 mb-3 text-slate-600 dark:text-slate-300">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">groups</span>
                                    <h3 class="{{ $sectionTitleCls }}">Kepemilikan (Opsional)</h3>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                    <div>
                                        <label class="{{ $labelCls }}">Reseller / Mitra</label>
                                        <select wire:model="reseller_id" class="{{ $inputCls }} cursor-pointer">
                                            <option value="">Milik Pusat (Owner)</option>
                                            @foreach($resellers as $reseller)
                                                <option value="{{ $reseller->id }}">{{ $reseller->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('reseller_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $labelCls }}">Sales / Agen</label>
                                        <select wire:model="sales_id" class="{{ $inputCls }} cursor-pointer">
                                            <option value="">-- Tidak ditunjuk --</option>
                                            @foreach($salesOptions as $sales)
                                                <option value="{{ $sales->id }}">{{ $sales->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('sales_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $labelCls }}">Area / Cabang</label>
                                        <select wire:model="branch_id" class="{{ $inputCls }} cursor-pointer">
                                            <option value="">-- Tidak ditentukan --</option>
                                            @foreach($branches as $branch)
                                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('branch_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- ===== STEP 6: Review & Konfirmasi ===== --}}
            @if($currentStep === 6)
                <div>
                    <div class="flex items-center gap-2 mb-4 text-indigo-600 dark:text-indigo-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">fact_check</span>
                        <h3 class="{{ $sectionTitleCls }}">Review & Konfirmasi</h3>
                    </div>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                        <div class="sm:col-span-2 flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Jenis Layanan</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 uppercase">{{ $service_type }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Nama Pelanggan</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $name ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Nomor HP</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $phone ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Username</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 font-mono text-right">{{ $username ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Paket</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $serviceProfiles->firstWhere('id', $service_profile_id)?->name ?? '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Alamat</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $address ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Tanggal Aktivasi</dt>
                            <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $activation_date ?: '-' }}</dd>
                        </div>
                        @if($service_type === 'pppoe')
                            <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                                <dt class="text-slate-500 dark:text-slate-400">ODP / Port</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">{{ $odps->firstWhere('id', $odp_id)?->name ?? '-' }} {{ $port_number ? '/ ' . $port_number : '' }}</dd>
                            </div>
                            <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                                <dt class="text-slate-500 dark:text-slate-400">ONU SN</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100 font-mono text-right">{{ $onu_id ?: '-' }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                            <dt class="text-slate-500 dark:text-slate-400">Kirim WhatsApp</dt>
                            <dd class="font-semibold {{ $send_whatsapp ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }} text-right">{{ $send_whatsapp ? 'Ya' : 'Tidak' }}</dd>
                        </div>
                        @if($showOwnershipFields)
                            <div class="flex justify-between gap-4 border-b border-slate-100 dark:border-slate-700/50 pb-2">
                                <dt class="text-slate-500 dark:text-slate-400">Kepemilikan</dt>
                                <dd class="font-semibold text-slate-800 dark:text-slate-100 text-right">
                                    {{ $reseller_id ? ($resellers->firstWhere('id', $reseller_id)?->name ?? '-') : 'Milik Pusat' }}
                                    @if($branch_id) &middot; {{ $branches->firstWhere('id', $branch_id)?->name ?? '' }} @endif
                                    @if($sales_id) &middot; Sales: {{ $salesOptions->firstWhere('id', $sales_id)?->name ?? '-' }} @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-4">Periksa kembali data di atas. Menekan <strong>Aktivasi Sekarang</strong> akan langsung membuat pelanggan, layanan, dan tagihan pertama.</p>
                </div>
            @endif

            {{-- ===== STEP 7: Hasil ===== --}}
            @if($currentStep === 7)
                <div class="text-center space-y-4 py-4">
                    <div class="w-16 h-16 mx-auto rounded-full bg-emerald-50 dark:bg-emerald-900/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:34px">check_circle</span>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100">Pelanggan Berhasil Diaktivasi</h3>
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $result['customer_name'] ?? '' }} — {{ strtoupper($result['service_type'] ?? '') }}</p>
                    </div>
                    <div class="max-w-md mx-auto text-left bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-xl p-4 space-y-2 text-sm">
                        <div class="flex justify-between gap-4"><span class="text-slate-500 dark:text-slate-400">ID Pelanggan</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $result['customer_code'] ?? '-' }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-slate-500 dark:text-slate-400">Username Layanan</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $result['username'] ?? '-' }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-slate-500 dark:text-slate-400">Password Layanan</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $result['password'] ?? '-' }}</span></div>
                        <div class="flex justify-between gap-4"><span class="text-slate-500 dark:text-slate-400">Password Portal</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-100">{{ $result['portal_password'] ?? '-' }}</span></div>
                    </div>
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-2 pt-2">
                        <a href="{{ route($exitRoute) }}" class="inline-flex w-full sm:w-auto justify-center items-center gap-2 px-5 py-2.5 min-h-11 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-sm transition-all cursor-pointer">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">group</span>
                            Lihat Daftar Pelanggan
                        </a>
                        <button type="button" wire:click="resetWizard" class="inline-flex w-full sm:w-auto justify-center items-center gap-2 px-5 py-2.5 min-h-11 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-semibold rounded-xl transition-colors cursor-pointer">
                            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">add</span>
                            Tambah Pelanggan Lain
                        </button>
                    </div>
                </div>
            @endif
        </div>

        {{-- ========================= FOOTER NAV ========================= --}}
        @if($currentStep < 7)
            <div class="bg-slate-50 dark:bg-slate-900/50 p-4 border-t border-slate-200 dark:border-slate-700 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    @if($currentStep > 1)
                        <button type="button" wire:click="previousStep" class="inline-flex w-full sm:w-auto justify-center items-center px-4 py-2 min-h-11 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg transition-colors cursor-pointer">
                            <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">arrow_back</span>
                            Kembali
                        </button>
                    @else
                        <a href="{{ route($exitRoute) }}" class="inline-flex w-full sm:w-auto justify-center items-center px-4 py-2 min-h-11 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg transition-colors cursor-pointer">
                            <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">close</span>
                            Batal
                        </a>
                    @endif
                </div>
                <div>
                    @if($currentStep < 6)
                        <button type="button" wire:click="nextStep" wire:loading.attr="disabled" wire:target="nextStep" class="inline-flex w-full sm:w-auto justify-center items-center gap-2 px-5 py-2.5 min-h-11 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-xl shadow-sm transition-all cursor-pointer">
                            <span wire:loading.remove wire:target="nextStep">Lanjut</span>
                            <span wire:loading wire:target="nextStep">Memproses...</span>
                            <span wire:loading.remove wire:target="nextStep" class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">arrow_forward</span>
                        </button>
                    @else
                        <button type="button" wire:click="submit" wire:loading.attr="disabled" wire:target="submit" class="inline-flex w-full sm:w-auto justify-center items-center gap-2 px-5 py-2.5 min-h-11 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold rounded-xl shadow-sm transition-all cursor-pointer">
                            <span wire:loading.remove wire:target="submit" class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">bolt</span>
                            <span wire:loading wire:target="submit" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:18px">autorenew</span>
                            <span wire:loading.remove wire:target="submit">Aktivasi Sekarang</span>
                            <span wire:loading wire:target="submit">Memproses...</span>
                        </button>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('livewire:initialized', () => {
        Livewire.on('toast', (data) => {
            let detail = Array.isArray(data) ? data[0] : data;
            if (detail.type === 'success') {
                Swal.fire({
                    title: 'Berhasil!',
                    html: detail.message,
                    icon: 'success',
                    width: 'min(28em, calc(100vw - 2rem))',
                    customClass: { popup: 'rounded-xl shadow-xl' },
                    confirmButtonColor: '#4f46e5',
                    confirmButtonText: 'OK'
                });
            } else {
                Swal.fire({
                    title: 'Perhatian!',
                    html: detail.message,
                    icon: 'warning',
                    width: 'min(24em, calc(100vw - 2rem))',
                    customClass: { popup: 'rounded-xl shadow-xl' },
                    confirmButtonColor: '#eab308'
                });
            }
        });
    });
</script>
