<div class="space-y-6"
     x-data="{
         quickModalOpen: false,
         activeItem: {
             id: null,
             code: '',
             title: '',
             holder: '',
             holder_type: '',
             item: '',
             sn: '',
             qty: '',
             customer: '',
             can_handover: false
         },
         openQuickModal(item) {
             this.activeItem = item;
             this.quickModalOpen = true;
         },
         closeQuickModal() {
             this.quickModalOpen = false;
         }
     }">
    {{-- Header & Title --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-slate-100 flex items-center gap-2.5">
                <span class="material-symbols-outlined text-purple-600 dark:text-purple-400 text-3xl">handshake</span>
                <span>Material di Tangan &amp; Serah Terima</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                Pelacakan kepemilikan sementara barang di tangan Reseller dan serah terima ke Teknisi pelaksana.
            </p>
        </div>

        <div>
            <button wire:click="exportExcel" type="button"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-purple-600 hover:bg-purple-700 disabled:opacity-50 text-white text-xs sm:text-sm font-bold rounded-xl shadow-xs transition-all cursor-pointer"
                    title="Download Data Distribusi & Serah Terima ke Format Excel (.xlsx)">
                <span wire:loading.remove wire:target="exportExcel" class="material-symbols-outlined text-sm">download</span>
                <span wire:loading wire:target="exportExcel" class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                <span>Excel</span>
            </button>
        </div>
    </div>

    {{-- Banner Edukasi Custody Tracking --}}
    <div class="p-4 rounded-2xl bg-gradient-to-r from-purple-500/10 via-indigo-500/10 to-blue-500/10 border border-purple-200 dark:border-purple-800/80 flex items-start gap-3">
        <span class="material-symbols-outlined text-purple-600 dark:text-purple-400 mt-0.5 text-xl">verified_user</span>
        <div class="text-xs space-y-0.5">
            <span class="font-bold text-purple-900 dark:text-purple-300 block">Titipan Material Operasional</span>
            <p class="text-slate-600 dark:text-slate-400">
                Material di tangan teknisi atau reseller tetap aset kantor. Tanggung jawab selesai setelah diverifikasi terpasang di pelanggan atau diretur kembali ke gudang.
            </p>
        </div>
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

    {{-- Tabs Navigation --}}
    <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-700 overflow-x-auto whitespace-nowrap">
        <button wire:click="setTab('custody')" type="button"
                class="px-4 py-2.5 font-bold text-xs sm:text-sm border-b-2 transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'custody' ? 'border-purple-600 text-purple-600 dark:text-purple-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' }}">
            <span class="material-symbols-outlined text-sm">inventory_2</span>
            <span>Barang di Tangan (Custody)</span>
        </button>

        <button wire:click="setTab('transfers')" type="button"
                class="px-4 py-2.5 font-bold text-xs sm:text-sm border-b-2 transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'transfers' ? 'border-purple-600 text-purple-600 dark:text-purple-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' }}">
            <span class="material-symbols-outlined text-sm">swap_horiz</span>
            <span>Riwayat & Konfirmasi Serah Terima</span>
        </button>
    </div>

    {{-- TAB 1: CUSTODY (BARANG DI TANGAN) --}}
    @if($activeTab === 'custody')
        <div class="space-y-4">
            {{-- Filter --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 p-4 shadow-xs">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                    <div class="relative flex-1 min-w-0">
                        <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-lg">search</span>
                        <input wire:model.live.debounce.300ms="search" type="text"
                               placeholder="Cari barang, serial number, atau nama pemegang..."
                               class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200 placeholder:text-slate-400">
                    </div>

                    <div class="w-full sm:w-auto sm:min-w-[220px]">
                        <select wire:model.live="holderTypeFilter"
                                class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200 cursor-pointer">
                            <option value="">Semua Pemegang (Reseller & Teknisi)</option>
                            <option value="reseller">Reseller Saja</option>
                            <option value="technician">Teknisi Saja</option>
                        </select>
                    </div>

                    <div class="min-w-[130px] flex-1 sm:flex-initial">
                        <select wire:model.live="perPage"
                                class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-purple-500 text-slate-900 dark:text-slate-100 cursor-pointer font-medium">
                            <option value="20">20 / Hal</option>
                            <option value="50">50 / Hal</option>
                            <option value="100">100 / Hal</option>
                            <option value="all">All (Semua)</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- Custody Table --}}
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-700/80 bg-slate-50/75 dark:bg-slate-900/40 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="w-[95px] px-2 py-3 text-center whitespace-nowrap">Aksi</th>
                                <th class="py-3 px-4">Pemegang Sementara</th>
                                <th class="py-3 px-4">Barang / Material</th>
                                <th class="py-3 px-4">Serial Number</th>
                                <th class="py-3 px-4 text-right">Jumlah Dipegang</th>
                                <th class="py-3 px-4">Pelanggan Tujuan</th>
                                <th class="py-3 px-4">Status Aset</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-xs sm:text-sm">
                            @forelse($custodies as $c)
                                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
                                    <td class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">
                                        <button type="button" 
                                                @click="openQuickModal({
                                                    id: {{ $c->id }},
                                                    code: '{{ addslashes($c->item?->sku ?? 'CUST-'.$c->id) }}',
                                                    title: '{{ addslashes($c->item?->name ?? 'Custody #'.$c->id) }}',
                                                    holder: '{{ addslashes($c->holder?->name ?? '-') }}',
                                                    holder_type: '{{ $c->holder_type }}',
                                                    item: '{{ addslashes($c->item?->name ?? '-') }}',
                                                    sn: '{{ addslashes($c->itemSerial?->serial_number ?? 'Non-Serial') }}',
                                                    qty: '{{ number_format($c->available_quantity, 0) }} {{ $c->item?->unit ?? 'unit' }}',
                                                    customer: '{{ addslashes($c->customer?->name ?? 'Stok Lapangan') }}',
                                                    can_handover: {{ ($c->holder_type === 'reseller' && $c->available_quantity > 0) ? 'true' : 'false' }}
                                                })"
                                                class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                            ⚡ Kelola
                                        </button>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <div class="font-bold text-slate-900 dark:text-slate-100">{{ $c->holder?->name ?? '-' }}</div>
                                        <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase px-1.5 py-0.5 rounded {{ $c->holder_type === 'reseller' ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' }}">
                                            {{ $c->holder_type }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 font-semibold text-slate-800 dark:text-slate-200">
                                        {{ $c->item?->name }}
                                        <span class="text-slate-400 font-mono text-[11px] ml-1">[{{ $c->item?->sku }}]</span>
                                    </td>
                                    <td class="py-3.5 px-4 font-mono text-xs">
                                        @if($c->itemSerial)
                                            <span class="font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">
                                                {{ $c->itemSerial->serial_number }}
                                            </span>
                                        @else
                                            <span class="text-slate-400">Non-Serial</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-black text-slate-900 dark:text-slate-100">
                                        {{ number_format($c->available_quantity, 0) }} {{ $c->item?->unit ?? 'unit' }}
                                    </td>
                                    <td class="py-3.5 px-4 text-slate-600 dark:text-slate-400">
                                        {{ $c->customer?->name ?? 'Stok Lapangan' }}
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <span class="inline-flex items-center gap-1 font-bold px-2 py-0.5 rounded text-[11px] bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-800">
                                            Titipan Sementara
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-12 text-center text-slate-400">
                                        <div class="flex flex-col items-center justify-center gap-2">
                                            <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600">inventory_2</span>
                                            <p class="text-sm">Tidak ada barang yang sedang berada dalam titipan (custody).</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-4 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="text-xs text-slate-500 dark:text-slate-400">
                        Menampilkan <span class="font-bold text-slate-700 dark:text-slate-200">{{ $custodies->firstItem() ?? 0 }}</span> - <span class="font-bold text-slate-700 dark:text-slate-200">{{ $custodies->lastItem() ?? 0 }}</span> dari total <span class="font-bold text-slate-700 dark:text-slate-200">{{ $custodies->total() }}</span> data
                    </div>
                    <div>
                        {{ $custodies->links() }}
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 2: TRANSFERS (SERAH TERIMA RESELLER -> TEKNISI) --}}
    @if($activeTab === 'transfers')
        <div class="space-y-4">
            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 p-4 shadow-xs flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <div class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                    Catatan log serah terima material dan status konfirmasi penerimaan.
                </div>
                <div class="min-w-[130px] flex-1 sm:flex-initial">
                    <select wire:model.live="perPage"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-purple-500 text-slate-900 dark:text-slate-100 cursor-pointer font-medium">
                        <option value="20">20 / Hal</option>
                        <option value="50">50 / Hal</option>
                        <option value="100">100 / Hal</option>
                        <option value="all">All (Semua)</option>
                    </select>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-700/80 bg-slate-50/75 dark:bg-slate-900/40 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="py-3 px-4">No. Serah Terima</th>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">Pihak Menyerahkan</th>
                            <th class="py-3 px-4">Penerima (Teknisi)</th>
                            <th class="py-3 px-4">Barang & Serial</th>
                            <th class="py-3 px-4 text-right">Jumlah</th>
                            <th class="py-3 px-4">Status Penerimaan</th>
                            <th class="py-3 px-4 text-right">Aksi Konfirmasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50 text-xs sm:text-sm">
                        @forelse($transfers as $trf)
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/20 transition-colors">
                                <td class="py-3.5 px-4 font-mono font-bold text-purple-700 dark:text-purple-400 text-xs">
                                    {{ $trf->transfer_number }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-400 text-xs">
                                    {{ $trf->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-800 dark:text-slate-200 font-semibold">
                                    {{ $trf->fromUser?->name ?? '-' }}
                                    <span class="text-[10px] text-slate-400 block uppercase">Reseller</span>
                                </td>
                                <td class="py-3.5 px-4 text-indigo-600 dark:text-indigo-400 font-bold">
                                    {{ $trf->toUser?->name ?? '-' }}
                                    <span class="text-[10px] text-slate-400 block uppercase font-normal">Teknisi</span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-800 dark:text-slate-200">
                                    <div class="font-semibold">{{ $trf->item?->name }}</div>
                                    @if($trf->itemSerial)
                                        <span class="font-mono text-[10px] text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 px-1.5 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">
                                            SN: {{ $trf->itemSerial->serial_number }}
                                        </span>
                                    @endif
                                    @if($trf->handover_photo_path || $trf->receipt_photo_path)
                                        <div class="flex flex-wrap gap-1.5 pt-1">
                                            @if($trf->handover_photo_path)
                                                <a href="{{ asset('storage/' . $trf->handover_photo_path) }}" target="_blank" title="Bukti serah terima">
                                                    <img src="{{ asset('storage/' . $trf->handover_photo_path) }}" alt="Bukti serah terima" class="w-8 h-8 rounded object-cover border border-slate-200 dark:border-slate-700">
                                                </a>
                                            @endif
                                            @if($trf->receipt_photo_path)
                                                <a href="{{ asset('storage/' . $trf->receipt_photo_path) }}" target="_blank" title="Bukti konfirmasi terima">
                                                    <img src="{{ asset('storage/' . $trf->receipt_photo_path) }}" alt="Bukti terima" class="w-8 h-8 rounded object-cover border border-slate-200 dark:border-slate-700">
                                                </a>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right font-black text-slate-900 dark:text-slate-100">
                                    {{ number_format($trf->quantity, 0) }} {{ $trf->item?->unit ?? 'unit' }}
                                </td>
                                <td class="py-3.5 px-4">
                                    @if($trf->status === 'accepted')
                                        <span class="inline-flex items-center gap-1 font-bold text-emerald-700 bg-emerald-50 dark:bg-emerald-950/40 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800 text-[11px]">
                                            <span class="material-symbols-outlined text-xs">check</span>
                                            Diterima Teknisi
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 font-bold text-amber-700 bg-amber-50 dark:bg-amber-950/40 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-800 text-[11px]">
                                            <span class="material-symbols-outlined text-xs">schedule</span>
                                            Menunggu Konfirmasi
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    @if($trf->status === 'pending_acceptance')
                                        @if($trf->to_user_id === auth()->id() || auth()->user()?->isSuperAdmin())
                                            <button wire:click="openAcceptModal({{ $trf->id }})"
                                                    class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-xs transition-colors flex items-center gap-1 ml-auto">
                                                <span class="material-symbols-outlined text-xs">check_circle</span>
                                                <span>Konfirmasi Terima</span>
                                            </button>
                                        @else
                                            <span class="text-xs text-amber-600 dark:text-amber-400 font-semibold italic">Menunggu Teknisi</span>
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-400">Selesai</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12 text-center text-slate-400">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600">swap_horiz</span>
                                        <p class="text-sm">Belum ada catatan serah terima material.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-200 dark:border-slate-700/80 flex flex-col sm:flex-row items-center justify-between gap-3">
                <div class="text-xs text-slate-500 dark:text-slate-400">
                    Menampilkan <span class="font-bold text-slate-700 dark:text-slate-200">{{ $transfers->firstItem() ?? 0 }}</span> - <span class="font-bold text-slate-700 dark:text-slate-200">{{ $transfers->lastItem() ?? 0 }}</span> dari total <span class="font-bold text-slate-700 dark:text-slate-200">{{ $transfers->total() }}</span> data
                </div>
                <div>
                    {{ $transfers->links() }}
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL SERAH TERIMA KE TEKNISI (METODE A) --}}
    @if($showHandoverModal && $selectedCustody)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-lg w-full p-6 space-y-6 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700/80 pb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-purple-50 dark:bg-purple-950/50 flex items-center justify-center text-purple-600 dark:text-purple-400">
                            <span class="material-symbols-outlined">handshake</span>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-slate-100">Serahkan Material ke Teknisi</h3>
                            <p class="text-xs text-slate-500">Metode A: Alihkan titipan material dari Reseller ke Teknisi</p>
                        </div>
                    </div>
                    <button wire:click="$set('showHandoverModal', false)" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/40 border border-slate-100 dark:border-slate-700/80 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span class="text-slate-400">Barang:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $selectedCustody->item?->name }}</span>
                    </div>
                    @if($selectedCustody->itemSerial)
                        <div class="flex justify-between">
                            <span class="text-slate-400">Serial Number:</span>
                            <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ $selectedCustody->itemSerial->serial_number }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <span class="text-slate-400">Jumlah Diserahkan:</span>
                        <span class="font-black text-slate-900 dark:text-slate-100">{{ number_format($selectedCustody->available_quantity, 0) }} {{ $selectedCustody->item?->unit }}</span>
                    </div>
                </div>

                <form wire:submit="submitHandover" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Teknisi Penerima *</label>
                        <select wire:model="handover_to_user_id" required
                                class="w-full py-2.5 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200 font-bold">
                            <option value="">-- Pilih Teknisi Pelaksana --</option>
                            @foreach($technicians as $tech)
                                <option value="{{ $tech->id }}">{{ $tech->name }}</option>
                            @endforeach
                        </select>
                        @error('handover_to_user_id') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                                Pelanggan Tujuan <span class="text-slate-400 font-normal">(Opsional)</span>
                            </label>
                            <select wire:model="handover_customer_id"
                                    class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200 font-medium">
                                <option value="">-- Tanpa Pelanggan Khusus --</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->code ?? ($c->customer_code ?? $c->phone) }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Jenis Pekerjaan</label>
                            <select wire:model="handover_work_order_type"
                                    class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200">
                                <option value="psb">Pemasangan Baru (PSB)</option>
                                <option value="maintenance">Gangguan / Maintenance</option>
                                <option value="other">Operasional Lapangan</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Jumlah yang Diserahkan ({{ $selectedCustody->item?->unit ?? 'unit' }}) *
                        </label>
                        @if($selectedCustody->itemSerial)
                            <input type="text" value="1 {{ $selectedCustody->item?->unit ?? 'unit' }} (SN: {{ $selectedCustody->itemSerial->serial_number }})" disabled
                                   class="w-full py-2 px-3 bg-slate-100 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono font-bold text-emerald-600 dark:text-emerald-400">
                        @else
                            <input wire:model="handover_quantity" type="number" step="any" min="0.01" max="{{ $selectedCustody->available_quantity }}" required
                                   class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200">
                            <span class="text-[11px] text-slate-400 mt-0.5 block">Tersedia di tangan Anda: <strong>{{ number_format($selectedCustody->available_quantity, 0) }} {{ $selectedCustody->item?->unit }}</strong></span>
                        @endif
                        @error('handover_quantity') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Catatan Serah Terima</label>
                        <input wire:model="handover_notes" type="text" placeholder="Contoh: Diserahkan di lokasi pasang untuk penarikan dropcore..."
                               class="w-full py-2 px-3 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs focus:ring-2 focus:ring-purple-500 text-slate-800 dark:text-slate-200">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Bukti Foto Serah Terima <span class="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <input type="file" wire:model="handover_photo" accept="image/*" capture="environment"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-purple-50 file:text-purple-700 dark:file:bg-purple-950/60 dark:file:text-purple-300 hover:file:bg-purple-100 cursor-pointer">
                        <p class="text-[11px] text-slate-400 mt-1">Foto barang saat diserahkan ke teknisi. Format JPG/PNG/WEBP, maks 5 MB.</p>
                        @error('handover_photo') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror

                        <div wire:loading wire:target="handover_photo" class="mt-2 text-xs text-purple-600 flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                            <span>Mengunggah foto...</span>
                        </div>

                        @if($handover_photo)
                            <div class="mt-2 flex items-center gap-3">
                                <img src="{{ $handover_photo->temporaryUrl() }}" alt="Preview bukti" class="w-20 h-20 rounded-xl object-cover border border-slate-200 dark:border-slate-700">
                                <button type="button" wire:click="$set('handover_photo', null)"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 rounded-lg">
                                    <span class="material-symbols-outlined text-sm">delete</span>
                                    <span>Hapus Foto</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-700/80">
                        <button wire:click="$set('showHandoverModal', false)" type="button"
                                class="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 transition-colors">
                            Batal
                        </button>
                        <button type="submit"
                                class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">send</span>
                            <span>Kirim Serah Terima</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL KONFIRMASI TERIMA SERAH TERIMA (OLEH TEKNISI) --}}
    @if($showAcceptModal && $this->selectedAcceptTransfer)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-3xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-lg w-full p-6 space-y-6 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700/80 pb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 flex items-center justify-center text-emerald-600 dark:text-emerald-400">
                            <span class="material-symbols-outlined">verified</span>
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-slate-100">Konfirmasi Penerimaan Barang</h3>
                            <p class="text-xs text-slate-500">{{ $this->selectedAcceptTransfer->transfer_number }}</p>
                        </div>
                    </div>
                    <button wire:click="closeAcceptModal" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/40 border border-slate-100 dark:border-slate-700 text-xs space-y-2">
                    <div class="flex justify-between">
                        <span class="text-slate-400">Barang</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $this->selectedAcceptTransfer->item?->name }}</span>
                    </div>
                    @if($this->selectedAcceptTransfer->itemSerial)
                        <div class="flex justify-between">
                            <span class="text-slate-400">Serial Number</span>
                            <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ $this->selectedAcceptTransfer->itemSerial->serial_number }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <span class="text-slate-400">Jumlah</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ number_format($this->selectedAcceptTransfer->quantity, 0) }} {{ $this->selectedAcceptTransfer->item?->unit ?? 'unit' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Dari</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">{{ $this->selectedAcceptTransfer->fromUser?->name ?? '-' }}</span>
                    </div>
                </div>

                <form wire:submit="confirmAccept" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Bukti Foto Penerimaan <span class="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <input type="file" wire:model="receipt_photo" accept="image/*" capture="environment"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 dark:file:bg-emerald-950/60 dark:file:text-emerald-300 hover:file:bg-emerald-100 cursor-pointer">
                        <p class="text-[11px] text-slate-400 mt-1">Foto barang yang diterima sebagai bukti serah terima fisik. Format JPG/PNG/WEBP, maks 5 MB.</p>
                        @error('receipt_photo') <span class="text-xs text-rose-500 font-semibold">{{ $message }}</span> @enderror

                        <div wire:loading wire:target="receipt_photo" class="mt-2 text-xs text-emerald-600 flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                            <span>Mengunggah foto...</span>
                        </div>

                        @if($receipt_photo)
                            <div class="mt-2 flex items-center gap-3">
                                <img src="{{ $receipt_photo->temporaryUrl() }}" alt="Preview bukti" class="w-20 h-20 rounded-xl object-cover border border-slate-200 dark:border-slate-700">
                                <button type="button" wire:click="$set('receipt_photo', null)"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 rounded-lg">
                                    <span class="material-symbols-outlined text-sm">delete</span>
                                    <span>Hapus Foto</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100 dark:border-slate-700/80">
                        <button wire:click="closeAcceptModal" type="button"
                                class="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 transition-colors">
                            Batal
                        </button>
                        <button type="submit"
                                class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-all flex items-center gap-1.5">
                            <span class="material-symbols-outlined text-sm">check_circle</span>
                            <span>Konfirmasi Terima</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal Custody --}}
    <x-quick-action-modal
        model="quickModalOpen"
        badge-code="activeItem.code"
        status-pill="'Titipan Sementara'"
        status-class="'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300'"
        title="activeItem.title"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3">
            <div class="p-3.5 bg-slate-50 dark:bg-slate-900/60 rounded-xl border border-slate-200 dark:border-slate-800 text-xs space-y-2.5">
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Pemegang Fisik:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="activeItem.holder + ' (' + activeItem.holder_type.toUpperCase() + ')'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Barang:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.item"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Serial Number:</span>
                    <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400" x-text="activeItem.sn"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Jumlah Dipegang:</span>
                    <span class="font-black text-slate-900 dark:text-slate-100" x-text="activeItem.qty"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400 font-medium">Peruntukan:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.customer"></span>
                </div>
            </div>

            <div x-show="activeItem.can_handover">
                <button type="button" 
                        @click="$wire.openHandoverModal(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-purple-600 hover:bg-purple-700 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                    <span class="material-symbols-outlined text-sm">handshake</span>
                    Serahkan ke Teknisi
                </button>
            </div>
        </div>

        <x-slot:utility>
            <span class="text-slate-400 text-xs">Aset Operasional Kantor</span>
        </x-slot:utility>
    </x-quick-action-modal>
</div>
