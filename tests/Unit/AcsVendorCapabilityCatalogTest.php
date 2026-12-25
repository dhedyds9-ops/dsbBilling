<?php

namespace Tests\Unit;

use App\Services\ACS\VendorCapabilityCatalog;
use PHPUnit\Framework\TestCase;

class AcsVendorCapabilityCatalogTest extends TestCase
{
    public function test_resolve_zte_f670l_profile(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('ZTE Corporation', 'F670L', 'ZTEGC1234567');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('F670L', $profile['matched_model']);
        $this->assertContains('2.4GHz', $profile['bands']);
        $this->assertContains('5GHz', $profile['bands']);
        $this->assertTrue($profile['optical']['swap_rx_tx']);
        $this->assertEquals(VendorCapabilityCatalog::STATUS_VERIFIED_WRITE, $profile['status']);
    }

    public function test_resolve_zte_f609_profile_is_single_band(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('ZTE', 'F609', 'ZTEG99887766');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('F609', $profile['matched_model']);
        $this->assertEquals(['2.4GHz'], $profile['bands']);
        $this->assertEquals(0, $profile['max_ssids_5']);
    }

    public function test_resolve_huawei_eg8141h5_profile(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('Huawei Technologies Co., Ltd', 'EG8141H5', 'HWTC11223344');

        $this->assertNotNull($profile);
        $this->assertEquals('huawei', $profile['vendor_key']);
        $this->assertEquals('EG8141H5', $profile['matched_model']);
        $this->assertEquals('X_HW_VLAN', $profile['wan']['vlan_param']);
        $this->assertEquals('X_HW_ServiceList', $profile['wan']['service_list_param']);
    }

    public function test_resolve_fiberhome_hg6145f_dual_band(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('FiberHome', 'HG6145F', 'FHTT55667788');

        $this->assertNotNull($profile);
        $this->assertEquals('fiberhome', $profile['vendor_key']);
        $this->assertEquals('HG6145F', $profile['matched_model']);
        $this->assertContains('2.4GHz', $profile['bands']);
        $this->assertContains('5GHz', $profile['bands']);
        $this->assertEquals('VLANIDMark', $profile['wan']['vlan_param']);
    }

    public function test_catalog_integrity_contains_all_core_vendors(): void
    {
        $catalog = VendorCapabilityCatalog::getCatalog();

        $this->assertArrayHasKey('zte', $catalog);
        $this->assertArrayHasKey('huawei', $catalog);
        $this->assertArrayHasKey('fiberhome', $catalog);
        $this->assertArrayHasKey('vsol', $catalog);
        $this->assertArrayHasKey('nokia', $catalog);
        $this->assertArrayHasKey('generic_tr181', $catalog);
    }

    public function test_resolve_vsol_vendor_baseline(): void
    {
        // Sebelumnya resolveProfile() mengembalikan null untuk VSOL (tidak ada entri katalog).
        $profile = VendorCapabilityCatalog::resolveProfile('VSOL', 'V2801D', 'VSOL12345678');

        $this->assertNotNull($profile);
        $this->assertEquals('vsol', $profile['vendor_key']);
        $this->assertEquals('VSOL_GENERIC', $profile['matched_model']);
        $this->assertFalse($profile['matched']);
        // Baseline konservatif: tidak boleh mewarisi leaf WAN vendor lain (ZTE).
        $this->assertArrayNotHasKey('vlan_id_path', $profile['wan'] ?? []);
    }

    public function test_resolve_nokia_vendor_baseline(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('Nokia', null, 'ALCLB1234567');

        $this->assertNotNull($profile);
        $this->assertEquals('nokia', $profile['vendor_key']);
        $this->assertEquals('NOKIA_GENERIC', $profile['matched_model']);
    }

    public function test_resolve_generic_tr181_uses_tr181_wifi_base_path(): void
    {
        // Vendor string eksplisit 'generic_tr181' harus resolvable (kunci katalog langsung).
        $profile = VendorCapabilityCatalog::resolveProfile('generic_tr181', null, null);

        $this->assertNotNull($profile);
        $this->assertEquals('generic_tr181', $profile['vendor_key']);
        $this->assertEquals('TR-181', $profile['data_model']);
        $this->assertSame('Device.WiFi.SSID', $profile['wifi']['base_path_24']);
    }

    public function test_resolve_zte_f660_profile(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('ZTE', 'F660', 'ZTEG00998877');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('F660', $profile['matched_model']);
        $this->assertTrue($profile['matched']);
        $this->assertEquals(['2.4GHz'], $profile['bands']);
    }

    public function test_resolve_zte_f477_profile_via_product_class_prefix(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('ZICG', 'F477', 'ZICG1234ABCD');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('F477', $profile['matched_model']);
    }

    public function test_resolve_huawei_eg8145v5_is_dual_band(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('Huawei', 'EG8145V5', 'HWTC99887766');

        $this->assertNotNull($profile);
        $this->assertEquals('huawei', $profile['vendor_key']);
        $this->assertEquals('EG8145V5', $profile['matched_model']);
        $this->assertContains('2.4GHz', $profile['bands']);
        $this->assertContains('5GHz', $profile['bands']);
        $this->assertEquals(4, $profile['max_ssids_5']);
    }

    public function test_resolve_fiberhome_hg6145d2_is_dual_band(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('FiberHome', 'HG6145D2', 'FHTT12345678');

        $this->assertNotNull($profile);
        $this->assertEquals('fiberhome', $profile['vendor_key']);
        $this->assertEquals('HG6145D2', $profile['matched_model']);
        $this->assertContains('5GHz', $profile['bands']);
    }

    public function test_resolve_zte_f672y_profile(): void
    {
        $profile = VendorCapabilityCatalog::resolveProfile('ZTE', 'F672Y', 'ZTEGC00112233');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('F672Y', $profile['matched_model']);
        $this->assertTrue($profile['matched']);
        $this->assertContains('2.4GHz', $profile['bands']);
        $this->assertContains('5GHz', $profile['bands']);
        $this->assertEquals(4, $profile['lan_ports']);
        $this->assertEquals('X_ZTE-COM_LanInterface', $profile['wan']['port_bind_alias_param']);
        $this->assertEquals('X_ZTE-COM_PortBind', $profile['wan']['port_bind_param']);
    }

    public function test_unknown_model_falls_back_to_conservative_vendor_baseline(): void
    {
        // Unknown ZTE model must NOT inherit F670L's dual-band / 4-port profile.
        $profile = VendorCapabilityCatalog::resolveProfile('ZTE', 'F999UNKNOWN', 'ZTEG00000000');

        $this->assertNotNull($profile);
        $this->assertEquals('zte', $profile['vendor_key']);
        $this->assertEquals('ZTE_GENERIC', $profile['matched_model']);
        $this->assertFalse($profile['matched']);
        $this->assertEquals(['2.4GHz'], $profile['bands']);
        $this->assertEquals(0, $profile['max_ssids_5']);
        $this->assertTrue($profile['optical']['swap_rx_tx']);
    }
}
