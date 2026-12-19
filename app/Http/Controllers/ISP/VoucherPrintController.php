<?php

namespace App\Http\Controllers\ISP;

use App\Http\Controllers\Controller;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherTemplate;
use App\Services\VoucherTemplate\TemplateRenderer;
use App\Services\VoucherTemplate\TemplateContextBuilder;
use App\Models\Setting;
use Illuminate\Http\Request;

class VoucherPrintController extends Controller
{
    public function previewTemplate($id)
    {
        $template = \App\Models\ISP\VoucherTemplate::with('latestVersion')->find($id);
        if (!$template || !$template->latestVersion) {
            return response()->json(['html' => '<div class="p-4 text-center text-red-500">Template not found.</div>']);
        }

        $companySettings = class_exists(\App\Models\Setting::class) && method_exists(\App\Models\Setting::class, 'getGroup')
            ? \App\Models\Setting::getGroup('company') 
            : [];
            
        $builder = new TemplateContextBuilder();
        $sampleCtx = $builder->buildSampleContext();
        if (!empty($companySettings['name'])) {
            $sampleCtx['company']['name'] = $companySettings['name'];
        }
        if (!empty($companySettings['logo'])) {
            $sampleCtx['company']['logo'] = str_starts_with($companySettings['logo'], 'http') 
                ? $companySettings['logo'] 
                : asset('storage/' . $companySettings['logo']);
        }
        if (!empty($companySettings['phone'])) {
            $sampleCtx['company']['phone'] = $companySettings['phone'];
        }

        $globalContext = $sampleCtx;
        $globalContext['vouchers'] = [$sampleCtx];

        try {
            $renderer = app(\App\Services\VoucherTemplate\TemplateRenderer::class);
            $renderResult = $renderer->render($template->latestVersion->template_code, $globalContext, $template->latestVersion->settings ?? []);
            
            $voucherHtml = $renderResult['html'] ?? '';
            $cssCode = $renderResult['css'] ?? ($template->latestVersion->css_code ?? '');
            
            $previewHtml = '
            <div id="swal-tpl-preview-wrap" class="mt-5 text-left select-none">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[11px] font-bold text-slate-500 tracking-wider uppercase">Preview Template <span class="text-emerald-500">(Aktual)</span></span>
                    <span class="text-[10px] text-slate-400">Preview sesuai template</span>
                </div>
                <div class="relative mx-auto flex justify-center w-full bg-slate-50 dark:bg-slate-800 rounded-xl overflow-hidden border-2 border-slate-200 dark:border-slate-600 shadow-sm p-4" style="min-height: 200px; display: flex; align-items: center; justify-content: center;">
                    <style>' . $cssCode . '</style>
                    <div style="transform: scale(0.9); transform-origin: center;">' . $voucherHtml . '</div>
                </div>
            </div>';
            
            return response()->json(['html' => $previewHtml]);
        } catch (\Throwable $e) {
            return response()->json(['html' => '<div class="p-4 text-center text-red-500">Error rendering template: ' . $e->getMessage() . '</div>']);
        }
    }

    public function print(Request $request)
    {
        $rawIds = $request->input('ids');
        if (empty($rawIds)) {
            $rawIds = $request->has('ids_string')
                ? explode(',', (string) $request->input('ids_string'))
                : [];
        }
        if (!is_array($rawIds)) {
            $rawIds = [];
        }

        $voucherIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) trim((string) $id), $rawIds),
            static fn (int $id) => $id > 0,
        )));

        if (empty($voucherIds)) {
            return redirect()->back()->with('error', 'Tidak ada voucher yang dipilih untuk dicetak.');
        }

        $vouchers = Voucher::whereIn('id', $voucherIds)
            ->with(['serviceProfile', 'voucherPool.serviceProfile', 'nasDevice', 'hotspotUser', 'owner'])
            ->orderBy('id', 'desc')
            ->get();
            
        if ($vouchers->isEmpty()) {
            return redirect()->back()->with('error', 'Voucher tidak ditemukan.');
        }

        if ($request->filled('template_id')) {
            $template = VoucherTemplate::with('latestVersion')->find($request->template_id);
        } else {
            $template = VoucherTemplate::where('is_default', true)
                ->where('is_active', true)
                ->with('latestVersion')
                ->first();

            if (!$template) {
                $template = VoucherTemplate::where('is_active', true)
                    ->with('latestVersion')
                    ->first();
            }
        }

        if (!$template || !$template->latestVersion) {
            return redirect()->back()->with('error', 'Tidak ada template yang aktif. Silakan buat atau set default template terlebih dahulu.');
        }

        $companySettings = class_exists(Setting::class) && method_exists(Setting::class, 'getGroup')
            ? Setting::getGroup('company') 
            : [];
            
        $activeRouters = \App\Models\ISP\Router::active()->get();
        $routersWithDns = $activeRouters->filter(fn ($r) => !empty(trim((string) ($r->hotspot_dns_name ?? ''))));
        $singleDnsRouter = $routersWithDns->count() === 1 ? $routersWithDns->first() : null;

        $resolveRouter = static function (Voucher $voucher) use ($activeRouters, $singleDnsRouter): ?\App\Models\ISP\Router {
            $nas = $voucher->nasDevice;
            if ($nas !== null) {
                $matched = $activeRouters->first(function ($r) use ($nas) {
                    if (!empty($nas->ip_address) && $r->ip_address === $nas->ip_address) {
                        return true;
                    }
                    if (!empty($nas->code) && $r->code === $nas->code) {
                        return true;
                    }
                    if (!empty($nas->name) && strcasecmp((string) $r->name, (string) $nas->name) === 0) {
                        return true;
                    }
                    return false;
                });
                if ($matched !== null) {
                    return $matched;
                }
            }

            return $singleDnsRouter;
        };

        $firstVoucher = $vouchers->first();
        $firstProfile = $firstVoucher->serviceProfile ?? $firstVoucher->voucherPool?->serviceProfile;
        $firstRouter = $resolveRouter($firstVoucher);
        $builder = new TemplateContextBuilder();
        $globalContext = $builder->buildFromVoucherModels(null, $firstProfile, $firstRouter, null, $companySettings, 'IDR');

        $voucherContexts = [];
        foreach ($vouchers as $voucher) {
            $profile = $voucher->serviceProfile ?? $voucher->voucherPool?->serviceProfile;
            $router = $resolveRouter($voucher);
            $owner = $voucher->reseller ?? $voucher->owner ?? $voucher->createdBy ?? (auth()->check() ? auth()->user() : null);
            $context = $builder->buildFromVoucherModels($voucher, $profile, $router, $owner, $companySettings, 'IDR');
            $voucherContexts[] = $context;
        }

        $globalContext['vouchers'] = $voucherContexts;

        $renderer = app(TemplateRenderer::class);
        $content = $template->latestVersion->template_code;
        $settings = $template->latestVersion->settings ?? [];
        if (is_string($settings)) {
            $settings = json_decode($settings, true) ?? [];
        }
        if (!is_array($settings)) {
            $settings = [];
        }
        $cssCode = $template->latestVersion->css_code ?? null;
        $jsCode = $template->latestVersion->js_code ?? null;
        
        try {
            $res = $renderer->renderBatch($content, $globalContext, $settings, $cssCode, $jsCode);
            $html = $res["html"] ?? "";
            $css = $res["css"] ?? "";
            $errors = $res["errors"] ?? [];
        } catch (\Throwable $e) {
            $html = '';
            $css = '';
            $errors = ['Gagal merender template: ' . $e->getMessage()];
        }

        return view('isp.vouchers.print', compact('html', 'css', 'errors'));
    }
}

