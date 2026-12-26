<div class="flex items-center text-[11px] sm:text-xs shrink-0">
    @if(!$attendance)
        <button wire:click="checkIn" class="flex items-center gap-1 sm:gap-1.5 px-2 sm:px-3 py-1 bg-blue-600 hover:bg-blue-500 text-white rounded-full transition-colors font-semibold shadow-sm whitespace-nowrap" title="Klik untuk absen masuk">
            <i class="bi bi-person-check-fill"></i>
            <span class="sm:hidden">Check-In</span>
            <span class="hidden sm:inline">Check-In NOC</span>
        </button>
    @elseif($attendance && !$attendance->checked_out_at)
        <div class="flex items-center gap-1.5 sm:gap-2">
            <span class="hidden sm:inline text-emerald-400 font-mono font-bold tracking-wider whitespace-nowrap" title="Waktu masuk: {{ $attendance->checked_in_at->format('H:i') }}">
                <i class="bi bi-clock mr-0.5"></i> IN: {{ $attendance->checked_in_at->format('H:i') }}
            </span>
            <button wire:click="checkOut" class="flex items-center gap-1 sm:gap-1.5 px-2 sm:px-3 py-1 bg-orange-600 hover:bg-orange-500 text-white rounded-full transition-colors font-semibold shadow-sm whitespace-nowrap" title="Klik untuk absen pulang (Masuk {{ $attendance->checked_in_at->format('H:i') }})">
                <i class="bi bi-box-arrow-right"></i>
                <span>Check-Out</span>
            </button>
        </div>
    @else
        <div class="flex items-center gap-1 sm:gap-2 px-2 sm:px-3 py-1 bg-gray-800 text-gray-400 rounded-full font-mono font-semibold whitespace-nowrap" title="Shift Selesai">
            <i class="bi bi-check-circle-fill text-emerald-500"></i>
            <span class="sm:hidden">{{ $attendance->checked_out_at->format('H:i') }}</span>
            <span class="hidden sm:inline">Selesai ({{ $attendance->checked_out_at->format('H:i') }})</span>
        </div>
    @endif
</div>
