@php
    use Src\Domain\Workforce\Enums\AdvanceStatus;
    $paidTotal = $payments->sum('amount');
@endphp

<div class="space-y-3.5 pb-6">
    @section('header_title', 'Detail Kasbon')

    <div class="flex gap-2 print-hide">
        <a href="{{ route('technician.advances.index') }}"
           class="flex-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl px-4 py-2.5 font-bold text-sm text-center transition-colors">
            Kembali
        </a>
    </div>

    {{-- Header --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100 font-mono">{{ $advance->code }}</h1>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $status?->badgeClasses() ?? 'bg-slate-100 text-slate-700' }}">
                {{ $status?->label() ?? '-' }}
            </span>
        </div>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
            Diajukan {{ $advance->request_date ? $advance->request_date->format('d/m/Y') : '-' }}
        </p>
    </div>

    {{-- Ringkasan Finansial --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 shadow-sm space-y-3">
        <h2 class="text-xs font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">Ringkasan</h2>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Pokok Pinjaman</p>
                <p class="text-sm font-bold font-mono text-slate-900 dark:text-slate-100">Rp {{ number_format((float) $advance->principal_amount, 0, ',', '.') }}</p>
            </div>
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Cicilan / Bulan</p>
                <p class="text-sm font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->installment_amount ? 'Rp ' . number_format((float) $advance->installment_amount, 0, ',', '.') : '—' }}</p>
            </div>
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Total Dibayar</p>
                <p class="text-sm font-bold font-mono text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) $paidTotal, 0, ',', '.') }}</p>
            </div>
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Sisa Kasbon</p>
                <p class="text-sm font-bold font-mono text-rose-600 dark:text-rose-400">Rp {{ number_format((float) $outstanding, 0, ',', '.') }}</p>
            </div>
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Progres Cicilan</p>
                <p class="text-sm font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->paid_installments }}/{{ $advance->total_installments }}</p>
            </div>
            <div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Tanggal Cair</p>
                <p class="text-sm font-bold font-mono text-slate-900 dark:text-slate-100">{{ $advance->disbursed_at ? $advance->disbursed_at->format('d/m/Y') : '—' }}</p>
            </div>
        </div>

        @if($advance->reason)
            <div class="pt-3 border-t border-slate-100 dark:border-slate-700">
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mb-1">Alasan Pengajuan</p>
                <p class="text-xs text-slate-700 dark:text-slate-300">{{ $advance->reason }}</p>
            </div>
        @endif
    </div>

    {{-- Riwayat Pelunasan --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700">
            <h2 class="text-xs font-bold text-slate-700 dark:text-slate-200 uppercase tracking-wide">Riwayat Pelunasan</h2>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($payments as $pay)
                <div class="px-4 py-3 flex justify-between items-center">
                    <div>
                        <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">Cicilan #{{ $pay->installment_no }}</p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $pay->paid_at ? $pay->paid_at->format('d/m/Y') : '-' }} · {{ $pay->method }}</p>
                    </div>
                    <span class="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</span>
                </div>
            @empty
                <div class="px-4 py-8 text-center text-slate-400 dark:text-slate-500 text-xs">
                    Belum ada pelunasan tercatat.
                </div>
            @endforelse
        </div>
    </div>
</div>
