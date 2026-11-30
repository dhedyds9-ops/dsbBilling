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
                <span class="material-symbols-outlined text-indigo-600 dark:text-indigo-400 text-3xl">category</span>
                <span>Master Barang (Katalog Material ISP)</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                Kelola data material, perangkat aktif (ONU/Router), kabel dropcore, dan aksesoris jaringan.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <button wire:click="exportExcel" type="button"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center gap-2 px-3.5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs sm:text-sm font-bold rounded-xl shadow-xs transition-all cursor-pointer"
                    title="Download Data Master Barang ke Format Excel (.xlsx)">
                <span wire:loading.remove wire:target="exportExcel" class="material-symbols-outlined text-sm">download</span>
                <span wire:loading wire:target="exportExcel" class="material-symbols-outlined text-sm animate-spin">progress_activity</span>
                <span>Excel</span>
            </button>

            <button wire:click="openCreateModal" type="button"
                    class="inline-flex items-center justify-center gap-2 px-3.5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-bold rounded-xl shadow-sm shadow-indigo-200 dark:shadow-none transition-all">
                <span class="material-symbols-outlined text-sm">add</span>
                <span>Tambah Barang</span>
            </button>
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

    {{-- Filter & Search Card --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 p-4 shadow-xs">
        <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
            <div class="relative flex-1 min-w-[280px]">
                <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-lg">search</span>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama barang, SKU, merek, model..."
                       class="w-full pl-10 pr-4 py-2.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-slate-100 placeholder:text-slate-400">
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-[190px] flex-1 sm:flex-initial">
                    <select wire:model.live="categoryFilter"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-slate-100 cursor-pointer">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[190px] flex-1 sm:flex-initial">
                    <select wire:model.live="statusFilter"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-slate-100 cursor-pointer">
                        <option value="">Semua Status</option>
                        <option value="active">Hanya Aktif</option>
                        <option value="serialized">Perangkat Berserial (SN)</option>
                        <option value="low_stock">Stok Menipis (Kritis)</option>
                    </select>
                </div>

                <div class="min-w-[130px] flex-1 sm:flex-initial">
                    <select wire:model.live="perPage"
                            class="w-full py-2.5 px-3.5 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 text-slate-900 dark:text-slate-100 cursor-pointer font-medium">
                        <option value="20">20 / Hal</option>
                        <option value="50">50 / Hal</option>
                        <option value="100">100 / Hal</option>
                        <option value="all">All (Semua)</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    {{-- Items Table --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs sm:text-sm">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 font-bold uppercase text-[10px] tracking-wider">
                        <th class="w-[95px] px-2 py-3.5 whitespace-nowrap text-center">Aksi</th>
                        <th class="px-4 py-3.5">SKU & Kode</th>
                        <th class="px-4 py-3.5">Nama Barang & Spek</th>
                        <th class="px-4 py-3.5">Kategori</th>
                        <th class="px-4 py-3.5 text-right">Stok Fisik</th>
                        <th class="px-4 py-3.5">Tipe Pelacakan</th>
                        <th class="px-4 py-3.5 text-right">Harga Beli</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($items as $item)
                        @php
                            $totalStock = $item->total_stock;
                            $minStock = (int) $item->min_stock;
                            $isLow = $totalStock > 0 && $totalStock <= $minStock;
                            $isOut = $totalStock <= 0;
                        @endphp
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/30 transition-colors">
                            <td class="w-[95px] px-2 py-3 whitespace-nowrap text-center">
                                <button type="button" 
                                        @click="openQuickModal({
                                            id: {{ $item->id }},
                                            code: '{{ addslashes($item->sku) }}',
                                            title: '{{ addslashes($item->name) }}',
                                            category: '{{ addslashes($item->category) }}',
                                            brand_model: '{{ addslashes(trim(($item->brand ? $item->brand . ' ' : '') . ($item->model ?: '')) ?: '-') }}',
                                            branch: '{{ addslashes($item->branch?->name ?? '-') }}',
                                            stock: '{{ number_format($totalStock, 0, ',', '.') }} {{ $item->unit }} (Min: {{ $minStock }})',
                                            tracking: '{{ $item->is_serialized ? 'Serial Number (SN)' : 'Non-Serial' }}{{ $item->is_reusable ? ' • Reusable' : '' }}',
                                            is_serialized: {{ $item->is_serialized ? 'true' : 'false' }},
                                            price: '{{ $item->cost_price ? 'Rp' . number_format($item->cost_price, 0, ',', '.') : '-' }}',
                                            status_label: '{{ $isOut ? 'Habis' : ($isLow ? 'Menipis' : 'Tersedia') }}',
                                            status_class: '{{ $isOut ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : ($isLow ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400') }}',
                                            status_dot_class: '{{ $isOut ? 'bg-red-500' : ($isLow ? 'bg-amber-500' : 'bg-emerald-500') }}'
                                        })"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                {{ $item->sku }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 dark:text-slate-100">{{ $item->name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ $item->brand ? $item->brand . ' ' : '' }}{{ $item->model ?: '' }}
                                    @if($item->branch)
                                        <span class="text-indigo-500">• Cabang: {{ $item->branch->name }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                    {{ $item->category }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="font-black text-sm {{ $isOut ? 'text-rose-600' : ($isLow ? 'text-amber-600' : 'text-slate-900 dark:text-slate-100') }}">
                                    {{ number_format($totalStock, 0, ',', '.') }} {{ $item->unit }}
                                </div>
                                <div class="text-[10px] text-slate-400">Min: {{ $minStock }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if($item->is_serialized)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-purple-50 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                                            <span class="material-symbols-outlined" style="font-size:12px">qr_code_scanner</span>
                                            <span>Serial Number</span>
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-400">
                                            Non-Serial
                                        </span>
                                    @endif

                                    @if($item->is_reusable)
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-50 text-blue-600 dark:bg-blue-900/30 dark:text-blue-300">
                                            Reusable
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right text-slate-700 dark:text-slate-300 font-medium">
                                {{ $item->cost_price ? 'Rp' . number_format($item->cost_price, 0, ',', '.') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <span class="material-symbols-outlined text-4xl mb-2">category</span>
                                <p class="text-xs font-semibold">Belum ada barang yang terdaftar di katalog.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="text-xs text-slate-500 dark:text-slate-400">
                Menampilkan <span class="font-bold text-slate-700 dark:text-slate-200">{{ $items->firstItem() ?? 0 }}</span> - <span class="font-bold text-slate-700 dark:text-slate-200">{{ $items->lastItem() ?? 0 }}</span> dari total <span class="font-bold text-slate-700 dark:text-slate-200">{{ $items->total() }}</span> barang
            </div>
            <div>
                {{ $items->links() }}
            </div>
        </div>
    </div>

    {{-- MODAL TAMBAH / EDIT BARANG --}}
    @if($showFormModal)
        <div class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn" style="z-index: 9990;">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 max-w-lg w-full space-y-4 shadow-2xl max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="text-base font-black text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <span class="material-symbols-outlined text-indigo-600">{{ $itemId ? 'edit' : 'add_box' }}</span>
                        <span>{{ $itemId ? 'Edit Barang' : 'Tambah Barang Baru' }}</span>
                    </h3>
                    <button wire:click="$set('showFormModal', false)" type="button" class="text-slate-400 hover:text-slate-600">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <div class="space-y-3">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300">SKU / Kode Barang *</label>
                                <button type="button" wire:click="refreshSuggestedSku" title="Generate Otomatis Kode Barang"
                                        class="text-[11px] text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300 font-semibold flex items-center gap-0.5 transition-colors">
                                    <span class="material-symbols-outlined notranslate text-[14px]" translate="no">autorenew</span>
                                    <span>Auto Generate</span>
                                </button>
                            </div>
                            <div class="relative">
                                <input type="text" wire:model="sku" placeholder="Contoh: ONT-0001"
                                       class="w-full pr-8 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono uppercase bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <button type="button" wire:click="refreshSuggestedSku" title="Generate Ulang Kode Baru"
                                        class="absolute right-2 top-2 text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 p-0.5">
                                    <span class="material-symbols-outlined notranslate text-[18px]" translate="no">autorenew</span>
                                </button>
                            </div>
                            @error('sku') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror

                            {{-- Rekomendasi Chips --}}
                            @if(!empty($skuRecommendations))
                                <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">Pilihan Rekomendasi:</span>
                                    @foreach($skuRecommendations as $rec)
                                        <button type="button" wire:click="applySuggestedSku('{{ $rec['code'] }}')"
                                                title="Gunakan {{ $rec['code'] }} ({{ $rec['label'] }})"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-mono font-bold transition-all {{ $sku === $rec['code'] ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700' }}">
                                            <span>{{ $rec['code'] }}</span>
                                            <span class="text-[9px] font-sans font-normal opacity-75">({{ $rec['label'] }})</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Kategori *</label>
                            <select wire:model.live="category" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                @foreach($categories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Nama Barang *</label>
                        <input type="text" wire:model.live.debounce.300ms="name" placeholder="Contoh: ONT GPON ZTE F609 V3 / Dropcore 1 Core 1000m"
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        @error('name') <span class="text-rose-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Satuan *</label>
                            <select wire:model="unit" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="unit">unit</option>
                                <option value="pcs">pcs</option>
                                <option value="meter">meter</option>
                                <option value="roll">roll</option>
                                <option value="set">set</option>
                                <option value="pack">pack</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Merek (Vendor)</label>
                            <select wire:model.live="brand" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="">-- Pilih Vendor / Merek --</option>
                                @foreach($brandList as $b)
                                    <option value="{{ $b }}">{{ $b }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Model / Tipe</label>
                            <input type="text" wire:model.live.debounce.300ms="model" placeholder="F609, HG8245H..." class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Harga Beli / Perolehan (Rp)</label>
                            <input type="number" wire:model="cost_price" placeholder="0" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Min. Stok Kritis</label>
                            <input type="number" wire:model="min_stock" min="0" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                        </div>
                    </div>

                    {{-- Toggle Options --}}
                    <div class="p-3 bg-slate-50 dark:bg-slate-800/60 rounded-xl space-y-2 border border-slate-100 dark:border-slate-700">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="is_serialized" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Wajib Lacak Serial Number (Khusus Modem ONT / Router)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="is_reusable" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Barang Reusable (Dapat dibongkar/dismantle & digunakan ulang)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-300">Status Aktif (Dapat dipilih dalam transaksi)</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Keterangan / Spesifikasi Tambahan</label>
                        <textarea wire:model="description" rows="2" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100"></textarea>
                    </div>
                </div>

                <div class="flex gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <button wire:click="$set('showFormModal', false)" type="button"
                            class="flex-1 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold hover:bg-slate-200 transition-colors">
                        Batal
                    </button>
                    <button wire:click="saveItem" type="button"
                            class="flex-1 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md transition-colors">
                        Simpan Barang
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL DAFTAR SERIAL NUMBER UNIT --}}
    @if($showSerialsModal)
        <div class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm animate-fadeIn" style="z-index: 9990;" wire:click.self="$set('showSerialsModal', false)" @keydown.window.escape="$wire.set('showSerialsModal', false)">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 max-w-5xl w-full space-y-4 shadow-2xl max-h-[92vh] overflow-y-auto relative z-10">
                {{-- Modal Header --}}
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="text-base font-black text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span class="material-symbols-outlined text-purple-600">devices</span>
                            <span>Unit Serial: {{ $selectedItemNameForSerials }}</span>
                        </h3>
                        <p class="text-[11px] text-slate-400">Daftar fisik unit perangkat, status pelacakan individual, dan registrasi Serial Number.</p>
                    </div>
                    <button wire:click="$set('showSerialsModal', false)" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                {{-- Flash Notifications --}}
                @if(session()->has('serial_success'))
                    <div class="p-3 bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 rounded-xl text-xs flex items-center gap-2 animate-fadeIn">
                        <span class="material-symbols-outlined text-emerald-600 dark:text-emerald-400 text-sm">check_circle</span>
                        <span>{{ session('serial_success') }}</span>
                    </div>
                @endif
                @if(session()->has('serial_error'))
                    <div class="p-3 bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 rounded-xl text-xs flex items-center gap-2 animate-fadeIn">
                        <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-sm">error</span>
                        <span>{{ session('serial_error') }}</span>
                    </div>
                @endif

                {{-- Summary Stats & Add Action Bar --}}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-100 dark:border-slate-700/60">
                    <div class="flex items-center gap-3 text-xs">
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-500 dark:text-slate-400">Total Stok Fisik:</span>
                            <span class="font-bold text-slate-800 dark:text-slate-200 px-2 py-0.5 rounded-lg bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600">{{ $totalStockForSelectedItem }}</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-500 dark:text-slate-400">SN di Gudang:</span>
                            <span class="font-bold text-purple-700 dark:text-purple-300 px-2 py-0.5 rounded-lg bg-purple-50 dark:bg-purple-950/60 border border-purple-200 dark:border-purple-800">{{ $totalSerialsInWarehouse }}</span>
                        </div>
                    </div>

                    <button type="button"
                            wire:click="toggleAddSerialSection"
                            class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition shadow-xs cursor-pointer
                                   {{ $showAddSerialSection ? 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200' : 'bg-purple-600 hover:bg-purple-700 text-white shadow-purple-500/20' }}">
                        <span class="material-symbols-outlined text-sm">{{ $showAddSerialSection ? 'expand_less' : 'add_circle' }}</span>
                        <span>{{ $showAddSerialSection ? 'Tutup Form Tambah' : 'Tambah Unit Serial' }}</span>
                    </button>
                </div>

                {{-- Alert jika ada selisih stok fisik vs serial terdaftar --}}
                @if($totalStockForSelectedItem > $totalSerialsInWarehouse)
                    <div class="p-3 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl text-xs text-amber-800 dark:text-amber-300 flex items-start gap-2">
                        <span class="material-symbols-outlined text-amber-600 text-base shrink-0 mt-0.5">info</span>
                        <div>
                            <strong>Perhatian:</strong> Terdapat <strong>{{ $totalStockForSelectedItem - $totalSerialsInWarehouse }} unit</strong> stok fisik di gudang yang belum memiliki Serial Number (SN). Anda dapat mendaftarkan nomor serial unit tersebut di bawah ini agar dapat dilacak dan didistribusikan ke teknisi atau pelanggan.
                        </div>
                    </div>
                @endif

                {{-- FORM EXPANDABLE TAMBAH SERIAL NUMBER --}}
                @if($showAddSerialSection)
                    <div class="p-4 bg-purple-50/50 dark:bg-purple-950/20 border-2 border-purple-300 dark:border-purple-800/80 rounded-2xl space-y-3 animate-fadeIn">
                        <div class="flex items-center justify-between pb-2 border-b border-purple-200/60 dark:border-purple-800/50">
                            <span class="text-xs font-black text-purple-900 dark:text-purple-200 flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-sm">qr_code_scanner</span>
                                <span>Pendaftaran Serial Number Baru</span>
                            </span>

                            {{-- Mode Switcher: Satuan vs Massal --}}
                            <div class="inline-flex p-0.5 bg-purple-100 dark:bg-purple-900/60 rounded-xl text-[11px] font-bold">
                                <button type="button"
                                        wire:click="$set('serialInputMode', 'single')"
                                        class="px-2.5 py-1 rounded-lg transition {{ $serialInputMode === 'single' ? 'bg-white dark:bg-purple-700 text-purple-900 dark:text-white shadow-xs' : 'text-purple-600 dark:text-purple-300 hover:text-purple-900' }}">
                                    Input Satuan
                                </button>
                                <button type="button"
                                        wire:click="$set('serialInputMode', 'bulk')"
                                        class="px-2.5 py-1 rounded-lg transition {{ $serialInputMode === 'bulk' ? 'bg-white dark:bg-purple-700 text-purple-900 dark:text-white shadow-xs' : 'text-purple-600 dark:text-purple-300 hover:text-purple-900' }}">
                                    Input Massal (Bulk)
                                </button>
                            </div>
                        </div>

                        {{-- Warehouse Selection --}}
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                Gudang Penyimpanan <span class="text-rose-500">*</span>
                            </label>
                            <select wire:model="serialWarehouseId"
                                    class="w-full text-xs py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-purple-500">
                                <option value="">-- Pilih Gudang Tujuan --</option>
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}">{{ $wh->name }} (Cabang: {{ $wh->branch->name ?? 'Pusat' }})</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- MODE SATUAN (SINGLE) --}}
                        @if($serialInputMode === 'single')
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                        Serial Number (SN) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text"
                                           wire:model="newSerialNumber"
                                           @keydown.enter.prevent="$wire.saveSerial()"
                                           placeholder="Contoh: ZTEGC1234567 / ALCL12345"
                                           class="w-full text-xs font-mono uppercase py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-purple-500">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                        MAC Address (Opsional)
                                    </label>
                                    <input type="text"
                                           wire:model="newMacAddress"
                                           @keydown.enter.prevent="$wire.saveSerial()"
                                           placeholder="Contoh: AA:BB:CC:DD:EE:FF"
                                           class="w-full text-xs font-mono uppercase py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-purple-500">
                                </div>
                            </div>
                        @else
                            {{-- MODE MASSAL (BULK) --}}
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                    Daftar Serial Number (1 per baris, atau format SN,MAC) <span class="text-rose-500">*</span>
                                </label>
                                <textarea wire:model="bulkSerials"
                                          rows="4"
                                          placeholder="Paste daftar SN dari Excel / Notepad di sini:&#10;ZTEGC1234567&#10;ZTEGC1234568,AA:BB:CC:DD:EE:01&#10;ZTEGC1234569"
                                          class="w-full text-xs font-mono py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-purple-500"></textarea>
                                <p class="text-[10px] text-slate-400 mt-1">Sistem otomatis mengabaikan baris kosong dan mendeteksi duplikasi.</p>
                            </div>
                        @endif

                        {{-- Metadata Row: Kondisi & Catatan --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Kondisi Fisik</label>
                                <select wire:model="serialCondition"
                                        class="w-full text-xs py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                                    <option value="good">Bagus / Baru (Good)</option>
                                    <option value="needs_check">Perlu Pengecekan (Needs Check)</option>
                                    <option value="damaged">Rusak (Damaged)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Catatan Tambahan (Opsional)</label>
                                <input type="text"
                                       wire:model="serialNotes"
                                       placeholder="Misal: Unboxing batch 1, Segel utuh..."
                                       class="w-full text-xs py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100">
                            </div>
                        </div>

                        {{-- Sync Checkbox & Action Button --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs text-slate-600 dark:text-slate-300">
                                <input type="checkbox" wire:model="autoSyncStock" class="rounded text-purple-600 focus:ring-purple-500">
                                <span>Sinkronkan saldo stok gudang jika jumlah serial fisik bertambah</span>
                            </label>

                            <button type="button"
                                    wire:click="saveSerial"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-purple-600 hover:bg-purple-700 disabled:opacity-50 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                                <span wire:loading.remove wire:target="saveSerial" class="material-symbols-outlined text-sm">save</span>
                                <span wire:loading wire:target="saveSerial" class="animate-spin material-symbols-outlined text-sm">progress_activity</span>
                                <span>Simpan Serial Unit</span>
                            </button>
                        </div>
                    </div>
                @endif

                {{-- Search & Barcode Scanner Controls --}}
                <div x-data="serialScanner()" class="space-y-3">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 notranslate" translate="no" style="font-size:16px">search</span>
                            <input type="text"
                                   id="serial-scanner-input"
                                   autofocus
                                   wire:model.live.debounce.150ms="serialSearch"
                                   @keydown.enter.prevent="$wire.set('serialSearch', $event.target.value.trim())"
                                   placeholder="Cari / scan serial number (alat scanner kasir / barcode)..."
                                   class="w-full pl-9 pr-8 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 font-mono focus:ring-2 focus:ring-purple-500 shadow-xs">
                            @if(!empty($serialSearch))
                                <button type="button" wire:click="$set('serialSearch', '')" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                    <span class="material-symbols-outlined text-[15px] notranslate" translate="no">cancel</span>
                                </button>
                            @endif
                        </div>

                        {{-- Tombol Scan Kamera HP --}}
                        <button type="button" @click="openCamera()"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-purple-50 hover:bg-purple-100 dark:bg-purple-950/60 dark:hover:bg-purple-900/60 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800 rounded-xl text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer"
                                title="Pindai Barcode menggunakan Kamera HP">
                            <span class="material-symbols-outlined text-sm notranslate" translate="no">qr_code_scanner</span>
                            <span class="hidden sm:inline">Scan HP</span>
                        </button>
                    </div>

                    {{-- Camera Scanner Overlay --}}
                    <div x-show="cameraOpen" x-cloak class="p-3 bg-slate-900 rounded-2xl space-y-2 border border-purple-500/40">
                        <div class="flex items-center justify-between text-white text-xs">
                            <span class="flex items-center gap-1.5 font-bold text-purple-300">
                                <span class="material-symbols-outlined text-xs notranslate" translate="no">photo_camera</span>
                                Arahkan kamera ke Barcode / QR Serial Number
                            </span>
                            <button type="button" @click="closeCamera()" class="text-slate-400 hover:text-white">
                                <span class="material-symbols-outlined text-sm notranslate" translate="no">close</span>
                            </button>
                        </div>
                        <div id="sn-barcode-reader" class="rounded-xl overflow-hidden bg-black min-h-[160px] max-h-56"></div>
                    </div>
                </div>

                {{-- Table Serials --}}
                <div class="border border-slate-200 dark:border-slate-700 rounded-xl overflow-x-auto shadow-xs">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/80 text-[11px] text-slate-500 uppercase tracking-wider font-bold">
                            <tr>
                                <th class="px-3.5 py-3 whitespace-nowrap">Serial Number</th>
                                <th class="px-3.5 py-3 whitespace-nowrap">MAC Address</th>
                                <th class="px-3.5 py-3 whitespace-nowrap">Lokasi / Gudang</th>
                                <th class="px-3.5 py-3 min-w-[220px]">Status & Pemegang</th>
                                <th class="px-3.5 py-3 whitespace-nowrap">Kondisi</th>
                                <th class="px-3.5 py-3 text-center whitespace-nowrap min-w-[140px]">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            @forelse($serials as $sn)
                                <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/50 transition">
                                    <td class="px-3.5 py-3 font-mono font-bold text-slate-900 dark:text-slate-100 whitespace-nowrap">
                                        {{ $sn->serial_number }}
                                    </td>
                                    <td class="px-3.5 py-3 font-mono text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                        {{ $sn->mac_address ?: '-' }}
                                    </td>
                                    <td class="px-3.5 py-3 text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                        {{ $sn->warehouse->name ?? '-' }}
                                    </td>
                                    <td class="px-3.5 py-3 min-w-[220px]">
                                        <div class="flex flex-col gap-0.5">
                                            @php
                                                $snStatusLabel = match($sn->status) {
                                                    'in_warehouse' => 'Di Gudang',
                                                    'in_custody' => ($sn->custodian?->hasRole('reseller') ? 'Di Reseller' : 'Di Teknisi'),
                                                    'installed' => 'Terpasang',
                                                    'returned' => 'Diretur',
                                                    'damaged' => 'Rusak',
                                                    default => str_replace('_', ' ', ucfirst($sn->status)),
                                                };
                                            @endphp
                                            <span class="inline-block w-fit px-2 py-0.5 rounded text-[10px] font-bold
                                                {{ $sn->status === 'installed' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : ($sn->status === 'in_warehouse' ? 'bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300') }}">
                                                {{ $snStatusLabel }}
                                            </span>
                                            @if($sn->customer)
                                                <span class="text-[11px] text-indigo-600 dark:text-indigo-400 font-bold">Pelanggan: {{ $sn->customer->name }}</span>
                                            @elseif($sn->custodian)
                                                <span class="text-[11px] text-amber-600 dark:text-amber-400 font-bold">Pegang: {{ $sn->custodian->name }}</span>
                                            @endif

                                            {{-- OLT Live Detection Badge jika ONU terdeteksi di OLT --}}
                                            @if($sn->onu)
                                                @php
                                                    $isOltOnline = $sn->onu->operational_status === 'online' || ($sn->onu->last_seen_at && \Carbon\Carbon::parse($sn->onu->last_seen_at)->gte(now()->subMinutes(15)));
                                                @endphp
                                                <div class="mt-1 flex items-center gap-1 text-[10px]">
                                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded font-bold border
                                                        {{ $isOltOnline ? 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800' : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700' }}">
                                                        <span class="w-1.5 h-1.5 rounded-full {{ $isOltOnline ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400' }}"></span>
                                                        <span>OLT: {{ $sn->onu->olt->name ?? 'Terhubung' }}</span>
                                                        @if($sn->onu->pon_port)
                                                             <span>({{ $sn->onu->pon_port }})</span>
                                                        @endif
                                                        @if($sn->onu->rx_power_dbm !== null)
                                                            <span>RX: {{ $sn->onu->rx_power_dbm }} dBm</span>
                                                        @endif
                                                    </span>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3.5 py-3 whitespace-nowrap">
                                        <span class="text-[11px] font-medium
                                            {{ $sn->condition === 'good' ? 'text-emerald-600 dark:text-emerald-400' : ($sn->condition === 'needs_check' ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400') }}">
                                            {{ $sn->condition === 'good' ? 'Bagus' : ($sn->condition === 'needs_check' ? 'Perlu Cek' : 'Rusak') }}
                                        </span>
                                    </td>
                                    <td class="px-3.5 py-3 text-center whitespace-nowrap min-w-[140px]">
                                        <div class="inline-flex items-center justify-center gap-2">
                                            {{-- Tombol Hubungkan / Pasang ke Pelanggan --}}
                                            @if($sn->status !== 'installed')
                                                <button type="button"
                                                        wire:click="openAssignCustomerModal({{ $sn->id }})"
                                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 dark:hover:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-[11px] font-bold transition shadow-xs cursor-pointer whitespace-nowrap"
                                                        title="Tandai unit ini sudah terpasang pada pelanggan">
                                                    <span class="material-symbols-outlined text-[14px]">person_add</span>
                                                    <span>Pasang</span>
                                                </button>
                                            @endif

                                            {{-- Tombol Hapus jika masih di gudang --}}
                                            @if($sn->status === 'in_warehouse')
                                                <button type="button"
                                                        wire:click="deleteSerial({{ $sn->id }})"
                                                        wire:confirm="Yakin ingin menghapus Serial Number '{{ $sn->serial_number }}' dari gudang?"
                                                        class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition cursor-pointer"
                                                        title="Hapus Serial Number">
                                                    <span class="material-symbols-outlined text-base">delete</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-8 text-center text-slate-400">
                                        <div class="flex flex-col items-center justify-center gap-1.5">
                                            <span class="material-symbols-outlined text-3xl text-slate-300 dark:text-slate-600">inventory_2</span>
                                            <span>Belum ada unit serial terdaftar untuk barang ini.</span>
                                            <span class="text-[11px] text-slate-400">Klik tombol <strong>"Tambah Unit Serial"</strong> di atas untuk mendaftarkan serial perangkat.</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($serials instanceof \Illuminate\Pagination\LengthAwarePaginator)
                    <div>{{ $serials->links() }}</div>
                @endif
            </div>
        </div>
    @endif

    {{-- MODAL HUBUNGKAN / PASANG KE PELANGGAN --}}
    @if($showAssignCustomerModal)
        <div class="fixed inset-0 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm animate-fadeIn"
             style="z-index: 9999;"
             wire:click.self="closeAssignCustomerModal"
             @keydown.window.escape="$wire.closeAssignCustomerModal()">
            <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 max-w-lg w-full space-y-4 shadow-2xl relative z-10">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="text-base font-black text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span class="material-symbols-outlined text-indigo-600">how_to_reg</span>
                            <span>Pasang ke Pelanggan</span>
                        </h3>
                        <p class="text-[11px] text-slate-400">Tandai unit SN <strong class="text-indigo-600 dark:text-indigo-400 font-mono">{{ $assigningSerialNumber }}</strong> sebagai terpasang di rumah pelanggan.</p>
                    </div>
                    <button wire:click="closeAssignCustomerModal" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                @if(session()->has('serial_error'))
                    <div class="p-3 bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 rounded-xl text-xs flex items-center gap-2 animate-fadeIn">
                        <span class="material-symbols-outlined text-rose-600 dark:text-rose-400 text-sm">error</span>
                        <span>{{ session('serial_error') }}</span>
                    </div>
                @endif

                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Cari Nama / No. HP / Kode Pelanggan
                        </label>
                        <input type="text"
                               wire:model.live.debounce.250ms="assignCustomerSearch"
                               placeholder="Ketik nama, nomor HP, atau kode pelanggan..."
                               class="w-full text-xs py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Pilih Pelanggan <span class="text-rose-500">*</span>
                        </label>
                        <select wire:model="assignCustomerId"
                                class="w-full text-xs py-2 px-3 border border-slate-300 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500">
                            <option value="">-- Pilih Pelanggan --</option>
                            @foreach($customersList as $cust)
                                <option value="{{ $cust->id }}">[{{ $cust->code ?? ('ID #'.$cust->id) }}] {{ $cust->name }} ({{ $cust->phone ?: 'Tanpa HP' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <p class="text-[11px] text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-800/60 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700">
                        💡 <strong>Catatan:</strong> Setelah disimpan, status serial unit otomatis berubah menjadi <span class="font-bold text-emerald-600">INSTALLED</span> dan tanggung jawab unit pada teknisi/gudang otomatis terselesaikan.
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button"
                            wire:click="closeAssignCustomerModal"
                            class="px-4 py-2 text-xs font-bold text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition cursor-pointer">
                        Batal
                    </button>
                    <button type="button"
                            wire:click="saveAssignCustomer"
                            wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                        <span wire:loading.remove wire:target="saveAssignCustomer" class="material-symbols-outlined text-sm">check</span>
                        <span wire:loading wire:target="saveAssignCustomer" class="animate-spin material-symbols-outlined text-sm">progress_activity</span>
                        <span>Simpan & Tandai Terpasang</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- HTML5 QR/Barcode Scanner Script --}}
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        function serialScanner() {
            return {
                cameraOpen: false,
                html5QrCode: null,

                init() {
                    this.$nextTick(() => {
                        const input = document.getElementById('serial-scanner-input');
                        if (input) input.focus();
                    });
                },

                openCamera() {
                    this.cameraOpen = true;
                    this.$nextTick(() => {
                        if (!this.html5QrCode) {
                            this.html5QrCode = new Html5Qrcode("sn-barcode-reader");
                        }
                        this.html5QrCode.start(
                            { facingMode: "environment" },
                            { fps: 12, qrbox: { width: 280, height: 140 } },
                            (decodedText) => {
                                const clean = decodedText.trim();
                                if (this.$wire) {
                                    this.$wire.set('serialSearch', clean);
                                }
                                this.closeCamera();
                                if (navigator.vibrate) navigator.vibrate(100);
                            },
                            () => {}
                        ).catch((err) => {
                            alert("Kamera tidak dapat diakses atau izin ditolak: " + err);
                            this.closeCamera();
                        });
                    });
                },

                closeCamera() {
                    if (this.html5QrCode) {
                        this.html5QrCode.stop().catch(() => {}).finally(() => {
                            this.cameraOpen = false;
                        });
                    } else {
                        this.cameraOpen = false;
                    }
                }
            };
        }
    </script>

    {{-- Quick Action Modal Master Barang --}}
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
                    <span class="text-slate-500 dark:text-slate-400">Kategori:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.category"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Merek / Model:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.brand_model"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Stok Fisik:</span>
                    <span class="font-bold text-slate-900 dark:text-slate-100" x-text="activeItem.stock"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Harga Beli:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.price"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Pelacakan:</span>
                    <span class="font-medium text-purple-600 dark:text-purple-400" x-text="activeItem.tracking"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500 dark:text-slate-400">Cabang:</span>
                    <span class="font-medium text-slate-700 dark:text-slate-300" x-text="activeItem.branch"></span>
                </div>
            </div>

            <div class="space-y-2">
                <button type="button" 
                        x-show="activeItem.is_serialized"
                        @click="$wire.openSerialsModal(activeItem.id); closeQuickModal()" 
                        class="w-full py-2.5 px-3 text-xs font-semibold text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/40 hover:bg-purple-100 border border-purple-200 dark:border-purple-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                    <span class="material-symbols-outlined text-sm">devices</span>
                    <span>Lihat Daftar Serial Number (SN)</span>
                </button>
            </div>
        </div>

        <x-slot:utility>
            <button type="button" 
                    @click="$wire.openEditModal(activeItem.id); closeQuickModal()" 
                    class="text-indigo-600 dark:text-indigo-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit Barang
            </button>
        </x-slot:utility>

        <x-slot:destructive>
            <button type="button" 
                    @click="if(confirm('Hapus barang ini dari katalog?')) { $wire.deleteItem(activeItem.id); closeQuickModal(); }" 
                    class="text-red-600 hover:text-red-700 hover:underline font-medium cursor-pointer">
                🗑️ Hapus
            </button>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>
