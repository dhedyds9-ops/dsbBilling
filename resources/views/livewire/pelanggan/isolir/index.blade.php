@php
  $sortIcon = function($field) use ($sortField, $sortDirection) {
    $dir = ($sortField ?? '') === $field ? (($sortDirection ?? '') === 'asc' ? '↑' : '↓') : '';
    return $dir ? " <span class='text-blue-600'>{$dir}</span>" : '';
  };
  $statusBadge = function($status, $since) {
    if (is_string($since) && $since !== '') {
      try { $d = \Illuminate\Support\Carbon::parse($since); } catch (\Throwable $e) { $d = null; }
    } else {
      $d = $since instanceof \DateTimeInterface ? \Illuminate\Support\Carbon::instance($since) : null;
    }
    $days = $d ? now()->diffInDays($d) : 0;
    $cls = $days >= 14 ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'
         : ($days >= 7 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'
         : 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200');
    return "<span class='inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {$cls}'>" . ($days > 0 ? "Isolir {$days}h" : 'Isolir') . "</span>";
  };
@endphp
<div x-data="{
    quickModalOpen: false,
    activeItem: {},
    closeQuickModal() {
        this.quickModalOpen = false;
        this.activeItem = {};
    }
}">
  <!-- Header -->
  <div class="mb-6 flex flex-col sm:flex-row sm:items-start justify-between gap-4">
      <div>
          <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-3">
              <div class="w-10 h-10 rounded-full bg-red-100 dark:bg-red-900/50 flex items-center justify-center text-red-600 dark:text-red-400 font-bold text-sm shrink-0">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">wifi_off</span>
              </div>
              Pelanggan Terisolir
          </h1>
          <p class="text-slate-500 dark:text-slate-400 mt-1 text-sm sm:ml-[3.25rem]">Daftar pelanggan yang layanannya saat ini ditangguhkan akibat tunggakan pembayaran.</p>
      </div>
      <div class="flex items-center gap-3 w-full sm:w-auto">
          <button wire:click="exportCsv" class="w-full sm:w-auto justify-center px-4 py-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-sm font-semibold hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700/50 shadow-sm flex items-center gap-2 transition-colors whitespace-nowrap">
              <span class="material-symbols-outlined notranslate text-[18px]" translate="no">download</span>
              Export Data
          </button>
      </div>
  </div>

  <!-- KPI Cards -->
  <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
      <div class="cursor-pointer relative overflow-x-auto rounded-xl border border-red-200 dark:border-red-800/60 shadow-md bg-gradient-to-br from-red-50 to-white dark:from-red-950/50 dark:to-slate-800 transition-all">
          <div class="p-4 pt-5">
              <h3 class="text-xs font-bold text-red-500 dark:text-red-400 uppercase tracking-widest mb-2 flex items-center gap-2">
                  <span class="material-symbols-outlined notranslate text-[16px]" translate="no">block</span> Total Terisolir
              </h3>
              <div class="text-2xl font-black text-red-700 dark:text-red-300 mb-1">{{ number_format($summary['total'] ?? 0) }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400">Semua layanan yang dihentikan sementara</div>
          </div>
      </div>

      <div class="cursor-pointer relative overflow-x-auto rounded-xl border border-amber-200 dark:border-amber-800/60 shadow-md bg-gradient-to-br from-amber-50 to-white dark:from-amber-950/50 dark:to-slate-800 transition-all">
          <div class="p-4 pt-5">
              <h3 class="text-xs font-bold text-amber-500 dark:text-amber-400 uppercase tracking-widest mb-2 flex items-center gap-2">
                  <span class="material-symbols-outlined notranslate text-[16px]" translate="no">schedule</span> Isolir Hari Ini
              </h3>
              <div class="text-2xl font-black text-amber-700 dark:text-amber-300 mb-1">{{ number_format($summary['today'] ?? 0) }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400">Pelanggan yang baru terisolir dalam 24 jam</div>
          </div>
      </div>

      <div class="cursor-pointer relative overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700 shadow-md bg-gradient-to-br from-slate-50 to-white dark:from-slate-800 dark:to-slate-900 transition-all">
          <div class="p-4 pt-5">
              <h3 class="text-xs font-bold text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2 flex items-center gap-2">
                  <span class="material-symbols-outlined notranslate text-[16px]" translate="no">hourglass_bottom</span> Terlama Isolir
              </h3>
              <div class="text-xl font-black text-slate-700 dark:text-slate-300 mb-1 truncate">{{ $summary['terlama'] ?? '-' }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400">Rekor waktu isolir terlama yang masih aktif</div>
          </div>
      </div>
  </div>

  {{-- ERROR MESSAGE ALERT --}}
  @if($errorMessage)
      <div class="mb-6 flex items-center gap-3 px-4 py-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 rounded-xl text-red-700 dark:text-red-400 text-sm font-medium">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">error</span>
          <span>{{ $errorMessage }}</span>
      </div>
  @endif

  <!-- Main Content Card (Toolbar + Table) -->
  <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden mb-6">
      <!-- Toolbar -->
      <div class="p-3 sm:p-4 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row gap-3 justify-between items-stretch sm:items-center bg-slate-50/50 dark:bg-slate-800/50">
          <div class="relative w-full sm:flex-1 sm:max-w-md">
              <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                  <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:18px">search</span>
              </div>
              <input wire:model.live.debounce.300ms="search" type="text" 
                  class="block w-full pl-10 pr-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-white dark:bg-slate-900 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100 placeholder-slate-400" 
                  placeholder="Cari nama pelanggan...">
          </div>

          <div class="flex items-center justify-between sm:justify-end gap-2.5 w-full sm:w-auto">
              @if(count($selected ?? []) > 0)
                  <div class="flex items-center gap-1.5 bg-indigo-50 dark:bg-indigo-900/30 px-2.5 py-1.5 rounded-lg border border-indigo-100 dark:border-indigo-800/50">
                      <span class="text-xs font-medium text-indigo-700 dark:text-indigo-400 whitespace-nowrap">{{ count($selected) }} terpilih</span>
                      <div class="h-4 w-px bg-indigo-200 dark:bg-indigo-700 mx-0.5"></div>
                      <button wire:click="handleBulkAction('activate', {{ json_encode($selected) }})" class="text-xs font-bold text-emerald-600 hover:text-emerald-700 dark:text-emerald-400 px-1.5 py-0.5 hover:bg-emerald-50 dark:hover:bg-emerald-900/50 rounded transition-colors whitespace-nowrap">Aktifkan</button>
                      <button wire:click="handleBulkAction('send-wa', {{ json_encode($selected) }})" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 px-1.5 py-0.5 hover:bg-indigo-50 dark:hover:bg-indigo-900/50 rounded transition-colors whitespace-nowrap">Kirim WA</button>
                  </div>
              @endif
              <select wire:model.live="perPage" class="w-full sm:w-auto py-2 pl-3 pr-8 border border-slate-200 dark:border-slate-700 rounded-lg text-sm bg-white dark:bg-slate-900 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100">
                  <option value="20">20 / halaman</option>
                  <option value="50">50 / halaman</option>
                  <option value="all">Semua</option>
              </select>
          </div>
      </div>

      <div class="overflow-x-auto relative">
    @if ($errorMessage)
      <div class="mx-3 mt-3 p-3 rounded-md bg-red-50 dark:bg-red-900/30 border border-red-100 dark:border-red-800 text-red-700 dark:text-red-300 text-sm">
        {{ $errorMessage }}
      </div>
    @endif

    <table class="min-w-full text-sm">
      <thead class="bg-slate-50 dark:bg-slate-900/40 border-y border-slate-200 dark:border-slate-700">
        <tr>
          <th class="w-10 px-3 py-2 text-left">
            <label class="inline-flex items-center">
              <input type="checkbox" wire:model.live="selectAll"
                class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
            </label>
          </th>
          <th class="w-[95px] px-2 py-3 text-center text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 whitespace-nowrap">Aksi</th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('username')">
            Username{!! $sortIcon('username') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('customer_name')">
            Nama Pelanggan{!! $sortIcon('customer_name') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('package_name')">
            Paket{!! $sortIcon('package_name') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            Router
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('status')">
            Status{!! $sortIcon('status') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('alasan')">
            Alasan{!! $sortIcon('alasan') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('since_isolir')">
            Sejak Isolir{!! $sortIcon('since_isolir') !!}
          </th>
          <th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 cursor-pointer" wire:click="sortBy('last_due_date')">
            Jatuh Tempo Terakhir{!! $sortIcon('last_due_date') !!}
          </th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100 dark:divide-slate-700/70">
        @forelse ($rows ?? [] as $row)
          @php
            $displayId = $row->display_id ?? "{$row->source_type}-{$row->id}";
            $phone = $row->customer_phone ?? '';
            $name = e($row->customer_name ?? '');
          @endphp
          <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-900/40 transition-colors">
            <td class="px-3 py-2">
              <label class="inline-flex items-center">
                <input type="checkbox" value="{{ $displayId }}" wire:model.live="selected"
                  class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
              </label>
            </td>
            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
              <button type="button"
                      @click="activeItem = {
                          id: {{ $row->id }},
                          displayId: '{{ $displayId }}',
                          sourceType: '{{ $row->source_type }}',
                          customerId: '{{ $row->customer_id ?? '' }}',
                          customerUrl: '{{ !empty($row->customer_id) ? route('crm.customers.show', $row->customer_id) : '' }}',
                          code: '{{ addslashes($row->username) }}',
                          title: '{{ addslashes($row->customer_name ?? $row->username) }}',
                          phone: '{{ addslashes($phone) }}',
                          name: '{{ addslashes($name) }}',
                          packageName: '{{ addslashes($row->package_name ?? '-') }}',
                          routerName: '{{ addslashes($row->router_name ?? '-') }}',
                          status: '{{ $row->status }}',
                          alasan: '{{ addslashes($row->alasan ?? 'Non pembayaran') }}',
                          sinceIsolir: '{{ $row->since_isolir ? (is_string($row->since_isolir) ? $row->since_isolir : \Illuminate\Support\Carbon::parse($row->since_isolir)->format('d/m/Y H:i')) : '-' }}',
                          lastDueDate: '{{ $row->last_due_date ? (is_string($row->last_due_date) ? $row->last_due_date : \Illuminate\Support\Carbon::parse($row->last_due_date)->format('d/m/Y')) : '-' }}'
                      }; quickModalOpen = true;"
                      class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                  ⚡ Kelola
              </button>
            </td>
            <td class="px-3 py-2">
              <div class="flex items-center gap-2">
                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400 uppercase">{{ strtoupper($row->source_type ?? '-') }}</span>
                <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $row->username }}</span>
              </div>
            </td>
            <td class="px-3 py-2 text-slate-700 dark:text-slate-200">
              <div>{{ $row->customer_name ?? '-' }}</div>
              @if ($phone)
                <div class="text-xs text-slate-400 dark:text-slate-500 dark:text-slate-400">{{ $phone }}</div>
              @endif
            </td>
            <td class="px-3 py-2 whitespace-nowrap">
              @if(!empty($row->package_name) && $row->package_name !== '-')
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800">
                  <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                  {{ $row->package_name }}
                </span>
              @else
                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-slate-400 bg-slate-100 dark:bg-slate-800">
                  -
                </span>
              @endif
            </td>
            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">
              {{ $row->router_name ?? '-' }}
            </td>
            <td class="px-3 py-2">{!! $statusBadge($row->status ?? 'suspended', $row->since_isolir ?? null) !!}</td>
            <td class="px-3 py-2 text-slate-600 dark:text-slate-300 text-xs">
              {{ $row->alasan ?? 'Non pembayaran' }}
            </td>
            <td class="px-3 py-2 text-slate-500 dark:text-slate-400 text-xs">
              {{ $row->since_isolir ? (is_string($row->since_isolir) ? $row->since_isolir : \Illuminate\Support\Carbon::parse($row->since_isolir)->format('d/m/Y H:i')) : '-' }}
            </td>
            <td class="px-3 py-2 text-slate-500 dark:text-slate-400 text-xs">
              {{ $row->last_due_date ? (is_string($row->last_due_date) ? $row->last_due_date : \Illuminate\Support\Carbon::parse($row->last_due_date)->format('d/m/Y')) : '-' }}
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="10" class="px-3 py-16 text-center">
              <div class="inline-flex flex-col items-center gap-2 text-slate-400 dark:text-slate-500 dark:text-slate-400">
                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 2.829a4.978 4.978 0 01-1.414-2.83m-1.414 5.658a9 9 0 01-2.167-9.238m7.824 2.167a1 1 0 111.414 1.414m-1.414-1.414L3 3m8.293 8.293l1.414 1.414"/></svg>
                <div class="text-sm font-medium">Tidak ada data pelanggan terisolir</div>
                <div class="text-xs opacity-80">Bagus! Semua pelanggan dalam kondisi aktif.</div>
              </div>
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
    {{ $rows->links('livewire::simple-tailwind') }}
  </div>
  </div> <!-- Close Main Content Card -->

  @include('partials.enterprise.confirm-modal')

  @if ($showPerpanjangModal)
    <div x-data="{ show: true }" x-show="show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4 overflow-y-auto">
      <div class="w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-2xl">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-start justify-between gap-3 shrink-0">
          <h3 class="font-semibold text-slate-900 dark:text-slate-100 break-words min-w-0">Beri Kelonggaran Waktu (Janji Bayar)</h3>
          <button wire:click="closeModals" class="p-1 rounded text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-200 shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>
        <div class="grid grid-cols-1 gap-3 px-5 py-4 min-h-0 overflow-y-auto">
          <div class="p-3 rounded-md bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <div class="text-xs text-slate-500 dark:text-slate-400">Pelanggan</div>
            <div class="text-sm font-semibold text-slate-800 dark:text-slate-100 break-words">{{ $selectedUser['name'] ?? '-' }}</div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Janji Bayar (Hari)</label>
            <select wire:model.live="formParams.grace_days" class="w-full text-sm rounded-md border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2">
              <option value="1">1 Hari</option>
              <option value="2">2 Hari</option>
              <option value="3">3 Hari</option>
              <option value="5">5 Hari</option>
              <option value="7">7 Hari</option>
            </select>
            @error('formParams.grace_days') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Catatan</label>
            <textarea wire:model.live="formParams.notes" rows="2" class="w-full text-sm rounded-md border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2"></textarea>
          </div>
        </div>
        <div class="px-5 py-4 flex flex-wrap items-center justify-end gap-2 bg-slate-50 dark:bg-slate-800/70 rounded-b-xl shrink-0">
          <button wire:click="closeModals" class="px-3 py-1.5 text-sm rounded-md border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-white dark:bg-slate-800 dark:hover:bg-slate-700">Batal</button>
          <button wire:click="submitPerpanjang" class="px-4 py-1.5 text-sm font-medium rounded-md bg-blue-600 hover:bg-blue-700 text-white shadow-sm">Simpan Perpanjangan</button>
        </div>
      </div>
    </div>
  @endif

  @if ($showGantiPaketModal)
    <div x-data="{ show: true }" x-show="show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4 overflow-y-auto">
      <div class="w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-2xl">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-start justify-between gap-3 shrink-0">
          <h3 class="font-semibold text-slate-900 dark:text-slate-100 break-words min-w-0">Ganti Paket Pelanggan</h3>
          <button wire:click="closeModals" class="p-1 rounded text-slate-400 hover:text-slate-600 dark:text-slate-400 dark:hover:text-slate-200 shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>
        <div class="grid grid-cols-1 gap-3 px-5 py-4 min-h-0 overflow-y-auto">
          <div class="p-3 rounded-md bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <div class="text-xs text-slate-500 dark:text-slate-400">Pelanggan</div>
            <div class="text-sm font-semibold text-slate-800 dark:text-slate-100 break-words">{{ $selectedUser['name'] ?? '-' }}</div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Pilih Paket Baru</label>
            <select wire:model.live="formParams.package_id" class="w-full text-sm rounded-md border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2">
              <option value="">Pilih Paket</option>
              @foreach ($filterOptions['packages'] ?? [] as $id => $name)
                <option value="{{ $id }}">{{ $name }}</option>
              @endforeach
            </select>
            @error('formParams.package_id') <span class="text-red-500 text-xs mt-1 block">{{ $message }}</span> @enderror
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-300 mb-1">Catatan</label>
            <textarea wire:model.live="formParams.notes" rows="2" class="w-full text-sm rounded-md border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2"></textarea>
          </div>
        </div>
        <div class="px-5 py-4 flex flex-wrap items-center justify-end gap-2 bg-slate-50 dark:bg-slate-800/70 rounded-b-xl shrink-0">
          <button wire:click="closeModals" class="px-3 py-1.5 text-sm rounded-md border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-white dark:bg-slate-800 dark:hover:bg-slate-700">Batal</button>
          <button wire:click="submitGantiPaket" class="px-4 py-1.5 text-sm font-medium rounded-md bg-purple-600 hover:bg-purple-700 text-white shadow-sm">Ganti Paket</button>
        </div>
      </div>
    </div>
  @endif

  {{-- Quick Action Modal Pelanggan Isolir --}}
  <x-quick-action-modal
      model="quickModalOpen"
      badge-code="activeItem.code"
      status-pill="'Isolir'"
      status-class="'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-400'"
      title="activeItem.title"
      on-close="quickModalOpen = false"
  >
      <div class="space-y-3">
          <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Tipe & Username:</span>
                  <span class="font-semibold text-slate-800 dark:text-slate-200">
                      <span class="uppercase font-mono text-[10px] px-1.5 py-0.5 bg-slate-200 dark:bg-slate-700 rounded mr-1" x-text="activeItem.sourceType"></span>
                      <span x-text="activeItem.code"></span>
                  </span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Paket Layanan:</span>
                  <span class="font-semibold text-indigo-600 dark:text-indigo-400" x-text="activeItem.packageName"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Router / NAS:</span>
                  <span class="font-medium text-slate-700 dark:text-slate-300" x-text="activeItem.routerName"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Sejak Isolir:</span>
                  <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.sinceIsolir"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Jatuh Tempo:</span>
                  <span class="font-medium text-rose-600 dark:text-rose-400" x-text="activeItem.lastDueDate"></span>
              </div>
              <div class="flex justify-between" x-show="activeItem.phone">
                  <span class="text-slate-500 dark:text-slate-400">WhatsApp:</span>
                  <span class="font-medium text-slate-700 dark:text-slate-300" x-text="activeItem.phone"></span>
              </div>
          </div>

          <div class="space-y-2">
              {{-- Aksi Utama 1: Pulihkan / Buka Isolir --}}
              <button type="button" 
                      @click="$wire.restoreOne(activeItem.sourceType, activeItem.id); quickModalOpen = false" 
                      class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition shadow-xs flex items-center justify-center gap-2 cursor-pointer">
                  <span class="material-symbols-outlined text-sm">lock_open</span>
                  <span>Buka Isolir & Pulihkan Layanan</span>
              </button>

              {{-- Aksi Utama 2: Beri Janji Bayar (Grace Period) --}}
              <button type="button" 
                      @click="$wire.confirmRowAction('perpanjang', activeItem.displayId, activeItem.phone, activeItem.name); quickModalOpen = false" 
                      class="w-full py-2 px-3 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 dark:bg-blue-900/30 dark:text-blue-300 dark:border-blue-800 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer">
                  <span class="material-symbols-outlined text-sm">schedule</span>
                  <span>Beri Kelonggaran (Janji Bayar)</span>
              </button>

              <div class="grid grid-cols-2 gap-2">
                  {{-- Ganti Paket --}}
                  <button type="button" 
                          @click="$wire.confirmRowAction('ganti-paket', activeItem.displayId, activeItem.phone, activeItem.name); quickModalOpen = false" 
                          class="py-2 px-3 text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 dark:bg-purple-900/30 dark:text-purple-300 dark:border-purple-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                      <span class="material-symbols-outlined text-sm">tune</span>
                      <span>Ganti Paket</span>
                  </button>

                  {{-- Kick Session MikroTik --}}
                  <button type="button" 
                          @click="$wire.confirmRowAction('kick', activeItem.displayId, activeItem.phone, activeItem.name); quickModalOpen = false" 
                          class="py-2 px-3 text-xs font-semibold text-amber-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                      <span class="material-symbols-outlined text-sm">power_off</span>
                      <span>Kick Session</span>
                  </button>
              </div>
          </div>
      </div>

      <x-slot:utility>
          <template x-if="activeItem.customerUrl">
              <a :href="activeItem.customerUrl" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                  👁️ Profil Pelanggan
              </a>
          </template>
          <button type="button" 
                  @click="$wire.confirmRowAction('wa', activeItem.displayId, activeItem.phone, activeItem.name); quickModalOpen = false" 
                  class="text-emerald-600 dark:text-emerald-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
              💬 Kirim WA
          </button>
      </x-slot:utility>
  </x-quick-action-modal>
</div>
