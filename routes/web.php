<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

// ==================== PUBLIC ROUTES ====================
Route::get('/', function () {
    // Query dasar untuk paket yang diizinkan tampil di Landing Page (guest context)
    $baseQuery = \App\Models\ISP\ServiceProfile::withoutGlobalScopes()
        ->where(function ($q) {
            $q->whereNull('status')
              ->orWhere('status', 'active');
        })
        ->where(function ($q) {
            $q->where('show_on_landing', true)
              ->orWhere('show_on_landing', 1);
        });

    // 1. Ambil paket PPPoE / FTTH aktif
    $packagesPppoe = (clone $baseQuery)
        ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(service_type)'), ['pppoe', 'ftth', 'kombinasi'])
        ->orderBy('base_price')
        ->get();

    // 2. Ambil paket Member Hotspot aktif
    $packagesHotspot = (clone $baseQuery)
        ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(service_type)'), ['hotspot', 'member_hotspot', 'member'])
        ->orderBy('base_price')
        ->get();

    // 3. Ambil paket Voucher Hotspot aktif
    $packagesVoucher = (clone $baseQuery)
        ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(service_type)'), ['voucher'])
        ->orderBy('base_price')
        ->get();

    return view('landing', compact('packagesPppoe', 'packagesHotspot', 'packagesVoucher'));
})->name('home');
Route::get('/coming-soon', fn() => view('coming-soon'))->name('coming-soon');
Route::get('/ping-session', function () {
    return response()->json([
        'status' => 'ok',
        'csrf' => csrf_token(),
        'timestamp' => now()->timestamp,
    ]);
})->name('session.ping');

// ==================== LEGAL & COMPLIANCE PAGES (PAYMENT GATEWAY COMPLIANCE) ====================
Route::get('/terms', fn() => view('legal.terms'))->name('legal.terms');
Route::get('/privacy', fn() => view('legal.privacy'))->name('legal.privacy');
Route::get('/refund-policy', fn() => view('legal.refund'))->name('legal.refund');
Route::get('/about', fn() => view('legal.about'))->name('legal.about');
Route::get('/contact', fn() => view('legal.contact'))->name('legal.contact');
Route::get('/faq', fn() => redirect('/#faq'))->name('legal.faq');

// ==================== SPEEDTEST ENDPOINTS ====================
Route::prefix('speedtest')->group(function () {
    Route::get('/ping', [\App\Http\Controllers\SpeedtestController::class, 'ping'])->name('speedtest.ping');
    Route::get('/download', [\App\Http\Controllers\SpeedtestController::class, 'download'])->name('speedtest.download');
    Route::post('/upload', [\App\Http\Controllers\SpeedtestController::class, 'upload'])->name('speedtest.upload');
    Route::get('/info', [\App\Http\Controllers\SpeedtestController::class, 'info'])->name('speedtest.info');
});

// ==================== MOBILE APK DOWNLOAD ENDPOINTS (CANONICAL + LEGACY ALIASES) ====================
Route::get('/download-app/{app}', [\App\Http\Controllers\Api\Mobile\MobileAppApiController::class, 'downloadApk'])
    ->where('app', '[A-Za-z0-9._-]+')
    ->name('mobile.apk.download');

Route::get('/downloads/{app}', [\App\Http\Controllers\Api\Mobile\MobileAppApiController::class, 'downloadApk'])
    ->where('app', '(dsbilling-technician|dsbilling-mobile-release|dsbilling-mobile|dsbilling-staff-release|app-release|dsbilling-customer-release)\.apk');

Route::get('/download/{app}', [\App\Http\Controllers\Api\Mobile\MobileAppApiController::class, 'downloadApk'])
    ->where('app', '(dsbilling-technician|dsbilling-mobile-release|dsbilling-mobile|dsbilling-staff-release|app-release|dsbilling-customer-release|dsbilling-staff|dsbilling-customer)\.apk');

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/payment', [\App\Http\Controllers\GuestPaymentController::class, 'index'])->name('guest.payment');
    Route::get('/bayar-tagihan', [\App\Http\Controllers\GuestPaymentController::class, 'index'])->name('guest.payment.alias');
    Route::post('/payment/checkout', [\App\Http\Controllers\GuestPaymentController::class, 'checkout'])->name('guest.payment.checkout');
    Route::post('/payment/reset', [\App\Http\Controllers\GuestPaymentController::class, 'resetSession'])->name('guest.payment.reset');
});

Route::post('/buy-voucher-guest', function (\Illuminate\Http\Request $request) {
    return redirect()->route('buy-voucher.page', [
        'paket' => $request->input('service_profile_id'),
        'phone' => $request->input('phone'),
    ]);
})->name('buy-voucher-guest');

Route::get('/buy-voucher', \App\Livewire\Guest\BuyVoucher::class)->name('buy-voucher.page');
Route::get('/buy-voucher/success/{uuid}', \App\Livewire\Guest\BuyVoucherSuccess::class)->name('guest.buy-voucher.success');

Route::post('/register-lead', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'name' => 'required|string|max:255',
        'phone' => 'required|string|max:50',
        'address' => 'required|string',
        'package' => 'nullable|string|max:255',
    ]);
    
    \App\Models\CRM\Lead::create([
        'uuid' => \Illuminate\Support\Str::uuid(),
        'name' => $data['name'],
        'phone' => $data['phone'],
        'address' => $data['address'],
        'notes' => 'Pendaftaran paket: ' . ($data['package'] ?? '-'),
        'source' => 'website',
        'status' => 'new',
    ]);

    return back()->with('success', 'Terima kasih, pendaftaran Anda telah kami terima. Tim kami akan segera menghubungi Anda.');
})->name('register.lead');

// ==================== 1-CLICK SSO MOBILE AUTO-LOGIN ====================
Route::get('/sso/login', [\App\Http\Controllers\Auth\AuthenticatedSessionController::class, 'ssoLogin'])->name('sso.login');

// Dev Helper (hanya local DAN dari loopback — mencegah penyalahgunaan bila APP_ENV salah set)
Route::get('/login-as-admin', function (\Illuminate\Http\Request $request) {
    if (! app()->isLocal() || ! in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
        abort(404);
    }

    $user = User::where('email', 'admin@example.com')->firstOrFail();
    Auth::login($user);
    return redirect()->route('dashboard');
})->name('login-as-admin');

// ==================== PLACEHOLDER HELPER ====================
$cs = fn() => view('coming-soon');

