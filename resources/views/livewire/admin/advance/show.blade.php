@php
    use Src\Domain\Workforce\Enums\AdvanceStatus;
    $paidTotal = $payments->sum('amount');
@endphp

<div x-data="{ quickModalOpen: false, closeQuickModal() { this.quickModalOpen = false; } }" class="space-y-6 pb-12">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row justify-between sm:items-start gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100 font-mono">{{ $advance->code }}</h1>
                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $status?->badgeClasses() ?? 'bg-slate-100 text-slate-700' }}">
                    {{ $status?->label() ?? '-' }}
                </span>
            </div>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                Diajukan {{ $advance->request_date ? $advance->request_date->format('d/m/Y') : '-' }}
                oleh {{ $advance->creator?->name ?? '-' }}
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.advances.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                <span class="material-symbols-outlined notranslate" style="font-size: 18px;" translate="no">arrow_back</span>
                Kembali
            </a>
            <button type="button" @click="quickModalOpen = true"
                    class="btn-quick-action inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-xs transition-colors cursor-pointer">
                <span class="material-symbols-outlined notranslate" style="font-size: 18px;" translate="no">bolt</span>
                Kelola Kasbon
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Ringkasan Finansial --}}
        <div class="lg:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-4">
            <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">Ringkasan Finansial</h2>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Pokok Pinjaman</p>
                    <p class="text-lg font-bold font-mono text-slate-900 dark:text-slate-100">Rp {{ number_format((float) $advance->principal_amount, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Cicilan / Bulan</p>
                    <p class="text-lg font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->installment_amount ? 'Rp ' . number_format((float) $advance->installment_amount, 0, ',', '.') : '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Total Dibayar</p>
                    <p class="text-lg font-bold font-mono text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) $paidTotal, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Sisa Kasbon</p>
                    <p class="text-lg font-bold font-mono text-rose-600 dark:text-rose-400">Rp {{ number_format((float) $outstanding, 0, ',', '.') }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Progres Cicilan</p>
                    <p class="text-lg font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->paid_installments }}/{{ $advance->total_installments }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Tanggal Cair</p>
                    <p class="text-lg font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->disbursed_at ? $advance->disbursed_at->format('d/m/Y') : '—' }}</p>
                </div>
            </div>

            @if($advance->reason)
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400 mb-1">Alasan Pengajuan</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300">{{ $advance->reason }}</p>
                </div>
            @endif

            @if($advance->notes)
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400 mb-1">Catatan</p>
                    <p class="text-sm text-slate-700 dark:text-slate-300 whitespace-pre-line">{{ $advance->notes }}</p>
                </div>
            @endif
        </div>

        {{-- Profil Pegawai --}}
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-xs space-y-3">
            <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">Pegawai</h2>
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300 font-bold flex items-center justify-center text-lg shrink-0">
                    {{ strtoupper(substr($advance->employee?->name ?? 'U', 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <p class="font-semibold text-slate-900 dark:text-slate-100 truncate">{{ $advance->employee?->name ?? 'Pegawai Terhapus' }}</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-mono">{{ $advance->employee?->nik ?: '-' }}</p>
                </div>
            </div>
            <div class="text-sm space-y-1.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Jabatan</span><span class="text-slate-700 dark:text-slate-300">{{ $advance->employee?->position ?: 'Staf' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Gaji Pokok</span><span class="font-mono text-slate-700 dark:text-slate-300">Rp {{ number_format((float) ($advance->employee?->base_salary ?? 0), 0, ',', '.') }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Disetujui Oleh</span><span class="text-slate-700 dark:text-slate-300">{{ $advance->approvedBy?->name ?? '—' }}</span></div>
                @if($advance->reseller)
                    <div class="flex justify-between"><span class="text-slate-500 dark:text-slate-400">Reseller</span><span class="text-slate-700 dark:text-slate-300">{{ $advance->reseller->name }}</span></div>
                @endif
            </div>
        </div>
    </div>

    {{-- Riwayat Cicilan --}}
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800">
            <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">Riwayat Pelunasan</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm whitespace-nowrap">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Tanggal</th>
                        <th class="px-4 py-3">Nominal</th>
                        <th class="px-4 py-3">Metode</th>
                        <th class="px-4 py-3">Jurnal</th>
                        <th class="px-4 py-3">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($payments as $pay)
                        <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">{{ $pay->installment_no }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-700 dark:text-slate-300">{{ $pay->paid_at ? $pay->paid_at->format('d/m/Y') : '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-xs">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                    {{ $pay->method }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">{{ $pay->journalEntry?->code ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">{{ $pay->notes ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-slate-400 dark:text-slate-500 text-sm">
                                Belum ada pelunasan tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Quick Action Modal --}}
    <x-quick-action-modal model="quickModalOpen" on-close="closeQuickModal()">
        <div class="space-y-3.5">
            @if($status === AdvanceStatus::PENDING)
                @can('approve', $advance)
                    <button type="button"
                            @click="if(confirm('Setujui kasbon {{ $advance->code }}?')) { $wire.approve(); closeQuickModal(); }"
                            class="w-full flex items-center justify-center gap-2 py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition shadow-xs cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">check_circle</span>
                        Setujui Kasbon
                    </button>

                    <div class="p-3 bg-rose-50/60 dark:bg-rose-900/20 rounded-lg border border-rose-200 dark:border-rose-800 space-y-2">
                        <label class="block text-xs font-semibold text-rose-700 dark:text-rose-300">Tolak Pengajuan</label>
                        <input type="text" wire:model="rejectReason" placeholder="Alasan penolakan..."
                               class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-rose-200 dark:border-rose-800 rounded-lg text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500">
                        @error('rejectReason') <span class="text-rose-500 text-[11px]">{{ $message }}</span> @enderror
                        <button type="button"
                                @click="$wire.reject(); closeQuickModal();"
                                class="w-full py-2 px-3 text-xs font-semibold text-rose-700 dark:text-rose-300 bg-white dark:bg-slate-800 border border-rose-300 dark:border-rose-700 hover:bg-rose-50 dark:hover:bg-rose-900/30 rounded-lg transition cursor-pointer">
                            Tolak Kasbon
                        </button>
                    </div>
                @endcan
            @endif

            @if($status === AdvanceStatus::APPROVED)
                @can('disburse', $advance)
                    <button type="button"
                            @click="if(confirm('Cairkan kasbon {{ $advance->code }}? Jurnal piutang karyawan akan dibuat.')) { $wire.disburse(); closeQuickModal(); }"
                            class="w-full flex items-center justify-center gap-2 py-2.5 px-3 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition shadow-xs cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">payments</span>
                        Cairkan Dana
                    </button>
                @endcan
            @endif

            @if($status === AdvanceStatus::DISBURSED)
                @can('repay', $advance)
                    <div class="p-3 bg-emerald-50/60 dark:bg-emerald-900/20 rounded-lg border border-emerald-200 dark:border-emerald-800 space-y-2">
                        <label class="block text-xs font-semibold text-emerald-700 dark:text-emerald-300">Catat Pelunasan (Tunai / Transfer)</label>
                        <input type="number" step="0.01" min="1" wire:model="repayAmount" placeholder="Nominal pelunasan"
                               class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        @error('repayAmount') <span class="text-rose-500 text-[11px]">{{ $message }}</span> @enderror
                        <select wire:model="repayMethod"
                                class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer</option>
                        </select>
                        <input type="text" wire:model="repayNotes" placeholder="Catatan (opsional)"
                               class="w-full px-3 py-2 bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <button type="button"
                                @click="$wire.repay(); closeQuickModal();"
                                class="w-full py-2 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition cursor-pointer">
                            Simpan Pelunasan
                        </button>
                    </div>
                @endcan
            @endif

            @if(in_array($status, [AdvanceStatus::PENDING, AdvanceStatus::APPROVED], true))
                @can('update', $advance)
                    <button type="button"
                            @click="if(confirm('Batalkan kasbon {{ $advance->code }}?')) { $wire.cancel(); closeQuickModal(); }"
                            class="w-full flex items-center justify-center gap-2 py-2.5 px-3 text-xs font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 rounded-lg transition cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">block</span>
                        Batalkan Kasbon
                    </button>
                @endcan
            @endif

            @if(!$status?->isOpen())
                <p class="text-xs text-slate-500 dark:text-slate-400 text-center py-2">
                    Kasbon sudah final ({{ $status?->label() }}). Tidak ada aksi tersedia.
                </p>
            @endif
        </div>

        <x-slot:utility>
            @if($status === AdvanceStatus::PENDING && $advance->id)
                <a href="{{ route('admin.advances.edit', $advance->id) }}" class="text-slate-600 dark:text-slate-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                    ✏️ Edit Pengajuan
                </a>
            @endif
            <a href="{{ route('admin.advances.index') }}" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                📋 Daftar Kasbon
            </a>
        </x-slot:utility>
    </x-quick-action-modal>
</div>
