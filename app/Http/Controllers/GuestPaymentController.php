<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\CRM\Customer;
use App\Models\Billing\Invoice;
use App\Models\ISP\Voucher;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\Customer\CustomerService;
use App\Models\ISP\RadiusAccounting;
use App\Models\ISP\HotspotActiveSession;
use App\Models\ISP\PppActiveSession;
use App\Models\ISP\OnlineSession;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestPaymentController extends Controller
{
    public function index(Request $request)
    {
        // Jika parameter pembelian paket (package_id / paket) dikirimkan, alihkan langsung ke halaman buy-voucher
        if ($request->filled('package_id') || $request->filled('paket')) {
            $paketId = $request->input('package_id') ?: $request->input('paket');
            $phone = $request->input('phone') ?: $request->input('wa');
            return redirect()->route('buy-voucher.page', array_filter([
                'paket' => $paketId,
                'phone' => $phone,
            ]));
        }

        $query = trim($request->input('q') ?: ($request->input('query') ?: ($request->input('username') ?: ($request->input('user') ?: ''))));
        if ($query === '' && $request->filled('c')) {
            $query = trim((string)$request->input('c'));
        }
        $queryOrderId = trim((string) $request->query('order_id', ''));
        $queryStatus = strtolower(trim((string) $request->query('transaction_status', '')));

        // Sinkronisasi otomatis jika redirect kembali dari Midtrans / Gateway setelah bayar
        if ($queryOrderId && in_array($queryStatus, ['settlement', 'capture', 'success'])) {
            try {
                $payment = Payment::withoutGlobalScopes()->where('reference_number', $queryOrderId)->first();
                if ($payment && $payment->status !== 'success') {
                    $driver = app(\App\Services\Adapters\Payment\PaymentGatewayRegistry::class)->get($payment->gateway ?: 'midtrans');
                    if ($driver && method_exists($driver, 'checkStatus')) {
                        $checkResp = $driver->checkStatus($payment->reference_number);
                        if (in_array($checkResp->status, ['paid', 'success', 'settlement', 'capture'])) {
                            $syntheticEvent = new \App\Services\Adapters\Payment\ValueObjects\WebhookEvent(
                                eventType: 'payment.paid',
                                gatewayOrderId: $checkResp->gatewayReferenceId ?: $payment->reference_number,
                                merchantOrderId: $payment->reference_number,
                                amountIdr: $checkResp->paidAmountIdr ?: (int)$payment->amount,
                                paidAmountIdr: $checkResp->paidAmountIdr ?: (int)$payment->amount,
                                paymentMethod: $checkResp->paymentMethod ?: $payment->method,
                                paidAtIso: $checkResp->paidAtIso ?: now()->toISOString(),
                                signatureVerifiedBy: 'browser_sync_payment_page',
                                rawBodyHash: hash('sha256', 'pay_sync_' . $payment->reference_number . '_' . time()),
                                rawPayload: ['synthetic' => true, 'source' => 'payment_page', 'status' => $checkResp->status],
                            );
                            app(\App\Services\Adapters\Payment\PaymentOrchestrationService::class)->handleWebhookPaid($syntheticEvent, $payment->gateway ?: 'midtrans');
                        }
                    }
                }
                if ($payment && empty($query)) {
                    $query = $payment->customer?->customer_code ?: ($payment->customer?->phone ?: '');
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[GuestPaymentController] Payment sync error: ' . $e->getMessage());
            }
        }

        $user = null;
        $customer = null;
        $invoices = collect();
        $summary = null;
        $error = null;
        $voucher = null;
        $hotspot = null;
        $pppoe = null;
        $customerService = null;
        $activeSessions = 0;
        $activeSessionData = null;
        $autoDetected = false;

        // Auto-detect client identity from IP / parameter when redirected to isolir page without parameters
        if ($query === '') {
            $clientIp = $request->input('ip') ?: ($request->input('client_ip') ?: ($request->header('X-Forwarded-For') ?? $request->header('CF-Connecting-IP') ?? $request->ip()));
            if ($clientIp) {
                if (str_contains($clientIp, ',')) {
                    $clientIp = trim(explode(',', $clientIp)[0]);
                }
                $foundUname = null;
                try {
                    $foundUname = \App\Models\ISP\RadiusAccounting::where('framed_ip_address', $clientIp)
                        ->whereNull('acct_stop_time')
                        ->orderByDesc('rad_acct_id')
                        ->value('username');
                    
                    if (!$foundUname) {
                        $foundUname = \App\Models\ISP\PPPoEUser::withoutGlobalScopes()
                            ->where('static_ip', $clientIp)
                            ->value('username');
                    }
                    if (!$foundUname) {
                        $foundUname = \App\Models\ISP\HotspotActiveSession::where('address', $clientIp)->value('user');
                    }
                    if (!$foundUname) {
                        $foundUname = \App\Models\ISP\PppActiveSession::where('address', $clientIp)->value('name');
                    }
                    if (!$foundUname) {
                        $foundUname = \App\Models\ISP\OnlineSession::where('ip_address', $clientIp)->value('username');
                    }
                } catch (\Throwable $e) {}

                if ($foundUname) {
                    $query = $foundUname;
                    $autoDetected = true;
                }
            }
        }

        if ($query !== '') {
            $queryLower = strtolower($query);

            // 1. Cek User langsung (customer_code, username, pppoe_username, email)
            $user = User::withoutGlobalScopes()
                ->where(function ($q) use ($queryLower) {
                    $q->whereRaw('LOWER(customer_code) = ?', [$queryLower])
                      ->orWhereRaw('LOWER(username) = ?', [$queryLower])
                      ->orWhereRaw('LOWER(pppoe_username) = ?', [$queryLower])
                      ->orWhereRaw('LOWER(email) = ?', [$queryLower]);
                })
                ->first();

            if ($user) {
                $customer = Customer::withoutGlobalScopes()->where('user_id', $user->id)->first();
            }

            // 2. Cek Voucher
            $voucher = Voucher::withoutGlobalScopes()
                ->with(['serviceProfile', 'hotspotUser.customerService.customer'])
                ->whereRaw('LOWER(code) = ?', [$queryLower])
                ->first();

            // 3. Cek Hotspot
            if (!$voucher) {
                $hotspot = HotspotUser::withoutGlobalScopes()
                    ->with(['serviceProfile', 'customerService.customer'])
                    ->whereRaw('LOWER(username) = ?', [$queryLower])
                    ->first();
            } else {
                $hotspot = $voucher->hotspotUser;
            }

            // 4. Cek PPPoE User
            $pppoe = PPPoEUser::withoutGlobalScopes()
                ->with(['serviceProfile', 'customerService.customer'])
                ->whereRaw('LOWER(username) = ?', [$queryLower])
                ->first();

            // 5. Cek Customer Service (Layanan Internet / PPPoE / Static)
            if (!$pppoe && !$hotspot) {
                $customerService = CustomerService::withoutGlobalScopes()
                    ->with(['serviceProfile', 'customer'])
                    ->whereRaw('LOWER(username) = ?', [$queryLower])
                    ->first();
            }

            // 6. Cek Customer langsung (Code, Email, Phone, Name)
            if (!$customer) {
                $customer = Customer::withoutGlobalScopes()
                    ->where(function ($q) use ($queryLower) {
                        $q->whereRaw('LOWER(code) = ?', [$queryLower])
                          ->orWhereRaw('LOWER(email) = ?', [$queryLower])
                          ->orWhereRaw('LOWER(phone) = ?', [$queryLower])
                          ->orWhereRaw('LOWER(name) LIKE ?', ['%' . $queryLower . '%']);
                    })
                    ->first();
            }

            // 7. Jika input berupa angka (misal format tanggal+urutan '2026101607' atau ID '7')
            if (is_numeric($query)) {
                $num = (int)$query;

                // 7a. Coba jika ID langsung
                if (!$customer) {
                    $customer = Customer::withoutGlobalScopes()->find($num);
                }
                if (!$user && !$customer) {
                    $user = User::withoutGlobalScopes()->find($num);
                    if ($user) {
                        $customer = Customer::withoutGlobalScopes()->where('user_id', $user->id)->first();
                    }
                }

                // 7b. Format YmdXX (panjang >= 9 digit, misal 2026101607 -> suffix 07 = 7)
                if (strlen($query) >= 9) {
                    $idSuffix = (int) substr($query, 8);
                    if ($idSuffix > 0) {
                        if (!$customer) {
                            $customer = Customer::withoutGlobalScopes()->find($idSuffix);
                        }
                        if (!$customer) {
                            $customer = Customer::withoutGlobalScopes()
                                ->where('code', (string)$idSuffix)
                                ->orWhere('code', str_pad((string)$idSuffix, 2, '0', STR_PAD_LEFT))
                                ->orWhere('code', str_pad((string)$idSuffix, 3, '0', STR_PAD_LEFT))
                                ->orWhere('code', str_pad((string)$idSuffix, 4, '0', STR_PAD_LEFT))
                                ->orWhere('code', 'like', '%' . $idSuffix)
                                ->first();
                        }
                        if (!$user && !$customer) {
                            $user = User::withoutGlobalScopes()->find($idSuffix);
                            if ($user) {
                                $customer = Customer::withoutGlobalScopes()->where('user_id', $user->id)->first();
                            }
                        }
                    }
                }
            }

            // 8. Relasi fallback dari pppoe / customerService / hotspot / voucher
            if (!$customer) {
                if ($pppoe) {
                    $customer = $pppoe->customerService?->customer ?? $pppoe->customer;
                } elseif ($customerService) {
                    $customer = $customerService->customer;
                } elseif ($hotspot) {
                    $customer = $hotspot->customerService?->customer ?? $hotspot->customer;
                } elseif ($voucher && $voucher->hotspotUser) {
                    $customer = $voucher->hotspotUser->customerService?->customer ?? $voucher->hotspotUser->customer;
                }
            } elseif (!$customerService && !$pppoe && !$hotspot) {
                $customerService = $customer->customerServices()->with(['serviceProfile', 'pppoeUser', 'hotspotUser'])->first();
                if ($customerService) {
                    $pppoe = $customerService->pppoeUser;
                    $hotspot = $customerService->hotspotUser;
                }
            }

            if ($customer && !$user && $customer->user_id) {
                $user = User::withoutGlobalScopes()->find($customer->user_id);
            }

            // 9. Cek Invoice langsung jika query adalah Nomor Invoice
            $directInvoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                ->whereNull('deleted_at')
                ->whereRaw('LOWER(invoice_number) = ?', [$queryLower])
                ->with(['customer', 'items'])
                ->first();

            // 10. Ambil Tagihan
            if ($directInvoice) {
                $invoices = collect([$directInvoice]);
                if (!$customer) {
                    $customer = $directInvoice->customer;
                }
            } elseif ($customer) {
                $invoices = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
                    ->whereNull('deleted_at')
                    ->where('customer_id', $customer->id)
                    ->whereIn('status', ['unpaid', 'partial', 'pending', 'overdue'])
                    ->orderBy('due_date', 'asc')
                    ->with('items')
                    ->get();
            }

            // Cek session aktif secara komprehensif
            $targetUsernames = array_values(array_filter(array_unique([
                $query,
                $hotspot?->username,
                $pppoe?->username,
                $voucher?->code,
                $customerService?->username,
            ])));

            $activeSessionData = null;
            $activeSessions = 0;

            if (!empty($targetUsernames)) {
                $onlineSession = OnlineSession::whereIn('username', $targetUsernames)->latest()->first();
                $hsSession = HotspotActiveSession::whereIn('user', $targetUsernames)->latest()->first();
                $pppSession = PppActiveSession::whereIn('name', $targetUsernames)->latest()->first();
                $radAcct = RadiusAccounting::whereIn('username', $targetUsernames)
                    ->whereNull('acct_stop_time')
                    ->latest('acct_start_time')
                    ->first();

                // Cari IP & MAC terbaik
                $resolvedIp = $onlineSession?->address ?: ($hsSession?->address ?: ($pppSession?->address ?: ($radAcct?->framed_ip_address ?: '')));
                $resolvedMac = $onlineSession?->mac_address ?: ($onlineSession?->caller_id ?: ($hsSession?->mac_address ?: ($pppSession?->caller_id ?: ($radAcct?->calling_station_id ?: ''))));
                $resolvedUptime = $onlineSession?->uptime ?: ($hsSession?->uptime ?: ($pppSession?->uptime ?: ($radAcct?->acct_session_time ? gmdate('H:i:s', (int)$radAcct->acct_session_time) : '')));

                // Validasi bukan ghost session
                $isGhost = ($resolvedIp === '' || $resolvedIp === '-' || $resolvedIp === '0.0.0.0') 
                    && ($resolvedMac === '' || $resolvedMac === '-') 
                    && ($resolvedUptime === '' || $resolvedUptime === '0s' || $resolvedUptime === '-');

                if (($onlineSession || $hsSession || $pppSession || $radAcct) && !$isGhost) {
                    $activeSessions = 1;
                    $activeSessionData = [
                        'ip' => ($resolvedIp !== '' && $resolvedIp !== '0.0.0.0') ? $resolvedIp : '-',
                        'mac' => ($resolvedMac !== '') ? $resolvedMac : '-',
                        'uptime' => ($resolvedUptime !== '') ? $resolvedUptime : '-',
                    ];
                }
            }

            if ($invoices->isNotEmpty()) {
                $summary = [
                    'count' => $invoices->count(),
                    'total' => $invoices->sum(fn($i) => $i->total_amount - ($i->paid_amount ?? 0)),
                ];
            } else {
                if ($customer || $user) {
                    $custName = $customer?->name ?? $user?->name ?? 'Pelanggan';
                    $custCode = $customer?->code ?? $user?->customer_code ?? $query;
                    $error = 'Pelanggan "' . e($custName) . '" (' . e($custCode) . ') ditemukan, namun tidak memiliki tagihan aktif yang belum lunas (semua tagihan lunas).';
                } elseif (!$voucher && !$hotspot && !$pppoe && !$customerService) {
                    $error = 'Tidak ditemukan data Tagihan, Pelanggan, PPPoE, Voucher, atau Hotspot dengan pencarian "' . e($query) . '".';
                }
            }
        }

        $activeGateways = [];
        try {
            $gateways = app(\App\Services\Pengaturan\PaymentGatewaySettingsService::class)->getAll();
            foreach ($gateways as $k => $g) {
                if (($g['enabled'] ?? false) && !in_array($k, ['manual_transfer', 'manual_ewallet', 'bca_va', 'ewallet'])) {
                    $activeGateways[$k] = $g;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Swallowed exception caught: " . $e->getMessage());
        }

        // Auto-checkout jika ada parameter auto/pay atau jika query adalah nomor invoice tunggal dan auto diminta
        $shouldAutoPay = ($request->boolean('auto') || $request->boolean('pay') || $request->has('checkout'));
        if ($shouldAutoPay && $invoices->count() === 1 && !empty($activeGateways)) {
            $singleInvoice = $invoices->first();
            $targetGateway = $request->input('gateway') ?: array_key_first($activeGateways);
            $amountIdr = (int) max(0, $singleInvoice->total_amount - ($singleInvoice->paid_amount ?? 0));

            if ($targetGateway && $amountIdr > 0) {
                try {
                    $orchestrator = app(\App\Services\Adapters\Payment\PaymentOrchestrationService::class);
                    $queryKey = $singleInvoice->customer?->customer_code ?: ($singleInvoice->customer?->phone ?: $singleInvoice->invoice_number);
                    $redirectUrl = route('guest.payment', ['q' => $queryKey]);

                    $result = $orchestrator->initiatePayment(
                        gatewayKey: $targetGateway,
                        customerId: $singleInvoice->customer_id,
                        userId: $singleInvoice->customer->user_id ?? 1,
                        amountIdr: $amountIdr,
                        invoiceIds: [$singleInvoice->id],
                        paymentMethodCode: null,
                        customerName: $singleInvoice->customer->name ?? 'Guest',
                        customerEmail: $singleInvoice->customer->email ?? 'guest@example.com',
                        customerPhone: $singleInvoice->customer->phone ?? '00000',
                        successRedirectUrl: $redirectUrl,
                        failureRedirectUrl: $redirectUrl,
                    );

                    if ($result['gateway_response']->success && !empty($result['gateway_response']->redirectUrl)) {
                        return redirect()->away($result['gateway_response']->redirectUrl);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[GuestPaymentController] Auto-checkout failed: ' . $e->getMessage());
                }
            }
        }

        $bankAccounts = [];
        try {
            $manualTransferConfig = \App\Models\Setting::getValue('payment_gateway.manual_transfer', null);
            if (is_string($manualTransferConfig)) {
                $manualTransferConfig = json_decode($manualTransferConfig, true) ?? [];
            }
            if (!empty($manualTransferConfig['bank_accounts']) && is_array($manualTransferConfig['bank_accounts'])) {
                $bankAccounts = $manualTransferConfig['bank_accounts'];
            }
        } catch (\Throwable $e) {}

        $manualEwallets = [];
        try {
            $manualEwalletConfig = \App\Models\Setting::getValue('payment_gateway.manual_ewallet', null);
            if (is_string($manualEwalletConfig)) {
                $manualEwalletConfig = json_decode($manualEwalletConfig, true) ?? [];
            }
            if (!empty($manualEwalletConfig['enabled']) && !empty($manualEwalletConfig['providers']) && is_array($manualEwalletConfig['providers'])) {
                $manualEwallets = array_values(array_filter($manualEwalletConfig['providers'], fn($p) => ($p['enabled'] ?? true) && !empty($p['number'] ?? $p['account_number'] ?? null)));
            }
        } catch (\Throwable $e) {}

        $companyName = \App\Models\Setting::getValue('company.name', config('app.name', 'dsBilling'));
        $companyPhone = \App\Models\Setting::getValue('company.phone', '081234567890');
        $companyWhatsapp = \App\Models\Setting::getValue('company.whatsapp', $companyPhone);

        return view('guest.payment', compact(
            'query',
            'customer',
            'invoices',
            'summary',
            'error',
            'voucher',
            'hotspot',
            'pppoe',
            'customerService',
            'activeSessions',
            'activeSessionData',
            'activeGateways',
            'bankAccounts',
            'manualEwallets',
            'autoDetected',
            'companyName',
            'companyPhone',
            'companyWhatsapp'
        ));
    }

    public function checkout(Request $request, \App\Services\Adapters\Payment\PaymentOrchestrationService $orchestrator)
    {
        $validated = $request->validate([
            'invoice_number' => 'required|string',
            'gateway' => 'required|string'
        ]);

        $invoice = Invoice::withoutGlobalScopes(['branch_isolation', 'reseller_isolation'])
            ->whereNull('deleted_at')
            ->with('customer')
            ->where('invoice_number', $validated['invoice_number'])
            ->firstOrFail();
        
        $amountIdr = (int) max(0, $invoice->total_amount - $invoice->paid_amount);
        if ($amountIdr <= 0) {
            return back()->with('error', 'Tagihan sudah lunas.');
        }

        try {
            $queryKey = $invoice->customer?->customer_code ?: ($invoice->customer?->phone ?: $invoice->invoice_number);
            $redirectUrl = route('guest.payment', ['q' => $queryKey]);

            $result = $orchestrator->initiatePayment(
                gatewayKey: $validated['gateway'],
                customerId: $invoice->customer_id,
                userId: $invoice->customer->user_id ?? 1,
                amountIdr: $amountIdr,
                invoiceIds: [$invoice->id],
                paymentMethodCode: null,
                customerName: $invoice->customer->name ?? 'Guest',
                customerEmail: $invoice->customer->email ?? 'guest@example.com',
                customerPhone: $invoice->customer->phone ?? '00000',
                successRedirectUrl: $redirectUrl,
                failureRedirectUrl: $redirectUrl,
            );

            if ($result['gateway_response']->success) {
                return redirect()->away($result['gateway_response']->redirectUrl);
            } else {
                return back()->with('error', 'Gagal memproses pembayaran: ' . $result['gateway_response']->errorMessage);
            }
        } catch (\Exception $e) {
            return back()->with('error', 'Error sistem: ' . $e->getMessage());
        }
    }

    public function resetSession(Request $request)
    {
        $validated = $request->validate([
            'hotspot_user_id' => 'nullable|exists:hotspot_users,id',
            'pppoe_user_id' => 'nullable|exists:pppoe_users,id',
            'voucher_code' => 'nullable|string',
            'q' => 'required|string'
        ]);

        $hotspot = !empty($validated['hotspot_user_id']) ? HotspotUser::withoutGlobalScopes()->with('serviceProfile')->find($validated['hotspot_user_id']) : null;
        $pppoe = !empty($validated['pppoe_user_id']) ? PPPoEUser::withoutGlobalScopes()->with('serviceProfile')->find($validated['pppoe_user_id']) : null;
        $voucher = !empty($validated['voucher_code']) ? Voucher::withoutGlobalScopes()->with('serviceProfile')->where('code', $validated['voucher_code'])->first() : null;
        
        $routerId = $hotspot?->serviceProfile?->router_id ?? $pppoe?->serviceProfile?->router_id ?? $voucher?->serviceProfile?->router_id ?? null;
        $username = $hotspot?->username ?? $pppoe?->username ?? $voucher?->code ?? null;

        if ($routerId && $username) {
            try {
                $driver = \App\Integration\MikroTik\MikroTikServiceFactory::makeRouterOSDriverByRouterId($routerId);
                if ($driver && $driver->connect()) {
                    if ($hotspot || $voucher) {
                        $driver->disconnectHotspotUser($username);
                    } else {
                        $driver->disconnectPppoeUser($username);
                    }
                    $driver->disconnect();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Guest reset session failed', ['err' => $e->getMessage()]);
            }
        }

        if ($username) {
            try {
                HotspotActiveSession::where('user', $username)->delete();
                PppActiveSession::where('name', $username)->delete();
                OnlineSession::where('username', $username)->delete();
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        if ($hotspot) {
            RadiusAccounting::where(fn($q) => $q->where('hotspot_user_id', $hotspot->id)->orWhere('username', $hotspot->username))
                ->whereNull('acct_stop_time')
                ->update([
                    'acct_stop_time' => now(),
                    'acct_terminate_cause' => 'Admin-Reset'
                ]);
        } elseif ($pppoe) {
            RadiusAccounting::where(fn($q) => $q->where('pppoe_user_id', $pppoe->id)->orWhere('username', $pppoe->username))
                ->whereNull('acct_stop_time')
                ->update([
                    'acct_stop_time' => now(),
                    'acct_terminate_cause' => 'Admin-Reset'
                ]);
        } elseif ($voucher) {
            RadiusAccounting::where('username', $voucher->code)
                ->whereNull('acct_stop_time')
                ->update([
                    'acct_stop_time' => now(),
                    'acct_terminate_cause' => 'Admin-Reset'
                ]);
        }

        return redirect()->route('guest.payment', ['q' => $validated['q']])->with('success', 'Sesi perangkat berhasil direset. Silakan koneksi ulang.');
    }
}
