@php
    use Src\Domain\Workforce\Enums\AdvanceStatus;
@endphp

<div class="space-y-3.5 pb-6">
    @section('header_title', 'Kasbon Saya')

    @if($advances->isEmpty())
        <div class="bg-white dark:bg-slate-800 rounded-2xl p-8 text-center border border-slate-200 dark:border-slate-700">
            <span class="material-symbols-outlined text-slate-300 dark:text-slate-600 mb-2" style="font-size:48px">savings</span>
            <h3 class="text-slate-500 dark:text-slate-400 font-semibold text-sm">Belum ada data kasbon</h3>
        </div>
    @else
        <div class="space-y-3">
            @foreach($advances as $a)
                @php
                    $st = $a->status instanceof AdvanceStatus ? $a->status : AdvanceStatus::tryFrom((string) $a->status);
                @endphp
                <a href="{{ route('technician.advances.show', $a->id) }}" class="block bg-white dark:bg-slate-800 rounded-2xl p-4 border border-slate-200 dark:border-slate-700 shadow-sm active:scale-[0.98] transition-transform">
                    <div class="flex justify-between items-center mb-2">
                        <div class="flex items-center gap-2">
                            <div class="w-10 h-10 rounded-full bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 flex items-center justify-center">
                                <span class="material-symbols-outlined" style="font-size:20px">savings</span>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 dark:text-slate-200 text-sm font-mono">{{ $a->code }}</h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium uppercase tracking-wider">
                                    Pokok Rp {{ number_format((float) $a->principal_amount, 0, ',', '.') }}
                                </p>
                            </div>
                        </div>
                        <span class="material-symbols-outlined text-slate-400" style="font-size:20px">chevron_right</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-[10px] font-bold uppercase tracking-wider mt-3">
                        <span class="px-2 py-1 rounded-md {{ $st?->badgeClasses() ?? 'bg-slate-100 text-slate-600' }}">
                            {{ $st?->label() ?? '-' }}
                        </span>
                        <span class="px-2 py-1 rounded-md bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                            Sisa Rp {{ number_format((float) $a->outstanding_amount, 0, ',', '.') }}
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