// ==================== AUTHENTICATED ROUTES ====================
Route::middleware(['auth'])->group(function () use ($cs) {

    // Universal route alias for /network/map (redirects according to role)
    Route::get('/network/map', function () {
        $user = auth()->user();
        if ($user->hasRole('technician') || (isset($user->job_function) && $user->job_function === 'TECHNICIAN')) {
            return redirect()->route('technician.odp.nearest');
        }
        if ($user->hasRole('reseller') && !$user->hasAnyRole(['administrator', 'superadmin', 'manager'])) {
            return redirect()->route('reseller-portal.network.map');
        }
        return redirect()->route('gis.map');
    })->name('network.map');

    // ==================== TECHNICIAN PORTAL ====================
    Route::middleware(['role:administrator,manager,teknisi', 'job_function:TECHNICIAN'])->group(function () {
        Route::get('/technician-portal/dashboard', \App\Livewire\Isp\Technician\Dashboard::class)->name('technician.dashboard');
        Route::get('/technician-portal', fn() => redirect()->route('technician.dashboard'));
        Route::get('/technician/dashboard', \App\Livewire\Isp\Technician\Dashboard::class);
        Route::get('/technician', fn() => redirect()->route('technician.dashboard'));
        Route::get('/isp/dashboard', fn() => redirect()->route('technician.dashboard'));
        Route::get('/technician-portal/attendance', \App\Livewire\Isp\Technician\Attendance\Index::class)->name('technician.attendance');
        Route::get('/technician-portal/payroll', \App\Livewire\Isp\Technician\Payroll\Index::class)->name('technician.payroll.index');
        Route::get('/technician-portal/payroll/{id}', \App\Livewire\Isp\Technician\Payroll\Show::class)->name('technician.payroll.show');
        Route::get('/technician-portal/advances', \App\Livewire\Isp\Technician\Advance\Index::class)->name('technician.advances.index');
        Route::get('/technician-portal/advances/{id}', \App\Livewire\Isp\Technician\Advance\Show::class)->name('technician.advances.show');

        Route::middleware(['workforce.checked_in'])->group(function () {
            Route::get('/technician-portal/my-jobs', \App\Livewire\Isp\Technician\MyJobs\Index::class)->name('technician.my-jobs.index');
            Route::get('/technician-portal/my-jobs/psb', \App\Livewire\Isp\Technician\MyJobs\Psb::class)->name('technician.my-jobs.psb');
            Route::get('/technician-portal/my-jobs/maintenance', \App\Livewire\Isp\Technician\MyJobs\Maintenance::class)->name('technician.my-jobs.maintenance');
            Route::get('/technician-portal/my-jobs/{job}', \App\Livewire\Isp\Technician\MyJobs\Show::class)->name('technician.my-jobs.show');
            Route::get('/technician-portal/installation/wizard', \App\Livewire\Isp\Technician\Installation\Wizard::class)->name('technician.installation.wizard');
            Route::get('/technician-portal/provisioning/{id}', \App\Livewire\Isp\Technician\Provisioning\Show::class)->name('technician.provisioning.show');
            Route::get('/technician-portal/audit', \App\Livewire\Isp\Technician\Audit\Form::class)->name('technician.audit.form');
            Route::get('/technician-portal/tickets', \App\Livewire\Isp\Technician\Tickets\Index::class)->name('technician.my-jobs.troubleshooting');
            Route::get('/technician-portal/installation/scan', \App\Livewire\Isp\Technician\Installation\Scan::class)->name('technician.installation.scan');
            Route::get('/technician-portal/installation/register', \App\Livewire\Isp\Technician\Installation\Register::class)->name('technician.installation.register');
            Route::get('/technician-portal/odp/search', \App\Livewire\Isp\Technician\Odp\Search::class)->name('technician.odp.search');
            Route::get('/technician-portal/odp/nearest', \App\Livewire\Isp\Technician\Odp\Nearest::class)->name('technician.odp.nearest');
            Route::get('/technician-portal/network/map', fn() => redirect()->route('technician.odp.nearest'))->name('technician.network.map');
            Route::get('/technician-portal/material', \App\Livewire\Isp\Technician\Material\Index::class)->name('technician.material.index');
            Route::get('/technician-portal/stock', \App\Livewire\Isp\Technician\Material\Index::class)->name('technician.stock.index');
            Route::get('/technician-portal/swap-ont', \App\Livewire\Isp\Technician\Swap\Index::class)->name('technician.swap-ont.index');
            Route::get('/technician-portal/diagnostic', \App\Livewire\Isp\Technician\Diagnostic\Index::class)->name('technician.diagnostic.index');
            Route::get('/technician-portal/dismantle', \App\Livewire\Isp\Technician\Dismantle\Index::class)->name('technician.dismantle.index');
            Route::get('/technician-portal/panduan', \App\Livewire\Isp\Technician\Guide\Index::class)->name('technician.guide.index');
        });

        // Private Secure Ticket Photos Stream Endpoint (P0-H1)
        Route::get('/technician-portal/tickets/{ticket}/photos/{filename}', [\App\Http\Controllers\Isp\Technician\TicketPhotoController::class, 'show'])->name('technician.tickets.photo');

    });

    // Direct aliases for technician portal job routes
    Route::get('/technician_portal/my_jobs', fn() => redirect()->route('technician.my-jobs.index'));
    Route::get('/technician_portal/my-jobs', fn() => redirect()->route('technician.my-jobs.index'));
    Route::get('/technician-portal/my_jobs', fn() => redirect()->route('technician.my-jobs.index'));

    // Alias redirect for underscore URL variants (/technician_portal/* -> /technician-portal/*)
    Route::get('/technician_portal/{path?}', function ($path = null) {
        $sanitized = $path ? str_replace('_', '-', ltrim($path, '/')) : 'dashboard';
        return redirect('/technician-portal/' . $sanitized);
    })->where('path', '.*');

    // ==================== SHARED FINANCIAL REPORTS (ADMIN, MANAGER, RESELLER) ====================
    Route::middleware(['role:administrator,manager,reseller,kasir'])->prefix('keuangan')->name('keuangan.')->group(function () {
        Route::get('/income-harian', \App\Livewire\Keuangan\IncomeHarian\Index::class)->name('income-harian');
        Route::get('/income-periode', \App\Livewire\Keuangan\IncomePeriode\Index::class)->name('income-periode');
    });

    // ==================== SHARED INVENTORY & CUSTODY (ADMIN, MANAGER, RESELLER, ADMIN GUDANG, TECHNICIAN) ====================
    Route::middleware(['role:administrator,manager,reseller,admin_gudang,teknisi', 'workforce.checked_in'])->prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/requisitions', \App\Livewire\Inventory\Requisition\Index::class)->name('requisitions.index');
        Route::get('/custodies', \App\Livewire\Inventory\Custody\Index::class)->name('custodies.index');
        Route::get('/panduan', \App\Livewire\Inventory\Guide\Index::class)->name('guide.index');
    });

    // ==================== PEMAKAIAN & RETUR MATERIAL (SHARED: STAF GUDANG + RESELLER + TEKNISI) ====================
    // Zona bersama agar Reseller dapat mencatat pemakaian & mengajukan retur material miliknya sendiri.
    Route::middleware(['role:administrator,manager,reseller,admin_gudang,teknisi,noc,kasir,customer_service,marketing', 'workforce.checked_in'])->prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/usage', \App\Livewire\Inventory\Usage\Index::class)->name('usage.index');
        Route::get('/returns', \App\Livewire\Inventory\Returns\Index::class)->name('returns.index');
    });

    // ==================== GENIEACS (OPTION A: AKSES PENUH UNTUK SEMUA ROLE STAF & RESELLER, KECUALI CUSTOMER) ====================
    Route::prefix('acs')->name('acs.')->middleware(['role:administrator,manager,admin_gudang,teknisi,noc,customer_service,kasir,reseller'])->group(function () use ($cs) {
        Route::get('/dashboard', \App\Livewire\ACS\Dashboard::class)->name('dashboard');
        Route::get('/devices', \App\Livewire\ACS\Device\Index::class)->name('devices.index');
        Route::get('/devices/{id}/edit', \App\Livewire\ACS\Device\Edit::class)->name('devices.edit');
        Route::get('/devices/{id}', \App\Livewire\ACS\Device\Show::class)->name('devices.show');
        Route::get('/tasks', \App\Livewire\ACS\Task\Index::class)->name('tasks.index');
        Route::get('/alarms', \App\Livewire\ACS\Alarm\Index::class)->name('alarms.index');
        Route::get('/panduan', \App\Livewire\ACS\Guide\Index::class)->name('guide.index');

        // Pengaturan Sistem, Parameter Config & Firmware ACS dibatasi untuk Administrator & Manager
        Route::middleware(['role:administrator,manager'])->group(function () {
            Route::get('/firmware', \App\Livewire\ACS\Firmware\Index::class)->name('firmware.index');
            Route::get('/firmware/create', \App\Livewire\ACS\Firmware\Create::class)->name('firmware.create');
            Route::get('/firmware/{id}/edit', \App\Livewire\ACS\Firmware\Edit::class)->name('firmware.edit');
            Route::get('/parameter-config', \App\Livewire\ACS\ParameterConfig\Index::class)->name('parameter-config.index');
            Route::get('/parameter-config/create', \App\Livewire\ACS\ParameterConfig\Form::class)->name('parameter-config.create');
            Route::get('/parameter-config/{id}/edit', \App\Livewire\ACS\ParameterConfig\Form::class)->name('parameter-config.edit');
            Route::get('/settings', \App\Livewire\ACS\Settings::class)->name('settings');
        });
    });

    // ==================== STAFF / ADMIN AREA ====================
    Route::middleware(['role:administrator,manager,admin_gudang,noc,kasir,customer_service,marketing'])->group(function () use ($cs) {

        // ==================== 1. DASHBOARD (TANPA SUBMENU SESUAI SSOT v2.0) ====================
        Route::get('/dashboard', \App\Livewire\Dashboard\Index::class)->name('dashboard');
        Route::get('/admin/panduan', \App\Livewire\Admin\Guide\Index::class)->name('admin.guide.index');

        // ==================== ISP CORE CRUD (EXISTING) ====================
        Route::prefix('isp')->name('isp.')->group(function () {
            // Voucher Templates
            Route::get('/voucher-templates', \App\Livewire\Isp\VoucherTemplate\Index::class)->name('voucher-templates.index');
            Route::get('/voucher-templates/create', \App\Livewire\Isp\VoucherTemplate\Editor::class)->name('voucher-templates.create');
            Route::get('/voucher-templates/import', \App\Livewire\Isp\VoucherTemplate\Import::class)->name('voucher-templates.import');
            Route::get('/voucher-templates/{id}/edit', \App\Livewire\Isp\VoucherTemplate\Editor::class)->name('voucher-templates.edit');
            Route::get('/voucher-templates/{id}/preview', \App\Livewire\Isp\VoucherTemplate\Preview::class)->name('voucher-templates.preview');
            Route::get('/voucher-templates/{id}/versions', \App\Livewire\Isp\VoucherTemplate\Versions::class)->name('voucher-templates.versions');

            // Service Profile = Profile PPPoE (referenced dari Profile Paket > Profile PPPoE
            Route::get('/service-profiles', \App\Livewire\Isp\ServiceProfile\Index::class)->name('service-profiles.index');
            Route::get('/service-profiles/create', \App\Livewire\Isp\ServiceProfile\Create::class)->name('service-profiles.create');
            Route::get('/service-profiles/{id}/edit', \App\Livewire\Isp\ServiceProfile\Edit::class)->name('service-profiles.edit');

            // Network Profile = Profil Jaringan & Mapping VLAN (PPPoE / Hotspot / TR-069)
            Route::get('/network-profiles', \App\Livewire\Isp\NetworkProfile\Index::class)->name('network-profiles.index');
            Route::get('/network-profiles/create', \App\Livewire\Isp\NetworkProfile\Create::class)->name('network-profiles.create');
            Route::get('/network-profiles/{id}/edit', \App\Livewire\Isp\NetworkProfile\Edit::class)->name('network-profiles.edit');


            // User Online = List Pelanggan > User Online (tabs PPPoE/Hotspot/Voucher + Kick)
            Route::get('/user-online', \App\Livewire\Isp\UserOnline\Index::class)->name('user-online.index');

            // PPPoE = List Pelanggan > User PPPoE
            Route::get('/pppoe-users', \App\Livewire\Isp\PPPoEUser\Index::class)->name('pppoe-users.index');
            Route::get('/pppoe-users/create', \App\Livewire\Isp\PPPoEUser\Create::class)->name('pppoe-users.create');
            Route::get('/pppoe-users/{id}/edit', \App\Livewire\Isp\PPPoEUser\Edit::class)->name('pppoe-users.edit');
            Route::get('/pppoe-users/{id}', \App\Livewire\Isp\PPPoEUser\Show::class)->name('pppoe-users.show');

            // Hotspot = List Pelanggan > User Hotspot
            Route::get('/hotspot-users', \App\Livewire\Isp\HotspotUser\Index::class)->name('hotspot-users.index');
            Route::get('/hotspot-users/create', \App\Livewire\Isp\HotspotUser\Create::class)->name('hotspot-users.create');
            Route::get('/hotspot-users/{id}/edit', \App\Livewire\Isp\HotspotUser\Edit::class)->name('hotspot-users.edit');
            Route::get('/hotspot-users/{id}', \App\Livewire\Isp\HotspotUser\Show::class)->name('hotspot-users.show');
            Route::get('/hotspot-cookies', \App\Livewire\Isp\HotspotCookie\Index::class)->name('hotspot-cookies.index');

            // Voucher (existing CRUD, List Pelanggan > User Voucher tabs biasa/E-Voucher
            Route::get('/vouchers', \App\Livewire\Isp\Voucher\Index::class)->name('vouchers.index');
            Route::post('/vouchers/print', [\App\Http\Controllers\ISP\VoucherPrintController::class, 'print'])->name('vouchers.print');
            Route::get('/vouchers/preview-template/{id}', [\App\Http\Controllers\ISP\VoucherPrintController::class, 'previewTemplate'])->name('vouchers.preview-template');
            Route::get('/evouchers', \App\Livewire\Isp\EVoucher\Index::class)->name('evouchers.index');
            Route::get('/voucher-requests', \App\Livewire\Isp\VoucherRequest\Index::class)->name('voucher-requests.index');

            // Router & NAS = Jaringan > Router & NAS
            Route::get('/routers', \App\Livewire\Isp\Router\Index::class)->name('routers.index');
            Route::get('/routers/create', \App\Livewire\Isp\Router\Create::class)->name('routers.create');
            Route::get('/routers/{id}/edit', \App\Livewire\Isp\Router\Edit::class)->name('routers.edit');
            Route::get('/routers/{id}', \App\Livewire\Isp\Router\Show::class)->name('routers.show');

            // Fiber Infrastructure = Jaringan > Fiber & ONU
            Route::get('/olts', \App\Livewire\Isp\Olt\Index::class)->name('olts.index');
            Route::get('/olts/create', \App\Livewire\Isp\Olt\Create::class)->name('olts.create');
            Route::get('/olts/{id}/edit', \App\Livewire\Isp\Olt\Edit::class)->name('olts.edit');
            Route::get('/olts/{id}', \App\Livewire\Isp\Olt\Show::class)->name('olts.show');

            Route::get('/onus', \App\Livewire\Isp\Onu\Index::class)->name('onus.index');
            Route::get('/onus/create', \App\Livewire\Isp\Onu\Create::class)->name('onus.create');
            Route::get('/onus/{id}/edit', \App\Livewire\Isp\Onu\Edit::class)->name('onus.edit');
            Route::get('/onus/{id}', \App\Livewire\Isp\Onu\Show::class)->name('onus.show');

            Route::get('/odps', \App\Livewire\Isp\Odp\Index::class)->name('odps.index');
            Route::get('/odps/create', \App\Livewire\Isp\Odp\Create::class)->name('odps.create');
            Route::get('/odps/{id}/edit', \App\Livewire\Isp\Odp\Edit::class)->name('odps.edit');
            Route::get('/odps/{id}', \App\Livewire\Isp\Odp\Show::class)->name('odps.show');

            Route::get('/odcs', \App\Livewire\Isp\Odc\Index::class)->name('odcs.index');
            Route::get('/odcs/create', \App\Livewire\Isp\Odc\Create::class)->name('odcs.create');
            Route::get('/odcs/{id}/edit', \App\Livewire\Isp\Odc\Edit::class)->name('odcs.edit');
            Route::get('/odcs/{id}', \App\Livewire\Isp\Odc\Show::class)->name('odcs.show');

            Route::get('/joint-closures', \App\Livewire\Isp\JointClosure\Index::class)->name('joint-closures.index');
            Route::get('/joint-closures/create', \App\Livewire\Isp\JointClosure\Create::class)->name('joint-closures.create');
            Route::get('/joint-closures/{id}/edit', \App\Livewire\Isp\JointClosure\Edit::class)->name('joint-closures.edit');
            Route::get('/joint-closures/{id}', \App\Livewire\Isp\JointClosure\Show::class)->name('joint-closures.show');

            Route::get('/pops', \App\Livewire\Isp\Pop\Index::class)->name('pops.index');
            Route::get('/pops/create', \App\Livewire\Isp\Pop\Create::class)->name('pops.create');
            Route::get('/pops/{id}/edit', \App\Livewire\Isp\Pop\Edit::class)->name('pops.edit');
            Route::get('/pops/{id}', \App\Livewire\Isp\Pop\Show::class)->name('pops.show');

            Route::get('/towers', \App\Livewire\Isp\Tower\Index::class)->name('towers.index');
            Route::get('/towers/create', \App\Livewire\Isp\Tower\Create::class)->name('towers.create');
            Route::get('/towers/{id}/edit', \App\Livewire\Isp\Tower\Edit::class)->name('towers.edit');
            Route::get('/towers/{id}', \App\Livewire\Isp\Tower\Show::class)->name('towers.show');

            Route::get('/vendors', \App\Livewire\Isp\Vendor\Index::class)->name('vendors.index');
            Route::get('/vendors/create', \App\Livewire\Isp\Vendor\Create::class)->name('vendors.create');
            Route::get('/vendors/{id}/edit', \App\Livewire\Isp\Vendor\Edit::class)->name('vendors.edit');
            Route::get('/vendors/{id}', \App\Livewire\Isp\Vendor\Show::class)->name('vendors.show');
        });

        // ==================== OLT / ODP / ODC / ONU / USER-ONLINE URL ALIASES (PREVENT 404) ====================
        Route::get('/user-online', fn() => redirect()->route('isp.user-online.index'));

        Route::get('/olt', fn() => redirect()->route('isp.olts.index'));
        Route::get('/olts', fn() => redirect()->route('isp.olts.index'));
        Route::get('/olt/create', fn() => redirect()->route('isp.olts.create'));
        Route::get('/olts/create', fn() => redirect()->route('isp.olts.create'));
        Route::get('/olt/{id}/edit', fn($id) => redirect()->route('isp.olts.edit', $id));
        Route::get('/olts/{id}/edit', fn($id) => redirect()->route('isp.olts.edit', $id));
        Route::get('/olt/{id}', fn($id) => redirect()->route('isp.olts.show', $id));
        Route::get('/olts/{id}', fn($id) => redirect()->route('isp.olts.show', $id));

        Route::get('/odp', fn() => redirect()->route('isp.odps.index'));
        Route::get('/odps', fn() => redirect()->route('isp.odps.index'));
        Route::get('/odp/create', fn() => redirect()->route('isp.odps.create'));
        Route::get('/odps/create', fn() => redirect()->route('isp.odps.create'));
        Route::get('/odp/{id}/edit', fn($id) => redirect()->route('isp.odps.edit', $id));
        Route::get('/odps/{id}/edit', fn($id) => redirect()->route('isp.odps.edit', $id));
        Route::get('/odp/{id}', fn($id) => redirect()->route('isp.odps.show', $id));
        Route::get('/odps/{id}', fn($id) => redirect()->route('isp.odps.show', $id));

        Route::get('/odc', fn() => redirect()->route('isp.odcs.index'));
        Route::get('/odcs', fn() => redirect()->route('isp.odcs.index'));
        Route::get('/odc/create', fn() => redirect()->route('isp.odcs.create'));
        Route::get('/odcs/create', fn() => redirect()->route('isp.odcs.create'));
        Route::get('/odc/{id}/edit', fn($id) => redirect()->route('isp.odcs.edit', $id));
        Route::get('/odcs/{id}/edit', fn($id) => redirect()->route('isp.odcs.edit', $id));
        Route::get('/odc/{id}', fn($id) => redirect()->route('isp.odcs.show', $id));
        Route::get('/odcs/{id}', fn($id) => redirect()->route('isp.odcs.show', $id));

        Route::get('/joint-closure', fn() => redirect()->route('isp.joint-closures.index'));
        Route::get('/joint-closures', fn() => redirect()->route('isp.joint-closures.index'));
        Route::get('/joint-closure/create', fn() => redirect()->route('isp.joint-closures.create'));
        Route::get('/joint-closures/create', fn() => redirect()->route('isp.joint-closures.create'));
        Route::get('/joint-closure/{id}/edit', fn($id) => redirect()->route('isp.joint-closures.edit', $id));
        Route::get('/joint-closures/{id}/edit', fn($id) => redirect()->route('isp.joint-closures.edit', $id));
        Route::get('/joint-closure/{id}', fn($id) => redirect()->route('isp.joint-closures.show', $id));
        Route::get('/joint-closures/{id}', fn($id) => redirect()->route('isp.joint-closures.show', $id));
        Route::get('/closure', fn() => redirect()->route('isp.joint-closures.index'));
        Route::get('/closures', fn() => redirect()->route('isp.joint-closures.index'));
        Route::get('/closure/{id}', fn($id) => redirect()->route('isp.joint-closures.show', $id));
        Route::get('/closures/{id}', fn($id) => redirect()->route('isp.joint-closures.show', $id));

        Route::get('/onu', fn() => redirect()->route('isp.onus.index'));
        Route::get('/onus', fn() => redirect()->route('isp.onus.index'));
        Route::get('/onu/create', fn() => redirect()->route('isp.onus.create'));
        Route::get('/onus/create', fn() => redirect()->route('isp.onus.create'));
        Route::get('/onu/{id}/edit', fn($id) => redirect()->route('isp.onus.edit', $id));
        Route::get('/onus/{id}/edit', fn($id) => redirect()->route('isp.onus.edit', $id));
        Route::get('/onu/{id}', fn($id) => redirect()->route('isp.onus.show', $id));
        Route::get('/onus/{id}', fn($id) => redirect()->route('isp.onus.show', $id));

        // ==================== 3. LIST PELANGGAN ====================
        Route::prefix('pelanggan')->name('pelanggan.')->group(function () use ($cs) {
            // User Voucher: tabs Aktif | Terpakai | Expired | Semua
            Route::get('/voucher', \App\Livewire\Pelanggan\Voucher\Index::class)->name('voucher');
            // Isolir: daftar user ter-isolir + aktivasi kembali
            Route::get('/isolir', \App\Livewire\Pelanggan\Isolir\Index::class)->name('isolir');
        });



        // === Billing / Semua Tagihan (create: dropdown Tipe Service PPPoE / Hotspot Member) ===
        Route::prefix('billing')->name('billing.')->middleware(['workforce.checked_in'])->group(function () {
            Route::get('/periode', \App\Livewire\Billing\PeriodeTagihan\Index::class)->name('periode.index');
            Route::get('/invoices', \App\Livewire\Billing\Invoice\Index::class)->name('invoices.index');
            Route::get('/invoices/create', \App\Livewire\Billing\Invoice\Create::class)->name('invoices.create');
            Route::get('/invoices/{id}/edit', \App\Livewire\Billing\Invoice\Edit::class)->name('invoices.edit');
            Route::get('/invoices/{id}', \App\Livewire\Billing\Invoice\Show::class)->name('invoices.show');

            Route::get('/payments', \App\Livewire\Billing\Payment\Index::class)->name('payments.index');
            Route::get('/payments/create', \App\Livewire\Billing\Payment\Create::class)->name('payments.create');
            Route::get('/payments/{id}/edit', \App\Livewire\Billing\Payment\Edit::class)->name('payments.edit');
            Route::get('/payments/{id}', \App\Livewire\Billing\Payment\Show::class)->name('payments.show');
        });

        // ==================== 5. DATA KEUANGAN ====================
        Route::prefix('keuangan')->name('keuangan.')->group(function () use ($cs) {
            // Topup Reseller: Summary | Riwayat | Approval | Bukti Transfer | Export
            Route::get('/topup-reseller', \App\Livewire\Keuangan\TopupReseller\Index::class)->name('topup-reseller');
            // Pengeluaran: Kategori | Approval | Attachment | Status
            Route::get('/pengeluaran', \App\Livewire\Keuangan\Pengeluaran\Index::class)->name('pengeluaran');
            // Laba Rugi: Income Statement | Cash Flow | Expense | Top Revenue | AR Aging
            Route::get('/laba-rugi', \App\Livewire\Keuangan\LabaRugi\Index::class)->name('laba-rugi');
            // BHP | USO: persentase dari revenue
            Route::get('/bhp-uso', \App\Livewire\Keuangan\BhpUso\Index::class)->name('bhp-uso');
            // Bagi Hasil & Konsolidasi Reseller (opsional toggleable via Setting)
            Route::get('/bagi-hasil-reseller', \App\Livewire\Keuangan\BagiHasilReseller\Index::class)->name('bagi-hasil-reseller');
            // Buku & Pencairan Komisi Sales
            Route::get('/buku-komisi-sales', \App\Livewire\Keuangan\BukuKomisiSales\Index::class)->name('buku-komisi-sales');
        });

        // ==================== 6. JARINGAN ====================
        Route::prefix('jaringan')->name('jaringan.')->group(function () use ($cs) {
            // Fiber & ONU: tabs Map | ODC | ODP | OLT | ONU | LOS Alarm
            Route::get('/fiber', \App\Livewire\Jaringan\Fiber\Index::class)->name('fiber');
            // Monitoring: Realtime | PPPoE Online | Hotspot Online | Bandwidth | CPU | Memory | Traffic
            Route::get('/monitoring', \App\Livewire\Jaringan\Monitoring\Index::class)->name('monitoring');
        });

        // ==================== 7. SUPPORT ====================
        Route::prefix('support')->name('support.')->middleware(['workforce.checked_in'])->group(function () use ($cs) {
            // Unified Field Service Operational Control Center (Phase 4.4)
            Route::get('/control-center', \App\Livewire\Support\ControlCenter\Index::class)->name('control-center');
            // Tiket Support: Kanban | Table | Timeline | Priority | Assignment
            Route::get('/ticket', \App\Livewire\Support\Ticket\Index::class)->name('ticket');
            // Instalasi: Work Order | Schedule | Technician | Map | Checklist
            Route::get('/installation', \App\Livewire\Support\Installation\Index::class)->name('installation');
            // Riwayat Pekerjaan / Work Order History
            Route::get('/work-orders/history', \App\Livewire\Support\Installation\WorkOrderHistory::class)->name('work-orders.history');
            // Maintenance: Calendar | History | Technician | Material
            Route::get('/maintenance', \App\Livewire\Support\Maintenance\Index::class)->name('maintenance');
            // Laporan Kinerja SLA Operasional
            Route::get('/sla-report', \App\Livewire\Support\Sla\Report::class)->name('sla.report');
        });

        // Direct link handler dari notifikasi WhatsApp / Telegram (e.g. /tickets/859)
        Route::get('/tickets/{id}', function ($id) {
            if (auth()->check()
                && strtoupper((string) auth()->user()->job_function) === 'TECHNICIAN'
                && !auth()->user()->hasRole(['administrator', 'superadmin'])) {
                return redirect()->route('technician.my-jobs.troubleshooting', ['search' => (string) $id]);
            }
            if (auth()->check() && auth()->user()->hasRole('reseller')) {
                return redirect('/reseller-portal/tickets?activeTab=table&search=' . urlencode((string)$id));
            }
            return redirect('/support/ticket?activeTab=table&search=' . urlencode((string)$id));
        })->name('tickets.direct');

        // ==================== 8. LAPORAN ====================
        Route::prefix('laporan')->name('laporan.')->group(function () use ($cs) {
            // Pendapatan: Chart | Comparison | Top Package
            Route::get('/pendapatan', \App\Livewire\Laporan\Pendapatan\Index::class)->name('pendapatan');
            // Pelanggan: Customer Growth | Activation | Suspension | Termination
            Route::get('/pelanggan', \App\Livewire\Laporan\Pelanggan\Index::class)->name('pelanggan');
            // Jaringan: Availability | Downtime | LOS | Router Health
            Route::get('/jaringan', \App\Livewire\Laporan\Jaringan\Index::class)->name('jaringan');
        });

        // ==================== 9. PENGATURAN SESUAI SSOT v2.0 ====================
        Route::prefix('pengaturan')->name('pengaturan.')->group(function () use ($cs) {
            // Perusahaan: Konfigurasi nama, alamat, logo perusahaan
            Route::get('/perusahaan', \App\Livewire\Pengaturan\Perusahaan\Index::class)->name('perusahaan');
            // Koneksi Perangkat: tabs Router API | Radius | GenieACS
            Route::get('/koneksi', \App\Livewire\Pengaturan\Koneksi\Index::class)->name('koneksi');
            // Telegram Bot: Bot Token, Webhook, Chat ID Notification
            Route::get('/telegram', \App\Livewire\Pengaturan\Telegram\Index::class)->name('telegram');
            // WhatsApp Gateway: API Key WhatsApp untuk Tagihan & Notifikasi Pelanggan
            Route::get('/whatsapp', \App\Livewire\Pengaturan\WhatsApp\Index::class)->name('whatsapp');
            // Payment Gateway: Midtrans, Xendit, BCA VA, dll
            Route::get('/payment-gateway', \App\Livewire\Pengaturan\PaymentGateway\Index::class)->name('payment-gateway');
            // LoginPage Hotspot: Download template & panduan integrasi
            Route::get('/loginpage', \App\Livewire\Pengaturan\LoginPage\Index::class)->name('loginpage');
        });

        // === GIS & Map APIs moved to shared group below (includes teknisi & reseller) ===

        // === Enterprise Inventory Management ===
        Route::prefix('inventory')->name('inventory.')->middleware(['workforce.checked_in'])->group(function () {
            Route::get('/dashboard', \App\Livewire\Inventory\Dashboard\Index::class)->name('dashboard');
            Route::get('/assets', \App\Livewire\Inventory\AssetList::class)->name('assets.index');
            Route::get('/items', \App\Livewire\Inventory\Item\Index::class)->name('items.index');
            Route::get('/warehouses', \App\Livewire\Inventory\Warehouse\Index::class)->name('warehouses.index');
            Route::get('/inbounds', \App\Livewire\Inventory\Inbound\Index::class)->name('inbounds.index');
            Route::get('/stock-card', \App\Livewire\Inventory\StockCard\Index::class)->name('stock-card.index');
            Route::get('/dispatches', \App\Livewire\Inventory\Dispatch\Index::class)->name('dispatches.index');
            Route::get('/dispatches/{id}/print', [\App\Http\Controllers\Inventory\DispatchPrintController::class, 'print'])->name('dispatches.print');
            Route::get('/opnames', \App\Livewire\Inventory\Opname\Index::class)->name('opnames.index');
            Route::get('/reports', \App\Livewire\Inventory\Reports\Index::class)->name('reports.index');
        });

                // === NOC ===
        Route::prefix('noc')->name('noc.')->middleware(['job_function:NOC'])->group(function () {
            Route::get('/', \App\Livewire\NOC\Overview::class)->name('overview');
            Route::get('/control-center', \App\Livewire\Support\ControlCenter\Index::class)->name('control-center');
            
            Route::middleware(['workforce.checked_in'])->group(function () {
                Route::prefix('acs')->name('acs.')->group(function () {
                    Route::get('/dashboard', \App\Livewire\ACS\Dashboard::class)->name('dashboard');
                    Route::get('/devices', \App\Livewire\ACS\Device\Index::class)->name('devices.index');
                    Route::get('/devices/{id}/edit', \App\Livewire\ACS\Device\Edit::class)->name('devices.edit');
                    Route::get('/devices/{id}', \App\Livewire\ACS\Device\Show::class)->name('devices.show');
                    Route::get('/tasks', \App\Livewire\ACS\Task\Index::class)->name('tasks.index');
                    Route::get('/alarms', \App\Livewire\ACS\Alarm\Index::class)->name('alarms.index');
                    Route::get('/panduan', \App\Livewire\ACS\Guide\Index::class)->name('guide.index');
                    Route::middleware(['role:administrator,manager'])->group(function () {
                        Route::get('/firmware', \App\Livewire\ACS\Firmware\Index::class)->name('firmware.index');
                        Route::get('/firmware/create', \App\Livewire\ACS\Firmware\Create::class)->name('firmware.create');
                        Route::get('/firmware/{id}/edit', \App\Livewire\ACS\Firmware\Edit::class)->name('firmware.edit');
                        Route::get('/parameter-config', \App\Livewire\ACS\ParameterConfig\Index::class)->name('parameter-config.index');
                        Route::get('/parameter-config/create', \App\Livewire\ACS\ParameterConfig\Form::class)->name('parameter-config.create');
                        Route::get('/parameter-config/{id}/edit', \App\Livewire\ACS\ParameterConfig\Form::class)->name('parameter-config.edit');
                        Route::get('/settings', \App\Livewire\ACS\Settings::class)->name('settings');
                    });
                });
                Route::get('/alarms', \App\Livewire\NOC\Alarms\Index::class)->name('alarms.index');
                Route::get('/alerts', fn() => redirect()->route('noc.alarms.index'))->name('alerts.index');
                Route::get('/alarms/{alarm}', \App\Livewire\NOC\Alarms\Show::class)->name('alarms.show');
                Route::get('/provisioning', \App\Livewire\NOC\Provisioning\Index::class)->name('provisioning.index');
                Route::get('/provisioning/{id}', \App\Livewire\NOC\Provisioning\Show::class)->name('provisioning.show');
                Route::get('/routers', \App\Livewire\NOC\Router\Index::class)->name('routers.index');
                Route::get('/routers/{router}', \App\Livewire\NOC\Router\Show::class)->name('routers.show');
                Route::get('/olts', \App\Livewire\NOC\Olt\Index::class)->name('olts.index');
                Route::get('/olts/{olt}', \App\Livewire\NOC\Olt\Show::class)->name('olts.show');
                Route::get('/onus', \App\Livewire\NOC\Onu\Index::class)->name('onus.index');
                Route::get('/onus/{onu}', \App\Livewire\NOC\Onu\Show::class)->name('onus.show');
                Route::get('/pppoe', \App\Livewire\NOC\Pppoe\Index::class)->name('pppoe.index');
                Route::get('/topology', \App\Livewire\NOC\Topology\Index::class)->name('topology.index');
                Route::get('/panduan', \App\Livewire\NOC\Guide\Index::class)->name('guide.index');
            });
        });

        // === Reports (BACKWARD COMPAT - TIDAK DI SIDEBAR) ===
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/trial-balance', \App\Livewire\Reports\TrialBalance::class)->name('trial-balance.index');
        });

        // === CRM (BACKWARD COMPAT - ROLE-GATED; SEBAGIAN MASIH URL LANGSUNG) ===
        // Rute di bawah tetap dipertahankan untuk kompatibilitas tautan langsung;
        // entri sidebar SSOT dikelola oleh App\Navigation\MenuRegistry.
        Route::prefix('crm')->name('crm.')->middleware(['role:administrator,manager,customer_service,marketing'])->group(function () {
            Route::get('/customers', \App\Livewire\Crm\Customer\Index::class)->name('customers.index');
            Route::get('/customers/create', \App\Livewire\Crm\Customer\Create::class)->name('customers.create');
            Route::get('/customers/wizard', \App\Livewire\Crm\Customer\Wizard::class)->name('customers.wizard');
            Route::get('/customers/{id}/edit', \App\Livewire\Crm\Customer\Edit::class)->name('customers.edit');
            Route::get('/customers/{id}', \App\Livewire\Crm\Customer\Customer360::class)->name('customers.show');
            
            Route::get('/leads', \App\Livewire\Crm\Lead\Index::class)->name('leads.index');
            Route::get('/leads/create', \App\Livewire\Crm\Lead\Create::class)->name('leads.create');
            Route::get('/leads/{id}/edit', \App\Livewire\Crm\Lead\Edit::class)->name('leads.edit');
            Route::get('/leads/{id}', \App\Livewire\Crm\Lead\Show::class)->name('leads.show');
            
            Route::get('/surveys', \App\Livewire\Crm\Survey\Index::class)->name('surveys.index');
            Route::get('/surveys/create', \App\Livewire\Crm\Survey\Create::class)->name('surveys.create');
            Route::get('/surveys/{id}/edit', \App\Livewire\Crm\Survey\Edit::class)->name('surveys.edit');
            Route::get('/surveys/{id}', \App\Livewire\Crm\Survey\Show::class)->name('surveys.show');
            
            Route::get('/quotations', \App\Livewire\Crm\Quotation\Index::class)->name('quotations.index');
            Route::get('/quotations/create', \App\Livewire\Crm\Quotation\Create::class)->name('quotations.create');
            Route::get('/quotations/{id}/edit', \App\Livewire\Crm\Quotation\Edit::class)->name('quotations.edit');
            Route::get('/quotations/{id}', \App\Livewire\Crm\Quotation\Show::class)->name('quotations.show');
            
            Route::get('/contracts', \App\Livewire\Crm\Contract\Index::class)->name('contracts.index');
            Route::get('/contracts/create', \App\Livewire\Crm\Contract\Create::class)->name('contracts.create');
            Route::get('/contracts/{id}/edit', \App\Livewire\Crm\Contract\Edit::class)->name('contracts.edit');
            Route::get('/contracts/{id}', \App\Livewire\Crm\Contract\Show::class)->name('contracts.show');
            
            Route::get('/installations', \App\Livewire\Crm\Installation\Index::class)->name('installations.index');
            Route::get('/installations/create', \App\Livewire\Crm\Installation\Create::class)->name('installations.create');
            Route::get('/installations/{id}/edit', \App\Livewire\Crm\Installation\Edit::class)->name('installations.edit');
            Route::get('/installations/{id}', \App\Livewire\Crm\Installation\Show::class)->name('installations.show');
            
            Route::get('/activations', \App\Livewire\Crm\Activation\Index::class)->name('activations.index');
            Route::get('/activations/create', \App\Livewire\Crm\Activation\Create::class)->name('activations.create');
            Route::get('/activations/{id}/edit', \App\Livewire\Crm\Activation\Edit::class)->name('activations.edit');
            Route::get('/activations/{id}', \App\Livewire\Crm\Activation\Show::class)->name('activations.show');
        });

        // === Workflow (BACKWARD COMPAT - TIDAK DI SIDEBAR) ===
        Route::prefix('workflow')->name('workflow.')->group(function () {
            Route::get('/list', \App\Livewire\Workflow\WorkflowList::class)->name('list.index');
        });

        // === Administration (Pengaturan > Pengguna Akses & Sistem) ===
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/users', \App\Livewire\Admin\User\Index::class)->name('users.index');
            Route::get('/users/create', \App\Livewire\Admin\User\Create::class)->name('users.create');
            Route::get('/users/{id}/edit', \App\Livewire\Admin\User\Edit::class)->name('users.edit');

            // Role & Hak Akses
            Route::get('/roles', \App\Livewire\Admin\Role\Index::class)->name('roles.index');
            Route::get('/roles/{id}/permissions', \App\Livewire\Admin\Role\Permissions::class)->name('roles.permissions');

            // Cabang & Wilayah Kantor
            Route::get('/branches', \App\Livewire\Admin\Branch\Index::class)->name('branches.index');

            Route::get('/audit-trail', \App\Livewire\Admin\AuditTrail\Index::class)->name('audit-trail.index');
            Route::get('/settings', \App\Livewire\Admin\Settings\Index::class)->name('settings.index');
            Route::get('/attendance', \App\Livewire\Admin\Attendance\Index::class)->name('attendance.index');
            
            Route::get('/employee', \App\Livewire\Admin\Employee\Index::class)->name('employee.index');
            Route::get('/employee/create', \App\Livewire\Admin\Employee\Create::class)->name('employee.create');
            Route::get('/employee/{id}/edit', \App\Livewire\Admin\Employee\Edit::class)->name('employee.edit');
            
            Route::get('/payroll', \App\Livewire\Admin\Payroll\Index::class)->name('payroll.index');
            Route::get('/payroll/generate', \App\Livewire\Admin\Payroll\Generate::class)->name('payroll.generate');
            Route::get('/payroll/{id}', \App\Livewire\Admin\Payroll\Show::class)->name('payroll.show');
            Route::get('/payroll/{id}/edit', \App\Livewire\Admin\Payroll\Edit::class)->name('payroll.edit');

            // Kasbon Karyawan (Employee Advance)
            Route::get('/advances', \App\Livewire\Admin\Advance\Index::class)->name('advances.index');
            Route::get('/advances/create', \App\Livewire\Admin\Advance\Form::class)->name('advances.create');
            Route::get('/advances/{id}', \App\Livewire\Admin\Advance\Show::class)->name('advances.show');
            Route::get('/advances/{id}/edit', \App\Livewire\Admin\Advance\Form::class)->name('advances.edit');
        });
    });

    // ==================== SHARED GIS & MAP (INCLUDES TEKNISI & RESELLER) ====================
    Route::middleware(['role:administrator,manager,admin_gudang,noc,kasir,customer_service,marketing,teknisi,reseller'])->group(function () use ($cs) {
        // === GIS (Peta Jaringan & Pelanggan) ===
        Route::prefix('gis')->name('gis.')->group(function () use ($cs) {
            Route::get('/', \App\Livewire\Gis\GisDashboard::class)->name('index');
            Route::get('/map', \App\Livewire\Gis\GisMap::class)->name('map');
            Route::get('/analytics', \App\Livewire\Gis\GisAnalytics::class)->name('analytics');
            Route::get('/customer-map', fn() => redirect()->route('gis.map'))->name('customer-map');
        });

        // === GIS Map APIs (for the JS frontend) ===
        Route::prefix('map')->group(function () {
            Route::get('/connections', [\App\Http\Controllers\Gis\MapApiController::class, 'getConnections'])->name('map.connections.index');
            Route::post('/connections/save', [\App\Http\Controllers\Gis\MapApiController::class, 'saveConnection'])->name('map.connections.save');
            Route::put('/location/{type}/{id}', [\App\Http\Controllers\Gis\MapApiController::class, 'updateLocation'])->name('map.location.update');
            Route::post('/node/{type}', [\App\Http\Controllers\Gis\MapApiController::class, 'storeNode'])->name('map.node.store');
            Route::put('/node/{type}/{id}', [\App\Http\Controllers\Gis\MapApiController::class, 'updateNode'])->name('map.node.update');
            Route::post('/node/{type}/{id}/photo', [\App\Http\Controllers\Gis\MapApiController::class, 'uploadPhoto'])->name('map.node.photo');
            Route::delete('/node/{type}/{id}/photo', [\App\Http\Controllers\Gis\MapApiController::class, 'deletePhoto'])->name('map.node.photo.delete');
            Route::post('/node/{type}/{id}/photo/delete', [\App\Http\Controllers\Gis\MapApiController::class, 'deletePhoto'])->name('map.node.photo.delete.post');
            Route::get('/wlan-status/{id}', [\App\Http\Controllers\Gis\MapApiController::class, 'wlanStatus'])->name('map.wlan-status');
            Route::post('/wlan-update/{id}', [\App\Http\Controllers\Gis\MapApiController::class, 'wlanUpdate'])->name('map.wlan-update');
            Route::get('/optical-budget/{id}', [\App\Http\Controllers\Gis\MapApiController::class, 'opticalBudget'])->name('map.optical-budget');
            Route::post('/ping', [\App\Http\Controllers\Gis\MapApiController::class, 'ping'])->name('map.ping');
            Route::get('/odps', function() {
                return response()->json(\App\Models\ISP\Odp::select(['id', 'name', 'code', 'latitude', 'longitude', 'port_count'])->whereNotNull('latitude')->whereNotNull('longitude')->get());
            })->name('map.odps');
        });
        Route::get('/api/network/online-paths', [\App\Http\Controllers\Gis\MapApiController::class, 'onlinePaths'])->name('api.network.online-paths');
    });

    // ==================== RESELLER PORTAL ====================
    Route::middleware(['role:reseller,administrator'])->prefix('reseller-portal')->name('reseller-portal.')->group(function () {
        Route::get('/', function () {
            return redirect()->route('reseller-portal.dashboard');
        });
        Route::get('/dashboard', \App\Livewire\ResellerPortal\Dashboard::class)->name('dashboard');
        
        // Placeholder routes for missing modules
        $comingSoon = \App\Livewire\ResellerPortal\ComingSoon::class;
        
        Route::prefix('customers')->name('customers.')->group(function() use ($comingSoon) {
            Route::get('/', \App\Livewire\ResellerPortal\Customer\Index::class)->name('index');
            Route::get('/create', \App\Livewire\ResellerPortal\Customer\Create::class)->middleware('can:customer.create')->name('create');
            Route::get('/hotspot/create', \App\Livewire\ResellerPortal\Customer\CreateHotspot::class)->middleware('can:customer.create')->name('hotspot.create');
            Route::get('/wizard', \App\Livewire\ResellerPortal\Customer\Wizard::class)->middleware('can:customer.create')->name('wizard');
            Route::get('/{id}/edit', \App\Livewire\ResellerPortal\Customer\Edit::class)->name('edit');
            Route::get('/{id}/detail', \App\Livewire\ResellerPortal\Customer\Customer360::class)->name('show');
            Route::get('/pppoe', \App\Livewire\ResellerPortal\Customer\Pppoe::class)->name('pppoe');
            Route::get('/hotspot', \App\Livewire\ResellerPortal\Customer\Hotspot::class)->name('hotspot');
            Route::get('/user-online', \App\Livewire\ResellerPortal\Customer\UserOnline::class)->name('user-online');
            Route::get('/active', \App\Livewire\ResellerPortal\Customer\Active::class)->name('active');
            Route::get('/isolated', \App\Livewire\ResellerPortal\Customer\Isolated::class)->name('isolated');
            Route::get('/installation-history', \App\Livewire\ResellerPortal\Customer\InstallationHistory::class)->name('installation-history');
        });

        Route::prefix('finance')->name('finance.')->group(function() {
            Route::get('/balance', \App\Livewire\ResellerPortal\Finance\Balance::class)->name('balance');
            Route::get('/topup', \App\Livewire\ResellerPortal\Finance\Topup::class)->name('topup');
            Route::get('/mutations', \App\Livewire\ResellerPortal\Finance\Mutations::class)->name('mutations');
            Route::get('/expenses', \App\Livewire\ResellerPortal\Finance\ExpenseIndex::class)->name('expenses');
        });

        Route::prefix('billing')->name('billing.')->group(function() {
            Route::get('/invoices', \App\Livewire\Billing\Invoice\Index::class)->name('invoices');
            Route::get('/invoices/{id}', \App\Livewire\Billing\Invoice\Show::class)->name('invoices.show');
            Route::get('/payments', \App\Livewire\Billing\Payment\Index::class)->name('payments');
            Route::get('/payments/{id}', \App\Livewire\Billing\Payment\Show::class)->name('payments.show');
        });

        Route::prefix('reports')->name('reports.')->group(function() {
            Route::get('/sales', \App\Livewire\Keuangan\IncomePeriode\Index::class)->name('sales');
            Route::get('/sales/print', [\App\Http\Controllers\Reseller\ReportPrintController::class, 'printSales'])->name('sales.print');
            Route::get('/commission/print', [\App\Http\Controllers\Reseller\ReportPrintController::class, 'printCommission'])->name('commission.print');
            Route::get('/revenue', \App\Livewire\Keuangan\IncomeHarian\Index::class)->name('revenue');
            Route::get('/bagi-hasil', \App\Livewire\Keuangan\BagiHasilReseller\Index::class)->name('bagi-hasil');
            Route::get('/commission', function() {
                return redirect()->route('reseller-portal.reports.sales');
            })->name('commission');
        });

                Route::prefix('sales')->name('sales.')->group(function() {
            Route::get('/voucher', \App\Livewire\ResellerPortal\Sales\VoucherIndex::class)->name('voucher');
            Route::post('/voucher/print', [\App\Http\Controllers\ISP\VoucherPrintController::class, 'print'])->name('voucher.print');
            Route::post('/voucher', [\App\Http\Controllers\ISP\VoucherPrintController::class, 'print']);
            Route::get('/voucher/preview-template/{id}', [\App\Http\Controllers\ISP\VoucherPrintController::class, 'previewTemplate']);
        });

        Route::get('/voucher-requests', \App\Livewire\ResellerPortal\VoucherRequest\Index::class)->name('voucher-requests.index');

        Route::prefix('network')->name('network.')->group(function() {
            Route::get('/map', \App\Livewire\ResellerPortal\Network\Map\Index::class)->name('map');
            Route::get('/olts', \App\Livewire\ResellerPortal\Network\Olt\Index::class)->name('olts.index');
            Route::get('/olts/{id}', \App\Livewire\ResellerPortal\Network\Olt\Show::class)->name('olts.show');
            Route::get('/onus', \App\Livewire\ResellerPortal\Network\Onu\Index::class)->name('onus.index');
            Route::get('/acs-devices', \App\Livewire\ResellerPortal\Network\AcsDevice\Index::class)->name('acs-devices.index');
            Route::get('/acs-devices/{id}', \App\Livewire\ResellerPortal\Network\AcsDevice\Show::class)->name('acs-devices.show');
            Route::get('/odcs', \App\Livewire\ResellerPortal\Network\Odc\Index::class)->name('odcs.index');
            Route::get('/odps', \App\Livewire\ResellerPortal\Network\Odp\Index::class)->name('odps.index');
            Route::get('/sensus', \App\Livewire\ResellerPortal\Network\SensusArea::class)->name('sensus');
            Route::get('/swap-ont', \App\Livewire\ResellerPortal\Network\SwapOnt::class)->name('swap-ont');
            Route::get('/dismantle-ont', function (\Illuminate\Http\Request $request) {
                return redirect()->route('reseller-portal.network.swap-ont', array_merge(['tab' => 'dismantle'], $request->all()));
            })->name('dismantle-ont');
        });

        // Shortcut langsung ke Ganti & Cabut ONT
        Route::get('/swap-ont', \App\Livewire\ResellerPortal\Network\SwapOnt::class)->name('swap-ont');
        Route::get('/dismantle-ont', function (\Illuminate\Http\Request $request) {
            return redirect()->route('reseller-portal.network.swap-ont', array_merge(['tab' => 'dismantle'], $request->all()));
        })->name('dismantle-ont');

        // Alias shortcut untuk ACS device detail di portal reseller
        Route::get('/acs-devices/{id}', \App\Livewire\ResellerPortal\Network\AcsDevice\Show::class)->name('acs-devices.show');

        // Layanan Support & Tiket Aduan Gangguan Reseller
        Route::prefix('tickets')->name('tickets.')->group(function() {
            Route::get('/', \App\Livewire\Support\Ticket\Index::class)->name('index');
        });
        
        Route::get('/service-profiles', $comingSoon)->name('service-profiles.index');
        Route::get('/pppoe-users', $comingSoon)->name('pppoe-users.index');
        Route::get('/hotspot-users', $comingSoon)->name('hotspot-users.index');
        Route::get('/vouchers', $comingSoon)->name('vouchers.index');
        Route::get('/invoices', $comingSoon)->name('invoices.index');
        Route::get('/payments', $comingSoon)->name('payments.index');
        Route::get('/reports', $comingSoon)->name('reports.index');
        Route::get('/panduan', \App\Livewire\ResellerPortal\Guide\Index::class)->name('guide.index');
    });

    // ==================== CUSTOMER PORTAL ====================
    Route::middleware(['role:customer'])->prefix('customer-portal')->name('customer-portal.')->group(function () {
        Route::get('/', function () {
            return redirect()->route('customer-portal.dashboard');
        });
        Route::get('/dashboard', \App\Livewire\CustomerPortal\Dashboard::class)->name('dashboard');

        Route::prefix('billing')->name('billing.')->group(function () {
            Route::get('/invoices', \App\Livewire\CustomerPortal\Billing\InvoiceList::class)->name('invoice-list');
            Route::get('/invoices/{id}', \App\Livewire\CustomerPortal\Billing\InvoiceShow::class)->name('invoice-show');
            Route::get('/invoices/{id}/print-80mm', [\App\Http\Controllers\CustomerPortal\InvoiceController::class, 'print80mm'])->name('invoice-print-80mm');
        });

        Route::prefix('support')->name('support.')->group(function () {
            Route::get('/tickets', \App\Livewire\CustomerPortal\Support\TicketList::class)->name('ticket-list');
            Route::get('/tickets/create', \App\Livewire\CustomerPortal\Support\TicketCreate::class)->name('ticket-create');
            Route::get('/contact', \App\Livewire\CustomerPortal\Support\ContactAdmin::class)->name('contact-admin');
        });

        Route::get('/info', \App\Livewire\CustomerPortal\Info::class)->name('info');
        Route::get('/services', \App\Livewire\CustomerPortal\Info::class)->name('services');
        Route::get('/payments', fn() => redirect()->route('customer-portal.billing.invoice-list'))->name('payments');
        Route::get('/wifi/ssid', \App\Livewire\CustomerPortal\ConnectionInfo::class)->name('wifi.ssid');
        Route::get('/package/current', \App\Livewire\CustomerPortal\Info::class)->name('package.current');
        Route::get('/connection-info', \App\Livewire\CustomerPortal\ConnectionInfo::class)->name('self-service.connection-info');
        Route::get('/speed-test', \App\Livewire\CustomerPortal\SelfService\SpeedTest::class)->name('self-service.speed-test');
        Route::get('/profile', \App\Livewire\CustomerPortal\Profile\Profile::class)->name('profile');
        Route::get('/panduan', \App\Livewire\CustomerPortal\Guide\Index::class)->name('guide.index');

        // Tambahan di self-service
        Route::prefix('self-service')->name('self-service.')->group(function () {
            Route::get('/change-plan', \App\Livewire\CustomerPortal\SelfService\ChangePlan::class)->name('change-plan');
            Route::get('/active-sessions', \App\Livewire\CustomerPortal\SelfService\ActiveSessions::class)->name('active-sessions');
            Route::get('/connected-devices', \App\Livewire\CustomerPortal\SelfService\ConnectedDevices::class)->name('connected-devices');
            Route::get('/speedtest', \App\Livewire\CustomerPortal\SelfService\SpeedTest::class)->name('speedtest');
        });
        
        Route::prefix('self-service')->name('self-service.')->group(function () {
            Route::get('/change-onu-wifi-password', \App\Livewire\CustomerPortal\SelfService\ChangeOnuWifiPassword::class)
                ->name('change-onu-wifi-password');
            Route::get('/change-hotspot-credentials', \App\Livewire\CustomerPortal\SelfService\ChangeHotspotCredentials::class)
                ->name('change-hotspot-credentials');
        });
    });

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

