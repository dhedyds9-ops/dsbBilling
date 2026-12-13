<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileAppApiController extends Controller
{
    /**
     * Check for app updates (Staff or Customer).
     *
     * GET /api/mobile/app/check-update?app=staff|customer&version_code=10101
     * GET /api/customer/app/check-update?version_code=10101
     */
    public function checkUpdate(Request $request): JsonResponse
    {
        $app = strtolower((string) ($request->query('app') ?? ($request->is('*customer*') ? 'customer' : 'staff')));
        $canonicalApp = ($app === 'customer') ? 'customer' : 'staff';
        $currentVersionCode = (int) $request->query('version_code', 1);
        $platform = strtolower($request->query('platform', 'android'));

        $appConfig = config("mobile.{$canonicalApp}", []);

        $defaultName = ($canonicalApp === 'customer') ? 'dsBilling Customer' : 'dsBilling Staff';
        $apkFilename = (string) ($appConfig['apk_filename'] ?? ($canonicalApp === 'customer' ? 'dsbilling-customer.apk' : 'dsbilling-staff.apk'));
        $apkFullPath = public_path('downloads/' . basename($apkFilename));

        // Config per-app (mobile.staff / mobile.customer) bersifat otoritatif.
        // Key flat lama (mobile.latest_version_code, dsb.) dipertahankan hanya sebagai fallback legacy.
        $latestVersionCode = (int) ($appConfig['latest_version_code'] ?? config('mobile.latest_version_code') ?? 10101);
        $latestVersionName = (string) ($appConfig['latest_version_name'] ?? config('mobile.latest_version_name') ?? '1.1.1');
        $minimumSupportedCode = (int) ($appConfig['minimum_supported_code'] ?? config('mobile.minimum_supported_code') ?? 1);

        // Always point to canonical Laravel APK streaming endpoint on the active reachable host
        // so Nginx serves proper application/vnd.android.package-archive headers and bypasses stale caches.
        $downloadUrl = $this->resolvePublicBaseUrl($request) . "/download-app/{$canonicalApp}.apk?v={$latestVersionCode}";

        $releaseNotes = (string) ($appConfig['release_notes'] ?? config('mobile.release_notes') ?? "Versi {$latestVersionName} telah tersedia dengan berbagai peningkatan performa dan stabilitas.");

        $updateAvailable = $latestVersionCode > $currentVersionCode;
        $updateRequired = $currentVersionCode < $minimumSupportedCode;
        $apkSizeBytes = is_file($apkFullPath) ? (int) filesize($apkFullPath) : null;

        return response()->json([
            'success' => true,
            'message' => $updateAvailable ? "Versi baru {$defaultName} ({$latestVersionName}) tersedia." : 'Aplikasi sudah menggunakan versi terbaru.',
            'data' => [
                'app' => $canonicalApp,
                'app_name' => $defaultName,
                'platform' => $platform,
                'current_version_code' => $currentVersionCode,
                'latest_version_code' => $latestVersionCode,
                'latest_version_name' => $latestVersionName,
                'minimum_supported_code' => $minimumSupportedCode,
                'update_available' => $updateAvailable,
                'update_required' => $updateRequired,
                'download_url' => $downloadUrl,
                'apk_size_bytes' => $apkSizeBytes,
                'release_notes' => $releaseNotes,
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Stream canonical Android APK with explicit Android Package Archive MIME headers.
     *
     * GET /download-app/{app} (e.g. /download-app/staff.apk, /download-app/customer.apk)
     * Also serves legacy filename aliases seamlessly for older installed apps & bookmarks.
     */
    public function downloadApk(Request $request, string $app): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $normalized = strtolower(trim($app));
        $normalized = preg_replace('/\.apk$/i', '', $normalized) ?? $normalized;

        $canonicalApp = match ($normalized) {
            'customer', 'dsbilling-customer', 'dsbilling-customer-release' => 'customer',
            'staff', 'technician', 'dsbilling-staff', 'dsbilling-staff-release',
            'dsbilling-technician', 'dsbilling-mobile', 'dsbilling-mobile-release',
            'app-release' => 'staff',
            default => null,
        };

        if ($canonicalApp === null) {
            abort(404, 'Paket aplikasi Android tidak ditemukan.');
        }

        $appConfig = config("mobile.{$canonicalApp}", []);
        $apkFilename = (string) ($appConfig['apk_filename'] ?? ($canonicalApp === 'customer' ? 'dsbilling-customer.apk' : 'dsbilling-staff.apk'));
        $versionName = (string) ($appConfig['latest_version_name'] ?? 'latest');

        $fullPath = public_path('downloads/' . basename($apkFilename));
        if (!is_file($fullPath)) {
            abort(404, 'File APK belum tersedia di server.');
        }

        $safeVersion = preg_replace('/[^0-9A-Za-z._-]/', '', $versionName) ?: 'latest';
        $downloadFilename = "dsbilling-{$canonicalApp}-v{$safeVersion}.apk";

        return response()->download($fullPath, $downloadFilename, [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Get official ISP upstream partner & company identity for landing & mobile login branding.
     * GET /api/mobile/partner
     * GET /api/mobile/public/partner-info
     */
    public function partnerInfo(Request $request): JsonResponse
    {
        $host = $request->getHost();
        $isWinets = str_contains($host, 'winets');

        $partnerName = \App\Models\Setting::getValue('company.partner_name');
        if (empty($partnerName)) {
            $partnerName = $isWinets ? 'PT Winet Nusantara' : 'PT MSTORE DIGITAL NUSANTARA';
        }

        $partnerLegal = \App\Models\Setting::getValue('company.partner_legal_name') ?: $partnerName;
        $partnerLogo = \App\Models\Setting::getValue('company.partner_logo_url');
        $partnerWebsite = \App\Models\Setting::getValue('company.partner_website');
        $partnerPhone = \App\Models\Setting::getValue('company.partner_mobile') ?: \App\Models\Setting::getValue('company.partner_phone');
        $partnerEmail = \App\Models\Setting::getValue('company.partner_email');
        $partnerServiceType = \App\Models\Setting::getValue('company.partner_service_type') ?: 'Dedicated Internet & FTTH Backbone';
        $partnerLicenseNo = \App\Models\Setting::getValue('company.partner_license_no') ?: 'Izin Penyelenggara Jasa Internet (ISP) Kominfo RI';
        $partnerDescription = \App\Models\Setting::getValue('company.partner_description')
            ?: "Layanan internet diselenggarakan secara legal melalui kemitraan strategis dengan {$partnerName} sebagai penyedia jaringan backbone dan upstream berlisensi resmi Kominfo RI.";
        $partnerBackup = \App\Models\Setting::getValue('company.partner_upstream_backup');

        $companyName = \App\Models\Setting::getValue('company.name') ?: config('app.name', 'dsBilling');
        $companyLogo = \App\Models\Setting::getValue('company.logo_url') ?: \App\Models\Setting::getValue('company.logo');

        if (empty($partnerLogo) && !empty($companyLogo)) {
            $partnerLogo = $companyLogo;
        }

        $baseUrl = $this->resolvePublicBaseUrl($request);
        $logoUrl = null;
        if (!empty($partnerLogo)) {
            $logoUrl = str_starts_with($partnerLogo, 'http') ? $partnerLogo : ($baseUrl . '/' . ltrim($partnerLogo, '/'));
        } else {
            $logoUrl = $baseUrl . '/images/dsbilling_logo_tech_light.png';
        }

        return response()->json([
            'success' => true,
            'data' => [
                'partner_name' => $partnerName,
                'partner_legal_name' => $partnerLegal,
                'partner_logo_url' => $logoUrl,
                'partner_service_type' => $partnerServiceType,
                'partner_license_no' => $partnerLicenseNo,
                'partner_description' => $partnerDescription,
                'partner_website' => $partnerWebsite,
                'partner_phone' => $partnerPhone,
                'partner_email' => $partnerEmail,
                'partner_backup' => $partnerBackup,
                'company_name' => $companyName,
                'server_cluster' => $isWinets ? 'Winets' : 'MStore',
            ],
        ]);
    }
}
