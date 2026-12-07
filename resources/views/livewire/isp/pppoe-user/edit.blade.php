@section('page_title')
    <span class="material-symbols-outlined notranslate text-indigo-500" translate="no" style="font-size:24px">edit</span>
    <span class="text-lg">Edit PPPoE: {{ $username ?? 'User' }}</span>
@endsection

<div class="space-y-5 pb-10 max-w-4xl" x-data x-on:open-wa-url.window="window.open($event.detail.url, '_blank')">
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
    @if(session('info'))
        <div class="flex items-center gap-3 px-4 py-3 bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-700 rounded-xl text-blue-700 dark:text-blue-400 text-sm font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">info</span>
            {{ session('info') }}
        </div>
    @endif

    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
        <form wire:submit.prevent="save">
            <div class="p-4 space-y-8">
                <!-- Section 1: Identitas Pelanggan -->
                <div>
                    <div class="flex items-center gap-2 mb-4 text-indigo-600 dark:text-indigo-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">badge</span>
                        <h3 class="text-base font-bold uppercase tracking-wider">Identitas Pelanggan</h3>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Nama Lengkap</label>
                            <input type="text" wire:model="name" placeholder="Contoh: Budi Santoso" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('name') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Nomor HP</label>
                            <input type="text" wire:model="phone" placeholder="081234567890" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('phone') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Email (Opsional)</label>
                            <input type="email" wire:model="email" placeholder="budi@example.com" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('email') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Owner / Reseller Mitra</label>
                            <select wire:model="reseller_id" 
                                    class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                <option value="">Kantor Pusat (HQ)</option>
                                @foreach($resellers as $reseller)
                                    <option value="{{ $reseller->id }}">{{ $reseller->name }}</option>
                                @endforeach
                            </select>
                            @error('reseller_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror

                            @if($siblingServicesCount > 0)
                                <div class="mt-3 p-3.5 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60 space-y-3">
                                    <div class="flex items-start gap-2.5">
                                        <span class="material-symbols-outlined notranslate text-amber-600 dark:text-amber-400 mt-0.5" translate="no" style="font-size:18px">warning</span>
                                        <div class="text-xs text-amber-900 dark:text-amber-200 leading-relaxed">
                                            <strong>Perhatian: ID Pelanggan {{ $customerDisplayId }} dipakai bersama!</strong><br>
                                            Akun ini terhubung ke pelanggan yang sama dengan {{ $siblingServicesCount }} layanan lain:
                                            <span class="font-mono font-semibold">{{ implode(', ', $siblingUsernames) }}</span>.<br>
                                            Secara default, perubahan <strong>Owner/Reseller</strong> di sini hanya berlaku untuk akun <strong>{{ $username }}</strong> saja.
                                        </div>
                                    </div>

                                    <label class="flex items-center gap-2 text-xs font-medium text-amber-900 dark:text-amber-200 cursor-pointer">
                                        <input type="checkbox" wire:model="apply_reseller_to_all_services" class="h-4 w-4 rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                                        <span>Terapkan perubahan Reseller ke semua akun di bawah ID {{ $customerDisplayId }}</span>
                                    </label>

                                    <div class="pt-2 border-t border-amber-200/80 dark:border-amber-800/50 space-y-2">
                                        <p class="text-xs font-semibold text-amber-900 dark:text-amber-200">
                                            Atau pisahkan <span class="font-mono">{{ $username }}</span> menjadi Pelanggan Baru (ID Pelanggan tersendiri):
                                        </p>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <input type="text" wire:model="split_name" placeholder="Nama Pelanggan Baru"
                                                   class="px-3 py-2 bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 rounded-lg text-xs text-slate-700 dark:text-slate-100">
                                            <input type="text" wire:model="split_phone" placeholder="No. HP Baru (opsional)"
                                                   class="px-3 py-2 bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 rounded-lg text-xs text-slate-700 dark:text-slate-100">
                                            <button type="button" wire:click="splitToNewCustomer" wire:loading.attr="disabled"
                                                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">call_split</span>
                                                <span wire:loading.remove wire:target="splitToNewCustomer">Pisahkan ke ID Baru</span>
                                                <span wire:loading wire:target="splitToNewCustomer">Memproses...</span>
                                            </button>
                                        </div>
                                        @error('split_name') <span class="text-red-500 text-xs block">{{ $message }}</span> @enderror
                                        @error('split_phone') <span class="text-red-500 text-xs block">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Alamat Pemasangan</label>
                            <textarea wire:model="address" placeholder="Masukkan alamat lengkap" rows="2" 
                                      class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100"></textarea>
                            @error('address') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <x-forms.coordinate-picker latModel="latitude" lngModel="longitude" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Catatan Khusus</label>
                            <textarea wire:model="notes" placeholder="Catatan tambahan (opsional)" rows="2" 
                                      class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100"></textarea>
                            @error('notes') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-700/50">

                <!-- Section 1B: Akun Portal Pelanggan & Kirim WhatsApp -->
                <div>
                    <div class="flex items-center gap-2 mb-4 text-blue-600 dark:text-blue-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">smartphone</span>
                        <h3 class="text-base font-bold uppercase tracking-wider">Akun Portal Pelanggan & WhatsApp</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">ID / Username Login Portal</label>
                            <div class="relative">
                                <input type="text" wire:model="portal_username" id="edit-portal-username" readonly
                                       class="w-full pl-4 pr-10 py-2.5 bg-slate-100 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 font-mono cursor-default">
                                <button type="button" onclick="window.copyToClipboard(document.getElementById('edit-portal-username').value, 'ID Portal disalin!')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-blue-500 cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Pelanggan juga dapat login memakai Nomor HP atau Username PPPoE.</p>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Password Baru Portal (Opsional)</label>
                                <button type="button" wire:click="generatePortalPassword" class="inline-flex items-center gap-1 px-2 py-1 bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 text-xs font-medium rounded-md hover:bg-blue-100 dark:hover:bg-blue-900/50 transition-colors cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">autorenew</span>
                                    Generate Baru
                                </button>
                            </div>
                            <div class="relative">
                                <input type="text" wire:model="portal_password" id="edit-portal-password" placeholder="Kosongkan jika tidak diubah"
                                       class="w-full pl-4 pr-10 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all font-mono">
                                <button type="button" onclick="window.copyToClipboard(document.getElementById('edit-portal-password').value, 'Password portal disalin!')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-blue-500 cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                                </button>
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Jika dikosongkan lalu klik tombol Kirim WA di bawah, sistem otomatis membuat password baru.</p>
                            @error('portal_password') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800/60">
                            <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="checkbox" wire:model="send_whatsapp_on_save" class="h-4 w-4 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                <span class="text-xs sm:text-sm font-medium text-emerald-900 dark:text-emerald-300">Ikut kirim ke WhatsApp saat klik Simpan Perubahan</span>
                            </label>

                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" wire:click="sendPortalWhatsApp" wire:loading.attr="disabled"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-semibold rounded-lg shadow-sm transition-all cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">send</span>
                                    <span wire:loading.remove wire:target="sendPortalWhatsApp">Simpan & Kirim via WA Gateway</span>
                                    <span wire:loading wire:target="sendPortalWhatsApp">Mengirim WA...</span>
                                </button>

                                <button type="button" wire:click="openManualWhatsapp" wire:loading.attr="disabled"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white dark:bg-slate-800 border border-emerald-300 dark:border-emerald-700 hover:bg-emerald-50 dark:hover:bg-slate-700 text-emerald-700 dark:text-emerald-400 text-xs font-semibold rounded-lg transition-all cursor-pointer">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">open_in_new</span>
                                    <span>Kirim Manual (WA Web)</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-700/50">

                <!-- Section 2: Login PPPoE -->
                <div>
                    <div class="flex items-center gap-2 mb-4 text-emerald-600 dark:text-emerald-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">router</span>
                        <h3 class="text-base font-bold uppercase tracking-wider">Kredensial Radius</h3>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Username PPPoE</label>
                            <div class="relative">
                                <input type="text" wire:model="username" id="edit-username" placeholder="Contoh: budi_net" 
                                       class="w-full pl-4 pr-10 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                                <button type="button" onclick="window.copyToClipboard(document.getElementById('edit-username').value, 'Username disalin!')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-indigo-500">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                                </button>
                            </div>
                            @error('username') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Password</label>
                            <div class="relative">
                                <input type="text" wire:model="password" id="edit-password" placeholder="Minimal 6 karakter" 
                                       class="w-full pl-4 pr-10 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                                <button type="button" onclick="window.copyToClipboard(document.getElementById('edit-password').value, 'Password disalin!')" class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-indigo-500">
                                    <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">content_copy</span>
                                </button>
                            </div>
                            @error('password') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Router NAS</label>
                            <select wire:model="router_id" 
                                    class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                <option value="">-- Pilih Router --</option>
                                @foreach($routers as $router)
                                    <option value="{{ $router->id }}">{{ $router->name }}</option>
                                @endforeach
                            </select>
                            @error('router_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Profil / Paket Internet</label>
                            <select wire:model="service_profile_id" 
                                    class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                <option value="">-- Pilih Profil Paket --</option>
                                @foreach($serviceProfiles as $profile)
                                    <option value="{{ $profile->id }}">{{ $profile->name }} ({{ $profile->download_speed }}/{{ $profile->upload_speed }} Mbps) - {{ $profile->base_price ? 'Rp ' . number_format($profile->base_price, 0, ',', '.') : 'Gratis' }}</option>
                                @endforeach
                            </select>
                            @error('service_profile_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2 mt-2">
                            <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-200 border-b border-slate-200 dark:border-slate-700 pb-2 mb-4">Pengaturan Lanjutan Jaringan (Opsional)</h4>
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">IP Address Khusus (Static IP)</label>
                                <button type="button" wire:click="showUsedIps" class="inline-flex items-center px-2 py-1 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 text-xs font-medium rounded-md hover:bg-indigo-100 dark:bg-indigo-900/50 dark:hover:bg-indigo-900/50 transition-colors">
                                    <span class="material-symbols-outlined notranslate mr-1" translate="no" style="font-size:14px">search</span>
                                    Cek IP Terpakai
                                </button>
                            </div>
                            <input type="text" wire:model="static_ip" placeholder="Kosongkan untuk otomatis dari Pool" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('static_ip') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">MAC Address / Caller ID</label>
                            <input type="text" wire:model="mac_address" placeholder="Contoh: 00:11:22:33:44:55" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('mac_address') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Data ODP (Kotak Tiang)</label>
                            <div class="flex gap-2">
                                <select wire:model="odp_id" 
                                        class="flex-1 px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                    <option value="">-- Pilih ODP --</option>
                                    @foreach($odps as $odp)
                                        <option value="{{ $odp->id }}">{{ $odp->name }}</option>
                                    @endforeach
                                </select>
                                <input type="number" wire:model="port_number" placeholder="Port" title="Port Number" 
                                       class="w-24 px-3 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            @error('odp_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                            @error('port_number') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">ONU / Serial Number Modem</label>
                            <input type="text" wire:model="onu_id" placeholder="Contoh: ZTEG12345678" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('onu_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-700/50">

                <!-- Section 3: Tagihan & Aktivasi -->
                <div>
                    <div class="flex items-center gap-2 mb-4 text-amber-500 dark:text-amber-400">
                        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">payments</span>
                        <h3 class="text-base font-bold uppercase tracking-wider">Tagihan & Aktivasi</h3>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Tipe Penagihan (Billing Cycle)</label>
                            <select wire:model="billing_cycle" 
                                    class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                <option value="monthly">Bulanan (Standard)</option>
                                <option value="prepaid">Prabayar (Bayar di Depan)</option>
                                <option value="postpaid">Pascabayar (Pakai Baru Bayar)</option>
                            </select>
                            @error('billing_cycle') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Biaya Instalasi (Setup Fee)</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-500 dark:text-slate-400">Rp</span>
                                <input type="number" wire:model="setup_fee" placeholder="0" 
                                       class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            </div>
                            @error('setup_fee') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Tanggal Aktivasi</label>
                            <input type="date" wire:model="activation_date" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                            @error('activation_date') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Tanggal Jatuh Tempo</label>
                            <input type="date" wire:model="due_date" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all cursor-pointer dark:bg-slate-900 dark:text-slate-100">
                            @error('due_date') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Alasan Perubahan Jatuh Tempo</label>
                            <input type="text" wire:model="due_date_reason" placeholder="Contoh: Permintaan pelanggan geser tanggal gajian" 
                                   class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all dark:bg-slate-900 dark:text-slate-100">
                            @error('due_date_reason') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-1.5">Status Awal</label>
                            <select wire:model="status" 
                                    class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer transition-all dark:bg-slate-900 dark:text-slate-100">
                                <option value="active">Aktif</option>
                                <option value="inactive">Nonaktif</option>
                            </select>
                            @error('status') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-slate-50 dark:bg-slate-900/50 p-4 border-t border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
                <a href="{{ route('isp.pppoe-users.index') }}" class="inline-flex items-center px-4 py-2 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-sm font-medium rounded-lg transition-colors cursor-pointer">
                    <span class="material-symbols-outlined notranslate mr-1.5" translate="no" style="font-size:18px">arrow_back</span>
                    Kembali
                </a>
                <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-lg shadow-sm shadow-indigo-200 dark:shadow-none transition-all cursor-pointer">
                    <span wire:loading.remove wire:target="save" class="material-symbols-outlined notranslate text-[18px]">save</span>
                    <svg wire:loading wire:target="save" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                    <span wire:loading wire:target="save">Menyimpan...</span>
                </button>
            </div>
        </form>
    </div>
</div>
