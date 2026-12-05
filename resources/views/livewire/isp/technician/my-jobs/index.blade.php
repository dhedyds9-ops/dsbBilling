<div class="space-y-3.5 pb-6">
    @section('header_title', 'Tugas Saya')

    {{-- Flash Message --}}
    @if(session()->has('success'))
        <div class="p-3 bg-emerald-500 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-sm">
            <span class="material-symbols-outlined text-sm">check_circle</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session()->has('error'))
        <div class="p-3 bg-rose-500 text-white rounded-xl text-xs font-semibold flex items-center gap-2 shadow-sm">
            <span class="material-symbols-outlined text-sm">error</span>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Hero Banner --}}
    <div class="p-4 sm:p-5 rounded-2xl shadow-lg relative overflow-hidden text-white"
         style="background: linear-gradient(135deg, #4f46e5 0%, #1d4ed8 100%) !important; color: #ffffff !important;">
        <div class="absolute top-0 right-0 opacity-10 pointer-events-none">
            <span class="material-symbols-outlined" style="font-size:130px">engineering</span>
        </div>
        <div class="relative z-10">
            <p class="text-indigo-200 text-xs font-semibold mb-1">Daftar tiket gangguan, instalasi (PSB) & survey lapangan</p>
            <div class="grid grid-cols-2 gap-3 mt-3">
                <button wire:click="switchTab('active')" type="button" class="bg-white/20 dark:bg-slate-800/20 hover:bg-white/30 rounded-xl p-3 flex items-center justify-between text-left transition-all {{ $activeTab === 'active' ? 'ring-2 ring-white' : '' }}">
                    <div>
                        <p class="text-xs text-indigo-100 font-medium">Tugas Aktif</p>
                        <h3 class="text-2xl font-black mt-0.5">{{ $stats['active'] ?? 0 }}</h3>
                    </div>
                    <span class="material-symbols-outlined opacity-80" style="font-size:28px">pending_actions</span>
                </button>
                <button wire:click="switchTab('history')" type="button" class="bg-white/20 dark:bg-slate-800/20 hover:bg-white/30 rounded-xl p-3 flex items-center justify-between text-left transition-all {{ $activeTab === 'history' ? 'ring-2 ring-white' : '' }}">
                    <div>
                        <p class="text-xs text-indigo-100 font-medium">Riwayat Selesai</p>
                        <h3 class="text-2xl font-black mt-0.5">{{ $stats['history'] ?? 0 }}</h3>
                    </div>
                    <span class="material-symbols-outlined opacity-80" style="font-size:28px">check_circle</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Main Tabs --}}
    <div class="bg-slate-200/70 dark:bg-slate-800 p-1 rounded-xl flex items-center shadow-inner">
        <button wire:click="switchTab('active')" type="button"
                class="flex-1 py-2.5 rounded-lg text-xs font-bold transition-all duration-200 flex items-center justify-center gap-1.5
                       {{ $activeTab === 'active' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 dark:text-slate-400' }}">
            <span class="material-symbols-outlined text-sm">schedule</span>
            <span>Tugas Aktif ({{ $stats['active'] ?? 0 }})</span>
        </button>
        <button wire:click="switchTab('history')" type="button"
                class="flex-1 py-2.5 rounded-lg text-xs font-bold transition-all duration-200 flex items-center justify-center gap-1.5
                       {{ $activeTab === 'history' ? 'bg-white dark:bg-slate-900 text-emerald-600 dark:text-emerald-400 shadow-sm' : 'text-slate-500 dark:text-slate-400' }}">
            <span class="material-symbols-outlined text-sm">history</span>
            <span>Riwayat ({{ $stats['history'] ?? 0 }})</span>
        </button>
    </div>

    {{-- Filter Scope (Hanya untuk Admin / Pengawas) --}}
    @if(!empty($isAdmin))
        <div class="flex items-center justify-between bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-2 rounded-2xl shadow-sm text-xs">
            <span class="font-bold text-slate-600 dark:text-slate-400 pl-1 flex items-center gap-1.5 text-[11px]">
                <span class="material-symbols-outlined text-sm text-indigo-500">filter_alt</span>
                <span>Tampilan Tugas:</span>
            </span>
            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl">
                <button type="button" wire:click="setScope('my')"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition-all {{ $scope === 'my' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 dark:text-slate-400' }}">
                    Tugas Saya
                </button>
                <button type="button" wire:click="setScope('all')"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition-all {{ $scope === 'all' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-sm' : 'text-slate-500 dark:text-slate-400' }}">
                    Semua Tugas
                </button>
            </div>
        </div>
    @endif

    {{-- Sub Filters: Tipe Pekerjaan --}}
    <div class="flex items-center gap-2 overflow-x-auto pb-1 text-xs -mx-4 px-4 scrollbar-none">
        <button wire:click="filterJobType('all')" type="button"
                class="px-3.5 py-1.5 rounded-full font-bold transition-colors whitespace-nowrap shrink-0
                       {{ $jobType === 'all' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
            Semua ({{ $activeTab === 'active' ? ($stats['active'] ?? 0) : ($stats['history'] ?? 0) }})
        </button>
        <button wire:click="filterJobType('installation')" type="button"
                class="px-3.5 py-1.5 rounded-full font-bold transition-colors whitespace-nowrap shrink-0 inline-flex items-center gap-1
                       {{ $jobType === 'installation' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
            <span class="material-symbols-outlined text-sm">build_circle</span>
            Instalasi ({{ $activeTab === 'active' ? ($stats['active_installations'] ?? 0) : ($stats['history_installations'] ?? 0) }})
        </button>
        <button wire:click="filterJobType('ticket')" type="button"
                class="px-3.5 py-1.5 rounded-full font-bold transition-colors whitespace-nowrap shrink-0 inline-flex items-center gap-1
                       {{ $jobType === 'ticket' ? 'bg-amber-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
            <span class="material-symbols-outlined text-sm">build</span>
            Gangguan ({{ $activeTab === 'active' ? ($stats['active_tickets'] ?? 0) : ($stats['history_tickets'] ?? 0) }})
        </button>
        <button wire:click="filterJobType('maintenance')" type="button"
                class="px-3.5 py-1.5 rounded-full font-bold transition-colors whitespace-nowrap shrink-0 inline-flex items-center gap-1
                       {{ $jobType === 'maintenance' ? 'bg-sky-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
            <span class="material-symbols-outlined text-sm">engineering</span>
            Maintenance ({{ $activeTab === 'active' ? ($stats['active_maintenances'] ?? 0) : ($stats['history_maintenances'] ?? 0) }})
        </button>
        <button wire:click="filterJobType('survey')" type="button"
                class="px-3.5 py-1.5 rounded-full font-bold transition-colors whitespace-nowrap shrink-0 inline-flex items-center gap-1
                       {{ $jobType === 'survey' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700' }}">
            <span class="material-symbols-outlined text-sm">radar</span>
            Survey ({{ $activeTab === 'active' ? ($stats['active_surveys'] ?? 0) : ($stats['history_surveys'] ?? 0) }})
        </button>
    </div>

    {{-- Search Bar --}}
    <div class="relative">
        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" style="font-size:20px">search</span>
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama, alamat, username, atau SN ONU..."
               class="w-full pl-11 pr-4 py-3 border border-slate-200 dark:border-slate-700 rounded-2xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 bg-white dark:bg-slate-900 dark:text-slate-100 shadow-sm">
        @if($search)
            <button wire:click="$set('search', '')" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                <span class="material-symbols-outlined text-sm">close</span>
            </button>
        @endif
    </div>

    {{-- Task List --}}
    <div class="space-y-3">
        @forelse($jobs as $job)
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 shadow-sm relative overflow-hidden">
            <div class="absolute left-0 top-0 bottom-0 w-1.5 {{ $job->is_completed ? 'bg-emerald-500' : 'bg-indigo-500' }}"></div>

            {{-- Header: Tanggal & Kategori Badges (Mobile-Responsive Wrapped) --}}
            <div class="flex flex-wrap items-center justify-between gap-1.5 mb-2.5 pb-2.5 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400 text-xs font-semibold">
                    <span class="material-symbols-outlined text-indigo-500 text-sm">event</span>
                    @php
                        $jobDateStr = '-';
                        if (!empty($job->date)) {
                            try {
                                $jobDateStr = \Carbon\Carbon::parse($job->date)->format('d M Y, H:i');
                            } catch (\Throwable) {
                                $jobDateStr = is_string($job->date) ? $job->date : '-';
                            }
                        }
                    @endphp
                    <span>{{ $jobDateStr }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 ml-auto">
                    <span class="px-2 py-0.5 {{ $job->job_type === 'ticket' ? 'bg-rose-50 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300 border border-rose-200 dark:border-rose-800' : ($job->job_type === 'maintenance' ? 'bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300 border border-sky-200 dark:border-sky-800' : ($job->job_type === 'installation' ? 'bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300 border border-blue-200 dark:border-blue-800' : 'bg-purple-50 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300 border border-purple-200 dark:border-purple-800')) }} rounded-lg text-[10px] font-bold uppercase whitespace-nowrap">
                        {{ $job->type_badge }}
                    </span>
                    @if(!empty($job->priority) && $job->priority !== 'normal')
                        @php
                            $prioClass = match(strtolower($job->priority)) {
                                'high', 'tinggi' => 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-950/40 dark:text-orange-300 dark:border-orange-800',
                                'critical', 'urgent', 'kritis' => 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/40 dark:text-red-300 dark:border-red-800',
                                'low', 'rendah' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800',
                                default => 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                            };
                        @endphp
                        <span class="px-2 py-0.5 {{ $prioClass }} rounded-lg text-[10px] font-bold uppercase border whitespace-nowrap">
                            {{ strtoupper($job->priority) }}
                        </span>
                    @endif
                    @if($job->is_completed)
                        <span class="px-2 py-0.5 bg-emerald-50 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 rounded-lg text-[10px] font-bold uppercase whitespace-nowrap">
                            {{ $job->status_label }}
                        </span>
                    @else
                        @if($job->job_type === 'ticket')
                            <button type="button" wire:click="openProgressTicketModal({{ $job->ticket_id }})" title="Klik untuk ubah progress status"
                                    class="px-2 py-0.5 bg-amber-50 dark:bg-amber-900/40 hover:bg-amber-100 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 rounded-lg text-[10px] font-bold uppercase inline-flex items-center gap-0.5 transition-all active:scale-95 whitespace-nowrap">
                                <span class="material-symbols-outlined text-xs">edit</span>
                                <span>{{ $job->status_label }}</span>
                            </button>
                        @else
                            <span class="px-2 py-0.5 bg-amber-50 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 rounded-lg text-[10px] font-bold uppercase whitespace-nowrap">
                                {{ $job->status_label }}
                            </span>
                        @endif
                    @endif
                    @if(!empty($job->sla_due_at))
                        <x-sla.countdown 
                            :due-at="$job->sla_due_at" 
                            :started-at="$job->sla_started_at ?? null" 
                            :sla-status="$job->sla_status ?? 'normal'" 
                            :is-completed="$job->is_completed ?? false" 
                            :compact="true"
                        />
                    @endif
                </div>
            </div>

            {{-- Customer Name & Info --}}
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h4 class="font-black text-base text-slate-900 dark:text-white leading-tight">
                        {{ $job->title }}
                    </h4>
                    @if($job->code && $job->code !== '-')
                        <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                            @if($job->job_type === 'ticket')
                                ID: <span class="font-bold text-slate-700 dark:text-slate-200">#{{ $job->raw_id ?? $job->ticket_id }}</span> &bull; <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ $job->code }}</span>
                            @else
                                ID: <span class="font-bold text-slate-700 dark:text-slate-200">{{ $job->code }}</span>
                            @endif
                        </span>
                    @endif
                </div>
            </div>

            @if(!empty($job->reseller_name))
                <div class="mt-1 flex items-center gap-1.5">
                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/50 border border-purple-200 dark:border-purple-800/60 px-2 py-0.5 rounded-md">
                        <span class="material-symbols-outlined text-[13px] notranslate" translate="no">storefront</span>
                        <span>Mitra / Reseller: <strong>{{ $job->reseller_name }}</strong></span>
                    </span>
                </div>
            @endif

            {{-- Phone --}}
            @if($job->phone && $job->phone !== '-')
                <div class="flex items-center gap-3 mt-1.5 text-xs">
                    <a href="tel:{{ $job->phone }}" class="inline-flex items-center gap-1 text-slate-600 dark:text-slate-300 hover:text-emerald-600">
                        <span class="material-symbols-outlined text-emerald-500 text-sm">call</span>
                        {{ $job->phone }}
                    </a>
                    @php
                        $cleanPhone = preg_replace('/[^0-9]/', '', $job->phone);
                        if (str_starts_with($cleanPhone, '0')) {
                            $cleanPhone = '62' . substr($cleanPhone, 1);
                        }
                    @endphp
                    <a href="https://wa.me/{{ $cleanPhone }}" target="_blank" class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400 hover:underline font-semibold text-[11px]">
                        <span class="material-symbols-outlined text-xs">chat</span>
                        WhatsApp
                    </a>
                </div>
            @endif

            {{-- Address & GPS --}}
            <div class="mt-2 text-slate-500 dark:text-slate-400 text-xs bg-slate-50 dark:bg-slate-800/50 p-2.5 rounded-xl space-y-2">
                <div class="flex items-start gap-1.5">
                    <span class="material-symbols-outlined text-slate-400 mt-0.5 shrink-0 text-sm">location_on</span>
                    <div class="flex-1">
                        <span class="leading-snug block">{{ $job->address }}</span>
                        @if($job->latitude && $job->longitude)
                            <div class="mt-1 flex items-center gap-1.5 text-[11px] font-mono text-emerald-600 dark:text-emerald-400 font-semibold">
                                <span class="material-symbols-outlined text-xs">my_location</span>
                                <span>{{ $job->latitude }}, {{ $job->longitude }}</span>
                            </div>
                        @else
                            <div class="mt-1 text-[11px] text-amber-600 dark:text-amber-400 font-medium">
                                <span>Koordinat GPS belum tersimpan</span>
                            </div>
                        @endif
                    </div>
                </div>

                @if(!empty($job->customer_id))
                    <div class="pt-1.5 border-t border-slate-200/60 dark:border-slate-700/60 flex items-center justify-between gap-2"
                         x-data="{ updating: false }">
                        <span class="text-[10px] text-slate-400 font-medium">Titik Lokasi Rumah:</span>
                        <button type="button"
                                :disabled="updating"
                                @click="
                                    if (!navigator.geolocation) {
                                        alert('Fitur Geolocation tidak didukung di browser ini.');
                                        return;
                                    }
                                    updating = true;
                                    navigator.geolocation.getCurrentPosition(
                                        (pos) => {
                                            $wire.updateCustomerCoordinates({{ $job->customer_id }}, pos.coords.latitude, pos.coords.longitude)
                                                .then(() => { updating = false; })
                                                .catch(() => { updating = false; });
                                        },
                                        (err) => {
                                            updating = false;
                                            alert('Gagal mengambil GPS: ' + err.message + '. Pastikan izin GPS aktif di browser HP.');
                                        },
                                        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                                    );
                                "
                                class="inline-flex items-center gap-1 px-2.5 py-1 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:hover:bg-indigo-900 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 rounded-lg text-[11px] font-bold active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-xs" :class="updating ? 'animate-spin' : ''" x-text="updating ? 'progress_activity' : 'near_me'"></span>
                            <span x-text="updating ? 'Mendeteksi GPS...' : '📍 Update GPS dari HP'"></span>
                        </button>
                    </div>
                @endif
            </div>

            {{-- Ticket / Maintenance Details --}}
            @if(in_array($job->job_type, ['ticket', 'maintenance']))
                <div class="mt-2.5 {{ $job->job_type === 'maintenance' ? 'bg-sky-50/70 dark:bg-sky-950/30 border-sky-200/70 dark:border-sky-800/50' : 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-200/70 dark:border-amber-800/50' }} p-2.5 rounded-xl border text-[11px] space-y-1">
                    <div class="flex items-center gap-1.5 font-bold {{ $job->job_type === 'maintenance' ? 'text-sky-900 dark:text-sky-200' : 'text-amber-900 dark:text-amber-200' }}">
                        <span class="material-symbols-outlined {{ $job->job_type === 'maintenance' ? 'text-sky-600' : 'text-amber-600' }} text-sm">{{ $job->job_type === 'maintenance' ? 'engineering' : 'build' }}</span>
                        <span>{{ $job->job_type === 'maintenance' ? 'Pekerjaan' : 'Subjek' }}: {{ $job->subject }}</span>
                    </div>
                    @if($job->description)
                        <p class="text-slate-600 dark:text-slate-300 text-xs pl-5 leading-relaxed">
                            {{ $job->description }}
                        </p>
                    @endif
                </div>
            @endif

            @if(!empty($job->resolution_notes))
                <div class="mt-2 bg-emerald-50/80 dark:bg-emerald-950/30 p-2.5 rounded-xl border border-emerald-200/70 dark:border-emerald-800/50 text-[11px] space-y-0.5">
                    <div class="flex items-center gap-1.5 font-bold text-emerald-800 dark:text-emerald-300">
                        <span class="material-symbols-outlined text-emerald-600 text-sm">task_alt</span>
                        <span>Catatan Penyelesaian:</span>
                    </div>
                    <p class="text-slate-700 dark:text-slate-300 text-xs pl-5 leading-relaxed">
                        {{ $job->resolution_notes }}
                    </p>
                </div>
            @endif

            @if(!empty($job->photos) && is_array($job->photos))
                <div class="mt-2.5">
                    <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1.5 flex items-center gap-1">
                        <span class="material-symbols-outlined text-xs">photo_library</span>
                        <span>Foto Bukti Pekerjaan ({{ count($job->photos) }}):</span>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach($job->photos as $photoItem)
                            @php
                                $photoPath = '';
                                if (is_string($photoItem)) {
                                    $photoPath = $photoItem;
                                } elseif (is_array($photoItem)) {
                                    $photoPath = $photoItem['url'] ?? $photoItem['path'] ?? $photoItem['file'] ?? (is_string(reset($photoItem)) ? reset($photoItem) : '');
                                } elseif (is_object($photoItem)) {
                                    $photoPath = $photoItem->url ?? $photoItem->path ?? $photoItem->file ?? '';
                                }

                                if (empty($photoPath) || !is_string($photoPath)) {
                                    continue;
                                }

                                $secureUrl = \Illuminate\Support\Str::startsWith($photoPath, ['http://', 'https://', '/technician-portal'])
                                    ? $photoPath
                                    : (\Illuminate\Support\Str::contains($photoPath, 'tickets/') ? route('technician.tickets.photo', ['ticket' => $job->raw_id ?? $job->ticket_id ?? $job->id, 'filename' => basename($photoPath)]) : asset($photoPath));
                            @endphp
                            <a href="{{ $secureUrl }}" target="_blank" class="block aspect-square rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 hover:opacity-90 transition-opacity">
                                <img src="{{ $secureUrl }}" alt="Bukti Lapangan" class="w-full h-full object-cover">
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Installation Technical Details (if any) --}}
            @if($job->job_type === 'installation')
                <div class="mt-2.5 grid grid-cols-2 sm:grid-cols-3 gap-2 bg-slate-50/80 dark:bg-slate-800/40 p-2.5 rounded-xl border border-slate-100 dark:border-slate-800 text-[11px]">
                    @if($job->username)
                        <div>
                            <span class="text-slate-400 block text-[10px] uppercase font-bold">Username</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $job->username }}</span>
                        </div>
                    @endif
                    @if($job->package_name)
                        <div>
                            <span class="text-slate-400 block text-[10px] uppercase font-bold">Paket</span>
                            <span class="font-semibold text-slate-800 dark:text-slate-200 truncate block">{{ $job->package_name }}</span>
                        </div>
                    @endif
                    @if($job->onu_sn)
                        <div class="col-span-2 sm:col-span-1">
                            <span class="text-slate-400 block text-[10px] uppercase font-bold">ONU SN</span>
                            <span class="font-mono text-slate-700 dark:text-slate-300 font-semibold">{{ $job->onu_sn }}</span>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Actions --}}
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if($job->latitude && $job->longitude)
                    <a href="https://maps.google.com/?q={{ $job->latitude }},{{ $job->longitude }}" target="_blank"
                       class="flex-1 py-2 px-3 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 transition-colors">
                        <span class="material-symbols-outlined text-blue-500 text-base">near_me</span>
                        Buka Peta
                    </a>
                @endif

                @if($job->job_type === 'ticket' && !$job->is_completed)
                    @if(in_array(strtolower($job->category ?? ''), ['psb', 'installation', 'pasang baru']))
                        <a href="{{ route('technician.installation.wizard', ['ticket' => $job->ticket_id, 'customer_id' => $job->customer_id]) }}"
                           class="py-2 px-3 bg-[#0866F5] hover:bg-blue-600 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1 shadow-sm active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-base">rocket_launch</span>
                            <span>Aktivasi PSB</span>
                        </a>
                    @endif
                    @if(empty($job->assigned_to))
                        <button wire:click="claimTicket({{ $job->ticket_id }})" type="button"
                                class="py-2 px-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1 shadow-sm active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-base">person_add</span>
                            Ambil Tiket
                        </button>
                    @elseif($job->status === 'open')
                        <button wire:click="startTicket({{ $job->ticket_id }})" type="button"
                                class="py-2 px-3 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1 shadow-sm active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-base">play_arrow</span>
                            Kerjakan
                        </button>
                    @endif
                    <a href="{{ Route::has('technician.diagnostic.index') ? route('technician.diagnostic.index', ['ticket_id' => $job->ticket_id, 'customer_id' => $job->customer_id]) : url('/technician-portal/diagnostic?ticket_id='.$job->ticket_id.'&customer_id='.$job->customer_id) }}"
                       class="py-2 px-3 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/40 dark:hover:bg-sky-900/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 rounded-xl font-bold text-xs flex items-center justify-center gap-1 transition-colors"
                       title="Cek Sinyal & Diagnosa ONT">
                        <span class="material-symbols-outlined text-sm">troubleshoot</span>
                        <span>Diagnosa</span>
                    </a>
                    <a href="{{ Route::has('technician.swap-ont.index') ? route('technician.swap-ont.index', ['ticket_id' => $job->ticket_id, 'customer_id' => $job->customer_id]) : url('/technician-portal/swap-ont?ticket_id='.$job->ticket_id.'&customer_id='.$job->customer_id) }}"
                       class="py-2 px-3 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-900/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 rounded-xl font-bold text-xs flex items-center justify-center gap-1 transition-colors"
                       title="Ganti / Swap ONT Pelanggan">
                        <span class="material-symbols-outlined text-sm">sync_alt</span>
                        <span>Ganti ONT</span>
                    </a>
                    <button wire:click="openProgressTicketModal({{ $job->ticket_id }})" type="button"
                            class="py-2 px-3 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs flex items-center justify-center gap-1 transition-colors">
                        <span class="material-symbols-outlined text-base text-amber-500">edit_note</span>
                        Progress
                    </button>
                    <button wire:click="openResolveTicketModal({{ $job->ticket_id }})" type="button"
                            class="flex-1 py-2 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm active:scale-95 transition-all">
                        <span class="material-symbols-outlined text-base">check_circle</span>
                        Selesaikan Tiket
                    </button>
                @elseif($job->job_type === 'ticket' && $job->status === 'resolved')
                    <button wire:click="openEditTicketResolutionModal({{ $job->ticket_id }})" type="button"
                            class="ml-auto py-1.5 px-3 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/50 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-xl font-bold text-xs inline-flex items-center gap-1 transition-colors">
                        <span class="material-symbols-outlined text-sm">edit_note</span>
                        Edit Penyelesaian
                    </button>
                @elseif($job->job_type === 'ticket' && $job->status === 'closed')
                    <span class="ml-auto py-1 px-2.5 bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 rounded-lg text-[10px] font-bold inline-flex items-center gap-1">
                        <span class="material-symbols-outlined text-xs">lock</span>
                        Terkunci (Closed)
                    </span>
                @endif

                @if($job->job_type === 'maintenance' && !$job->is_completed)
                    @if($job->status === 'scheduled')
                        <button wire:click="startMaintenance({{ $job->maint_id }})" type="button"
                                class="py-2 px-3 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1 shadow-sm active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-base">play_arrow</span>
                            Mulai
                        </button>
                    @endif
                    <button wire:click="openResolveMaintenanceModal({{ $job->maint_id }}, false)" type="button"
                            class="flex-1 py-2 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm active:scale-95 transition-all">
                        <span class="material-symbols-outlined text-base">check_circle</span>
                        Selesaikan Maintenance
                    </button>
                @elseif($job->job_type === 'maintenance' && $job->status === 'completed')
                    <button wire:click="openResolveMaintenanceModal({{ $job->maint_id }}, true)" type="button"
                            class="ml-auto py-1.5 px-3 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/50 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-xl font-bold text-xs inline-flex items-center gap-1 transition-colors">
                        <span class="material-symbols-outlined text-sm">edit_note</span>
                        Edit Penyelesaian
                    </button>
                @endif

                @if($job->job_type === 'survey' && !$job->is_completed)
                    <button wire:click="openInputResultModal({{ $job->survey_id }})"
                            class="flex-1 py-2 px-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm active:scale-95 transition-all">
                        <span class="material-symbols-outlined text-base">edit_document</span>
                        Input Hasil
                    </button>
                @endif

                @if($job->job_type === 'installation')
                    @if(!$job->is_completed)
                        <a href="{{ route('technician.installation.wizard', $job->source === 'installation' ? ['installation_id' => $job->raw_id, 'customer_id' => $job->customer_id] : ['customer_id' => $job->customer_id]) }}"
                           class="flex-1 py-2 px-3 bg-[#0866F5] hover:bg-blue-600 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm active:scale-95 transition-all">
                            <span class="material-symbols-outlined text-base">rocket_launch</span>
                            <span>Kerjakan (PSB)</span>
                        </a>
                        @if($job->onu_sn)
                            <a href="{{ route('technician.diagnostic.index', ['customer_id' => $job->customer_id]) }}"
                               class="py-2 px-3 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/40 dark:hover:bg-sky-900/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 rounded-xl font-bold text-xs flex items-center justify-center gap-1 transition-colors">
                                <span class="material-symbols-outlined text-sm">troubleshoot</span>
                                <span>Diagnosa</span>
                            </a>
                        @endif
                    @else
                        <span class="ml-auto py-1 px-2.5 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 rounded-lg text-[10px] font-bold inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-xs">verified</span>
                            <span>Terpasang & Aktif</span>
                        </span>
                        @if($job->customer_id)
                            <a href="{{ route('technician.diagnostic.index', ['customer_id' => $job->customer_id]) }}"
                               class="py-1.5 px-3 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs inline-flex items-center gap-1 transition-colors">
                                <span class="material-symbols-outlined text-sm">troubleshoot</span>
                                <span>Cek Sinyal</span>
                            </a>
                        @endif
                    @endif
                @endif
            </div>
        </div>
        @empty
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-10 text-center shadow-sm">
            <div class="w-16 h-16 bg-slate-50 dark:bg-slate-800 rounded-full flex items-center justify-center mx-auto mb-3">
                <span class="material-symbols-outlined text-slate-300 dark:text-slate-600" style="font-size:36px">
                    {{ $activeTab === 'active' ? 'inbox' : 'history' }}
                </span>
            </div>
            <h3 class="text-base font-bold text-slate-900 dark:text-white mb-1">
                {{ $activeTab === 'active' ? 'Tidak ada tugas aktif' : 'Belum ada riwayat pekerjaan' }}
            </h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 max-w-xs mx-auto">
                @if($activeTab === 'active')
                    Semua tiket gangguan, instalasi, dan survey telah selesai, atau belum ada penugasan baru.
                @else
                    Tiket gangguan, instalasi, dan survey yang selesai dikerjakan akan tersimpan di sini.
                @endif
            </p>
            <div class="mt-4">
                <a href="{{ route('technician.installation.wizard') }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition-all shadow-sm">
                    <span class="material-symbols-outlined text-sm">add_circle</span>
                    Mulai Pasang Baru (Instalasi)
                </a>
            </div>
        </div>
        @endforelse
    </div>

    @if($jobs->hasPages())
        <div class="pt-2">{{ $jobs->links(data: ['scrollTo' => false]) }}</div>
    @endif

{{-- Modal Input Hasil Survey (Fullscreen) --}}
@if($showInputResultModal)
<div class="fixed inset-0 z-[100] bg-white dark:bg-slate-900 flex flex-col overflow-hidden">
    {{-- Modal Header --}}
    <div class="px-4 py-3.5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-white dark:bg-slate-900 sticky top-0 z-10">
        <div>
            <h3 class="text-base font-black text-slate-900 dark:text-white flex items-center gap-2">
                <span class="material-symbols-outlined text-indigo-500" style="font-size:20px">engineering</span>
                Hasil Survey Lapangan
            </h3>
            <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider mt-0.5">Input data teknis jalur & ODP</p>
        </div>
        <button wire:click="$set('showInputResultModal', false)" class="w-9 h-9 flex items-center justify-center rounded-full bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
            <span class="material-symbols-outlined" style="font-size:22px">close</span>
        </button>
    </div>

    {{-- Modal Body --}}
    <form wire:submit.prevent="saveSurveyResult" class="flex-1 overflow-y-auto p-4 space-y-6 pb-32">

        <div class="space-y-3">
            <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5 border-b border-indigo-100 dark:border-indigo-900/50 pb-2">
                <span class="material-symbols-outlined" style="font-size:16px">router</span> Detail Koneksi ODP
            </h4>
            <div>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">ODP Terdekat</label>
                <select wire:model="input_odp_id" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                    <option value="">-- Pilih ODP --</option>
                    @foreach($odps as $odp)
                        <option value="{{ $odp->id }}">{{ $odp->name }}</option>
                    @endforeach
                </select>
                @error('input_odp_id') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">Port</label>
                <input type="text" wire:model="input_port" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100" placeholder="Contoh: Port 3">
                @error('input_port') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="space-y-3">
            <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5 border-b border-indigo-100 dark:border-indigo-900/50 pb-2">
                <span class="material-symbols-outlined" style="font-size:16px">straighten</span> Estimasi Jarak
            </h4>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">Tarikan (m)</label>
                    <input type="number" step="0.1" wire:model="input_distance" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-center font-bold" placeholder="0">
                    @error('input_distance') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">Kabel (m)</label>
                    <input type="number" step="0.1" wire:model="input_cable_estimation" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-center font-bold" placeholder="0">
                    @error('input_cable_estimation') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="space-y-3">
            <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5 border-b border-indigo-100 dark:border-indigo-900/50 pb-2">
                <span class="material-symbols-outlined" style="font-size:16px">share_location</span> Titik Koordinat (GPS)
            </h4>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">Latitude</label>
                    <input type="text" wire:model="input_latitude" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-center" placeholder="-6.123">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-400 mb-1.5 uppercase">Longitude</label>
                    <input type="text" wire:model="input_longitude" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100 text-center" placeholder="106.123">
                </div>
            </div>
        </div>

        <div class="space-y-3">
            <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5 border-b border-indigo-100 dark:border-indigo-900/50 pb-2">
                <span class="material-symbols-outlined" style="font-size:16px">verified</span> Kelayakan Pemasangan
            </h4>
            <div class="grid grid-cols-2 gap-3">
                <label class="flex flex-col items-center cursor-pointer p-4 border-2 rounded-2xl transition-colors {{ $input_recommendation == 'feasible' ? 'bg-emerald-50 dark:bg-emerald-900/30 border-emerald-500' : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700' }}">
                    <input type="radio" wire:model="input_recommendation" value="feasible" class="sr-only">
                    <span class="material-symbols-outlined mb-1 {{ $input_recommendation == 'feasible' ? 'text-emerald-500' : 'text-slate-400' }}" style="font-size:32px">check_circle</span>
                    <span class="text-sm font-bold {{ $input_recommendation == 'feasible' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-600 dark:text-slate-400' }}">LAYAK</span>
                </label>
                <label class="flex flex-col items-center cursor-pointer p-4 border-2 rounded-2xl transition-colors {{ $input_recommendation == 'not_feasible' ? 'bg-red-50 dark:bg-red-900/30 border-red-500' : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700' }}">
                    <input type="radio" wire:model="input_recommendation" value="not_feasible" class="sr-only">
                    <span class="material-symbols-outlined mb-1 {{ $input_recommendation == 'not_feasible' ? 'text-red-500' : 'text-slate-400' }}" style="font-size:32px">cancel</span>
                    <span class="text-sm font-bold {{ $input_recommendation == 'not_feasible' ? 'text-red-700 dark:text-red-400' : 'text-slate-600 dark:text-slate-400' }}">TDK LAYAK</span>
                </label>
            </div>
        </div>

        <div class="space-y-3">
            <h4 class="text-xs font-bold text-indigo-600 dark:text-indigo-400 uppercase tracking-wider flex items-center gap-1.5 border-b border-indigo-100 dark:border-indigo-900/50 pb-2">
                <span class="material-symbols-outlined" style="font-size:16px">speaker_notes</span> Catatan Lapangan
            </h4>
            <textarea wire:model="input_notes" rows="3" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 bg-slate-50 dark:bg-slate-800 text-slate-900 dark:text-slate-100" placeholder="Kondisi lapangan, hambatan, permintaan user..."></textarea>
        </div>
    </form>

    {{-- Fixed Submit at Bottom --}}
    <div class="p-4 bg-white dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800">
        <button wire:click="saveSurveyResult" class="w-full py-4 bg-indigo-600 text-white rounded-2xl font-bold text-sm flex items-center justify-center gap-2 active:scale-[0.98] transition-transform shadow-md shadow-indigo-600/20">
            <span class="material-symbols-outlined shrink-0" style="font-size:20px">save</span>
            SIMPAN HASIL PEKERJAAN
        </button>
    </div>
</div>
@endif

{{-- Modal Konfirmasi Selesaikan Tiket (Mobile Responsive Bottom-Sheet / Dialog) --}}
@if($showResolveTicketModal)
<div class="fixed inset-0 z-[120] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/70 backdrop-blur-sm transition-all"
     x-data
     @keydown.escape.window="$wire.set('showResolveTicketModal', false)">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-sm sm:max-w-md w-full max-h-[90vh] sm:max-h-[85vh] flex flex-col text-center relative overflow-hidden">
        {{-- Top Accent Bar --}}
        <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500 shrink-0"></div>

        {{-- Header with Close Button --}}
        <div class="p-4 pb-2 relative shrink-0">
            <button type="button" wire:click="$set('showResolveTicketModal', false)"
                    class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>

            <div class="w-12 h-12 bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 rounded-2xl flex items-center justify-center mx-auto mb-2 shadow-inner">
                <span class="material-symbols-outlined" style="font-size:28px">task_alt</span>
            </div>

            <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">
                Selesaikan Tiket?
            </h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                Konfirmasi perbaikan gangguan telah selesai ditangani.
            </p>
        </div>

        {{-- Scrollable Form Content --}}
        <div class="overflow-y-auto px-4 py-2 space-y-3 flex-1 text-left overscroll-contain">
            {{-- Ticket Summary Box --}}
            <div class="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-3 border border-slate-100 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Kode Tiket</span>
                    <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400">#{{ $selectedTicketId }} &bull; {{ $selectedTicketCode }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Pelanggan</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 truncate max-w-[180px]">{{ $selectedTicketCustomer }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Subjek</span>
                    <span class="text-slate-700 dark:text-slate-300 font-medium truncate max-w-[180px]">{{ $selectedTicketTitle }}</span>
                </div>
            </div>

            {{-- Pengukuran Redaman Optik (OPM dBm) --}}
            <div class="space-y-1.5 p-3 bg-slate-50 dark:bg-slate-850 rounded-2xl border border-slate-100 dark:border-slate-800">
                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase flex items-center justify-between">
                    <span class="flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm text-indigo-500">settings_input_antenna</span>
                        Hasil Redaman Optik (OPM)
                    </span>
                    <span class="text-[9px] text-slate-400 font-normal lowercase">standar: -15 s/d -24 dBm</span>
                </label>
                <div class="flex items-center gap-2">
                    <input type="text" wire:model="ticket_optical_power" placeholder="Misal: -19.5 dBm"
                           class="flex-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
                    <div class="flex gap-1 shrink-0">
                        <button type="button" @click="$wire.set('ticket_optical_power', '-18.5 dBm')" class="px-2 py-1 bg-slate-100 dark:bg-slate-700 hover:bg-indigo-50 rounded-lg text-[10px] font-bold text-slate-600 dark:text-slate-300">-18.5</button>
                        <button type="button" @click="$wire.set('ticket_optical_power', '-19.0 dBm')" class="px-2 py-1 bg-slate-100 dark:bg-slate-700 hover:bg-indigo-50 rounded-lg text-[10px] font-bold text-slate-600 dark:text-slate-300">-19.0</button>
                        <button type="button" @click="$wire.set('ticket_optical_power', '-21.0 dBm')" class="px-2 py-1 bg-slate-100 dark:bg-slate-700 hover:bg-indigo-50 rounded-lg text-[10px] font-bold text-slate-600 dark:text-slate-300">-21.0</button>
                    </div>
                </div>
            </div>

            {{-- Pemakaian Material Lapangan (Stok Saya) --}}
            <div class="space-y-1.5 p-3 bg-slate-50 dark:bg-slate-850 rounded-2xl border border-slate-100 dark:border-slate-800">
                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase flex items-center justify-between">
                    <span class="flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm text-indigo-500">inventory_2</span>
                        Catat Pemakaian Material (Stok)
                    </span>
                    <span class="text-[9px] text-slate-400 font-normal lowercase">opsional</span>
                </label>
                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <select wire:model="ticket_material_id" class="w-full px-2.5 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                            <option value="">-- Tanpa Material --</option>
                            @foreach($availableMaterials as $mat)
                                <option value="{{ $mat->id }}">{{ $mat->name }} (Sisa: {{ $mat->stock }} {{ $mat->unit }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <input type="number" wire:model="ticket_material_qty" min="0" placeholder="Qty"
                               class="w-full px-2.5 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold text-center bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                    </div>
                </div>
            </div>

            {{-- Checklist SOP Pengerjaan --}}
            <div class="space-y-2 p-3 bg-slate-50 dark:bg-slate-850 rounded-2xl border border-slate-100 dark:border-slate-800">
                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase flex items-center gap-1.5">
                    <span class="material-symbols-outlined text-sm text-emerald-600">checklist</span>
                    Checklist SOP Pengerjaan
                </label>
                <div class="space-y-1.5 text-xs text-slate-600 dark:text-slate-300">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="ticket_checklists.odp_checked" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-[11px]">Redaman ODP & ONT diukur normal</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="ticket_checklists.cable_installed" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-[11px]">Kabel dropcore & konektor terpasang rapi</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="ticket_checklists.onu_online" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-[11px]">ONT online, lampu PON hijau stabil</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="ticket_checklists.speedtest_ok" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-[11px]">Speedtest & browsing di HP pelanggan normal</span>
                    </label>
                </div>
            </div>

            {{-- Tanda Tangan Digital Pelanggan --}}
            <div class="space-y-1.5 p-3 bg-slate-50 dark:bg-slate-850 rounded-2xl border border-slate-100 dark:border-slate-800"
                 x-data="{
                     isDrawing: false,
                     canvas: null,
                     ctx: null,
                     hasSignature: false,
                     init() {
                         this.canvas = this.$refs.myjobsSigCanvas;
                         this.ctx = this.canvas.getContext('2d');
                         this.ctx.lineWidth = 2.5;
                         this.ctx.lineCap = 'round';
                         this.ctx.strokeStyle = '#0f172a';
                     },
                     start(e) {
                         this.isDrawing = true;
                         this.draw(e);
                     },
                     stop() {
                         if (!this.isDrawing) return;
                         this.isDrawing = false;
                         this.ctx.beginPath();
                         this.hasSignature = true;
                         $wire.set('ticket_digital_signature', this.canvas.toDataURL('image/png'));
                     },
                     draw(e) {
                         if (!this.isDrawing) return;
                         const rect = this.canvas.getBoundingClientRect();
                         const clientX = e.clientX || (e.touches && e.touches[0].clientX);
                         const clientY = e.clientY || (e.touches && e.touches[0].clientY);
                         const x = clientX - rect.left;
                         const y = clientY - rect.top;
                         this.ctx.lineTo(x, y);
                         this.ctx.stroke();
                         this.ctx.beginPath();
                         this.ctx.moveTo(x, y);
                     },
                     clear() {
                         this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
                         this.hasSignature = false;
                         $wire.set('ticket_digital_signature', '');
                     }
                 }">
                <div class="flex items-center justify-between">
                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm text-indigo-500">draw</span>
                        Tanda Tangan Pelanggan
                    </label>
                    <button type="button" @click="clear" class="text-[10px] text-rose-600 dark:text-rose-400 font-bold hover:underline flex items-center gap-0.5">
                        <span class="material-symbols-outlined text-xs">restart_alt</span>
                        Hapus
                    </button>
                </div>
                <p class="text-[10px] text-slate-400">Mintalah pelanggan membubuhkan tanda tangan langsung di bawah:</p>
                <div class="border-2 border-dashed border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-100 overflow-hidden shadow-inner">
                    <canvas x-ref="myjobsSigCanvas" width="360" height="120"
                            class="w-full h-28 touch-none bg-white dark:bg-slate-100 cursor-crosshair"
                            @mousedown="start($event)" @mouseup="stop()" @mousemove="draw($event)"
                            @touchstart.prevent="start($event)" @touchend.prevent="stop()" @touchmove.prevent="draw($event)">
                    </canvas>
                </div>
            </div>

            {{-- Optional Resolution Notes --}}
            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                    Catatan Perbaikan <span class="text-slate-400 font-normal lowercase">(opsional)</span>
                </label>
                <textarea wire:model="ticket_resolution_notes" rows="2" placeholder="Contoh: Kabel fiber optik disambung, redaman -19 dBm normal..."
                          class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-emerald-500 bg-white dark:bg-slate-800 dark:text-slate-100 shadow-inner"></textarea>
            </div>

            {{-- Upload Foto Bukti Lapangan (Kamera Langsung & Galeri) --}}
            <div class="space-y-1.5">
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase">
                    Foto Bukti Lapangan <span class="text-slate-400 font-normal lowercase">(Kamera / Galeri)</span>
                </label>

                <div class="grid grid-cols-2 gap-2">
                    {{-- Tombol Buka Kamera Langsung --}}
                    <div>
                        <input type="file" wire:model="ticket_upload_photos" accept="image/*" capture="environment" id="myjobs-resolve-camera-input" class="hidden">
                        <label for="myjobs-resolve-camera-input" class="cursor-pointer flex flex-col items-center justify-center p-2.5 rounded-xl border-2 border-dashed border-emerald-300 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/20 hover:bg-emerald-100 dark:hover:bg-emerald-900/40 text-center transition-all active:scale-95 shadow-sm">
                            <div class="w-8 h-8 rounded-full bg-emerald-600 text-white flex items-center justify-center mb-1 shadow-sm">
                                <span class="material-symbols-outlined text-lg">photo_camera</span>
                            </div>
                            <span class="text-xs font-bold text-emerald-900 dark:text-emerald-200">Foto Kamera</span>
                            <span class="text-[9px] text-emerald-600/80 dark:text-emerald-400">Jepret Langsung</span>
                        </label>
                    </div>

                    {{-- Tombol Pilih dari Galeri --}}
                    <div>
                        <input type="file" wire:model="ticket_upload_photos" multiple accept="image/*" id="myjobs-resolve-gallery-input" class="hidden">
                        <label for="myjobs-resolve-gallery-input" class="cursor-pointer flex flex-col items-center justify-center p-2.5 rounded-xl border-2 border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 hover:bg-slate-100 dark:hover:bg-slate-800 text-center transition-all active:scale-95 shadow-sm">
                            <div class="w-8 h-8 rounded-full bg-slate-600 text-white flex items-center justify-center mb-1 shadow-sm">
                                <span class="material-symbols-outlined text-lg">photo_library</span>
                            </div>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200">Pilih Galeri</span>
                            <span class="text-[9px] text-slate-500 dark:text-slate-400">Album / File</span>
                        </label>
                    </div>
                </div>

                <div wire:loading wire:target="ticket_upload_photos" class="text-xs text-indigo-600 dark:text-indigo-400 flex items-center gap-1.5 py-1">
                    <span class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                    <span>Mengunggah foto...</span>
                </div>

                @if(!empty($ticket_upload_photos))
                    @php
                        $photoList = is_array($ticket_upload_photos) ? $ticket_upload_photos : [$ticket_upload_photos];
                    @endphp
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        @foreach($photoList as $index => $photo)
                            <div class="relative group aspect-square rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100">
                                @if(is_object($photo) && method_exists($photo, 'temporaryUrl'))
                                    <img src="{{ $photo->temporaryUrl() }}" class="w-full h-full object-cover">
                                @endif
                                <button type="button" wire:click="removeTicketPhoto({{ $index }})"
                                        class="absolute top-1 right-1 w-6 h-6 bg-rose-600 text-white rounded-full flex items-center justify-center shadow hover:bg-rose-700 active:scale-95">
                                    <span class="material-symbols-outlined text-xs">close</span>
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Sticky Action Buttons Footer --}}
        <div class="p-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-850 backdrop-blur flex items-center gap-2 shrink-0 pb-6 sm:pb-3.5">
            <button wire:click="$set('showResolveTicketModal', false)" type="button"
                    class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs transition-colors">
                Batal
            </button>
            <button wire:click="confirmResolveTicket" type="button"
                    wire:loading.attr="disabled"
                    class="flex-1 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-md active:scale-95 transition-all">
                <span wire:loading.remove wire:target="confirmResolveTicket" class="material-symbols-outlined text-sm">check</span>
                <span wire:loading wire:target="confirmResolveTicket" class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                <span>Ya, Selesaikan</span>
            </button>
        </div>
    </div>
</div>
@endif

{{-- Modal Edit Penyelesaian Tiket --}}
@if($showEditTicketResolutionModal)
<div class="fixed inset-0 z-[120] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/70 backdrop-blur-sm transition-all"
     x-data
     @keydown.escape.window="$wire.set('showEditTicketResolutionModal', false)">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-sm sm:max-w-md w-full max-h-[90vh] sm:max-h-[85vh] flex flex-col text-center relative overflow-hidden">
        {{-- Top Accent Bar --}}
        <div class="h-1.5 bg-gradient-to-r from-indigo-500 to-blue-500 shrink-0"></div>

        {{-- Header with Close Button --}}
        <div class="p-4 pb-2 relative shrink-0">
            <button type="button" wire:click="$set('showEditTicketResolutionModal', false)"
                    class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>

            <div class="w-12 h-12 bg-indigo-100 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 rounded-2xl flex items-center justify-center mx-auto mb-2 shadow-inner">
                <span class="material-symbols-outlined" style="font-size:28px">edit_note</span>
            </div>

            <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">Edit Penyelesaian Tiket</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Perbarui catatan perbaikan atau buka kembali ke Tugas Aktif.</p>
        </div>

        {{-- Scrollable Form Content --}}
        <div class="overflow-y-auto px-4 py-2 space-y-3 flex-1 text-left overscroll-contain">
            <div class="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-3 border border-slate-100 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Kode Tiket</span>
                    <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400">#{{ $selectedTicketId }} &bull; {{ $selectedTicketCode }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Pelanggan</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 truncate max-w-[180px]">{{ $selectedTicketCustomer }}</span>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Status Tiket</label>
                <select wire:model="ticket_edit_status"
                        class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-indigo-500 bg-white dark:bg-slate-800 dark:text-slate-100">
                    <option value="resolved">Tetap Selesai (Perbarui Catatan)</option>
                    <option value="in_progress">Buka Kembali ke Tugas Aktif</option>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Catatan Perbaikan</label>
                <textarea wire:model="ticket_resolution_notes" rows="3" placeholder="Tuliskan detail tindakan perbaikan..."
                          class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-indigo-500 bg-white dark:bg-slate-800 dark:text-slate-100 shadow-inner"></textarea>
            </div>
        </div>

        {{-- Sticky Action Buttons Footer --}}
        <div class="p-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-850 backdrop-blur flex items-center gap-2 shrink-0 pb-6 sm:pb-3.5">
            <button wire:click="$set('showEditTicketResolutionModal', false)" type="button"
                    class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs transition-colors">
                Batal
            </button>
            <button wire:click="saveTicketResolutionUpdate" type="button"
                    wire:loading.attr="disabled"
                    class="flex-1 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-md active:scale-95 transition-all">
                <span wire:loading.remove wire:target="saveTicketResolutionUpdate" class="material-symbols-outlined text-sm">save</span>
                <span wire:loading wire:target="saveTicketResolutionUpdate" class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                <span>Simpan</span>
            </button>
        </div>
    </div>
</div>
@endif

{{-- Modal Update Progress Pekerjaan Tiket --}}
@if($showProgressTicketModal)
<div class="fixed inset-0 z-[120] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/70 backdrop-blur-sm transition-all"
     x-data
     @keydown.escape.window="$wire.set('showProgressTicketModal', false)">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-sm sm:max-w-md w-full max-h-[90vh] sm:max-h-[85vh] flex flex-col text-center relative overflow-hidden">
        {{-- Top Accent Bar --}}
        <div class="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500 shrink-0"></div>

        {{-- Header with Close Button --}}
        <div class="p-4 pb-2 relative shrink-0">
            <button type="button" wire:click="$set('showProgressTicketModal', false)"
                    class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>

            <div class="w-12 h-12 bg-amber-100 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 rounded-2xl flex items-center justify-center mx-auto mb-2 shadow-inner">
                <span class="material-symbols-outlined" style="font-size:28px">edit_document</span>
            </div>

            <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">Update Progress Lapangan</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Perbarui status dan catatan kendala sebelum tiket diselesaikan.</p>
        </div>

        {{-- Scrollable Form Content --}}
        <div class="overflow-y-auto px-4 py-2 space-y-3 flex-1 text-left overscroll-contain">
            {{-- Ticket Summary Box --}}
            <div class="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-3 border border-slate-100 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Kode Tiket</span>
                    <span class="font-mono font-bold text-indigo-600 dark:text-indigo-400">#{{ $selectedTicketId }} &bull; {{ $selectedTicketCode }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-400 font-semibold text-[10px] uppercase">Pelanggan</span>
                    <span class="font-bold text-slate-800 dark:text-slate-200 truncate max-w-[180px]">{{ $selectedTicketCustomer }}</span>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Status Pengerjaan</label>
                <select wire:model="progress_status"
                        class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-amber-500 bg-white dark:bg-slate-800 dark:text-slate-100">
                    <option value="in_progress">Sedang Diproses (In Progress)</option>
                    <option value="pending_material">Menunggu Material / Splicer (Pending Material)</option>
                    <option value="pending_customer">Menunggu Konfirmasi Pelanggan (Pending Customer)</option>
                    <option value="open">Masih Terbuka (Open)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Kategori Gangguan</label>
                <input type="text" wire:model="progress_category" placeholder="Contoh: LOS, Kabel Putus, Adaptor Mati..."
                       class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-amber-500 bg-white dark:bg-slate-800 dark:text-slate-100">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Catatan Pekerjaan / Hasil Pengecekan</label>
                <textarea wire:model="progress_notes" rows="3" placeholder="Tuliskan kendala di lapangan, redaman awal, atau langkah yang sedang dikerjakan..."
                          class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-amber-500 bg-white dark:bg-slate-800 dark:text-slate-100 shadow-inner"></textarea>
            </div>

            {{-- Upload Foto Saat Update Progress (Kamera & Galeri) --}}
            <div class="space-y-1.5">
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase">
                    Foto Lapangan / Kendala <span class="text-slate-400 font-normal lowercase">(Kamera / Galeri)</span>
                </label>

                <div class="grid grid-cols-2 gap-2">
                    {{-- Tombol Buka Kamera Langsung --}}
                    <div>
                        <input type="file" wire:model="ticket_upload_photos" accept="image/*" capture="environment" id="myjobs-progress-camera-input" class="hidden">
                        <label for="myjobs-progress-camera-input" class="cursor-pointer flex flex-col items-center justify-center p-2.5 rounded-xl border-2 border-dashed border-amber-300 dark:border-amber-800 bg-amber-50/60 dark:bg-amber-950/20 hover:bg-amber-100 dark:hover:bg-amber-900/40 text-center transition-all active:scale-95 shadow-sm">
                            <div class="w-8 h-8 rounded-full bg-amber-500 text-white flex items-center justify-center mb-1 shadow-sm">
                                <span class="material-symbols-outlined text-lg">photo_camera</span>
                            </div>
                            <span class="text-xs font-bold text-amber-900 dark:text-amber-200">Foto Kamera</span>
                            <span class="text-[9px] text-amber-600/80 dark:text-amber-400">Jepret Langsung</span>
                        </label>
                    </div>

                    {{-- Tombol Pilih dari Galeri --}}
                    <div>
                        <input type="file" wire:model="ticket_upload_photos" multiple accept="image/*" id="myjobs-progress-gallery-input" class="hidden">
                        <label for="myjobs-progress-gallery-input" class="cursor-pointer flex flex-col items-center justify-center p-2.5 rounded-xl border-2 border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 hover:bg-slate-100 dark:hover:bg-slate-800 text-center transition-all active:scale-95 shadow-sm">
                            <div class="w-8 h-8 rounded-full bg-slate-600 text-white flex items-center justify-center mb-1 shadow-sm">
                                <span class="material-symbols-outlined text-lg">photo_library</span>
                            </div>
                            <span class="text-xs font-bold text-slate-800 dark:text-slate-200">Pilih Galeri</span>
                            <span class="text-[9px] text-slate-500 dark:text-slate-400">Album / File</span>
                        </label>
                    </div>
                </div>

                <div wire:loading wire:target="ticket_upload_photos" class="text-xs text-amber-600 flex items-center gap-1.5 py-1">
                    <span class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                    <span>Mengunggah foto...</span>
                </div>

                @if(!empty($ticket_upload_photos))
                    @php
                        $photoList = is_array($ticket_upload_photos) ? $ticket_upload_photos : [$ticket_upload_photos];
                    @endphp
                    <div class="mt-2 grid grid-cols-3 gap-2">
                        @foreach($photoList as $index => $photo)
                            <div class="relative group aspect-square rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 bg-slate-100">
                                @if(is_object($photo) && method_exists($photo, 'temporaryUrl'))
                                    <img src="{{ $photo->temporaryUrl() }}" class="w-full h-full object-cover">
                                @endif
                                <button type="button" wire:click="removeTicketPhoto({{ $index }})"
                                        class="absolute top-1 right-1 w-5 h-5 bg-rose-600 text-white rounded-full flex items-center justify-center shadow hover:bg-rose-700 active:scale-95">
                                    <span class="material-symbols-outlined text-xs">close</span>
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Sticky Action Buttons Footer --}}
        <div class="p-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-850 backdrop-blur flex items-center gap-2 shrink-0 pb-6 sm:pb-3.5">
            <button wire:click="$set('showProgressTicketModal', false)" type="button"
                    class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs transition-colors">
                Batal
            </button>
            <button wire:click="saveTicketProgress" type="button"
                    wire:loading.attr="disabled"
                    class="flex-1 py-2.5 bg-amber-500 hover:bg-amber-600 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-md active:scale-95 transition-all">
                <span wire:loading.remove wire:target="saveTicketProgress" class="material-symbols-outlined text-sm">save</span>
                <span wire:loading wire:target="saveTicketProgress" class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                <span>Simpan Progress</span>
            </button>
        </div>
    </div>
</div>
@endif

{{-- Modal Selesaikan / Edit Maintenance Jaringan --}}
@if($showResolveMaintModal)
<div class="fixed inset-0 z-[120] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/70 backdrop-blur-sm transition-all"
     x-data
     @keydown.escape.window="$wire.set('showResolveMaintModal', false)">
    <div class="bg-white dark:bg-slate-900 rounded-t-3xl sm:rounded-3xl border border-slate-200 dark:border-slate-800 shadow-2xl max-w-sm sm:max-w-md w-full max-h-[90vh] sm:max-h-[85vh] flex flex-col text-center relative overflow-hidden">
        {{-- Top Accent Bar --}}
        <div class="h-1.5 bg-gradient-to-r from-sky-500 to-emerald-500 shrink-0"></div>

        {{-- Header with Close Button --}}
        <div class="p-4 pb-2 relative shrink-0">
            <button type="button" wire:click="$set('showResolveMaintModal', false)"
                    class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>

            <div class="w-12 h-12 bg-sky-100 dark:bg-sky-950/60 text-sky-600 dark:text-sky-400 rounded-2xl flex items-center justify-center mx-auto mb-2 shadow-inner">
                <span class="material-symbols-outlined" style="font-size:28px">engineering</span>
            </div>

            <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">
                {{ $isEditingMaintResolution ? 'Edit Penyelesaian Maintenance' : 'Selesaikan Maintenance?' }}
            </h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                {{ $selectedMaintTitle }}
            </p>
        </div>

        {{-- Scrollable Form Content --}}
        <div class="overflow-y-auto px-4 py-2 space-y-3 flex-1 text-left overscroll-contain">
            @if($selectedMaintDevice)
                <div class="bg-slate-50 dark:bg-slate-800/60 rounded-xl p-2.5 border border-slate-100 dark:border-slate-800 text-xs text-slate-700 dark:text-slate-300 font-medium">
                    {{ $selectedMaintDevice }}
                </div>
            @endif

            @if($isEditingMaintResolution)
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Status Maintenance</label>
                    <select wire:model="maint_edit_status"
                            class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-semibold focus:ring-2 focus:ring-sky-500 bg-white dark:bg-slate-800 dark:text-slate-100">
                        <option value="completed">Tetap Selesai (Perbarui Laporan)</option>
                        <option value="in_progress">Buka Kembali ke Tugas Aktif</option>
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Laporan / Catatan Penyelesaian</label>
                <textarea wire:model="maint_resolution_notes" rows="3" placeholder="Contoh: Pembersihan konektor OLT selesai, redaman optik stabil..."
                          class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-sky-500 bg-white dark:bg-slate-800 dark:text-slate-100 shadow-inner"></textarea>
            </div>
        </div>

        {{-- Sticky Action Buttons Footer --}}
        <div class="p-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-850 backdrop-blur flex items-center gap-2 shrink-0 pb-6 sm:pb-3.5">
            <button wire:click="$set('showResolveMaintModal', false)" type="button"
                    class="flex-1 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl font-bold text-xs transition-colors">
                Batal
            </button>
            <button wire:click="confirmResolveMaintenance" type="button"
                    wire:loading.attr="disabled"
                    class="flex-1 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-md active:scale-95 transition-all">
                <span wire:loading.remove wire:target="confirmResolveMaintenance" class="material-symbols-outlined text-sm">check</span>
                <span wire:loading wire:target="confirmResolveMaintenance" class="material-symbols-outlined animate-spin text-sm">progress_activity</span>
                <span>{{ $isEditingMaintResolution ? 'Simpan' : 'Ya, Selesaikan' }}</span>
            </button>
        </div>
    </div>
</div>
@endif
</div>
