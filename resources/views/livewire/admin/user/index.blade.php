@section('page_title')
    <div class="flex items-center gap-2">
        <div class="w-8 h-8 rounded-full bg-indigo-100 dark:bg-indigo-900/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400 font-bold text-sm">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:18px">manage_accounts</span>
        </div>
        <span class="text-lg">Manajemen User</span>
    </div>
@endsection

<div class="space-y-4 pb-10"
     x-data="{
         quickModalOpen: false,
         activeItem: {},
         closeQuickModal() {
             this.quickModalOpen = false;
             this.activeItem = {};
         }
     }"
     x-on:open-wa-tab.window="if ($event.detail && $event.detail.url) window.open($event.detail.url, '_blank')">
    {{-- Role Tabs Navigation --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-xs border border-slate-200/80 dark:border-slate-700/80 p-1.5 overflow-x-auto">
        <div class="flex items-center gap-1.5 min-w-max">
            {{-- All Roles --}}
            <button wire:click="setActiveRole('all')" 
                class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all {{ $activeRole === 'all' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700/60' }}">
                <span class="material-symbols-outlined notranslate text-[16px]" translate="no">groups</span>
                <span>Semua</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold {{ $activeRole === 'all' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">
                    {{ $totalUsersCount }}
                </span>
            </button>

            {{-- Per Role Tab (Concise Short Names) --}}
            @foreach($roleList as $r)
                @php
                    $roleIcon = match(strtolower($r['name'])) {
                        'administrator', 'super_admin', 'admin' => 'admin_panel_settings',
                        'manager' => 'badge',
                        'reseller' => 'storefront',
                        'teknisi', 'technician' => 'handyman',
                        'noc', 'noc_operator' => 'terminal',
                        'admin_gudang' => 'warehouse',
                        'kasir' => 'point_of_sale',
                        'customer_service' => 'support_agent',
                        'marketing' => 'campaign',
                        default => 'person',
                    };
                @endphp
                <button wire:click="setActiveRole('{{ $r['name'] }}')" 
                    title="{{ $r['display_name'] }}"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all {{ $activeRole === $r['name'] ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700/60' }}">
                    <span class="material-symbols-outlined notranslate text-[16px]" translate="no">{{ $roleIcon }}</span>
                    <span>{{ $r['short_name'] ?? $r['display_name'] }}</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold {{ $activeRole === $r['name'] ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300' }}">
                        {{ $r['count'] }}
                    </span>
                </button>
            @endforeach

            {{-- Tab: Tanpa Role (jika ada) --}}
            @if($unassignedCount > 0)
                <button wire:click="setActiveRole('unassigned')" 
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all {{ $activeRole === 'unassigned' ? 'bg-amber-600 text-white shadow-xs' : 'text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-950/30' }}">
                    <span class="material-symbols-outlined notranslate text-[16px]" translate="no">person_alert</span>
                    <span>Tanpa Role</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold {{ $activeRole === 'unassigned' ? 'bg-white/20 text-white' : 'bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-300' }}">
                        {{ $unassignedCount }}
                    </span>
                </button>
            @endif
        </div>
    </div>

    {{-- Toolbar & Filters --}}
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 bg-white dark:bg-slate-800 p-3 sm:p-4 rounded-xl shadow-xs border border-slate-200/80 dark:border-slate-700/80">
        <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
            {{-- Search Box --}}
            <div class="relative w-full sm:w-60">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <span class="material-symbols-outlined notranslate text-slate-400" translate="no" style="font-size:18px">search</span>
                </div>
                <input wire:model.live.debounce.300ms="search" type="text" placeholder="Cari user, email, no HP..." 
                    class="block w-full pl-9 pr-3 py-1.5 border border-slate-200 dark:border-slate-700 rounded-lg text-xs bg-slate-50 dark:bg-slate-900/50 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100 placeholder-slate-400">
            </div>

            {{-- Filter Status --}}
            <select wire:model.live="filterStatus" class="py-1.5 pl-2.5 pr-7 border border-slate-200 dark:border-slate-700 rounded-lg text-xs bg-slate-50 dark:bg-slate-900/50 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100">
                <option value="">Semua Status</option>
                <option value="active">🟢 Aktif</option>
                <option value="inactive">⚪ Nonaktif</option>
            </select>

            {{-- Filter Cabang --}}
            <select wire:model.live="filterBranch" class="py-1.5 pl-2.5 pr-7 border border-slate-200 dark:border-slate-700 rounded-lg text-xs bg-slate-50 dark:bg-slate-900/50 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100">
                <option value="">Semua Cabang</option>
                @foreach($branches as $b)
                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                @endforeach
            </select>

            {{-- Per Page Selector --}}
            <select wire:model.live="perPage" class="py-1.5 pl-2.5 pr-7 border border-slate-200 dark:border-slate-700 rounded-lg text-xs bg-slate-50 dark:bg-slate-900/50 focus:ring-2 focus:ring-indigo-500 dark:text-slate-100">
                <option value="10">10 / hal</option>
                <option value="25">25 / hal</option>
                <option value="50">50 / hal</option>
                <option value="all">Semua</option>
            </select>

            @if($search || $filterStatus !== '' || $filterBranch !== '' || $filterJobFunction !== '' || $activeRole !== 'all')
                <button wire:click="resetFilters" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 rounded-lg font-medium transition-colors whitespace-nowrap">
                    <span class="material-symbols-outlined text-[14px]">close</span>
                    Reset
                </button>
            @endif
        </div>

        <div class="grid grid-cols-2 gap-2 w-full sm:grid-cols-4 lg:flex lg:items-center lg:w-auto">
            <a href="{{ route('admin.branches.index') }}" class="flex-1 sm:flex-none justify-center inline-flex items-center gap-1.5 px-3 py-1.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-lg text-xs font-medium hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate text-blue-500 text-[16px]" translate="no">store</span>
                Cabang
            </a>

            <a href="{{ route('admin.roles.index') }}" class="flex-1 sm:flex-none justify-center inline-flex items-center gap-1.5 px-3 py-1.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-lg text-xs font-medium hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate text-indigo-500 text-[16px]" translate="no">shield_person</span>
                Role
            </a>

            <button wire:click="export" wire:loading.attr="disabled" class="flex-1 sm:flex-none justify-center inline-flex items-center gap-1.5 px-3 py-1.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 rounded-lg text-xs font-medium hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors whitespace-nowrap disabled:opacity-50">
                <span wire:loading.remove wire:target="export" class="material-symbols-outlined notranslate text-emerald-600 dark:text-emerald-400 text-[16px]" translate="no">download</span>
                <span wire:loading wire:target="export" class="material-symbols-outlined notranslate animate-spin text-indigo-600 text-[16px]" translate="no">autorenew</span>
                <span>Export</span>
            </button>

            <a href="{{ route('admin.users.create') }}" class="flex-1 sm:flex-none justify-center inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-medium shadow-xs transition-colors whitespace-nowrap">
                <span class="material-symbols-outlined notranslate text-[16px]" translate="no">person_add</span>
                <span>Tambah User</span>
            </a>
        </div>
    </div>

    {{-- Clean Data Table --}}
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-xs border border-slate-200/80 dark:border-slate-700/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left whitespace-nowrap">
                <thead class="bg-slate-50/80 dark:bg-slate-900/60 text-slate-600 dark:text-slate-400 font-semibold border-b border-slate-200/80 dark:border-slate-700/80 uppercase tracking-wider text-[11px]">
                    <tr>
                        <th class="w-[95px] px-2 py-3 text-center whitespace-nowrap">Aksi</th>
                        <th class="px-4 py-3">Pengguna / Akun</th>
                        <th class="px-4 py-3">Jabatan & Role</th>
                        <th class="px-4 py-3">Kepegawaian</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3">Terdaftar</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($users as $user)
                        @php
                            $rawPhone = $user->whatsapp ?: ($user->employee?->phone ?: ($user->phone ?? ''));
                            $cleanPhone = preg_replace('/[^0-9]/', '', (string)$rawPhone);
                            if (str_starts_with($cleanPhone, '08')) {
                                $cleanPhone = '628' . substr($cleanPhone, 2);
                            } elseif (str_starts_with($cleanPhone, '8')) {
                                $cleanPhone = '628' . substr($cleanPhone, 1);
                            } elseif (str_starts_with($cleanPhone, '6208')) {
                                $cleanPhone = '628' . substr($cleanPhone, 4);
                            }
                            $roleLabel = $user->roles->pluck('display_name')->implode(', ') ?: ($user->roles->pluck('name')->implode(', ') ?: 'User');
                            $isPureReseller = $user->hasRole(\App\Enums\UserRole::Reseller->value) && !$user->hasRole([\App\Enums\UserRole::Teknisi->value, 'technician']);
                            $formattedJobFunc = $user->job_function ? (\App\Enums\JobFunction::tryFrom($user->job_function)?->label() ?? ucfirst(strtolower($user->job_function))) : null;
                            $jabatanLabel = $user->job_title ?: ($isPureReseller ? 'Staf' : ($formattedJobFunc ?: 'Staf'));
                            $canCreateEmployee = !$user->employee && !$user->isReseller() && !$user->hasRole('customer');
                            $quickPayload = [
                                'id' => $user->id,
                                'code' => $user->username ? ('@' . $user->username) : ('USR-' . $user->id),
                                'title' => $user->name ?? '-',
                                'subtitle' => trim(($user->email ?? '-') . ' • ' . $roleLabel),
                                'status' => $user->is_active ? 'AKTIF' : 'NONAKTIF',
                                'status_class' => $user->is_active ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
                                'status_dot_class' => $user->is_active ? 'bg-emerald-500' : 'bg-slate-400',
                                'email' => $user->email ?? '-',
                                'phone' => $cleanPhone ?: '-',
                                'has_phone' => !empty($cleanPhone),
                                'jabatan' => $jabatanLabel,
                                'roles' => $roleLabel,
                                'branch' => $user->branch?->name ?? '-',
                                'employee_nik' => $user->employee ? ('NIK: ' . $user->employee->nik) : ($canCreateEmployee ? 'Belum terhubung' : 'Non-Pegawai'),
                                'employee_edit_url' => $user->employee ? route('admin.employee.edit', $user->employee->id) : '',
                                'can_create_employee' => $canCreateEmployee,
                                'created_at' => $user->created_at?->translatedFormat('d M Y') ?? '-',
                                'edit_url' => route('admin.users.edit', $user->id),
                                'is_self' => $user->id === auth()->id(),
                            ];
                        @endphp
                        <tr wire:key="user-row-{{ $user->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-750 transition-colors">
                            {{-- Col 1: Aksi (Kiri) --}}
                            <td class="w-[95px] px-2 py-3 text-center whitespace-nowrap">
                                <button type="button"
                                        @click="activeItem = {{ \Illuminate\Support\Js::from($quickPayload) }}; quickModalOpen = true;"
                                        class="btn-quick-action inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-md hover:bg-blue-50 hover:text-blue-600 hover:border-blue-200 transition dark:text-slate-200 dark:bg-slate-800 dark:border-slate-700 dark:hover:bg-blue-900/40 dark:hover:text-blue-400 dark:hover:border-blue-700 cursor-pointer">
                                    ⚡ Kelola
                                </button>
                            </td>

                            {{-- Col 2: Pengguna / Akun --}}
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="relative w-9 h-9 rounded-full bg-indigo-100 dark:bg-indigo-900/60 flex items-center justify-center text-indigo-700 dark:text-indigo-300 font-bold shrink-0 text-sm">
                                        {{ strtoupper(substr($user->name ?? 'U', 0, 1)) }}
                                        <span class="absolute bottom-0 right-0 w-2.5 h-2.5 rounded-full {{ $user->is_active ? 'bg-emerald-500 ring-2 ring-white dark:ring-slate-800' : 'bg-slate-400 ring-2 ring-white dark:ring-slate-800' }}"></span>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-slate-900 dark:text-slate-100 truncate">{{ $user->name ?? '-' }}</span>
                                            @if($user->username)
                                                <span class="text-[11px] font-mono text-slate-400">@<span>{{ $user->username }}</span></span>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-2 mt-0.5">
                                            <span>{{ $user->email ?? '-' }}</span>
                                            @if($cleanPhone)
                                                <span class="text-slate-300 dark:text-slate-600">•</span>
                                                <span class="text-emerald-600 dark:text-emerald-400 font-mono">{{ $cleanPhone }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Col 3: Jabatan & Role --}}
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800 dark:text-slate-200">
                                    {{ $jabatanLabel }}
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    @foreach($user->roles as $role)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-800/60">
                                            {{ $role->display_name ?: ucfirst($role->name) }}
                                        </span>
                                    @endforeach
                                    @if($user->branch)
                                        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                                            <span class="material-symbols-outlined text-[11px]">store</span>
                                            {{ $user->branch->name }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Col 4: Kepegawaian --}}
                            <td class="px-4 py-3">
                                @if($user->employee)
                                    <a href="{{ route('admin.employee.edit', $user->employee->id) }}" class="inline-flex items-center gap-1 px-2 py-1 rounded text-xs font-medium bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/70 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 transition-colors" title="Buka data pegawai">
                                        <span class="material-symbols-outlined notranslate text-[13px]" translate="no">badge</span>
                                        <span>NIK: {{ $user->employee->nik }}</span>
                                    </a>
                                @elseif(!$user->isReseller() && !$user->hasRole('customer'))
                                    <button type="button" wire:click="createEmployeeProfile({{ $user->id }})"
                                            class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-medium bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/70 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition-colors cursor-pointer"
                                            title="Klik untuk otomatis membuat profil data kepegawaian (HR) untuk user ini">
                                        <span class="material-symbols-outlined text-[13px]">person_add</span>
                                        <span>+ Buat Profil Pegawai</span>
                                    </button>
                                @else
                                    <span class="text-slate-400 text-xs">Non-Pegawai</span>
                                @endif
                            </td>

                            {{-- Col 5: Status Akun --}}
                            <td class="px-4 py-3 text-center">
                                @if($user->is_active)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 text-xs font-semibold rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/60">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 text-xs font-semibold rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400 border border-slate-200/60 dark:border-slate-700/60">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Nonaktif
                                    </span>
                                @endif
                            </td>

                            {{-- Col 6: Terdaftar --}}
                            <td class="px-4 py-3 text-slate-500 dark:text-slate-400 text-xs">
                                {{ $user->created_at?->translatedFormat('d M Y') ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                <span class="material-symbols-outlined notranslate block mx-auto text-slate-300 dark:text-slate-600 mb-2" translate="no" style="font-size:40px">group_off</span>
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                    @if($activeRole === 'all')
                                        Tidak ada User
                                    @elseif($activeRole === 'unassigned')
                                        Tidak ada User Tanpa Role
                                    @else
                                        Tidak ada User dengan Role {{ ucfirst($activeRole) }}
                                    @endif
                                </p>
                                <p class="text-xs text-slate-400 mt-1">
                                    @if($search || $filterStatus || $filterBranch || $filterJobFunction)
                                        Tidak ditemukan data yang sesuai dengan filter pencarian.
                                    @else
                                        Belum ada data staf atau user pada kategori ini.
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="px-4 py-3 border-t border-slate-200/80 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/50">
                {{ $users->links() }}
            </div>
        @endif
    </div>
    {{-- Summary Modal --}}
    @if($showSummaryModal && $summaryUser)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto" @click.away="$wire.closeSummaryModal()">
                <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-4 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50">
                    <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2 min-w-0">
                        <span class="material-symbols-outlined notranslate text-indigo-500 shrink-0" translate="no">analytics</span>
                        <span class="truncate">Ringkasan Laporan - [ {{ strtoupper($summaryUser->name) }} ]</span>
                    </h3>
                    <button wire:click="closeSummaryModal" class="shrink-0 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300">
                        <span class="material-symbols-outlined notranslate" translate="no">close</span>
                    </button>
                </div>
                
                <div class="p-4">
                    @if($summaryUser->hasRole('reseller'))
                        <div class="space-y-6">
                            {{-- Keuangan --}}
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                                    <div class="text-sm text-slate-500 dark:text-slate-400 mb-1">Income Harian</div>
                                    <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400">Rp. {{ number_format($summaryData['income_hari_ini'] ?? 0, 0, ',', '.') }}</div>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                                    <div class="text-sm text-slate-500 dark:text-slate-400 mb-1">Income Bulan Ini</div>
                                    <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400">Rp. {{ number_format($summaryData['income_bulan_ini'] ?? 0, 0, ',', '.') }}</div>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                                    <div class="text-sm text-slate-500 dark:text-slate-400 mb-1">Fee Hari ini</div>
                                    <div class="text-lg font-bold text-indigo-600 dark:text-indigo-400">Rp. {{ number_format($summaryData['fee_hari_ini'] ?? 0, 0, ',', '.') }}</div>
                                </div>
                                <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-xl border border-slate-200 dark:border-slate-700">
                                    <div class="text-sm text-slate-500 dark:text-slate-400 mb-1">Fee Bulan Ini</div>
                                    <div class="text-lg font-bold text-indigo-600 dark:text-indigo-400">Rp. {{ number_format($summaryData['fee_bulan_ini'] ?? 0, 0, ',', '.') }}</div>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                {{-- Voucher --}}
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 mb-3 border-b border-slate-200 dark:border-slate-700 pb-2">Data Voucher</h4>
                                    <ul class="space-y-2 text-sm">
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Stok Voucher</span>
                                            <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $summaryData['stok_voucher'] ?? 0 }} pcs</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Voucher Expired</span>
                                            <span class="font-semibold text-red-600 dark:text-red-400">{{ $summaryData['voucher_expired'] ?? 0 }} pcs</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">+ Voucher Bulan ini</span>
                                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ $summaryData['voucher_bulan_ini'] ?? 0 }} pcs</span>
                                        </li>
                                    </ul>
                                </div>
                                
                                {{-- Pelanggan --}}
                                <div>
                                    <h4 class="text-sm font-bold text-slate-900 dark:text-slate-100 mb-3 border-b border-slate-200 dark:border-slate-700 pb-2">Data Pelanggan</h4>
                                    <ul class="space-y-2 text-sm">
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Jumlah Pelanggan - HOTSPOT</span>
                                            <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $summaryData['jml_hotspot'] ?? 0 }} user</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Jumlah Pelanggan - PPPoE</span>
                                            <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $summaryData['jml_ppp'] ?? 0 }} user</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Pelanggan Isolir - HOTSPOT</span>
                                            <span class="font-semibold text-red-600 dark:text-red-400">{{ $summaryData['isolir_hotspot'] ?? 0 }} user</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">Pelanggan Isolir - PPPoE</span>
                                            <span class="font-semibold text-red-600 dark:text-red-400">{{ $summaryData['isolir_ppp'] ?? 0 }} user</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">+ Pelanggan Bulan ini - HOTSPOT</span>
                                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ $summaryData['hotspot_bulan_ini'] ?? 0 }} user</span>
                                        </li>
                                        <li class="flex justify-between">
                                            <span class="text-slate-600 dark:text-slate-400">+ Pelanggan Bulan ini - PPPoE</span>
                                            <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ $summaryData['ppp_bulan_ini'] ?? 0 }} user</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="text-center py-8">
                            <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 mb-3" translate="no" style="font-size: 48px">info</span>
                            <p class="text-slate-500 dark:text-slate-400">Laporan statistik hanya tersedia untuk akun dengan role <span class="font-semibold text-slate-700 dark:text-slate-300">Reseller</span>.</p>
                        </div>
                    @endif
                </div>
                
                <div class="px-6 py-4 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 flex justify-end">
                    <button wire:click="closeSummaryModal" class="px-5 py-2 text-sm font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Quick Action Modal --}}
    <x-quick-action-modal
        model="quickModalOpen"
        on-close="closeQuickModal()"
    >
        <div class="space-y-3.5">
            {{-- Kirim Kredensial Login via WhatsApp --}}
            <template x-if="activeItem.has_phone">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <button type="button"
                            @click="$wire.sendWhatsAppCredentials(activeItem.id); closeQuickModal();"
                            class="flex items-center justify-center gap-1.5 py-2.5 px-3 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition shadow-xs cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">send</span>
                        <span>Kirim WA (Gateway)</span>
                    </button>
                    <button type="button"
                            @click="$wire.openWhatsAppWeb(activeItem.id); closeQuickModal();"
                            class="flex items-center justify-center gap-1.5 py-2.5 px-3 text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-900/30 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 border border-emerald-200 dark:border-emerald-800 rounded-lg transition cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">open_in_new</span>
                        <span>Buka WA Web</span>
                    </button>
                </div>
            </template>

            {{-- Aksi Laporan & Profil Pegawai --}}
            <div class="grid grid-cols-1 gap-2">
                <button type="button"
                        @click="$wire.showSummary(activeItem.id); closeQuickModal();"
                        class="w-full flex items-center justify-center gap-2 py-2.5 px-3 text-xs font-semibold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-900/30 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 border border-indigo-200 dark:border-indigo-800 rounded-lg transition cursor-pointer">
                    <span class="material-symbols-outlined notranslate text-base" translate="no">analytics</span>
                    <span>📊 Lihat Ringkasan Laporan</span>
                </button>

                <template x-if="activeItem.can_create_employee">
                    <button type="button"
                            @click="$wire.createEmployeeProfile(activeItem.id); closeQuickModal();"
                            class="w-full flex items-center justify-center gap-2 py-2 px-3 text-xs font-semibold text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-900/30 hover:bg-blue-100 dark:hover:bg-blue-900/50 border border-blue-200 dark:border-blue-800 rounded-lg transition cursor-pointer">
                        <span class="material-symbols-outlined notranslate text-base" translate="no">person_add</span>
                        <span>🪪 Buat Profil Pegawai (HR)</span>
                    </button>
                </template>
            </div>

            {{-- Ringkasan Info Akun --}}
            <div class="p-3 bg-slate-50 dark:bg-slate-900/60 rounded-lg border border-slate-200 dark:border-slate-800 text-xs space-y-1.5">
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Email:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.email || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">WhatsApp / HP:</span>
                    <span class="font-mono text-slate-800 dark:text-slate-200" x-text="activeItem.phone || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Jabatan:</span>
                    <span class="font-semibold text-slate-800 dark:text-slate-200" x-text="activeItem.jabatan || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Role:</span>
                    <span class="font-semibold text-indigo-600 dark:text-indigo-400" x-text="activeItem.roles || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Cabang:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.branch || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Kepegawaian:</span>
                    <span class="font-medium text-slate-800 dark:text-slate-200" x-text="activeItem.employee_nik || '-'"></span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-slate-500 dark:text-slate-400">Terdaftar:</span>
                    <span class="text-slate-700 dark:text-slate-300" x-text="activeItem.created_at || '-'"></span>
                </div>
            </div>
        </div>

        <x-slot:utility>
            <a :href="activeItem.edit_url" class="text-blue-600 dark:text-blue-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                ✏️ Edit Akun
            </a>
            <template x-if="activeItem.employee_edit_url">
                <a :href="activeItem.employee_edit_url" class="text-emerald-600 dark:text-emerald-400 hover:underline font-medium inline-flex items-center gap-1 cursor-pointer">
                    🪪 Data Pegawai
                </a>
            </template>
        </x-slot:utility>

        <x-slot:destructive>
            <template x-if="!activeItem.is_self">
                <button type="button"
                        @click="if(confirm('Yakin ingin menghapus user ' + activeItem.title + '?')) { $wire.delete(activeItem.id); closeQuickModal(); }"
                        class="text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 hover:underline font-medium cursor-pointer">
                    🗑️ Hapus
                </button>
            </template>
        </x-slot:destructive>
    </x-quick-action-modal>
</div>

