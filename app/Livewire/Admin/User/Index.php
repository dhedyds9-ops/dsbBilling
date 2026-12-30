<?php

namespace App\Livewire\Admin\User;

use App\Livewire\AdminComponent;
use App\Models\User as UserModel;
use App\Models\Role;
use App\Models\Setting;
use App\Models\ISP\Voucher;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Exports\UserExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\WithPagination;

class Index extends AdminComponent
{
    use WithPagination;

    public $search = '';
    public $sortField = 'created_at';
    public $sortDirection = 'desc';
    public $perPage = 10;
    public $filterStatus = '';
    public $filterBranch = '';
    public $filterJobFunction = '';
    public string $activeRole = 'all';
    public $filters = [];
    public $showFilters = false;

    protected $queryString = [
        'search' => ['except' => ''],
        'filterStatus' => ['except' => ''],
        'filterBranch' => ['except' => ''],
        'filterJobFunction' => ['except' => ''],
        'activeRole' => ['except' => 'all'],
    ];
    
    public $showMappingModal = false;
    public $mappingUserId = null;
    public $mappingWilayah = '';
    public $mappingUser = null;
    
    public $showSummaryModal = false;
    public $summaryUser = null;
    public $summaryData = [];

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'admin';
        $this->activePage = 'users';
        $this->filters = ['status' => ''];
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Administration', 'url' => route('admin.users.index')],
            ['label' => 'Users'],
        ];
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortDirection = 'asc';
        }
        $this->sortField = $field;
    }

    public function setActiveRole(string $role): void
    {
        $this->activeRole = $role;
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->filters = ['status' => ''];
        $this->filterStatus = '';
        $this->filterBranch = '';
        $this->filterJobFunction = '';
        $this->search = '';
        $this->activeRole = 'all';
        $this->resetPage();
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedFilterStatus()
    {
        $this->resetPage();
    }

    public function updatedFilterBranch()
    {
        $this->resetPage();
    }

    public function updatedFilterJobFunction()
    {
        $this->resetPage();
    }

    public function updatedPerPage()
    {
        $this->resetPage();
    }

    public function openMappingModal($userId)
    {
        $this->mappingUserId = $userId;
        $this->mappingUser = UserModel::find($userId);
        $this->mappingWilayah = $this->mappingUser->wilayah ?? '';
        $this->showMappingModal = true;
    }

    public function closeMappingModal()
    {
        $this->showMappingModal = false;
        $this->mappingUserId = null;
        $this->mappingUser = null;
        $this->mappingWilayah = '';
    }

    public function saveMapping()
    {
        if ($this->mappingUser) {
            $this->mappingUser->wilayah = $this->mappingWilayah;
            $this->mappingUser->save();
            session()->flash('success', 'Mapping area berhasil disimpan.');
        }
        $this->closeMappingModal();
    }

    public function delete($id)
    {
        $user = UserModel::findOrFail($id);
        if ($user->id === auth()->id()) {
            session()->flash('error', 'Tidak bisa menghapus akun sendiri!');
            return;
        }
        $user->delete();
        session()->flash('success', 'User berhasil dihapus!');
    }

    public function export()
    {
        $filename = 'data-user-' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () {
            echo Excel::raw(
                new UserExport(
                    $this->buildFilteredQuery()->orderBy($this->sortField, $this->sortDirection)
                ),
                \Maatwebsite\Excel\Excel::XLSX
            );
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function showSummary($userId)
    {
        $this->summaryUser = UserModel::with(['roles', 'employee'])->find($userId);
        if (!$this->summaryUser) {
            return;
        }
        
        // Base Query Voucher: mencakup voucher yang diterbitkan oleh Reseller atau dibuat oleh user ini
        $voucherBase = Voucher::withoutGlobalScopes()->where(function ($q) use ($userId) {
            $q->where('reseller_id', $userId)
              ->orWhere('created_by', $userId);
        });

        $vouchersHariIni = (clone $voucherBase)->with('serviceProfile')
            ->whereDate('activated_at', today())
            ->get();

        $vouchersBulanIni = (clone $voucherBase)->with('serviceProfile')
            ->whereMonth('activated_at', today()->month)
            ->whereYear('activated_at', today()->year)
            ->get();

        $voucherIncomeHariIni = $vouchersHariIni->sum(fn($v) => (float)($v->serviceProfile->price ?? 0));
        $voucherIncomeBulanIni = $vouchersBulanIni->sum(fn($v) => (float)($v->serviceProfile->price ?? 0));

        // Invoice Pembayaran Langganan (PPPoE / Hotspot Berlangganan)
        $invoiceIncomeHariIni = (float)\App\Models\Billing\Invoice::withoutGlobalScopes()
            ->where(function ($q) use ($userId) {
                $q->where('reseller_id', $userId)
                  ->orWhere('created_by', $userId);
            })
            ->where('status', 'paid')
            ->whereDate('updated_at', today())
            ->sum('paid_amount');

        $invoiceIncomeBulanIni = (float)\App\Models\Billing\Invoice::withoutGlobalScopes()
            ->where(function ($q) use ($userId) {
                $q->where('reseller_id', $userId)
                  ->orWhere('created_by', $userId);
            })
            ->where('status', 'paid')
            ->whereMonth('updated_at', today()->month)
            ->whereYear('updated_at', today()->year)
            ->sum('paid_amount');

        // Base Query Pelanggan Hotspot (mencakup reseller_id, created_by, atau relasi ke CustomerService / Customer)
        $hotspotBase = HotspotUser::withoutGlobalScopes()->where(function ($q) use ($userId) {
            $q->where('reseller_id', $userId)
              ->orWhere('created_by', $userId)
              ->orWhereHas('customerService', function ($csQ) use ($userId) {
                  $csQ->where('reseller_id', $userId)
                      ->orWhere('created_by', $userId)
                      ->orWhereHas('customer', function ($cQ) use ($userId) {
                          $cQ->where('reseller_id', $userId)
                             ->orWhere('created_by', $userId);
                      });
              });
        });

        // Base Query Pelanggan PPPoE (mencakup reseller_id, created_by, atau relasi ke CustomerService / Customer)
        $pppoeBase = PPPoEUser::withoutGlobalScopes()->where(function ($q) use ($userId) {
            $q->where('reseller_id', $userId)
              ->orWhere('created_by', $userId)
              ->orWhereHas('customerService', function ($csQ) use ($userId) {
                  $csQ->where('reseller_id', $userId)
                      ->orWhere('created_by', $userId)
                      ->orWhereHas('customer', function ($cQ) use ($userId) {
                          $cQ->where('reseller_id', $userId)
                             ->orWhere('created_by', $userId);
                      });
              });
        });

        $this->summaryData = [
            'income_hari_ini' => $voucherIncomeHariIni + $invoiceIncomeHariIni,
            'income_bulan_ini' => $voucherIncomeBulanIni + $invoiceIncomeBulanIni,
            'fee_hari_ini' => $vouchersHariIni->sum('fee_seller'),
            'fee_bulan_ini' => $vouchersBulanIni->sum('fee_seller'),
            'stok_voucher' => (clone $voucherBase)->where('status', 'available')->count(),
            'voucher_expired' => (clone $voucherBase)->where('status', 'expired')->count(),
            'voucher_bulan_ini' => (clone $voucherBase)->whereMonth('created_at', today()->month)->whereYear('created_at', today()->year)->count(),
            
            'jml_hotspot' => (clone $hotspotBase)->count(),
            'jml_ppp' => (clone $pppoeBase)->count(),
            'isolir_hotspot' => (clone $hotspotBase)->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES)->count(),
            'isolir_ppp' => (clone $pppoeBase)->whereIn('status', \App\Models\Customer\CustomerService::SUSPENDED_STATUSES)->count(),
            'hotspot_bulan_ini' => (clone $hotspotBase)->whereMonth('created_at', today()->month)->whereYear('created_at', today()->year)->count(),
            'ppp_bulan_ini' => (clone $pppoeBase)->whereMonth('created_at', today()->month)->whereYear('created_at', today()->year)->count(),
        ];
        
        $this->showSummaryModal = true;
    }

    public function closeSummaryModal()
    {
        $this->showSummaryModal = false;
        $this->summaryUser = null;
        $this->summaryData = [];
    }

    /**
     * Kirim data login akun user langsung via WhatsApp Gateway / API.
     */
    public function sendWhatsAppCredentials($userId)
    {
        $user = UserModel::with(['roles', 'employee'])->find($userId);
        if (!$user) {
            $this->dispatch('toast', type: 'error', message: 'User tidak ditemukan.');
            return;
        }

        $rawPhone = $user->whatsapp ?: ($user->employee?->phone ?: ($user->phone ?? ''));
        $phone = preg_replace('/[^0-9]/', '', (string)$rawPhone);
        if (str_starts_with($phone, '08')) {
            $phone = '628' . substr($phone, 2);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '628' . substr($phone, 1);
        } elseif (str_starts_with($phone, '6208')) {
            $phone = '628' . substr($phone, 4);
        }

        if (empty($phone) || !str_starts_with($phone, '628') || strlen($phone) < 10 || strlen($phone) > 16) {
            $this->dispatch('toast', type: 'error', message: "Nomor WhatsApp user ('{$rawPhone}') tidak valid. Harap lengkapi nomor seluler Indonesia (08... atau 628...).");
            return;
        }

        $roleNames = $user->roles->pluck('display_name')->implode(', ') ?: ($user->roles->pluck('name')->implode(', ') ?: 'User');
        $jabatan = $user->job_title ?: ($user->job_function ?: $roleNames);
        $username = $user->username ?: $user->email;
        $nama = $user->name;

        $tempPassword = 'Password123!';

        // Sinkronisasi database: reset password ke temporary password dan pastikan akun aktif
        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($tempPassword),
            'is_active' => true,
        ]);

        $companyName = \App\Models\Setting::getValue('company.name', 'dsBilling');

        $msgText = "Halo *{$nama}*,\n\n"
            . "Berikut informasi akun login sistem Anda:\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "🏢 *Aplikasi:* {$companyName}\n"
            . "👤 *Nama:* {$nama}\n"
            . "💼 *Peran/Jabatan:* {$jabatan}\n"
            . "🌐 *Link Login:* " . url('/login') . "\n\n"
            . "🔐 *Kredensial Login:*\n"
            . "• Username / Email: *{$username}*\n"
            . "• Password: *{$tempPassword}*\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Silakan gunakan informasi di atas untuk masuk ke sistem. Demi keamanan akun, segera ganti password Anda setelah login pertama kali.\n\n"
            . "Terima kasih.";

        // Ambil konfigurasi WhatsApp Gateway dari database dsBilling
        $conn = Setting::getValue('whatsapp.connection', []);
        $provider = $conn['provider'] ?? 'fonnte';
        $apiToken = trim((string)($conn['api_token'] ?? ''));
        $baseUrl = trim((string)($conn['base_url'] ?? ''));

        if (empty($apiToken)) {
            $this->dispatch('toast', type: 'error', message: "WhatsApp Gateway belum dikonfigurasi (Token API masih kosong). Silakan atur di menu Pengaturan > WhatsApp.");
            return;
        }

        try {
            $sent = false;
            $errorMsg = null;

            if ($provider === 'fonnte') {
                $url = $baseUrl ?: 'https://api.fonnte.com/send';
                $resp = Http::timeout(15)
                    ->withHeaders(['Authorization' => $apiToken])
                    ->asForm()
                    ->post($url, [
                        'target' => $phone,
                        'message' => $msgText,
                        'delay' => (string)($conn['delay_per_message'] ?? '0'),
                    ]);

                if ($resp->successful()) {
                    $json = $resp->json();
                    if (($json['status'] ?? true) === false) {
                        $errorMsg = $json['reason'] ?? ($json['message'] ?? 'Fonnte mengembalikan status false.');
                    } else {
                        $sent = true;
                    }
                } else {
                    $errorMsg = 'HTTP ' . $resp->status() . ': ' . $resp->body();
                }
            } elseif ($provider === 'wablas') {
                $url = $baseUrl ?: 'https://jogja.wablas.com/api/send-message';
                $resp = Http::timeout(15)
                    ->withHeaders(['Wablas-Api-Key' => $apiToken])
                    ->asForm()
                    ->post($url, [
                        'phone' => $phone,
                        'message' => $msgText,
                    ]);

                if ($resp->successful()) {
                    $sent = true;
                } else {
                    $errorMsg = 'HTTP ' . $resp->status() . ': ' . $resp->body();
                }
            } elseif ($provider === 'whacenter') {
                $url = $baseUrl ?: 'https://app.whacenter.com/api/send';
                $resp = Http::timeout(15)
                    ->asForm()
                    ->post($url, [
                        'device_id' => $conn['device_id'] ?? '',
                        'number' => $phone,
                        'message' => $msgText,
                    ]);

                if ($resp->successful()) {
                    $sent = true;
                } else {
                    $errorMsg = 'HTTP ' . $resp->status() . ': ' . $resp->body();
                }
            } else {
                if (class_exists(\App\Services\Notifications\WhatsApp\WhatsAppNotificationService::class)) {
                    $waMsg = new \App\Services\Notifications\WhatsApp\ValueObjects\WaOutgoingMessage(
                        toPhone: $phone,
                        type: 'text',
                        text: $msgText,
                        category: 'info',
                        priorityHigh: true,
                    );
                    $sent = app(\App\Services\Notifications\WhatsApp\WhatsAppNotificationService::class)->sendImmediate($waMsg);
                }
            }

            if ($sent) {
                $this->dispatch('toast', type: 'success', message: "✅ Kredensial login dengan password baru ('{$tempPassword}') berhasil disinkronkan ke database dan dikirim via WhatsApp Gateway ke {$phone}!");
            } else {
                $this->dispatch('toast', type: 'error', message: "❌ Gagal kirim via WhatsApp Gateway: " . ($errorMsg ?: 'Perangkat/Gateway tidak merespons.') . " (Namun password database telah disinkronkan ke '{$tempPassword}').");
            }
        } catch (\Throwable $e) {
            Log::error('WhatsApp Gateway Error on User Index: ' . $e->getMessage());
            $this->dispatch('toast', type: 'error', message: "❌ Terjadi kendala: " . $e->getMessage());
        }
    }

    /**
     * Buka WhatsApp Web dengan pesan kredensial terformat dan sinkronisasi password database.
     */
    public function openWhatsAppWeb($userId)
    {
        $user = UserModel::with(['roles', 'employee'])->find($userId);
        if (!$user) {
            $this->dispatch('toast', type: 'error', message: 'User tidak ditemukan.');
            return;
        }

        $rawPhone = $user->whatsapp ?: ($user->employee?->phone ?: ($user->phone ?? ''));
        $phone = preg_replace('/[^0-9]/', '', (string)$rawPhone);
        if (str_starts_with($phone, '08')) {
            $phone = '628' . substr($phone, 2);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '628' . substr($phone, 1);
        } elseif (str_starts_with($phone, '6208')) {
            $phone = '628' . substr($phone, 4);
        }

        if (empty($phone) || !str_starts_with($phone, '628') || strlen($phone) < 10 || strlen($phone) > 16) {
            $this->dispatch('toast', type: 'error', message: "Nomor WhatsApp user ('{$rawPhone}') tidak valid. Harap lengkapi nomor seluler Indonesia (08... atau 628...).");
            return;
        }

        $tempPassword = 'Password123!';

        // Sinkronisasi database: reset password ke temporary password dan pastikan akun aktif
        $user->update([
            'password' => \Illuminate\Support\Facades\Hash::make($tempPassword),
            'is_active' => true,
        ]);

        $roleNames = $user->roles->pluck('display_name')->implode(', ') ?: ($user->roles->pluck('name')->implode(', ') ?: 'User');
        $jabatan = $user->job_title ?: ($user->job_function ?: $roleNames);
        $username = $user->username ?: $user->email;
        $nama = $user->name;
        $companyName = \App\Models\Setting::getValue('company.name', 'dsBilling');

        $msgText = "Halo *{$nama}*,\n\n"
            . "Berikut informasi akun login sistem Anda:\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "🏢 *Aplikasi:* {$companyName}\n"
            . "👤 *Nama:* {$nama}\n"
            . "💼 *Peran/Jabatan:* {$jabatan}\n"
            . "🌐 *Link Login:* " . url('/login') . "\n\n"
            . "🔐 *Kredensial Login:*\n"
            . "• Username / Email: *{$username}*\n"
            . "• Password: *{$tempPassword}*\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Silakan gunakan informasi di atas untuk masuk ke sistem. Demi keamanan akun, segera ganti password Anda setelah login pertama kali.\n\n"
            . "Terima kasih.";

        $waUrl = "https://wa.me/{$phone}?text=" . rawurlencode($msgText);

        $this->dispatch('open-wa-tab', url: $waUrl);
        $this->dispatch('toast', type: 'success', message: "Password akun {$nama} telah disinkronkan ke '{$tempPassword}' dan siap dikirim via WhatsApp Web.");
    }

    /**
     * Otomatis buatkan data profil kepegawaian (HR) untuk user internal yang belum terdaftar di tabel employees.
     */
    public function createEmployeeProfile(int $userId)
    {
        $user = UserModel::with('employee')->find($userId);
        if (!$user) {
            $this->dispatch('toast', type: 'error', message: 'User tidak ditemukan.');
            return;
        }

        if ($user->employee) {
            $this->dispatch('toast', type: 'info', message: 'User sudah memiliki profil data kepegawaian.');
            return;
        }

        $nik = !empty($user->identity_number) && $user->identity_number !== '-' 
            ? $user->identity_number 
            : 'EMP-' . str_pad((string)$user->id, 5, '0', STR_PAD_LEFT);

        if (\App\Models\Employee::where('nik', $nik)->exists()) {
            $nik = 'EMP-' . str_pad((string)$user->id, 5, '0', STR_PAD_LEFT);
        }

        \App\Models\Employee::create([
            'nik' => $nik,
            'name' => $user->name,
            'position' => $user->job_title ?: ($user->roles->first()?->display_name ?? 'Staff'),
            'department' => $user->job_function ?: null,
            'phone' => $user->whatsapp ?: ($user->phone ?? null),
            'email' => $user->email,
            'join_date' => date('Y-m-d'),
            'base_salary' => 0,
            'status' => $user->is_active ? 'active' : 'inactive',
            'user_id' => $user->id,
        ]);

        $this->dispatch('toast', type: 'success', message: "Profil data pegawai berhasil dibuat untuk {$user->name}!");
    }

    /**
     * Membangun query user terfilter yang digunakan bersama oleh tabel render dan fungsi export.
     */
    protected function buildFilteredQuery()
    {
        $query = UserModel::query()
            ->whereDoesntHave('roles', function ($q) {
                $q->whereIn('name', ['customer', 'pppoe', 'hotspot']);
            })
            ->with(['roles', 'employee', 'branch']);

        // Filter berdasarkan tab role aktif
        if ($this->activeRole === 'unassigned') {
            $query->whereDoesntHave('roles');
        } elseif ($this->activeRole !== 'all') {
            $query->whereHas('roles', function ($q) {
                $q->where('name', $this->activeRole);
            });
        }

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('whatsapp', 'like', $term)
                    ->orWhere('job_title', 'like', $term)
                    ->orWhereHas('employee', function ($eq) use ($term) {
                        $eq->where('phone', 'like', $term);
                    });
            });
        }

        if ($this->filterStatus === 'active') {
            $query->where('is_active', true);
        } elseif ($this->filterStatus === 'inactive') {
            $query->where('is_active', false);
        }

        if (!empty($this->filterBranch)) {
            $query->where('branch_id', $this->filterBranch);
        }

        if ($this->filterJobFunction !== '') {
            $query->where('job_function', $this->filterJobFunction);
        }

        return $query;
    }

    public function render()
    {
        $baseQuery = UserModel::query()
            ->whereDoesntHave('roles', function ($q) {
                $q->whereIn('name', ['customer', 'pppoe', 'hotspot']);
            });

        // Hitung total dan count per role untuk tab badges
        $totalUsersCount = (clone $baseQuery)->count();
        $unassignedCount = (clone $baseQuery)->whereDoesntHave('roles')->count();

        $roleList = Role::whereNotIn('name', ['customer', 'pppoe', 'hotspot'])
            ->orderBy('name')
            ->get()
            ->map(function ($role) use ($baseQuery) {
                $shortName = match(strtolower($role->name)) {
                    'administrator' => 'Admin',
                    'manager' => 'Manager',
                    'admin_gudang' => 'Gudang',
                    'teknisi' => 'Teknisi',
                    'noc' => 'NOC',
                    'kasir' => 'Kasir',
                    'customer_service' => 'CS',
                    'marketing' => 'Marketing',
                    'reseller' => 'Reseller',
                    default => \Illuminate\Support\Str::limit($role->display_name ?: ucfirst($role->name), 12),
                };

                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'short_name' => $shortName,
                    'display_name' => $role->display_name ?: ucfirst($role->name),
                    'count' => (clone $baseQuery)->whereHas('roles', fn($q) => $q->where('id', $role->id))->count(),
                ];
            });

        $branches = class_exists(\App\Models\Master\Branch::class) 
            ? \App\Models\Master\Branch::orderBy('name')->get(['id', 'name'])
            : collect();

        // Query tabel utama dengan filter & sorting
        $users = $this->buildFilteredQuery()
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate($this->perPage === 'all' ? 999999 : $this->perPage);

        return view('livewire.admin.user.index', [
            'users' => $users,
            'roleList' => $roleList,
            'totalUsersCount' => $totalUsersCount,
            'unassignedCount' => $unassignedCount,
            'branches' => $branches,
            'activeRole' => $this->activeRole,
            'search' => $this->search,
            'filterStatus' => $this->filterStatus,
            'filterBranch' => $this->filterBranch,
            'filterJobFunction' => $this->filterJobFunction,
            'perPage' => $this->perPage,
            'showSummaryModal' => $this->showSummaryModal,
            'summaryUser' => $this->summaryUser,
            'summaryData' => $this->summaryData,
        ]);
    }
}
