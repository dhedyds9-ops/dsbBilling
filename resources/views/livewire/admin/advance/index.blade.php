<div x-data="{
    quickModalOpen: false,
    activeItem: {},
    closeQuickModal() {
        this.quickModalOpen = false;
        this.activeItem = {};
    }
}" class="space-y-6 pb-12">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                <span class="material-symbols-outlined text-indigo-600 dark:text-indigo-400" style="font-size: 28px;">request_quote</span>
                Kasbon Karyawan
            </h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Pengajuan, persetujuan, pencairan, dan pelunasan kasbon/pinjaman pegawai &amp; pengurus reseller.</p>
        </div>
        <div class="flex items-center gap-2">
            @can('create', \App\Models\Workforce\EmployeeAdvance::class)
                <a href="{{ route('admin.advances.create') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-xs transition-colors cursor-pointer">
                    <span class="material-symbols-outlined notranslate" style="font-size: 18px;" translate="no">add</span>
                    Ajukan Kasbon
                </a>
            @endcan
        </div>
    </div>

    {{-- Kartu Statistik --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no">list_alt</span>
            </div>
            <div>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">Total Pengajuan</p>
                <p class="text-xl font-bold text-slate-900 dark:text-slate-100">{{ number_format($stats['total'] ?? 0) }}</p>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-amber-50 dark:bg-amber-900/40 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no">hourglass_top</span>
            </div>
            <div>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">Menunggu / Disetujui</p>
                <p class="text-xl font-bold text-amber-600 dark:text-amber-400">{{ number_format($stats['open'] ?? 0) }}</p>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no">payments</span>
            </div>
            <div>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">Kasbon Aktif (Cair)</p>
                <p class="text-xl font-bold text-indigo-600 dark:text-indigo-400">{{ number_format($stats['active'] ?? 0) }}</p>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs flex items-center gap-3">
            <div class="w-11 h-11 rounded-xl bg-rose-50 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined notranslate" translate="no">account_balance_wallet</span>
            </div>
            <div>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">Sisa Piutang</p>
                <p class="text-xl font-bold text-rose-600 dark:text-rose-400 font-mono">Rp {{ number_format($stats['outstanding'] ?? 0, 0, ',', '.') }}</p>
            </div>
        </div>
    </div>

    {{-- Filter Bar --}}
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 shadow-xs flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <select wire:model.live="filterStatus"
                    class="px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <option value="">Semua Status</option>
                @foreach($statuses as $st)
                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-full md:w-72 relative">
            <span class="material-symbols-outlined notranslate absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" translate="no" style="font-size:20px">search</span>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari kode, nama, atau NIK..."
                   class="w-full pl-10 pr-4 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>
    </div>

    {{-- Tabel --}}
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="w-[95px] px-2 py-3.5 text-center whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3.5">Kode</th>
                        <th class="px-4 py-3.5">Pegawai</th>
                        <th class="px-4 py-3.5">Pokok Pinjaman</th>
                        <th class="px-4 py-3.5">Cicilan / Bulan</th>
                        <th class="px-4 py-3.5">Sisa</th>
                        <th class="px-4 py-3.5 text-center">Status</th>
                        <th class="px-4 py-3.5">Tgl Pengajuan</th>
                        <th class="px-4 py-3.5">Tgl Cair</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($advances as $advance)
                        @php
                            $emp = $advance->employee;
                            $statusEnum = $advance->status instanceof \Src\Domain\Workforce\Enums\AdvanceStatus
                                ? $advance->status
                                : \Src\Domain\Workforce\Enums\AdvanceStatus::tryFrom((string) $advance->status);
                            $quickPayload = [
                                'id' => $advance->id,
                                'code' => $advance->code,
                                'title' => $emp?->name ?? 'Pegawai Terhapus',
                                'subtitle' => ($emp?->nik ?: '-') . ' • ' . ($emp?->position ?: 'Staf'),
                                'status' => $statusEnum?->label() ?? '-',
                                'status_class' => $statusEnum?->badgeClasses() ?? 'bg-slate-100 text-slate-700',
                                'principal' => 'Rp ' . number_format((float) $advance->principal_amount, 0, ',', '.'),
                                'installment' => $advance->installment_amount ? 'Rp ' . number_format((float) $advance->installment_amount, 0, ',', '.') : '-',
                                'outstanding' => 'Rp ' . number_format((float) $advance->outstanding_amount, 0, ',', '.'),
                                'progress' => ((int) $advance->paid_installments) . '/' . ((int) $advance->total_installments) . ' cicilan',
                                'show_url' => route('admin.advances.show', $advance->id),
                                'edit_url' => route('admin.advances.edit', $advance->id),
                                'can_edit' => $statusEnum === \Src\Domain\Workforce\Enums\AdvanceStatus::PENDING,
                            ];
                        @endphp
                        <tr wire:key="advance-row-{{ $advance->id }}" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="w-[95px] px-2 py-3.5 text-center whitespace-nowrap">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>

                            <td class="px-4 py-3.5 font-mono text-xs font-semibold text-blue-600 dark:text-blue-400">
                                {{ $advance->code }}
                            </td>

                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300 font-bold flex items-center justify-center text-xs shrink-0">
                                        {{ strtoupper(substr($emp?->name ?? 'U', 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ $emp?->name ?? 'Pegawai Terhapus' }}</p>
                                        <p class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $emp?->nik ?: '-' }} • {{ $emp?->position ?: 'Staf' }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3.5 font-mono text-xs font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format((float) $advance->principal_amount, 0, ',', '.') }}
                            </td>

                            <td class="px-4 py-3.5 font-mono text-xs text-slate-600 dark:text-slate-400">
                                {{ $advance->installment_amount ? 'Rp ' . number_format((float) $advance->installment_amount, 0, ',', '.') : '—' }}
                                <span class="text-[10px] text-slate-400">({{ $advance->paid_installments }}/{{ $advance->total_installments }})</span>
                            </td>

                            <td class="px-4 py-3.5 font-mono text-xs font-bold text-rose-600 dark:text-rose-400">
                                Rp {{ number_format((float) $advance->outstanding_amount, 0, ',', '.') }}
                            </td>

                            <td class="px-4 py-3.5 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusEnum?->badgeClasses() ?? 'bg-slate-100 text-slate-700' }}">
                                    {{ $statusEnum?->label() ?? '-' }}
                                </span>
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-600 dark:text-slate-400 font-mono">
                                {{ $advance->request_date ? $advance->request_date->format('d/m/Y') : '-' }}
                            </td>

                            <td class="px-4 py-3.5 text-xs text-slate-600 dark:text-slate-400 font-mono">
                                {{ $advance->disbursed_at ? $advance->disbursed_at->format('d/m/Y') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 mb-2" style="font-size: 48px;" translate="no">request_quote</span>
                                    <p class="text-base font-semibold text-slate-800 dark:text-slate-200">Belum Ada Kasbon</p>
                                    <p class="text-xs text-slate-400 mt-1">Belum ada pengajuan kasbon yang tercatat.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($advances->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/40">
                {{ $advances->links() }}
            </div>
        @endif
    </div>

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3.5">
            <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Pokok Pinjaman:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.principal || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Cicilan / Bulan:</span>
                    <span class="font-mono text-slate-700 dark:text-slate-300" x-text="activeItem.installment || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Progres:</span>
                    <span class="font-medium text-slate-700 dark:text-slate-300" x-text="activeItem.progress || '-'"></span>
                </div>
                <div class="flex justify-between items-center pt-1.5 border-t border-slate-200 dark:border-slate-700">
                    <span class="font-bold text-slate-700 dark:text-slate-200">Sisa Kasbon:</span>
                    <span class="font-mono font-bold text-rose-600 dark:text-rose-400" x-text="activeItem.outstanding || '-'"></span>
                </div>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.show_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                👁️ Lihat Detail
            </a>
            <template x-if="activeItem.can_edit">
                <a :href="activeItem.edit_url" class="text-slate-600 dark:text-slate-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                    ✏️ Edit Pengajuan
                </a>
            </template>
        </x-slot:utility>
    </x-quick-action-modal>
</div>
