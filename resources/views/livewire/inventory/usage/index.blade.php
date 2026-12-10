<div class="space-y-6"
     x-data="{
        quickModalOpen: false,
        activeItem: {},
        openQuickModal(item) {
            this.activeItem = item;
            this.quickModalOpen = true;
        },
        closeQuickModal() {
            this.quickModalOpen = false;
            this.activeItem = {};
        }
     }">
    {{-- Header & Title --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
                <span class="material-symbols-outlined text-indigo-600 dark:text-indigo-400 text-3xl">build_circle</span>
                <span>Pemakaian Material Lapangan (Actual Usage)</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                Laporan pemakaian aktual material oleh teknisi pada pemasangan baru (PSB) atau tiket maintenance pelanggan.
            </p>
        </div>

        <button wire:click="openCreateModal" type="button"
                class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-bold rounded-xl shadow-sm transition-all">
            <span class="material-symbols-outlined text-sm">add</span>
            <span>Catat Pemakaian Material</span>
        </button>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="p-4 bg-emerald-500 text-white rounded-2xl text-xs sm:text-sm font-semibold flex items-center gap-3 shadow-sm animate-fadeIn">
            <span class="material-symbols-outlined">check_circle</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 bg-rose-500 text-white rounded-2xl text-xs sm:text-sm font-semibold flex items-center gap-3 shadow-sm animate-fadeIn">
            <span class="material-symbols-outlined">error</span>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Filter Card --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 p-4 shadow-xs">
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <div class="relative flex-1 min-w-[260px]">
                <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-lg">search</span>
                <input wire:model.live.debounce.300ms="search" type="text"
                       placeholder="Cari no pemakaian, nama pelanggan, keterangan..."
                       class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 placeholder:text-slate-400">
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-[220px] flex-1 sm:flex-initial">
                    <select wire:model.live="workOrderFilter"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 cursor-pointer">
                        <option value="">Semua Jenis Pekerjaan</option>
                        <option value="psb">Pemasangan Baru (PSB)</option>
                        <option value="maintenance">Gangguan / Maintenance</option>
                        <option value="relocation">Relokasi Pelanggan</option>
                    </select>
                </div>

                <div class="min-w-[180px] flex-1 sm:flex-initial">
                    <select wire:model.live="technicianFilter"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 cursor-pointer">
                        <option value="">Semua Teknisi</option>
                        @foreach($technicians as $tech)
                            <option value="{{ $tech->id }}">{{ $tech->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[130px] flex-1 sm:flex-initial">
                    <select wire:model.live="perPage"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 cursor-pointer font-medium">
                        <option value="20">20 / Hal</option>
                        <option value="50">50 / Hal</option>
                        <option value="100">100 / Hal</option>
                        <option value="all">All (Semua)</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- Usages Table --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700/80 bg-slate-50/75 dark:bg-slate-900/40 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th class="w-[95px] px-2 py-3 whitespace-nowrap text-center">Aksi</th>
                        <th class="py-3 px-4">No. Pemakaian</th>
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">Teknisi</th>
                        <th class="py-3 px-4">Pelanggan</th>
                        <th class="py-3 px-4">Jenis Pekerjaan</th>
                        <th class="py-3 px-4">Redaman Optik</th>
                        <th class="py-3 px-4">Material Terpasang</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-xs sm:text-sm">
                    @forelse($usages as $usg)
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
                            <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $usg->id }},
                                            code: '{{ addslashes($usg->usage_number) }}',
                                            title: '{{ addslashes($usg->customer?->name ?: 'Pemakaian ' . $usg->usage_number) }}',
                                            date: '{{ $usg->usage_date->format('d/m/Y') }}',
                                            technician: '{{ addslashes($usg->technician?->name ?? '-') }}',
                                            customer: '{{ addslashes($usg->customer?->name ?? '-') }}',
                                            phone: '{{ addslashes($usg->customer?->phone ?? '-') }}',
                                            work_order: '{{ strtoupper($usg->work_order_type) }}',
                                            optical_power: '{{ addslashes($usg->optical_power ?: '-') }}',
                                            items_count: '{{ $usg->items->count() }} item',
                                            status_label: 'Tercatat',
                                            status_class: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-400',
                                            status_dot_class: 'bg-indigo-500'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="font-mono font-bold text-indigo-700 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/40 px-2 py-0.5 rounded-md border border-indigo-200 dark:border-indigo-800 text-xs">
                                    {{ $usg->usage_number }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-800 dark:text-slate-200">
                                {{ $usg->usage_date->format('d/m/Y') }}
                            </td>
                            <td class="py-3.5 px-4 text-slate-700 dark:text-slate-300 font-bold">
                                {{ $usg->technician?->name ?? '-' }}
                            </td>
                            <td class="py-3.5 px-4 text-slate-800 dark:text-slate-200">
                                <div class="font-semibold">{{ $usg->customer?->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-400 font-mono">{{ $usg->customer?->phone ?? '' }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="uppercase font-bold text-[10px] px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                    {{ $usg->work_order_type }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4 font-mono font-bold text-slate-700 dark:text-slate-300 text-xs">
                                {{ $usg->optical_power ?: '-' }}
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="space-y-1">
                                    @foreach($usg->items as $it)
                                        <div class="text-xs">
                                            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $it->item?->name }}:</span>
                                            <span class="font-bold text-indigo-600 dark:text-indigo-400">{{ number_format($it->quantity, 0) }} {{ $it->item?->unit }}</span>
                                            @if($it->itemSerial)
                                                <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 ml-1">
                                                    SN: {{ $it->itemSerial->serial_number }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center gap-2">
                                    <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600">build_circle</span>
                                    <p class="text-sm">Belum ada laporan pemakaian material aktual.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="text-xs text-slate-500 dark:text-slate-400">
                Menampilkan <span class="font-bold text-slate-700 dark:text-slate-200">{{ $usages->firstItem() ?? 0 }}</span> - <span class="font-bold text-slate-700 dark:text-slate-200">{{ $usages->lastItem() ?? 0 }}</span> dari total <span class="font-bold text-slate-700 dark:text-slate-200">{{ $usages->total() }}</span> laporan pemakaian
            </div>
            <div>
                {{ $usages->links() }}
            </div>
        </div>
    </div>

    {{-- MODAL CATAT PEMAKAIAN --}}
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-2xl w-full p-5 sm:p-6 space-y-4 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700/80 pb-3.5">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                            <span class="material-symbols-outlined text-xl notranslate" translate="no">build_circle</span>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Laporan Pemakaian Material Lapangan</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Stok custody teknisi berkurang dan SN otomatis terpasang ke pelanggan.</p>
                        </div>
                    </div>
                    <button wire:click="$set('showCreateModal', false)" type="button" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition">
                        <span class="material-symbols-outlined text-lg notranslate" translate="no">close</span>
                    </button>
                </div>

                <form wire:submit="saveUsage" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-3.5">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Teknisi Pelaksana *</label>
                            <select wire:model.live="technician_id" required
                                    class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 font-bold">
                                <option value="">-- Pilih Teknisi --</option>
                                @foreach($technicians as $tech)
                                    <option value="{{ $tech->id }}">{{ $tech->name }}</option>
                                @endforeach
                            </select>
                            @error('technician_id') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Pelanggan Tujuan</label>
                            <select wire:model="customer_id"
                                    class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 font-medium">
                                <option value="">-- Pilih Pelanggan (Opsional) --</option>
                                @foreach($customers as $c)
                                    @php
                                        $pkg = $c->customerServices->first()?->serviceProfile?->name;
                                    @endphp
                                    <option value="{{ $c->id }}">
                                        {{ $c->name }} ({{ $c->code ?? $c->phone }}){{ $pkg ? ' - [' . $pkg . ']' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Jenis Pekerjaan *</label>
                            <select wire:model="work_order_type" required
                                    class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200">
                                <option value="psb">Pemasangan Baru (PSB)</option>
                                <option value="maintenance">Gangguan / Maintenance</option>
                                <option value="relocation">Relokasi Pelanggan</option>
                                <option value="other">Lain-lain</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Tanggal Pemakaian *</label>
                            <input wire:model="usage_date" type="date" required
                                   class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Redaman Optik (OPM)</label>
                            <input wire:model="optical_power" type="text" placeholder="Contoh: -19.5 dBm"
                                   class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 font-mono">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan (Opsional)</label>
                            <input wire:model="notes" type="text" placeholder="Keterangan..."
                                   class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Bukti Foto Pemakaian Material (Opsional)</label>
                        <input type="file" wire:model="proof_photo" accept="image/*" capture="environment"
                               class="w-full text-xs sm:text-sm text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 dark:file:bg-indigo-950/60 dark:file:text-indigo-300 hover:file:bg-indigo-100 cursor-pointer">
                        <p class="text-[11px] text-slate-400 mt-1">Foto material yang terpasang/digunakan di lokasi pelanggan. Format JPG/PNG/WEBP, maks 5 MB.</p>
                        @error('proof_photo') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror

                        <div wire:loading wire:target="proof_photo" class="mt-2 text-xs text-indigo-600 flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                            <span>Mengunggah foto...</span>
                        </div>

                        @if($proof_photo)
                            <div class="mt-2 flex items-center gap-3">
                                <img src="{{ $proof_photo->temporaryUrl() }}" alt="Preview bukti" class="w-20 h-20 rounded-xl object-cover border border-slate-200 dark:border-slate-700">
                                <button type="button" wire:click="$set('proof_photo', null)"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 rounded-lg">
                                    <span class="material-symbols-outlined text-sm">delete</span>
                                    <span>Hapus Foto</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    {{-- Items Input Section --}}
                    <div class="space-y-3 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-black text-slate-800 dark:text-slate-200 flex items-center gap-2">
                                <span class="material-symbols-outlined text-indigo-600">inventory_2</span>
                                <span>Pilih Material dari Stok Pegangan Teknisi</span>
                            </h4>
                            <button wire:click="addItemRow" type="button"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 rounded-xl border border-indigo-200 dark:border-indigo-800 transition-colors">
                                <span class="material-symbols-outlined text-sm">add</span>
                                <span>Tambah Baris</span>
                            </button>
                        </div>

                        @if(empty($technician_id))
                            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-400 flex items-center gap-2">
                                <span class="material-symbols-outlined text-sm text-slate-400">info</span>
                                <span>Silakan pilih teknisi pelaksana terlebih dahulu untuk memuat daftar stok material di tangan.</span>
                            </div>
                        @elseif($availableCustodies->isEmpty())
                            <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-800 dark:text-amber-300 flex items-center gap-2">
                                <span class="material-symbols-outlined text-sm">warning</span>
                                <span>Teknisi ini belum memiliki stok material di tangan (Custody kosong). Silakan lakukan serah terima atau dispatch dari gudang terlebih dahulu.</span>
                            </div>
                        @endif

                        <div class="space-y-3">
                            @foreach($usageItems as $idx => $row)
                                <div class="p-3.5 sm:p-4 rounded-xl bg-slate-50/80 dark:bg-slate-900/50 border border-slate-200 dark:border-slate-700 space-y-3">
                                    {{-- Header Row: Badge & Delete Button --}}
                                    <div class="flex items-center justify-between pb-2 border-b border-slate-200/60 dark:border-slate-700/60">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-indigo-100 dark:bg-indigo-950/80 text-indigo-800 dark:text-indigo-300 text-[11px] font-bold">
                                                <span>Material #{{ $idx + 1 }}</span>
                                            </span>
                                            @if(!empty($row['unit']))
                                                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Satuan: <strong>{{ $row['unit'] }}</strong></span>
                                            @endif
                                        </div>
                                        @if(count($usageItems) > 1)
                                            <button wire:click="removeItemRow({{ $idx }})" type="button"
                                                    class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-lg transition-colors"
                                                    title="Hapus baris ini">
                                                <span class="material-symbols-outlined text-sm notranslate" translate="no">delete</span>
                                                <span>Hapus</span>
                                            </button>
                                        @endif
                                    </div>

                                    {{-- Inputs Grid --}}
                                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-start">
                                        <div class="sm:col-span-6">
                                            <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Pilih dari Stok Custody Teknisi *</label>
                                            <select wire:model.live="usageItems.{{ $idx }}.custody_id" required
                                                    class="w-full py-2 px-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-medium focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 shadow-xs">
                                                <option value="">-- Pilih Material dari Custody Teknisi --</option>
                                                @foreach($availableCustodies as $custody)
                                                    @php
                                                        $itemName = $custody->item?->name ?? 'Material';
                                                        $itemSn = $custody->itemSerial?->serial_number;
                                                        $avail = (float) $custody->available_quantity;
                                                        $unit = $custody->item?->unit ?? 'unit';
                                                    @endphp
                                                    <option value="{{ $custody->id }}">
                                                        {{ $itemName }}{{ $itemSn ? ' [SN: ' . $itemSn . ']' : '' }} (Tersedia: {{ $avail }} {{ $unit }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="sm:col-span-3">
                                            <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Jumlah Terpakai ({{ $row['unit'] ?? 'unit' }}) *</label>
                                            <input wire:model="usageItems.{{ $idx }}.quantity" type="number" step="any" min="0.01" max="{{ $row['max_available'] ?? 9999 }}" required placeholder="1"
                                                   class="w-full py-2 px-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200 font-bold">
                                        </div>

                                        <div class="sm:col-span-3">
                                            <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Keterangan / Lokasi (Opsional)</label>
                                            <input wire:model="usageItems.{{ $idx }}.notes" type="text" placeholder="opsional"
                                                   class="w-full py-2 px-3 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-800 dark:text-slate-200">
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-700/80">
                        <button wire:click="$set('showCreateModal', false)" type="button"
                                class="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 transition-colors">
                            Batal
                        </button>
                        <button type="submit"
                                class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition-all flex items-center gap-2">
                            <span class="material-symbols-outlined text-sm">save</span>
                            <span>Simpan Pemakaian Aktual</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL DETAIL USAGE --}}
    @if($showDetailModal && $selectedUsage)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-2xl w-full p-6 space-y-6">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700/80 pb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                            <span class="material-symbols-outlined">receipt</span>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-slate-100">{{ $selectedUsage->usage_number }}</h3>
                            <p class="text-xs text-slate-500">Detail Pemakaian Material Lapangan</p>
                        </div>
                    </div>
                    <button wire:click="closeDetailModal" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/40 border border-slate-100 dark:border-slate-700 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Teknisi</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $selectedUsage->technician?->name }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Pelanggan</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $selectedUsage->customer?->name ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Redaman Optik</span>
                        <span class="font-bold font-mono text-indigo-600 dark:text-indigo-400">{{ $selectedUsage->optical_power ?: '-' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Tanggal</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $selectedUsage->usage_date->format('d/m/Y') }}</span>
                    </div>
                </div>

                {{-- Detail Items --}}
                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Material Terpasang</h4>
                    <div class="divide-y divide-slate-100 dark:divide-slate-700 border border-slate-200 dark:border-slate-700 rounded-2xl overflow-hidden">
                        @foreach($selectedUsage->items as $it)
                            <div class="p-3 bg-white dark:bg-slate-800 flex items-center justify-between text-xs sm:text-sm">
                                <div>
                                    <span class="font-bold text-slate-800 dark:text-slate-100">{{ $it->item?->name }}</span>
                                    @if($it->itemSerial)
                                        <span class="font-mono text-[10px] px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 ml-2">
                                            SN: {{ $it->itemSerial->serial_number }}
                                        </span>
                                    @endif
                                </div>
                                <div class="font-black text-indigo-600 dark:text-indigo-400">
                                    {{ number_format($it->quantity, 0) }} {{ $it->item?->unit }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                @if($selectedUsage->proof_photo_path)
                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500">Bukti Foto Pemakaian</h4>
                        <a href="{{ asset('storage/' . $selectedUsage->proof_photo_path) }}" target="_blank"
                           class="block w-full rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-700">
                            <img src="{{ asset('storage/' . $selectedUsage->proof_photo_path) }}" alt="Bukti pemakaian material"
                                 class="w-full max-h-72 object-contain bg-slate-50 dark:bg-slate-900">
                        </a>
                    </div>
                @endif

                <div class="flex justify-end pt-2">
                    <button wire:click="closeDetailModal" type="button"
                            class="px-5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal Pemakaian Material --}}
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
                    <span class="text-slate-500 dark:text-slate-400">Tanggal:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.date"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Teknisi:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.technician"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Pelanggan:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.customer"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Jenis Pekerjaan:</span>
                    <span class="font-medium text-indigo-600 dark:text-indigo-400" x-text="activeItem.work_order"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Redaman Optik:</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-slate-200" x-text="activeItem.optical_power"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Material Terpasang:</span>
                    <span class="font-bold text-emerald-600 dark:text-emerald-400" x-text="activeItem.items_count"></span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        @click="$wire.showDetail(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    <span class="material-symbols-outlined text-sm">visibility</span>
                    <span>Lihat Rincian Material & Serial</span>
                </button>
            </div>
        </div>

        <x-slot:utility>
            <button type="button" 
                    @click="$wire.showDetail(activeItem.id); closeQuickModal()" 
                    class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Detail Pemakaian
            </button>
        </x-slot:utility>
    </x-quick-action-modal>
</div>
