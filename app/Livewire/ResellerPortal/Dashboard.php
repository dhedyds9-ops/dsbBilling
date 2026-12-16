<?php

namespace App\Livewire\ResellerPortal;

use App\Livewire\AdminComponent;
use App\Models\Payment\Payment;
use App\Models\Billing\Invoice;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\Voucher;
use App\Models\ISP\RadiusAccounting;
use App\Models\CRM\Customer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Dashboard extends AdminComponent
{
    public array $mixData = [];
    public array $voucherPaymentIds = [];
    public $recentIncomes;
    public $recentInvoices;
    public string $activeTab = 'ringkasan';
    
    // Activity Log
    public $activities = [];

    public function mount()
    {
        parent::mount();
        $this->activeModule = 'reseller-portal';
        $this->activePage = 'dashboard';
        
        $this->breadcrumbs = [
            ['label' => 'Reseller Portal', 'url' => '#'],
            ['label' => 'Dashboard', 'url' => route('reseller-portal.dashboard')],
        ];
        
        $this->loadDashboardData();
        $this->loadActivities();
    }
    
    public function setTab($tab)
    {
        $this->activeTab = $tab;
    }
    
    public function loadActivities()
    {
        $user = Auth::user();
        $ownerId = $user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null);

        $customerFilter = function ($q) use ($ownerId) {
            if ($ownerId) {
                $q->where(function ($sub) use ($ownerId) {
                    $sub->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
                });
            }
        };

        // Load recent payments for reseller's customers
        $paymentQuery = Payment::withoutGlobalScopes()
            ->with([
                'customer' => fn ($q) => $q->withoutGlobalScopes()->with([
                    'customerServices' => fn ($cs) => $cs->withoutGlobalScopes()->with([
                        'serviceProfile' => fn ($sp) => $sp->withoutGlobalScopes(),
                        'pppoeUser' => fn ($pu) => $pu->withoutGlobalScopes(),
                        'hotspotUser' => fn ($hu) => $hu->withoutGlobalScopes(),
                    ]),
                ]),
                'invoices',
            ])
            ->whereIn('status', ['paid', 'success', 'approved'])
            ->where('gateway', '!=', 'reseller_topup');

        if ($ownerId) {
            $paymentQuery->where(function ($q) use ($ownerId, $customerFilter) {
                $q->where('reseller_id', $ownerId)->orWhereHas('customer', $customerFilter);
            });
        }

        $payments = $paymentQuery->latest('paid_at')
            ->latest('created_at')
            ->take(20)
            ->get();
            
        $logs = [];
        foreach ($payments as $payment) {
            $customer = $payment->customer;
            if ($customer) {
                $type = $this->resolveCustomerServiceLabel($customer, 'INTERNET');
                $timeAgo = $payment->paid_at ? $payment->paid_at->diffForHumans() : Carbon::parse($payment->created_at)->diffForHumans();
                $id = $customer->display_id ?: ($customer->code ?? ('CUST-' . $customer->id));
                $name = $customer->name;
                $amountFormatted = number_format($payment->amount ?? 0, 0, ',', '.');
                
                $logs[] = [
                    'time' => $timeAgo,
                    'message' => 'Pelanggan ' . e($type) . ': <strong>' . e($id) . '</strong> (' . e($name) . ') pembayaran sebesar Rp ' . e($amountFormatted) . ' tercatat berhasil',
                ];
            }
        }
        
        $this->activities = $logs;
    }

    private function resolveCustomerServiceLabel(?Customer $customer, string $fallback = 'INTERNET'): string
    {
        if (!$customer) {
            return $fallback;
        }

        $service = $customer->customerServices->first();
        if ($service) {
            $profileType = strtoupper((string) ($service->serviceProfile?->service_type ?? ''));
            if ($profileType !== '') {
                return $profileType;
            }
            if ($service->pppoeUser) {
                return 'PPPOE';
            }
            if ($service->hotspotUser) {
                return 'HOTSPOT';
            }
        }

        return $fallback;
    }

    public function loadDashboardData()
    {
        $user = Auth::user();
        $ownerId = $user->getEffectiveResellerId() ?? ($user->hasRole('reseller') ? $user->id : null);

        // Subquery to filter customers owned by this reseller
        $customerFilter = function ($q) use ($ownerId) {
            if ($ownerId) {
                $q->where(function ($sub) use ($ownerId) {
                    $sub->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
                });
            }
        };

        // Metrik agregat kartu di-cache singkat (60s) untuk mengurangi beban query dashboard reseller.
        $this->mixData = Cache::remember(
            'reseller_dashboard_metrics_' . ($ownerId ?? 'all'),
            60,
            fn () => $this->computeDashboardMetrics($ownerId)
        );

        // Tabel Pendapatan Terbaru (tidak di-cache agar transaksi tetap mutakhir)
        $recentIncomesQuery = Payment::withoutGlobalScopes()
            ->with([
                'customer' => fn($q) => $q->withoutGlobalScopes()->with([
                    'customerServices' => fn($cs) => $cs->withoutGlobalScopes()->with([
                        'serviceProfile' => fn($sp) => $sp->withoutGlobalScopes(),
                        'pppoeUser' => fn($pu) => $pu->withoutGlobalScopes(),
                        'hotspotUser' => fn($hu) => $hu->withoutGlobalScopes(),
                    ]),
                ]),
                'invoices',
            ])
            ->whereIn('status', ['paid', 'success', 'approved'])
            ->where('gateway', '!=', 'reseller_topup');
        if ($ownerId) {
            $recentIncomesQuery->where(function ($q) use ($ownerId, $customerFilter) {
                $q->where('reseller_id', $ownerId)->orWhereHas('customer', $customerFilter);
            });
        }
        $this->recentIncomes = $recentIncomesQuery->latest('paid_at')->latest('created_at')->take(10)->get();

        // Penanda baris voucher HANYA untuk payment yang sedang tampil (array kecil,
        // tidak lagi memuat seluruh ID payment voucher ke payload Livewire).
        $recentIncomeIds = $this->recentIncomes->pluck('id')->all();
        $this->voucherPaymentIds = empty($recentIncomeIds) ? [] : DB::table('invoice_payment')
            ->join('voucher_orders', 'voucher_orders.invoice_id', '=', 'invoice_payment.invoice_id')
            ->whereIn('invoice_payment.payment_id', $recentIncomeIds)
            ->pluck('invoice_payment.payment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $recentInvoicesQuery = Invoice::with('customer')->where('status', 'unpaid');
        if ($ownerId) {
            $recentInvoicesQuery->where(function ($q) use ($ownerId, $customerFilter) {
                $q->where('reseller_id', $ownerId)->orWhereHas('customer', $customerFilter);
            });
        }
        $this->recentInvoices = $recentInvoicesQuery->latest()->take(10)->get();
    }

    /**
     * Hitung seluruh metrik kartu dashboard reseller (SSOT tunggal).
     */
    private function computeDashboardMetrics(?int $ownerId): array
    {
        $customerFilter = function ($q) use ($ownerId) {
            if ($ownerId) {
                $q->where(function ($sub) use ($ownerId) {
                    $sub->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
                });
            }
        };

        // Basis pembayaran (dipakai untuk pendapatan pelanggan maupun voucher online)
        $paymentQuery = Payment::withoutGlobalScopes()
            ->whereIn('status', ['paid', 'success', 'approved'])
            ->where('gateway', '!=', 'reseller_topup');
        if ($ownerId) {
            $paymentQuery->where(function ($q) use ($ownerId, $customerFilter) {
                $q->where('reseller_id', $ownerId)->orWhereHas('customer', $customerFilter);
            });
        }

        // Sub-query penanda "payment berasal dari order voucher online".
        // Dipakai via EXISTS/NOT EXISTS agar tidak memuat array ID besar ke whereIn/whereNotIn.
        $voucherPaymentExists = function ($q) {
            $q->selectRaw('1')
              ->from('invoice_payment')
              ->join('voucher_orders', 'voucher_orders.invoice_id', '=', 'invoice_payment.invoice_id')
              ->whereColumn('invoice_payment.payment_id', 'payments.id');
        };

        // 1. Pendapatan Pelanggan (tagihan bulanan PPPoE / Hotspot member)
        $incomePelangganHariIni = (clone $paymentQuery)->whereNotExists($voucherPaymentExists)
            ->where(function ($q) {
                $q->whereDate('paid_at', today())->orWhere(function ($sq) {
                    $sq->whereNull('paid_at')->whereDate('created_at', today());
                });
            })->sum('amount');

        $incomePelangganBulanIni = (clone $paymentQuery)->whereNotExists($voucherPaymentExists)
            ->where(function ($q) {
                $q->where(function ($sq) {
                    $sq->whereMonth('paid_at', now()->month)->whereYear('paid_at', now()->year);
                })->orWhere(function ($sq) {
                    $sq->whereNull('paid_at')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
                });
            })->sum('amount');

        // 2. Pendapatan Voucher Online (checkout)
        $incomeOnlineVoucherHariIni = (clone $paymentQuery)->whereExists($voucherPaymentExists)
            ->where(function ($q) {
                $q->whereDate('paid_at', today())->orWhere(function ($sq) {
                    $sq->whereNull('paid_at')->whereDate('created_at', today());
                });
            })->sum('amount');

        $incomeOnlineVoucherBulanIni = (clone $paymentQuery)->whereExists($voucherPaymentExists)
            ->where(function ($q) {
                $q->where(function ($sq) {
                    $sq->whereMonth('paid_at', now()->month)->whereYear('paid_at', now()->year);
                })->orWhere(function ($sq) {
                    $sq->whereNull('paid_at')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
                });
            })->sum('amount');

        // 3. Pendapatan Voucher Fisik (aktif/terjual)
        $incomeOfflineVoucherHariIni = 0;
        $incomeOfflineVoucherBulanIni = 0;
        try {
            $activeVoucherQuery = Voucher::withoutGlobalScopes()
                ->leftJoin('service_profiles', 'vouchers.service_profile_id', '=', 'service_profiles.id')
                ->where(function($q) {
                    $q->whereIn('vouchers.status', ['used', 'active'])
                      ->orWhereNotNull('vouchers.activated_at');
                });
            if ($ownerId) {
                $activeVoucherQuery->where(function($q) use ($ownerId) {
                    $q->where('vouchers.reseller_id', $ownerId)
                      ->orWhere('vouchers.created_by', $ownerId);
                });
            }

            $voucherPriceExpr = "COALESCE(NULLIF(vouchers.fee_seller, 0), NULLIF(service_profiles.reseller_price, 0), service_profiles.base_price, 0)";

            $incomeOfflineVoucherHariIni = (clone $activeVoucherQuery)->where(function($q) {
                $q->whereDate('vouchers.activated_at', today())
                  ->orWhere(function($sq) {
                      $sq->whereNull('vouchers.activated_at')->whereDate('vouchers.created_at', today());
                  });
            })->selectRaw("SUM({$voucherPriceExpr}) as total")->value('total') ?? 0;

            $incomeOfflineVoucherBulanIni = (clone $activeVoucherQuery)->where(function($q) {
                $q->where(function($sq) {
                    $sq->whereMonth('vouchers.activated_at', now()->month)->whereYear('vouchers.activated_at', now()->year);
                })->orWhere(function($sq) {
                    $sq->whereNull('vouchers.activated_at')->whereMonth('vouchers.created_at', now()->month)->whereYear('vouchers.created_at', now()->year);
                });
            })->selectRaw("SUM({$voucherPriceExpr}) as total")->value('total') ?? 0;
        } catch (\Exception $e) {
            $incomeOfflineVoucherHariIni = 0;
            $incomeOfflineVoucherBulanIni = 0;
        }

        $incomeVoucherHariIni = $incomeOnlineVoucherHariIni + $incomeOfflineVoucherHariIni;
        $incomeVoucherBulanIni = $incomeOnlineVoucherBulanIni + $incomeOfflineVoucherBulanIni;
        $incomeHariIni = $incomePelangganHariIni + $incomeVoucherHariIni;
        $incomeBulanIni = $incomePelangganBulanIni + $incomeVoucherBulanIni;

        // Tagihan Tertunggak
        $invoiceQuery = Invoice::query()->where('status', 'unpaid');
        if ($ownerId) {
            $invoiceQuery->where(function ($q) use ($ownerId, $customerFilter) {
                $q->where('reseller_id', $ownerId)->orWhereHas('customer', $customerFilter);
            });
        }
        $invoiceDataTagihan = (clone $invoiceQuery)->count();
        $jatuhTempo = (clone $invoiceQuery)->whereDate('due_date', '<', today())->count();

        // Count Hotspot and PPPoE users correctly tied to this reseller
        try {
            if ($ownerId) {
                $hotspotUserCount = HotspotUser::withoutGlobalScopes()->where(function ($q) use ($ownerId) {
                    $q->where('hotspot_users.reseller_id', $ownerId)
                      ->orWhere('hotspot_users.created_by', $ownerId)
                      ->orWhereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where(function($sq) use ($ownerId) {
                          $sq->where('customers.reseller_id', $ownerId)->orWhere('customers.created_by', $ownerId);
                      }));
                })->count();

                $pppoeUserCount = PPPoEUser::withoutGlobalScopes()->where(function ($q) use ($ownerId) {
                    $q->where('pppoe_users.reseller_id', $ownerId)
                      ->orWhere('pppoe_users.created_by', $ownerId)
                      ->orWhereHas('customer', fn($cq) => $cq->withoutGlobalScopes()->where(function($sq) use ($ownerId) {
                          $sq->where('customers.reseller_id', $ownerId)->orWhere('customers.created_by', $ownerId);
                      }));
                })->count();
                
                $pppOnline = PppActiveSession::whereExists(function ($sub) use ($ownerId) {
                    $sub->selectRaw(1)->from('pppoe_users')
                        ->leftJoin('customer_services', 'pppoe_users.customer_service_id', '=', 'customer_services.id')
                        ->leftJoin('customers', 'customer_services.customer_id', '=', 'customers.id')
                        ->where(function($uq) {
                            $uq->whereRaw('LOWER(pppoe_users.username) = LOWER(ppp_active_sessions.name)')
                               ->orWhereRaw('LOWER(ppp_active_sessions.name) LIKE LOWER(pppoe_users.username) || \'@%\'')
                               ->orWhereRaw('LOWER(pppoe_users.username) LIKE LOWER(ppp_active_sessions.name) || \'@%\'');
                        })
                        ->whereNull('pppoe_users.deleted_at')
                        ->where(function($fq) use ($ownerId) {
                            $fq->where('pppoe_users.reseller_id', $ownerId)
                               ->orWhere('customers.reseller_id', $ownerId)
                               ->orWhere('customers.created_by', $ownerId)
                               ->orWhere('customer_services.reseller_id', $ownerId);
                        });
                })->count();

                if ($pppOnline === 0) {
                    $pppOnline = RadiusAccounting::whereNull('acct_stop_time')
                        ->whereExists(function($sub) use ($ownerId) {
                            $sub->selectRaw(1)->from('pppoe_users')
                                ->leftJoin('customer_services', 'pppoe_users.customer_service_id', '=', 'customer_services.id')
                                ->leftJoin('customers', 'customer_services.customer_id', '=', 'customers.id')
                                ->where(function($uq) {
                                    $uq->whereRaw('LOWER(pppoe_users.username) = LOWER(radius_accounting.username)')
                                       ->orWhereRaw('LOWER(radius_accounting.username) LIKE LOWER(pppoe_users.username) || \'@%\'')
                                       ->orWhereRaw('LOWER(pppoe_users.username) LIKE LOWER(radius_accounting.username) || \'@%\'');
                                })
                                ->whereNull('pppoe_users.deleted_at')
                                ->where(function($fq) use ($ownerId) {
                                    $fq->where('pppoe_users.reseller_id', $ownerId)
                                       ->orWhere('customers.reseller_id', $ownerId)
                                       ->orWhere('customers.created_by', $ownerId)
                                       ->orWhere('customer_services.reseller_id', $ownerId);
                                });
                        })->count();
                }

                $hotspotOnline = HotspotActiveSession::whereExists(function ($sub) use ($ownerId) {
                    $sub->selectRaw(1)->from('hotspot_users')
                        ->leftJoin('customer_services', 'hotspot_users.customer_service_id', '=', 'customer_services.id')
                        ->leftJoin('customers', 'customer_services.customer_id', '=', 'customers.id')
                        ->where(function($uq) {
                            $uq->whereRaw('LOWER(hotspot_users.username) = LOWER(hotspot_active_sessions.user)')
                               ->orWhereRaw('LOWER(hotspot_users.username) LIKE LOWER(hotspot_active_sessions.user) || \'@%\'');
                        })
                        ->whereNull('hotspot_users.deleted_at')
                        ->where(function($fq) use ($ownerId) {
                            $fq->where('hotspot_users.reseller_id', $ownerId)
                               ->orWhere('customers.reseller_id', $ownerId)
                               ->orWhere('customers.created_by', $ownerId)
                               ->orWhere('customer_services.reseller_id', $ownerId);
                        });
                })->count();
            } else {
                $hotspotUserCount = HotspotUser::count();
                $pppoeUserCount = PPPoEUser::count();
                $hotspotOnline = HotspotActiveSession::count();
                $pppOnline = PppActiveSession::count() ?: RadiusAccounting::whereNull('acct_stop_time')->count();
            }
        } catch (\Exception $e) {
            $hotspotUserCount = 0;
            $pppoeUserCount = 0;
            $hotspotOnline = 0;
            $pppOnline = 0;
        }

        // Vouchers
        $voucherQuery = Voucher::query();
        if ($ownerId) {
            $voucherQuery->where(function ($q) use ($ownerId) {
                $q->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
            });
        }

        $totalVoucher = (clone $voucherQuery)->count();
        $vcCreatedToday = (clone $voucherQuery)->whereDate('created_at', today())->count();
        $expVoucher = (clone $voucherQuery)->where('status', 'expired')->count();

        // Sesi voucher yang sedang ONLINE (aktif saat ini)
        $activeSessionQuery = HotspotActiveSession::whereHas('voucher', function ($q) use ($ownerId) {
            if ($ownerId) {
                $q->where(function ($sub) use ($ownerId) {
                    $sub->where('reseller_id', $ownerId)->orWhere('created_by', $ownerId);
                });
            }
        });
        $vcOnline = $activeSessionQuery->count();

        // Pelanggan (SSOT sama dengan dashboard admin: jumlah entitas Customer, bukan akun layanan)
        $customerTotalQuery = Customer::withoutGlobalScopes()->withoutGuests();
        if ($ownerId) {
            $customerTotalQuery->where($customerFilter);
        }
        $customerTotal = $customerTotalQuery->count();

        // Pelanggan isolir / suspend
        $customerSuspendedQuery = Customer::where('status', 'suspended');
        if ($ownerId) {
            $customerSuspendedQuery->where($customerFilter);
        }
        $expCustomer = $customerSuspendedQuery->count();

        // Pelanggan Baru Bulan Ini
        $newCustomersMonthQuery = Customer::withoutGlobalScopes()
            ->withoutGuests()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
        if ($ownerId) {
            $newCustomersMonthQuery->where($customerFilter);
        }
        $newCustomersThisMonth = $newCustomersMonthQuery->count();

        return [
            'income_hari_ini' => $incomeHariIni,
            'income_bulan_ini' => $incomeBulanIni,
            'income_pelanggan_hari_ini' => $incomePelangganHariIni,
            'income_pelanggan_bulan_ini' => $incomePelangganBulanIni,
            'income_voucher_hari_ini' => $incomeVoucherHariIni,
            'income_voucher_bulan_ini' => $incomeVoucherBulanIni,
            'invoice_data_tagihan' => $invoiceDataTagihan,
            'ppp_online' => $pppOnline,
            'hotspot_online' => $hotspotOnline,
            'hotspot_user' => $hotspotUserCount,
            'pppoe_user' => $pppoeUserCount,
            'customer_total' => $customerTotal,
            'total_voucher' => $totalVoucher,
            'vc_created_today' => $vcCreatedToday,
            'vc_online' => $vcOnline,
            'exp_voucher' => $expVoucher,
            'exp_customer' => $expCustomer,
            'jatuh_tempo' => $jatuhTempo,
            'new_customers_this_month' => $newCustomersThisMonth,
        ];
    }

    public function render()
    {
        return view('livewire.reseller-portal.dashboard');
    }
}
