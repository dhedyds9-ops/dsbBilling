<?php

namespace Tests\Feature;

use Tests\TestCase;

class MobileAppUpdateAndDownloadTest extends TestCase
{
    public function test_check_update_reports_v1137_available_for_v1136_staff_clients(): void
    {
        $response = $this->getJson('/api/mobile/app/check-update?app=staff&version_code=10138');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.app', 'staff')
            ->assertJsonPath('data.current_version_code', 10138)
            ->assertJsonPath('data.latest_version_code', 10139)
            ->assertJsonPath('data.latest_version_name', '1.1.39')
            ->assertJsonPath('data.update_available', true);

        $downloadUrl = (string) $response->json('data.download_url');
        $this->assertStringEndsWith('/download-app/staff.apk?v=10139', $downloadUrl);
        $this->assertGreaterThan(500000, (int) $response->json('data.apk_size_bytes'));
    }

    public function test_check_update_reports_up_to_date_for_v1137_staff_clients(): void
    {
        $response = $this->getJson('/api/mobile/app/check-update?app=staff&version_code=10139');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.latest_version_code', 10139)
            ->assertJsonPath('data.update_available', false);
    }

    public function test_customer_check_update_returns_canonical_customer_endpoint(): void
    {
        $response = $this->getJson('/api/customer/app/check-update?version_code=10112');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.app', 'customer')
            ->assertJsonPath('data.latest_version_code', 10113)
            ->assertJsonPath('data.latest_version_name', '1.1.13')
            ->assertJsonPath('data.update_available', true);

        $downloadUrl = (string) $response->json('data.download_url');
        $this->assertStringEndsWith('/download-app/customer.apk?v=10113', $downloadUrl);
    }

    public function test_canonical_staff_apk_download_sets_android_package_mime_and_no_cache_headers(): void
    {
        $response = $this->get('/download-app/staff.apk?v=10139');

        $response->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-staff-v1.1.39.apk', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_canonical_customer_apk_download_sets_android_package_mime_headers(): void
    {
        $response = $this->get('/download-app/customer.apk?v=10113');

        $response->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-customer-v1.1.13.apk', (string) $response->headers->get('Content-Disposition'));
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
            $this->assertStringContainsString('dsbilling-staff-v1.1.39.apk', (string) $res->headers->get('Content-Disposition'), "Failed filename check for {$uri}");
        }

        $customerAlias = $this->get('/downloads/dsbilling-customer-release.apk');
        $customerAlias->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $customerAlias->headers->get('Content-Type'));
        $this->assertStringContainsString('dsbilling-customer-v1.1.13.apk', (string) $customerAlias->headers->get('Content-Disposition'));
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
