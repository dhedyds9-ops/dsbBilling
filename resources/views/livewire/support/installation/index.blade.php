@php
  $sortIcon = fn($f) => $this->sortField === $f ? ' <span class="text-blue-600 font-bold">'.($this->sortDirection==='asc'?'&uarr;':'&darr;').'</span>' : '';
  $statusBadge = fn($s) => match(strtolower((string)$s)){
    'pending' => ['bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200','Pending'],
    'scheduled' => ['bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300','Dijadwalkan'],
    'in_progress' => ['bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300','Dikerjakan'],
    'completed', 'verified', 'active' => ['bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300','Selesai'],
    'cancelled', 'canceled' => ['bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300','Dibatalkan'],
    default => ['bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400', $s ?: '-'],
  };
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-50 dark:bg-slate-900"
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
  {{-- 1. Main Toolbar with single unified Tabs --}}
  @include('partials.enterprise.list-toolbar', [
    'title' => 'Support Instalasi',
    'primaryLabel' => 'WO Baru',
    'primaryAction' => 'openCreateWo()',
    'actions' => [
      ['label' => 'Export', 'icon' => 'download', 'action' => 'exportCsv()'],
    ],
    'searchPlaceholder' => 'Cari WO, pelanggan, alamat...',
    'showFiltersToggle' => true,
    'tabs' => $this->tabs,
  ])

  {{-- 2. Summary KPI Cards --}}
  @include('partials.enterprise.summary-cards', [
    'items' => [
      ['label' => 'Total WO', 'value' => number_format($summary['total_wo'] ?? 0), 'color' => 'slate', 'icon' => 'clipboard-list'],
      ['label' => 'Pending', 'value' => number_format($summary['pending'] ?? 0), 'color' => 'slate', 'icon' => 'clock'],
      ['label' => 'Jadwal Hari Ini', 'value' => number_format($summary['today_scheduled'] ?? 0), 'color' => 'blue', 'icon' => 'calendar'],
      ['label' => 'Dikerjakan', 'value' => number_format($summary['in_progress'] ?? 0), 'color' => 'amber', 'icon' => 'loader'],
      ['label' => 'Selesai', 'value' => number_format($summary['completed'] ?? 0), 'color' => 'emerald', 'icon' => 'check-circle'],
    ],
  ])

  {{-- 3. Filter Drawer --}}
  @if ($showFilters)
    @include('partials.enterprise.filters', ['filters' => $filterConfig ?? $this->getFilterConfig()])
  @endif

  {{-- 4. Bulk Action Bar (muncul saat checkbox tercentang) --}}
  @include('partials.enterprise.bulk-bar', [
    'bulkActions' => [
      ['key' => 'assign', 'label' => 'Assign Teknisi'],
      ['key' => 'complete', 'label' => 'Selesaikan'],
      ['key' => 'export', 'label' => 'Export'],
      ['key' => 'cancel', 'label' => 'Batalkan', 'variant' => 'bg-red-600 text-white hover:bg-red-700'],
    ],
  ])

  {{-- 5. Content Viewport --}}
  <div class="relative overflow-auto bg-white dark:bg-slate-800 shadow-xs border-y border-slate-200 dark:border-slate-700 flex-1">
    @if ($errorMessage)
      <div class="mx-3 my-3 p-3 rounded-md bg-red-50 dark:bg-red-900/30 border border-red-100 dark:border-red-800 text-red-700 dark:text-red-300 text-sm flex items-center justify-between">
        <span>{{ $errorMessage }}</span>
        <button wire:click="$set('errorMessage', null)" class="text-red-500 hover:text-red-700 text-xs font-semibold">Tutup</button>
      </div>
    @endif

    {{-- TAB 1: Work Order Table --}}
    @if ($activeTab === 'workorder')
      <table class="min-w-full text-sm">
        <thead class="bg-slate-50 dark:bg-slate-900/40 border-b border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400">
          <tr>
            <th class="w-10 px-3 py-2.5 text-left"><input type="checkbox" wire:model.live="selectAll" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"></th>
            <th class="w-[95px] px-2 py-2.5 text-center text-xs font-semibold uppercase tracking-wider whitespace-nowrap">Aksi</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider cursor-pointer" wire:click="sortBy('id')">Kode WO{!! $sortIcon('id') !!}</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider">Pelanggan</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider">Paket / Alamat</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider">Teknisi</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider cursor-pointer" wire:click="sortBy('scheduled_date')">Jadwal{!! $sortIcon('scheduled_date') !!}</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider cursor-pointer" wire:click="sortBy('priority')">Prioritas{!! $sortIcon('priority') !!}</th>
            <th class="px-3 py-2.5 text-left text-xs font-semibold uppercase tracking-wider cursor-pointer" wire:click="sortBy('status')">Status{!! $sortIcon('status') !!}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/70">
          @forelse($rows as $r)
            @php
              [$sc, $sl] = $statusBadge($r->status ?? 'pending');
              $instTechs = method_exists($r, 'assignedTechnicians') ? $r->assignedTechnicians() : collect();
              $instTechLabel = $instTechs->isNotEmpty()
                  ? $instTechs->pluck('name')->join(', ')
                  : ($r->technician?->name ?? $r->assignedTo?->name ?? $r->technician_name ?? '');
              $hasInstTech = $instTechLabel !== '' || !empty($r->technician_id) || !empty($r->assigned_to);
              $quickInst = [
                  'id' => $r->id,
                  'code' => $r->code ?? 'WO-' . $r->id,
                  'title' => $r->customer_name ?? $r->customer?->name ?? 'Work Order #' . $r->id,
                  'customer_name' => $r->customer_name ?? $r->customer?->name ?? '-',
                  'customer_phone' => $r->customer?->phone ?? $r->customer_phone ?? '-',
                  'address' => $r->installation_address ?? $r->address ?? '-',
                  'technician' => $instTechLabel !== '' ? $instTechLabel : 'Belum Ditugaskan',
                  'has_technician' => $hasInstTech,
                  'status' => strtolower((string) ($r->status ?? 'pending')),
                  'status_label' => $sl,
                  'status_class' => $sc,
                  'priority' => ucfirst((string) ($r->priority ?? 'medium')),
                  'scheduled_date' => $r->scheduled_date ? \Carbon\Carbon::parse($r->scheduled_date)->format('d/m/Y') : '-',
              ];
            @endphp
            <tr class="hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-900/40 transition-colors">
              <td class="px-3 py-2"><input type="checkbox" value="{{ $r->id }}" wire:model.live="selected" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600"></td>
              <td class="w-[95px] px-2 py-2 text-center whitespace-nowrap">
                <button type="button" 
                        @click="openQuickModal({{ \Illuminate\Support\Js::from($quickInst) }})"
                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                    ⚡ Kelola
                </button>
              </td>
              <td class="px-3 py-2 font-mono font-semibold text-blue-600 dark:text-blue-400">{{ $r->code ?? 'WO-'.$r->id }}</td>
              <td class="px-3 py-2">
                <div class="font-medium text-slate-800 dark:text-slate-100">{{ $r->customer_name ?? $r->customer?->name ?? '-' }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">{{ $r->customer?->phone ?? $r->customer_phone ?? '' }}</div>
              </td>
              <td class="px-3 py-2">
                <div class="text-slate-700 dark:text-slate-200 font-medium text-xs">{{ $r->contract?->package_name ?? $r->package_name ?? '-' }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400 truncate max-w-[280px]" title="{{ $r->customer?->address ?? $r->installation_address ?? $r->notes ?? '' }}">
                  {{ $r->customer?->address ?? $r->installation_address ?? $r->notes ?? '-' }}
                </div>
              </td>
              <td class="px-3 py-2 text-slate-600 dark:text-slate-300">
                <span class="inline-flex items-center gap-1">
                  <span class="w-1.5 h-1.5 rounded-full {{ $hasInstTech ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                  {{ $instTechLabel !== '' ? $instTechLabel : 'Belum Ditugaskan' }}
                </span>
              </td>
              <td class="px-3 py-2 whitespace-nowrap text-slate-600 dark:text-slate-300 text-xs">
                {{ $r->scheduled_date ? \Carbon\Carbon::parse($r->scheduled_date)->format('d/m/Y') : '-' }}
                @if($r->scheduled_time)
                  <span class="text-slate-400 font-mono">({{ $r->scheduled_time }})</span>
                @endif
              </td>
              <td class="px-3 py-2">
                @php
                  $p = strtolower((string)($r->priority ?? 'medium'));
                  $pc = ['low'=>'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200','medium'=>'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300','high'=>'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300','critical'=>'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'];
                @endphp
                <span class="inline-flex px-2 py-0.5 text-[11px] font-medium rounded-full {{ $pc[$p] ?? $pc['medium'] }}">{{ ucfirst($p) }}</span>
              </td>
              <td class="px-3 py-2"><span class="inline-flex px-2 py-0.5 text-[11px] font-medium rounded-full {{ $sc }}">{{ $sl }}</span></td>
            </tr>
          @empty
            <tr><td colspan="9" class="px-3 py-16 text-center">
              <div class="inline-flex flex-col items-center gap-2 text-slate-400 dark:text-slate-500">
                <svg class="w-12 h-12 stroke-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <div class="text-sm font-semibold text-slate-600 dark:text-slate-300">Belum ada Work Order Instalasi yang cocok</div>
                <div class="text-xs text-slate-400">Klik tombol <strong>+ WO Baru</strong> di atas untuk membuat Work Order instalasi baru.</div>
              </div>
            </td></tr>
          @endforelse
        </tbody>
      </table>

      {{-- Pagination Footer --}}
      <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800">
        {{ $rows?->links('livewire::simple-tailwind') }}
      </div>

    {{-- TAB 2: Calendar Schedule Grid --}}
    @elseif($activeTab === 'schedule')
      <div class="p-4 space-y-3">
        <div class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-slate-700">
          <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">
            Jadwal Instalasi Bulan Ini ({{ now()->translatedFormat('F Y') }})
          </div>
          <div class="text-xs text-slate-500 dark:text-slate-400">
            Total Event: {{ count($calendarEvents ?? []) }} hari terjadwal
          </div>
        </div>
        <div class="grid grid-cols-7 gap-1 text-xs">
          @foreach(['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'] as $d)
            <div class="px-2 py-2 font-bold text-center text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 rounded-md border border-slate-200/60 dark:border-slate-700/60">{{$d}}</div>
          @endforeach
          @foreach(($calendar ?? []) as $cell)
            <div class="min-h-[96px] border border-slate-200 dark:border-slate-700/70 rounded-lg p-1.5 flex flex-col justify-between transition-colors {{ ($cell['is_today'] ?? false) ? 'bg-blue-50/60 dark:bg-blue-900/20 ring-1 ring-blue-400 dark:ring-blue-600' : (($cell['is_current_month'] ?? true) ? 'bg-white dark:bg-slate-800' : 'bg-slate-50/50 dark:bg-slate-900/30 opacity-60') }}">
              <div class="flex items-center justify-between text-[11px] font-semibold {{ ($cell['is_today'] ?? false) ? 'text-blue-600 dark:text-blue-400 font-bold' : 'text-slate-600 dark:text-slate-400' }}">
                <span>{{ ($cell['is_today'] ?? false) ? 'Hari Ini' : '' }}</span>
                <span>{{ $cell['day'] }}</span>
              </div>
              <div class="space-y-1 mt-1 overflow-y-auto max-h-[70px]">
                @foreach(($cell['events'] ?? []) as $ev)
                  <div class="text-[10px] leading-tight truncate rounded px-1.5 py-0.5 bg-blue-100 dark:bg-blue-900/50 text-blue-800 dark:text-blue-200 font-medium" title="{{ $ev['title'] }} ({{ $ev['time'] }})">
                    <span class="font-mono text-[9px]">{{ $ev['time'] }}</span> {{ $ev['title'] }}
                  </div>
                @endforeach
              </div>
            </div>
          @endforeach
        </div>
      </div>

    {{-- TAB 3: Technician Load Matrix --}}
    @elseif($activeTab === 'technician')
      <div class="p-5 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse(($technicianLoad ?? []) as $t)
          <div class="border border-slate-200 dark:border-slate-700 rounded-xl p-4 bg-white dark:bg-slate-800/80 shadow-xs hover:shadow-md transition-shadow">
            <div class="flex items-center justify-between mb-3">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-sm shadow-xs">
                  {{ strtoupper(substr($t['name'] ?? 'T', 0, 1)) }}
                </div>
                <div>
                  <div class="font-bold text-sm text-slate-900 dark:text-slate-100">{{ $t['name'] }}</div>
                  <div class="text-xs text-slate-500 dark:text-slate-400">Teknisi Lapangan</div>
                </div>
              </div>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                Total: {{ $t['total'] ?? 0 }} WO
              </span>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center text-xs">
              <div class="rounded-lg bg-slate-50 dark:bg-slate-700/50 p-2 border border-slate-100 dark:border-slate-700">
                <div class="font-extrabold text-slate-800 dark:text-slate-100 text-sm">{{ $t['pending'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 uppercase font-semibold">Pending</div>
              </div>
              <div class="rounded-lg bg-amber-50 dark:bg-amber-950/40 p-2 border border-amber-200 dark:border-amber-800/50">
                <div class="font-extrabold text-amber-700 dark:text-amber-300 text-sm">{{ $t['in_progress'] ?? 0 }}</div>
                <div class="text-[10px] text-amber-600/90 uppercase font-semibold">Proses</div>
              </div>
              <div class="rounded-lg bg-emerald-50 dark:bg-emerald-950/40 p-2 border border-emerald-200 dark:border-emerald-800/50">
                <div class="font-extrabold text-emerald-700 dark:text-emerald-300 text-sm">{{ $t['completed'] ?? 0 }}</div>
                <div class="text-[10px] text-emerald-600/90 uppercase font-semibold">Selesai</div>
              </div>
            </div>
          </div>
        @empty
          <div class="col-span-full text-center py-16 text-slate-400 dark:text-slate-500">
            <svg class="w-12 h-12 mx-auto stroke-1 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
            Belum ada personil teknisi yang terdaftar untuk penugasan.
          </div>
        @endforelse
      </div>

    {{-- TAB 4: Checklist & Material Standards --}}
    @elseif($activeTab === 'checklist')
      <div class="p-5 grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 shadow-xs overflow-hidden">
          <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 font-bold text-sm text-slate-900 dark:text-slate-100 flex items-center justify-between">
            <span>Template Checklist Instalasi Standar</span>
            <span class="text-xs font-normal text-slate-500">Wajib diverifikasi teknisi</span>
          </div>
          <div class="p-5 space-y-3">
            @foreach(($checklistTemplate ?? []) as $c)
              <label class="flex items-center gap-3 text-sm text-slate-700 dark:text-slate-200 p-2 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                <input type="checkbox" disabled checked class="w-4 h-4 rounded text-blue-600 border-slate-300 dark:border-slate-600 focus:ring-0">
                <span class="font-medium">{{ $c['item'] ?? $c['label'] ?? '' }}</span>
                @if($c['required'] ?? false)
                  <span class="text-[10px] text-red-500 font-semibold uppercase ml-auto">Wajib</span>
                @endif
              </label>
            @endforeach
          </div>
        </div>

        <div class="border border-slate-200 dark:border-slate-700 rounded-xl bg-white dark:bg-slate-800 shadow-xs overflow-hidden">
          <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 font-bold text-sm text-slate-900 dark:text-slate-100 flex items-center justify-between">
            <span>Standar Material Instalasi Baru</span>
            <span class="text-xs font-normal text-slate-500">Estimasi default per titik</span>
          </div>
          <div class="p-5 divide-y divide-slate-100 dark:divide-slate-700/60 text-sm">
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Patch Cord SC/UPC 3 Meter</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">2 pcs</span></div>
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Kabel Drop Core 1 Core (GJXH)</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">Â± 50 - 150 meter</span></div>
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Fast Connector SC/UPC</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">2 pcs</span></div>
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Roset Optik 1 Core (Faceplate)</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">1 pcs</span></div>
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Clamp Hook / S-Clamp Tarikan</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">3 - 6 pcs</span></div>
            <div class="py-2.5 flex justify-between text-slate-700 dark:text-slate-200 font-medium"><span>Cable Ties + Velcro Pengikat</span><span class="font-mono text-xs bg-slate-100 dark:bg-slate-700 px-2 py-0.5 rounded">1 pack</span></div>
          </div>
        </div>
      </div>
    @endif
  </div>

  {{-- Modal 1: Buat Work Order Baru --}}
  @if ($showCreateWo)
    <div x-data="{ show: true }" x-show="show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-3 sm:p-4 overflow-y-auto">
      <div x-show="show" class="w-full max-w-lg max-h-[90vh] flex flex-col bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-2xl overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-150">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between bg-slate-50/90 dark:bg-slate-900/50 shrink-0">
          <h3 class="font-bold text-base text-slate-900 dark:text-slate-100 flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
            Buat Work Order Instalasi Baru
          </h3>
          <button wire:click="closeCreateWo" type="button" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>
        <div class="p-5 space-y-4 text-sm overflow-y-auto flex-1">
          @php
            $fieldCls = 'w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500';
            $woSource = $newWo['source'] ?? 'survey';
          @endphp
          <div>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Sumber Pelanggan <span class="text-red-500">*</span></label>
            <div class="grid grid-cols-3 gap-1 p-1 rounded-lg bg-slate-100 dark:bg-slate-900/40">
              @foreach(['survey' => 'Hasil Survey', 'existing' => 'Pelanggan Existing', 'manual' => 'Input Manual'] as $k => $lbl)
                <button type="button" wire:click="$set('newWo.source', '{{ $k }}')"
                  class="px-2 py-1.5 text-xs font-semibold rounded-md transition-colors {{ $woSource === $k ? 'bg-white dark:bg-slate-700 text-blue-600 shadow-sm' : 'text-slate-500 hover:text-slate-700' }}">{{ $lbl }}</button>
              @endforeach
            </div>
          </div>

          @if($woSource === 'survey')
            @php $modalSurveys = $this->getModalSurveys(); @endphp
            <div>
              <input type="text" wire:model.live.debounce.300ms="newWo.survey_search" placeholder="Ketik nama / telepon / alamat calon pelanggan..." class="{{ $fieldCls }} mb-2" autocomplete="off">
              <select wire:model="newWo.survey_id" class="{{ $fieldCls }}">
                <option value="">-- Pilih Hasil Survey ({{ count($modalSurveys) }} ditemukan) --</option>
                @foreach($modalSurveys as $sid => $slabel)
                  <option value="{{ $sid }}">{{ $slabel }}</option>
                @endforeach
              </select>
              <p class="mt-1 text-[11px] text-slate-400">Hanya survey berstatus selesai yang belum punya instalasi.</p>
            </div>
          @elseif($woSource === 'existing')
            @php $modalCustomers = $this->getModalCustomers(); @endphp
            <div class="space-y-2">
              <select wire:model.live="newWo.reseller_id" class="{{ $fieldCls }}">
                <option value="">-- Semua Reseller --</option>
                <option value="direct">Langsung (tanpa Reseller)</option>
                @foreach($this->getResellerOptions() as $rid => $rname)
                  <option value="{{ $rid }}">{{ $rname }}</option>
                @endforeach
              </select>
              <input type="text" wire:model.live.debounce.300ms="newWo.customer_search" placeholder="Ketik nama / kode / telepon untuk mencari..." class="{{ $fieldCls }}" autocomplete="off">
              <select wire:model="newWo.customer_id" class="{{ $fieldCls }}">
                <option value="">-- Pilih Pelanggan ({{ count($modalCustomers) }} ditemukan) --</option>
                @foreach($modalCustomers as $cid => $cname)
                  <option value="{{ $cid }}">{{ $cname }}</option>
                @endforeach
              </select>
              <select wire:model="newWo.job_type" class="{{ $fieldCls }}">
                <option value="">-- Jenis Pekerjaan (opsional) --</option>
                <option value="pindah">Pindah Lokasi</option>
                <option value="pasang_ulang">Pasang Ulang</option>
                <option value="tambah">Tambah Layanan</option>
              </select>
              <select wire:model.live="newWo.package_id" class="{{ $fieldCls }}">
                <option value="">-- Pilih Paket Layanan Baru (Opsional) --</option>
                @foreach($this->getPackageOptions() as $pkgId => $pkgLabel)
                  <option value="{{ $pkgId }}">{{ $pkgLabel }}</option>
                @endforeach
              </select>
            </div>
          @else
            @php $packageOptions = $this->getPackageOptions(); @endphp
            <div class="space-y-3">
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                  <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                    Nama Calon Pelanggan <span class="text-red-500">*</span>
                  </label>
                  <input type="text" wire:model="newWo.manual_name" placeholder="Nama lengkap pelanggan *" class="{{ $fieldCls }}">
                </div>
                <div>
                  <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                    No. Telepon / WhatsApp
                  </label>
                  <input type="text" wire:model="newWo.manual_phone" placeholder="08xxx / 628xxx" class="{{ $fieldCls }}">
                </div>
              </div>

              <div>
                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                  Pilih Paket Layanan
                </label>
                <select wire:model.live="newWo.package_id" class="{{ $fieldCls }}">
                  <option value="">-- Pilih Paket Layanan ({{ count($packageOptions) }} tersedia) --</option>
                  @foreach($packageOptions as $pkgId => $pkgLabel)
                    <option value="{{ $pkgId }}">{{ $pkgLabel }}</option>
                  @endforeach
                </select>
                <p class="mt-1 text-[10px] text-slate-400">Paket terpilih otomatis terkirim ke Wizard PSB teknisi.</p>
              </div>

              {{-- Pilihan ODP Terdekat (Opsional) --}}
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                  Pilih ODP Terdekat (Alamat & Titik GPS Otomatis)
                </label>
                <select wire:model.live="newWo.manual_odp_id" class="{{ $fieldCls }}">
                  <option value="">-- Pilih ODP Terdaftar (Opsional) --</option>
                  @foreach($this->getOdpOptions() as $odpId => $odpName)
                    <option value="{{ $odpId }}">{{ $odpName }}</option>
                  @endforeach
                </select>
              </div>

              <div>
                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">
                  Alamat Pemasangan / Patokan Tiang
                </label>
                <input type="text" wire:model="newWo.manual_address" placeholder="Alamat pemasangan / patokan tiang" class="{{ $fieldCls }}">
              </div>

              {{-- Titik Koordinat GPS --}}
              <div class="p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 space-y-2">
                <div class="flex items-center justify-between">
                  <span class="text-xs font-semibold text-slate-700 dark:text-slate-300 flex items-center gap-1">
                    <span class="material-symbols-outlined notranslate text-sm text-indigo-500">pin_drop</span>
                    Titik Koordinat Lokasi
                  </span>
                  <div class="flex items-center gap-1.5" x-data="{
                    loadingGps: false,
                    getGps() {
                      if (!navigator.geolocation) {
                        alert('Geolocation tidak didukung di browser ini.');
                        return;
                      }
                      this.loadingGps = true;
                      navigator.geolocation.getCurrentPosition(
                        (pos) => {
                          $wire.set('newWo.latitude', pos.coords.latitude.toFixed(6));
                          $wire.set('newWo.longitude', pos.coords.longitude.toFixed(6));
                          this.loadingGps = false;
                        },
                        (err) => {
                          alert('Gagal mengambil GPS: ' + err.message);
                          this.loadingGps = false;
                        },
                        { enableHighAccuracy: true, timeout: 10000 }
                      );
                    },
                    pasteCoords() {
                      navigator.clipboard.readText().then(text => {
                        let match = text.match(/([+-]?\d+\.\d+)[,\s]+([+-]?\d+\.\d+)/);
                        if (match) {
                          $wire.set('newWo.latitude', match[1]);
                          $wire.set('newWo.longitude', match[2]);
                        } else {
                          alert('Format di clipboard harus: latitude, longitude');
                        }
                      }).catch(() => alert('Izin clipboard tidak diizinkan di browser ini.'));
                    }
                  }">
                    <button type="button" @click="getGps()" :disabled="loadingGps" class="px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800 hover:bg-amber-100 flex items-center gap-1 cursor-pointer">
                      <span class="material-symbols-outlined notranslate text-[13px]">my_location</span>
                      <span x-text="loadingGps ? 'Mencari...' : 'GPS Saya'"></span>
                    </button>
                    <button type="button" @click="pasteCoords()" class="px-2 py-0.5 rounded text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 hover:bg-indigo-100 flex items-center gap-1 cursor-pointer">
                      <span class="material-symbols-outlined notranslate text-[13px]">content_paste</span>
                      Tempel
                    </button>
                  </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                  <input type="text" wire:model="newWo.latitude" placeholder="Latitude (-6.xxx)" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-1.5 px-2.5 text-xs font-mono">
                  <input type="text" wire:model="newWo.longitude" placeholder="Longitude (105.xxx)" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-1.5 px-2.5 text-xs font-mono">
                </div>
              </div>

              <div>
                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Owner / Reseller (Opsional)</label>
                <select wire:model.live="newWo.reseller_id" class="{{ $fieldCls }}">
                  <option value="">-- Milik Kantor / ISP Utama (Tanpa Reseller) --</option>
                  @foreach($this->getResellerOptions() as $rid => $rname)
                    <option value="{{ $rid }}">{{ $rname }}</option>
                  @endforeach
                </select>
              </div>
              <p class="text-[11px] text-slate-400">Data pelanggan resmi dibuat oleh teknisi saat Wizard PSB.</p>
            </div>
          @endif
          @if($errorMessage)
            <div class="p-2 rounded-md bg-red-50 text-red-700 text-xs">{{ $errorMessage }}</div>
          @endif
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Jadwal</label>
              <input type="date" wire:model="newWo.scheduled_date" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500">
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Waktu</label>
              <input type="time" wire:model="newWo.scheduled_time" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500">
            </div>
          </div>
          @php
            $attendedTechs = $this->getAttendedTechnicians();
          @endphp
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Teknisi Lapangan Ditugaskan
              </label>
              <span class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/40 px-2.5 py-0.5 rounded-full border border-emerald-200 dark:border-emerald-800 shrink-0">
                {{ count($attendedTechs) }} Hadir Hari Ini
              </span>
            </div>

            @if(empty($attendedTechs))
              <div class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs flex items-start gap-2">
                <svg class="w-4 h-4 shrink-0 text-amber-500 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <div>
                  <strong>Belum ada teknisi yang absen hadir hari ini.</strong>
                  <p class="mt-0.5 text-[11px] text-amber-700 dark:text-amber-400">Hanya teknisi yang sudah absen masuk (check-in) yang dapat ditugaskan. SPK dapat disimpan tanpa teknisi (Pending) atau minta teknisi absen terlebih dahulu.</p>
                </div>
              </div>
            @else
              <div class="max-h-40 overflow-y-auto space-y-1.5 p-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/30">
                @foreach($attendedTechs as $tId => $t)
                  @php
                    $isFull = !empty($t['is_full']);
                    $isSelected = in_array($tId, (array) ($newWo['technician_ids'] ?? []));
                  @endphp
                  <label class="flex items-center justify-between p-2 rounded-md transition-colors cursor-pointer {{ $isFull && !$isSelected ? 'bg-slate-100 dark:bg-slate-800/40 opacity-60 cursor-not-allowed' : ($isSelected ? 'bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800' : 'bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700/50 border border-slate-200 dark:border-slate-700') }}">
                    <div class="flex items-center gap-2.5">
                      <input type="checkbox" wire:model.live="newWo.technician_ids" value="{{ $tId }}" {{ $isFull && !$isSelected ? 'disabled' : '' }} class="rounded border-slate-300 dark:border-slate-600 text-blue-600 focus:ring-blue-500">
                      <div>
                        <div class="font-medium text-xs text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                          {{ $t['name'] }}
                          <span class="text-[10px] text-slate-400 dark:text-slate-500 font-normal">(Hadir {{ $t['check_in_time'] }})</span>
                        </div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400">
                          Aktif: {{ $t['active_installations'] }} Instalasi, {{ $t['active_tickets'] }} Tiket
                        </div>
                      </div>
                    </div>
                    <div>
                      @if($isFull)
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-red-100 dark:bg-red-950/60 text-red-700 dark:text-red-400 border border-red-200 dark:border-red-800">
                          {{ $t['total_active'] }}/2 PENUH
                        </span>
                      @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                          {{ $t['total_active'] }}/2 Tugas
                        </span>
                      @endif
                    </div>
                  </label>
                @endforeach
              </div>
            @endif
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Prioritas</label>
              <select wire:model="newWo.priority" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500">
                <option value="low">Rendah (Low)</option>
                <option value="medium">Normal (Medium)</option>
                <option value="high">Tinggi (High)</option>
                <option value="critical">Darurat (Critical)</option>
              </select>
            </div>
            <div>
              <x-forms.sla-estimator 
                model="newWo.estimated_hours" 
                default="4" 
                label="Estimasi Waktu Pengerjaan (SLA)" 
                label-class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1"
                select-class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500"
              />
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan / Detail Lokasi</label>
            <textarea wire:model="newWo.notes" rows="2" placeholder="Patokan lokasi, ODP target, panjang kabel..." class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500"></textarea>
          </div>
        </div>
        <div class="px-5 py-3.5 bg-slate-50/90 dark:bg-slate-900/60 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2.5 shrink-0">
          <button wire:click="closeCreateWo" type="button" class="px-4 py-2 text-sm font-medium rounded-xl border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">Batal</button>
          <button wire:click="submitCreateWo" type="button" class="px-5 py-2 text-sm font-semibold rounded-xl bg-blue-600 hover:bg-blue-700 text-white shadow-sm hover:shadow transition-all flex items-center gap-1.5">
            <span wire:loading.remove wire:target="submitCreateWo">Simpan Work Order</span>
            <span wire:loading wire:target="submitCreateWo" class="inline-flex items-center gap-1.5">
              <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path></svg>
              Menyimpan...
            </span>
          </button>
        </div>
      </div>
    </div>
  @endif

  {{-- Modal 2: Assign Teknisi --}}
  @if ($showAssignModal)
    <div x-data="{ show: true }" x-show="show" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-3 sm:p-4 overflow-y-auto">
      <div x-show="show" class="w-full max-w-md max-h-[90vh] flex flex-col bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-2xl overflow-hidden my-auto animate-in fade-in zoom-in-95 duration-150">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between bg-slate-50/90 dark:bg-slate-900/50 shrink-0">
          <h3 class="font-bold text-base text-slate-900 dark:text-slate-100">Tugaskan Teknisi</h3>
          <button wire:click="cancelBulkAssign" type="button" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>
        <div class="p-5 space-y-3 overflow-y-auto flex-1">
          <p class="text-xs text-slate-500 dark:text-slate-400">Pilih teknisi yang akan menangani penugasan instalasi ini:</p>
          <div>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Teknisi</label>
            <select wire:model="assignTechId" class="w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700 text-slate-800 dark:text-slate-100 py-2 px-3 text-sm focus:ring-blue-500">
              <option value="">-- Pilih Teknisi --</option>
              @foreach(($filterOptions['technicians'] ?? []) as $tid => $tname)
                <option value="{{ $tid }}">{{ $tname }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="px-5 py-3.5 bg-slate-50/90 dark:bg-slate-900/60 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2 shrink-0">
          <button wire:click="cancelBulkAssign" type="button" class="px-4 py-2 text-sm font-medium rounded-xl border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors">Batal</button>
          <button wire:click="submitBulkAssign" type="button" class="px-5 py-2 text-sm font-semibold rounded-xl bg-blue-600 hover:bg-blue-700 text-white shadow-sm hover:shadow transition-all">Tugaskan Sekarang</button>
        </div>
      </div>
    </div>
  @endif

  {{-- Quick Action Modal Instalasi --}}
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
                  <span class="text-slate-500 dark:text-slate-400">Pelanggan:</span>
                  <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="activeItem.customer_name"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Telepon / WA:</span>
                  <span class="font-mono text-slate-700 dark:text-slate-300" x-text="activeItem.customer_phone"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Alamat:</span>
                  <span class="font-medium text-slate-800 dark:text-slate-200 text-right truncate max-w-[200px]" x-text="activeItem.address"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Teknisi Bertugas:</span>
                  <span class="font-medium text-indigo-600 dark:text-indigo-400" x-text="activeItem.technician"></span>
              </div>
              <div class="flex justify-between">
                  <span class="text-slate-500 dark:text-slate-400">Jadwal &amp; Prioritas:</span>
                  <span class="font-medium text-slate-800 dark:text-slate-200"><span x-text="activeItem.scheduled_date"></span> &bull; <span x-text="activeItem.priority"></span></span>
              </div>
          </div>

          <div class="space-y-2">
              <div x-show="['completed', 'verified', 'active', 'canceled', 'cancelled'].includes(activeItem.status)"
                   x-cloak
                   class="py-2 px-3 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-xs font-semibold text-center">
                  <span x-text="['canceled', 'cancelled'].includes(activeItem.status) ? '🚫 Work Order Dibatalkan' : '✅ Work Order Instalasi Sudah Selesai'"></span>
              </div>

              <button type="button" 
                      x-show="['scheduled', 'pending'].includes(activeItem.status)"
                      @click="$wire.rowStart(activeItem.id); closeQuickModal()" 
                      class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                  ▶️ Mulai Pengerjaan
              </button>

              <button type="button" 
                      x-show="activeItem.status === 'in_progress'"
                      @click="$wire.rowComplete(activeItem.id); closeQuickModal()" 
                      class="w-full py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition flex items-center justify-center gap-2 cursor-pointer shadow-xs">
                  ✅ Tandai Selesai
              </button>

              <div class="flex flex-wrap gap-2"
                   x-show="!['completed', 'verified', 'active', 'canceled', 'cancelled'].includes(activeItem.status)">
                  <button type="button" 
                          x-show="!activeItem.has_technician && !['completed', 'verified', 'active', 'canceled', 'cancelled'].includes(activeItem.status)"
                          @click="$wire.rowAssign(activeItem.id); closeQuickModal()" 
                          class="flex-1 min-w-[120px] py-2.5 px-3 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 dark:bg-indigo-900/30 dark:text-indigo-300 dark:border-indigo-800 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                      👤 Tugaskan
                  </button>
                  <button type="button" 
                          x-show="!['canceled', 'cancelled', 'completed', 'verified', 'active'].includes(activeItem.status)"
                          @click="$wire.rowCancel(activeItem.id); closeQuickModal()" 
                          class="flex-1 min-w-[120px] py-2.5 px-3 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700 rounded-lg transition flex items-center justify-center gap-1.5 cursor-pointer">
                      🚫 Batalkan
                  </button>
              </div>
          </div>
      </div>

      <x-slot:utility>
          <button type="button" @click="$wire.rowDetail(activeItem.id); closeQuickModal()" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
              👁️ Detail WO
          </button>
      </x-slot:utility>

      <x-slot:destructive>
          <button type="button" 
                  @click="$wire.rowDelete(activeItem.id); closeQuickModal()" 
                  class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
              🗑️ Hapus
          </button>
      </x-slot:destructive>
  </x-quick-action-modal>

  @include('partials.enterprise.confirm-modal')
</div>
