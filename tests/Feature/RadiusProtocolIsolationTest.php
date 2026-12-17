<?php

namespace Tests\Feature;

use App\Models\CRM\Customer;
use App\Models\Customer\CustomerService;
use App\Models\ISP\HotspotUser;
use App\Models\ISP\PPPoEUser;
use App\Models\ISP\ServiceProfile;
use App\Models\ISP\ServiceProfileType;
use App\Models\ISP\Voucher;
use App\Models\ISP\VoucherPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RadiusProtocolIsolationTest extends TestCase
{
    use RefreshDatabase;

    private PPPoEUser $pppoeUser;
    private HotspotUser $hotspotUser;
    private Voucher $voucher;

    protected function setUp(): void
    {
        parent::setUp();

        $customer = Customer::create([
            'code' => 'CUST-RAD-01',
            'name' => 'Pelanggan Uji Radius',
            'phone' => '081200001111',
            'status' => 'active',
        ]);

        $pppType = ServiceProfileType::firstOrCreate(['code' => 'PPPOE'], ['name' => 'PPPoE', 'status' => 'active']);
        $pppProfile = ServiceProfile::create([
            'service_profile_type_id' => $pppType->id,
            'code' => 'PPP-20M',
            'name' => 'PPPoE 20M',
            'service_type' => 'pppoe',
            'download_speed' => 20,
            'upload_speed' => 10,
            'radius_framed_pool' => 'pool-pppoe',
            'status' => 'active',
        ]);

        $pppCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $pppProfile->id,
            'username' => 'ppp01@dsbilling',
            'status' => 'active',
        ]);

        $this->pppoeUser = PPPoEUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $pppCs->id,
            'service_profile_id' => $pppProfile->id,
            'username' => 'ppp01@dsbilling',
            'password' => 'secretppp',
            'status' => 'active',
        ]);

        $hsType = ServiceProfileType::firstOrCreate(['code' => 'HOTSPOT'], ['name' => 'Hotspot', 'status' => 'active']);
        $hsProfile = ServiceProfile::create([
            'service_profile_type_id' => $hsType->id,
            'code' => 'HS-10M',
            'name' => 'Hotspot 10M',
            'service_type' => 'hotspot',
            'download_speed' => 10,
            'upload_speed' => 5,
            'validity_unit' => 'hours',
            'validity_hours' => 24,
            'status' => 'active',
        ]);

        $hsCs = CustomerService::create([
            'uuid' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'service_profile_id' => $hsProfile->id,
            'username' => 'hs01',
            'status' => 'active',
        ]);

        $this->hotspotUser = HotspotUser::create([
            'uuid' => (string) Str::uuid(),
            'customer_service_id' => $hsCs->id,
            'service_profile_id' => $hsProfile->id,
            'username' => 'hs01',
            'password' => 'secreths',
            'status' => 'active',
        ]);

        $pool = VoucherPool::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Pool Uji Radius',
            'service_profile_id' => $hsProfile->id,
            'prefix' => 'VCR',
            'length' => 8,
            'quota' => 0,
            'total_vouchers' => 1,
            'used_vouchers' => 0,
            'active_vouchers' => 1,
            'status' => 'active',
        ]);

        $this->voucher = Voucher::create([
            'uuid' => (string) Str::uuid(),
            'voucher_pool_id' => $pool->id,
            'code' => 'VCR12345',
            'service_profile_id' => $hsProfile->id,
            'status' => 'available',
            'type' => 'hotspot',
        ]);
    }

    public function test_pptp_virtual_tunnel_rejects_voucher_hotspot_and_pppoe_on_preauth_and_authorize(): void
    {
        $pptpAttrs = [
            'service_type' => 'Framed-User',
            'framed_protocol' => 'PPP',
            'nas_port_type' => 'Virtual',
        ];

        // Voucher via PPTP (preauth & authorize)
        $this->postJson('/api/v1/radius/preauth', array_merge([
            'username' => 'VCR12345',
            'password' => 'VCR12345',
        ], $pptpAttrs))->assertStatus(401);

        $this->postJson('/api/v1/radius/authorize', array_merge([
            'username' => 'VCR12345',
        ], $pptpAttrs))->assertStatus(401);

        // HotspotUser via PPTP (numeric NAS-Port-Type=5)
        $this->postJson('/api/v1/radius/preauth', [
            'username' => 'hs01',
            'password' => 'secreths',
            'service_type' => '2',
            'framed_protocol' => '1',
            'nas_port_type' => '5',
        ])->assertStatus(401);

        $this->postJson('/api/v1/radius/authorize', [
            'username' => 'hs01',
            'service_type' => '2',
            'framed_protocol' => '1',
            'nas_port_type' => '5',
        ])->assertStatus(401);

        // PPPoEUser via PPTP
        $this->postJson('/api/v1/radius/preauth', array_merge([
            'username' => 'ppp01',
            'password' => 'secretppp',
        ], $pptpAttrs))->assertStatus(401);

        $this->postJson('/api/v1/radius/authorize', array_merge([
            'username' => 'ppp01',
        ], $pptpAttrs))->assertStatus(401);
    }

    public function test_pppoe_request_accepts_pppoe_user_with_ppp_attributes_and_rejects_hotspot_and_voucher(): void
    {
        $pppoeAttrs = [
            'service_type' => 'Framed-User',
            'framed_protocol' => 'PPP',
            'nas_port_type' => 'Ethernet',
        ];

        $okRes = $this->postJson('/api/v1/radius/authorize', array_merge([
            'username' => 'ppp01',
        ], $pppoeAttrs));

        $okRes->assertStatus(200)
            ->assertJsonPath('Framed-Protocol', 'PPP')
            ->assertJsonPath('Service-Type', 'Framed-User')
            ->assertJsonPath('Framed-Pool', 'pool-pppoe')
            ->assertJsonPath('control:Cleartext-Password', 'secretppp');

        $this->postJson('/api/v1/radius/preauth', array_merge([
            'username' => 'hs01',
            'password' => 'secreths',
        ], $pppoeAttrs))->assertStatus(401);

        $this->postJson('/api/v1/radius/preauth', array_merge([
            'username' => 'VCR12345',
            'password' => 'VCR12345',
        ], $pppoeAttrs))->assertStatus(401);
    }

    public function test_hotspot_and_voucher_accept_hotspot_login_without_ppp_reply_attributes(): void
    {
        $hotspotAttrs = [
            'service_type' => 'Login-User',
            'framed_protocol' => '',
            'nas_port_type' => 'Wireless-802.11',
        ];

        $hsRes = $this->postJson('/api/v1/radius/authorize', array_merge([
            'username' => 'hs01',
        ], $hotspotAttrs));

        $hsRes->assertStatus(200)
            ->assertJsonPath('control:Cleartext-Password', 'secreths')
            ->assertJsonPath('MikroTik-Rate-Limit', '5M/10M')
            ->assertJsonMissingPath('Framed-Protocol')
            ->assertJsonMissingPath('Service-Type')
            ->assertJsonMissingPath('Framed-Pool');

        $vcrRes = $this->postJson('/api/v1/radius/authorize', array_merge([
            'username' => 'VCR12345',
        ], $hotspotAttrs));

        $vcrRes->assertStatus(200)
            ->assertJsonPath('control:Cleartext-Password', 'VCR12345')
            ->assertJsonPath('MikroTik-Rate-Limit', '5M/10M')
            ->assertJsonMissingPath('Framed-Protocol')
            ->assertJsonMissingPath('Service-Type')
            ->assertJsonMissingPath('Framed-Pool');

        // PPPoE user tidak boleh login lewat Hotspot
        $this->postJson('/api/v1/radius/preauth', array_merge([
            'username' => 'ppp01',
            'password' => 'secretppp',
        ], $hotspotAttrs))->assertStatus(401);
    }

    public function test_unknown_attributes_keep_backward_compatibility_without_leaking_ppp_attrs_to_hotspot(): void
    {
        $this->postJson('/api/v1/radius/authorize', [
            'username' => 'VCR12345',
        ])->assertStatus(200)
            ->assertJsonPath('control:Cleartext-Password', 'VCR12345')
            ->assertJsonMissingPath('Framed-Protocol')
            ->assertJsonMissingPath('Service-Type');

        $this->postJson('/api/v1/radius/authorize', [
            'username' => 'hs01',
        ])->assertStatus(200)
            ->assertJsonPath('control:Cleartext-Password', 'secreths')
            ->assertJsonMissingPath('Framed-Protocol')
            ->assertJsonMissingPath('Service-Type');

        $this->postJson('/api/v1/radius/authorize', [
            'username' => 'ppp01',
        ])->assertStatus(200)
            ->assertJsonPath('Framed-Protocol', 'PPP')
            ->assertJsonPath('Service-Type', 'Framed-User');
    }
}