Route::post('/pengaturan/perusahaan/upload-logo', function (\Illuminate\Http\Request $request) {
    $request->validate(['logo' => 'required|image|max:2048']);
    if ($request->hasFile('logo')) {
        $type = $request->query('type', 'logo');
        $key = 'logo_url';
        $prefix = 'company/logo';
        if ($type === 'partner') { $key = 'partner_logo_url'; $prefix = 'company/partner'; }
        if ($type === 'stamp') { $key = 'stamp_url'; $prefix = 'company/stamp'; }
        
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        $targetDir = $disk->path($prefix);

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }

        try {
            $path = $request->file('logo')->storePublicly($prefix, 'public');
        } catch (\Throwable $e) {
            // Fallback manual copy jika Flysystem gagal auto-create folder
            $file = $request->file('logo');
            $filename = \Illuminate\Support\Str::random(40) . '.' . ($file->getClientOriginalExtension() ?: 'png');
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            $targetPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
            if (@copy($file->getRealPath(), $targetPath) || @move_uploaded_file($file->getPathname(), $targetPath)) {
                @chmod($targetPath, 0664);
                $path = $prefix . '/' . $filename;
            } else {
                \Illuminate\Support\Facades\Log::error('[UploadLogo] Gagal membuat direktori logo: ' . $e->getMessage());
                return back()->with('error', 'Gagal menyimpan gambar di server. Izin tulis folder storage ditolak. Jalankan perintah izin storage di server.');
            }
        }

        $url = \Illuminate\Support\Facades\Storage::disk('public')->url($path);
        if (preg_match('#^https?://(?:127\.0\.0\.1|localhost)(?::\d+)?(/.*)$#i', $url, $m)) {
            $url = $m[1];
        }
        app(\App\Services\Pengaturan\CompanySettingsService::class)->save([$key => $url]);
    }
    return back()->with('success', 'Gambar berhasil diperbarui!');
})->middleware(['auth', 'role:administrator,manager'])->name('pengaturan.perusahaan.upload-logo');

