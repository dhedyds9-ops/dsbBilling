<?php

namespace Tests\Feature;

use Tests\TestCase;

class MobileAppUpdateAndDownloadTest extends TestCase
{
    private function staffCode(): int
    {
        return (int) config('mobile.staff.latest_version_code');
    }

    private function staffName(): string
    {
        return (string) config('mobile.staff.latest_version_name');
    }

    private function customerCode(): int
    {
        return (int) config('mobile.customer.latest_version_code');
    }

    private function customerName(): string
    {
        return (string) config('mobile.customer.latest_version_name');
    }

    public function test_check_update_reports_latest_staff_version_for_older_client(): void
    {
        $latestCode = $this->staffCode();
        $latestName = $this->staffName();

        $response = $this->getJson('/api/mobile/app/check-update?app=staff&version_code=' . ($latestCode - 1));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.app', 'staff')
            ->assertJsonPath('data.current_version_code', $latestCode - 1)
            ->assertJsonPath('data.latest_version_code', $latestCode)
            ->assertJsonPath('data.latest_version_name', $latestName)
            ->assertJsonPath('data.update_available', true);

        $downloadUrl = (string) $response->json('data.download_url');
        $this->assertStringEndsWith("/download-app/staff.apk?v={$latestCode}", $downloadUrl);
        $this->assertGreaterThan(500000, (int) $response->json('data.apk_size_bytes'));
    }

    public function test_check_update_reports_up_to_date_for_latest_staff_client(): void
    {
        $latestCode = $this->staffCode();

        $response = $this->getJson('/api/mobile/app/check-update?app=staff&version_code=' . $latestCode);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.latest_version_code', $latestCode)
            ->assertJsonPath('data.update_available', false);
    }

    public function test_customer_check_update_returns_canonical_customer_endpoint(): void
    {
        $latestCode = $this->customerCode();
        $latestName = $this->customerName();

        $response = $this->getJson('/api/customer/app/check-update?version_code=' . ($latestCode - 1));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.app', 'customer')
            ->assertJsonPath('data.latest_version_code', $latestCode)
            ->assertJsonPath('data.latest_version_name', $latestName)
            ->assertJsonPath('data.update_available', true);

        $downloadUrl = (string) $response->json('data.download_url');
        $this->assertStringEndsWith("/download-app/customer.apk?v={$latestCode}", $downloadUrl);
    }

    public function test_canonical_staff_apk_download_sets_android_package_mime_and_no_cache_headers(): void
    {
        $response = $this->get('/download-app/staff.apk?v=' . $this->staffCode());

        $response->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-staff-v' . $this->staffName() . '.apk', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_canonical_customer_apk_download_sets_android_package_mime_headers(): void
    {
        $response = $this->get('/download-app/customer.apk?v=' . $this->customerCode());

        $response->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-customer-v' . $this->customerName() . '.apk', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_legacy_apk_aliases_stream_canonical_apks_seamlessly(): void
    {
        $staffAliases = [
            '/downloads/dsbilling-technician.apk',
            '/downloads/dsbilling-mobile-release.apk',
            '/downloads/dsbilling-mobile.apk',
            '/downloads/dsbilling-staff-release.apk',
            '/downloads/app-release.apk',
            '/download/dsbilling-technician.apk',
        ];

        foreach ($staffAliases as $uri) {
            $res = $this->get($uri);
            $res->assertOk();
            $this->assertSame('application/vnd.android.package-archive', $res->headers->get('Content-Type'), "Failed MIME check for {$uri}");
            $this->assertStringContainsString('dsbilling-staff-v' . $this->staffName() . '.apk', (string) $res->headers->get('Content-Disposition'), "Failed filename check for {$uri}");
        }

        $customerAlias = $this->get('/downloads/dsbilling-customer-release.apk');
        $customerAlias->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $customerAlias->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-customer-v' . $this->customerName() . '.apk', (string) $customerAlias->headers->get('Content-Disposition'));
    }

    public function test_unknown_apk_slug_returns_404(): void
    {
        $this->get('/download-app/not-existing.apk')->assertNotFound();
    }

    public function test_only_two_canonical_apk_files_exist_in_public_downloads(): void
    {
        $this->assertDirectoryDoesNotExist(public_path('download'));

        $files = array_values(array_map('basename', glob(public_path('downloads/*.apk')) ?: []));
        sort($files);

        $this->assertSame(['dsbilling-customer.apk', 'dsbilling-staff.apk'], $files);
    }
}