// Fallback direct storage file serving (in case symlink /public/storage is missing or multi-directory on VPS)
Route::get('/storage/{path}', function ($path) {
    $cleanPath = ltrim($path, '/');
    $filename = basename($cleanPath);
    $subDir = dirname($cleanPath);
    if ($subDir === '.') $subDir = '';

    $bases = [
        storage_path('app/public'),
        storage_path('app/private/public'),
        storage_path('app/private'),
        storage_path('app'),
        public_path('storage'),
        public_path(),
        '/var/www/mstore/storage/app/public',
        '/var/www/mstore/storage/app/private/public',
        '/var/www/mstore/storage/app/private',
        '/var/www/mstore/storage/app',
        '/var/www/mstore/public/storage',
        '/var/www/winets/storage/app/public',
        '/var/www/winets/storage/app/private/public',
        '/var/www/winets/storage/app/private',
        '/var/www/winets/storage/app',
        '/var/www/winets/public/storage',
        '/var/www/shared_storage',
        '/var/www/shared_storage/public',
        dirname(base_path()) . '/mstore/storage/app/public',
        dirname(base_path()) . '/winets/storage/app/public',
    ];

    $filePath = null;

    // 1. Direct candidate paths with path variations
    $subVariations = array_filter([
        $cleanPath,
        'public/' . $cleanPath,
        preg_replace('#^evidence/#', '', $cleanPath),
        preg_replace('#^tickets/#', '', $cleanPath),
        preg_replace('#^evidence/#', 'tickets/', $cleanPath),
        preg_replace('#^tickets/#', 'evidence/', $cleanPath),
    ]);

    foreach ($bases as $b) {
        foreach ($subVariations as $sv) {
            $cand = $b . '/' . ltrim($sv, '/');
            if (@file_exists($cand) && @is_file($cand)) {
                $filePath = $cand;
                break 2;
            }
        }
    }

    // 2. Fuzzy search by filename in candidate folders (up to 4 directory levels)
    if (!$filePath && strlen($filename) >= 5) {
        foreach ($bases as $b) {
            if (!@is_dir($b)) continue;
            if ($subDir !== '') {
                $matches = @glob($b . '/' . $subDir . '/' . pathinfo($filename, PATHINFO_FILENAME) . '.*');
                if (!empty($matches)) {
                    $filePath = $matches[0];
                    break;
                }
                $matches = @glob($b . '/public/' . $subDir . '/' . pathinfo($filename, PATHINFO_FILENAME) . '.*');
                if (!empty($matches)) {
                    $filePath = $matches[0];
                    break;
                }
            }
            $c = @glob($b . '/*/' . $filename);
            if (empty($c)) $c = @glob($b . '/*/*/' . $filename);
            if (empty($c)) $c = @glob($b . '/*/*/*/' . $filename);
            if (empty($c)) $c = @glob($b . '/*/*/*/*/' . $filename);
            if (!empty($c)) {
                $filePath = $c[0];
                break;
            }
        }
    }

    // 3. If file physically exists, serve it and copy to public storage so Nginx can serve directly
    if ($filePath && @is_file($filePath)) {
        $publicTarget = storage_path('app/public/' . $cleanPath);
        if (!@file_exists($publicTarget)) {
            @mkdir(dirname($publicTarget), 0775, true);
            @copy($filePath, $publicTarget);
        }
        $mime = @mime_content_type($filePath) ?: 'image/jpeg';
        return response()->file($filePath, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    // 4. Special recovery for network photos from DB Base64
    if (str_contains($cleanPath, 'network_photos/')) {
        $fn = basename($cleanPath);
        $models = [
            \App\Models\ISP\Odc::withoutGlobalScopes()->where('photos', 'like', "%{$fn}%")->first(),
            \App\Models\ISP\Odp::withoutGlobalScopes()->where('photos', 'like', "%{$fn}%")->first(),
            \App\Models\ISP\Olt::withoutGlobalScopes()->where('photos', 'like', "%{$fn}%")->first(),
            class_exists(\App\Models\ISP\JointClosure::class) ? \App\Models\ISP\JointClosure::withoutGlobalScopes()->where('photos', 'like', "%{$fn}%")->first() : null,
        ];
        foreach ($models as $m) {
            if ($m && is_array($m->photos)) {
                foreach ($m->photos as $p) {
                    $pStr = is_array($p) ? ($p['url'] ?? $p['path'] ?? (is_string(reset($p)) ? reset($p) : '')) : (is_string($p) ? $p : '');
                    if (empty($pStr)) continue;
                    if (str_starts_with($pStr, 'data:image')) {
                        [$header, $data] = explode(',', $pStr, 2);
                        preg_match('#data:(image/\w+);base64#', $header, $matches);
                        $mime = $matches[1] ?? 'image/jpeg';
                        return response(base64_decode($data))->header('Content-Type', $mime)->header('Cache-Control', 'public, max-age=86400');
                    }
                }
            }
        }
    }

    // 5. Clean SVG Placeholder for ANY missing image so <img> tags never render broken boxes
    $ext = strtolower(pathinfo($cleanPath, PATHINFO_EXTENSION));
    $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg']);
    if ($isImage) {
        $badgeText = str_contains($cleanPath, 'evidence') || str_contains($cleanPath, 'tickets') ? 'Foto Bukti Lapangan' : 'Dokumentasi Perangkat';
        $fnSafe = htmlspecialchars(substr($filename, 0, 32));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="250" viewBox="0 0 400 250">
            <rect width="100%" height="100%" fill="#0f172a" rx="12"/>
            <circle cx="200" cy="95" r="34" fill="#1e293b" stroke="#334155" stroke-width="2"/>
            <path d="M185 103 L215 103 M190 87 L200 77 L210 77 L220 87 L225 87 C228 87 230 89 230 92 L230 108 C230 111 228 113 225 113 L175 113 C172 113 170 111 170 108 L170 92 C170 89 172 87 175 87 Z" fill="none" stroke="#64748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="200" cy="99" r="6" fill="none" stroke="#64748b" stroke-width="2"/>
            <text x="200" y="155" fill="#94a3b8" font-family="system-ui, sans-serif" font-size="13" font-weight="bold" text-anchor="middle">' . $badgeText . '</text>
            <text x="200" y="175" fill="#64748b" font-family="system-ui, sans-serif" font-size="11" text-anchor="middle">Menunggu Sinkronisasi / ' . $fnSafe . '</text>
        </svg>';
        return response($svg, 200)->header('Content-Type', 'image/svg+xml')->header('Cache-Control', 'no-cache');
    }

    \Illuminate\Support\Facades\Log::warning("[StorageFallback] File not found: {$cleanPath}");
    abort(404);
})->where('path', '.*')->name('storage.fallback');

Route::get('/storage-check', function () {
    $info = [
        'time' => date('Y-m-d H:i:s'),
        'base_path' => base_path(),
        'storage_path' => storage_path(),
        'public_path' => public_path(),
        'storage_app_public' => storage_path('app/public'),
        'storage_app_public_is_dir' => is_dir(storage_path('app/public')),
        'storage_app_public_is_writable' => is_writable(storage_path('app/public')),
        'public_storage_is_link' => is_link(public_path('storage')),
        'public_storage_is_dir' => is_dir(public_path('storage')),
        'public_storage_target' => is_link(public_path('storage')) ? readlink(public_path('storage')) : (is_dir(public_path('storage')) ? 'DIRECTORY (NOT SYMLINK)' : 'MISSING'),
        'network_photos_dir_exists' => is_dir(storage_path('app/public/network_photos')),
        'network_photos_dir_writable' => is_writable(storage_path('app/public/network_photos')),
    ];

    // Check ODC & ODP in DB
    $odc = \App\Models\ISP\Odc::find(1);
    $odp = \App\Models\ISP\Odp::first();
    $info['odc_1_photos'] = $odc ? $odc->photos : null;
    $info['odp_first_photos'] = $odp ? $odp->photos : null;

    // Scan all photos on disk
    $scannedFiles = [];
    $candidateDirs = [
        storage_path('app/public'),
        storage_path('app'),
        public_path('storage'),
        '/var/www/shared_storage',
        '/var/www/mstore/storage/app/public',
        '/var/www/winets/storage/app/public',
    ];
    foreach ($candidateDirs as $cd) {
        if (@is_dir($cd)) {
            try {
                $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cd, RecursiveDirectoryIterator::SKIP_DOTS));
                foreach ($iter as $f) {
                    if ($f->isFile()) {
                        $scannedFiles[] = [
                            'path' => $f->getPathname(),
                            'size' => $f->getSize(),
                            'modified' => date('Y-m-d H:i:s', $f->getMTime()),
                        ];
                        if (count($scannedFiles) >= 80) break 2;
                    }
                }
            } catch (\Throwable $e) {}
        }
    }
    $info['scanned_files_sample'] = $scannedFiles;

    return response()->json($info, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
});

// Guaranteed node photo direct endpoint (never 404s, handles base64, physical files, and SVG fallback)
Route::get('/node-photo/{type}/{id}', function ($type, $id) {
    $model = match ($type) {
        'olt' => \App\Models\ISP\Olt::withoutGlobalScopes()->find($id),
        'odc' => \App\Models\ISP\Odc::withoutGlobalScopes()->find($id),
        'odp' => \App\Models\ISP\Odp::withoutGlobalScopes()->find($id),
        'closure' => class_exists(\App\Models\ISP\JointClosure::class) ? \App\Models\ISP\JointClosure::withoutGlobalScopes()->find($id) : null,
        'htb' => class_exists(\App\Models\ISP\DistributionBox::class) ? \App\Models\ISP\DistributionBox::withoutGlobalScopes()->find($id) : null,
        default => null,
    };

    if ($model && !empty($model->photos) && is_array($model->photos)) {
        foreach ($model->photos as $p) {
            $pStr = is_array($p) ? ($p['url'] ?? $p['path'] ?? (is_string(reset($p)) ? reset($p) : '')) : (is_string($p) ? $p : '');
            if (empty($pStr)) continue;
            if (str_contains($pStr, 'data:image')) {
                $dataUri = strstr($pStr, 'data:image');
                [$header, $data] = explode(',', $dataUri, 2);
                preg_match('#data:(image/\w+);base64#', $header, $m);
                $mime = $m[1] ?? 'image/jpeg';
                return response(base64_decode($data))->header('Content-Type', $mime)->header('Cache-Control', 'public, max-age=86400');
            }
            $cleanPath = ltrim(preg_replace('/^https?:\/\/[^\/]+(\/storage\/.*)$/', '$1', $pStr), '/');
            $cleanPath = preg_replace('/^storage\//', '', $cleanPath);
            $basename = basename($cleanPath);

            $candidates = [
                storage_path('app/public/' . $cleanPath),
                storage_path('app/' . $cleanPath),
                public_path('storage/' . $cleanPath),
                public_path($cleanPath),
                '/var/www/shared_storage/' . $cleanPath,
                '/var/www/mstore/storage/app/public/' . $cleanPath,
                '/var/www/mstore/storage/app/' . $cleanPath,
                '/var/www/winets/storage/app/public/' . $cleanPath,
                '/var/www/winets/storage/app/' . $cleanPath,
                '/var/www/mstore/public/storage/' . $cleanPath,
                '/var/www/winets/public/storage/' . $cleanPath,
                storage_path('app/public/network_photos/odcs/' . $basename),
                storage_path('app/public/network_photos/odp/' . $basename),
                '/var/www/mstore/storage/app/public/network_photos/odcs/' . $basename,
                '/var/www/mstore/storage/app/public/network_photos/odp/' . $basename,
                '/var/www/winets/storage/app/public/network_photos/odcs/' . $basename,
                '/var/www/winets/storage/app/public/network_photos/odp/' . $basename,
            ];
            foreach ($candidates as $cand) {
                if (@file_exists($cand) && @is_file($cand)) {
                    $mime = @mime_content_type($cand) ?: 'image/jpeg';
                    return response()->file($cand, [
                        'Content-Type' => $mime,
                        'Cache-Control' => 'public, max-age=86400',
                    ]);
                }
            }
        }
    }

    // Return clean SVG badge placeholder if photo physical file is missing
    $title = strtoupper($type) . ' #' . $id;
    $name = $model ? ($model->name ?? $model->code ?? $title) : $title;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="250" viewBox="0 0 400 250">
        <defs>
            <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#0f172a"/>
                <stop offset="100%" stop-color="#1e293b"/>
            </linearGradient>
        </defs>
        <rect width="400" height="250" fill="url(#g)" rx="12"/>
        <circle cx="200" cy="95" r="40" fill="#334155"/>
        <path d="M185 85 L215 85 L215 110 L185 110 Z" fill="#38bdf8"/>
        <circle cx="200" cy="98" r="7" fill="#0f172a"/>
        <text x="200" y="160" font-family="system-ui, -apple-system, sans-serif" font-size="15" font-weight="bold" fill="#f8fafc" text-anchor="middle">Dokumentasi ' . htmlspecialchars($name) . '</text>
        <text x="200" y="185" font-family="system-ui, -apple-system, sans-serif" font-size="12" fill="#94a3b8" text-anchor="middle">Foto fisik tiang jaringan</text>
    </svg>';
    return response($svg, 200, [
        'Content-Type' => 'image/svg+xml',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('node.photo');

// Diagnostics Endpoint for Node Photos
Route::get('/node-photo-diag/{type}/{id}', function ($type, $id) {
    $model = match ($type) {
        'olt' => \App\Models\ISP\Olt::withoutGlobalScopes()->find($id),
        'odc' => \App\Models\ISP\Odc::withoutGlobalScopes()->find($id),
        'odp' => \App\Models\ISP\Odp::withoutGlobalScopes()->find($id),
        'closure' => class_exists(\App\Models\ISP\JointClosure::class) ? \App\Models\ISP\JointClosure::withoutGlobalScopes()->find($id) : null,
        default => null,
    };
    if (!$model) return response()->json(['error' => 'Node not found'], 404);

    return response()->json([
        'type' => $type,
        'id' => $id,
        'name' => $model->name ?? $model->code,
        'photos_raw' => $model->photos,
        'photos_count' => is_array($model->photos) ? count($model->photos) : 0,
        'has_data_uri' => is_array($model->photos) && count($model->photos) > 0 && str_contains($model->photos[0] ?? '', 'data:image'),
        'stream_url' => url("/node-photo/{$type}/{$id}"),
    ]);
});




