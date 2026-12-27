<?php

namespace App\Services\Provisioning;

use App\Models\ISP\Router;
use App\Models\Provisioning\NetworkProfile;
use Illuminate\Support\Str;

class RouterProvisioningScriptGenerator
{
    /**
     * SSOT untuk secret RADIUS bersama (NAS secret).
     * Di produksi WAJIB diisi via RADIUS_SECRET; tidak memakai default hierarkis
     * yang dapat bocor ke seluruh router.
     */
    public static function resolveRadiusSecret(): string
    {
        $secret = (string) config('radius.secret');

        if ($secret !== '') {
            return $secret;
        }

        if (app()->environment('production')) {
            throw new \RuntimeException('RADIUS_SECRET belum dikonfigurasi. Isi pada .env sebelum melakukan provisioning router.');
        }

        // Non-produksi (local/testing): nilai placeholder agar alur dev tetap berjalan.
        return 'dsbilling-dev-only-secret';
    }

    /**
     * Generate dedicated least-privilege API credentials for MikroTik without colliding with admin users.
     *
     * @return array{username: string, password: string}
     */
    public static function generateApiCredentials(Router|string|null $router = null): array
    {
        $rawName = $router instanceof Router ? ($router->name ?: 'router') : ((string) ($router ?: 'router'));
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $rawName) ?: 'router');
        $slug = substr($slug, 0, 20) ?: 'router';

        return [
            'username' => 'api.dsb.' . $slug,
            'password' => Str::random(16),
        ];
    }

    /**
     * Build a valid RouterOS one-liner fetch & import command (always double-quoted).
     */
    public static function buildOneLineFetchCommand(string $url, string $token, string $uplinkInterface = 'ether1', array $options = []): string
    {
        $cleanUrl = trim($url);
        $uplink = trim($uplinkInterface) !== '' ? trim($uplinkInterface) : 'ether1';
        $query = ['uplink' => $uplink];

        if (!empty($options['connection_mode']) && in_array($options['connection_mode'], ['public', 'vpn'], true)) {
            $query['mode'] = $options['connection_mode'];
        }
        if (!empty($options['version']) && in_array($options['version'], ['v6', 'v7'], true)) {
            $query['version'] = $options['version'];
        }
        if (!empty($options['vpn_protocol']) && in_array($options['vpn_protocol'], ['openvpn', 'pptp'], true)) {
            $query['vpn_protocol'] = $options['vpn_protocol'];
        }
        if (!empty($options['host'])) {
            $query['host'] = trim((string) $options['host']);
        }
        if (!empty($options['vpn_ip'])) {
            $query['vpn_ip'] = trim((string) $options['vpn_ip']);
        }
        if (!empty($options['enable_vpn_failover'])) {
            $query['vpn_failover'] = '1';
            if (!empty($options['fallback_vpn_host'])) {
                $query['fallback_host'] = trim((string) $options['fallback_vpn_host']);
            }
            if (!empty($options['fallback_vpn_ipsec_secret'])) {
                $query['fallback_ipsec'] = trim((string) $options['fallback_vpn_ipsec_secret']);
            }
        }

        $separator = str_contains($cleanUrl, '?') ? '&' : '?';
        $fullUrl = $cleanUrl . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $certFlag = str_starts_with(strtolower($fullUrl), 'https://') ? ' check-certificate=no' : '';

        return sprintf(
            '/tool fetch url="%s"%s http-header-field="Authorization: Bearer %s" dst-path="provision.rsc"; :delay 1s; /import provision.rsc; :do { /file remove provision.rsc } on-error={}',
            $fullUrl,
            $certFlag,
            $token
        );
    }

    /**
     * Escape characters that have special meaning inside RouterOS double-quoted strings.
     */
    private static function escapeRouterOsString(string $value): string
    {
        return str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value);
    }

    public function generateScript(Router $router, string $uplinkInterface = 'ether1', array $options = []): string
    {
        $uplinkInterface = trim($uplinkInterface) !== '' ? trim($uplinkInterface) : 'ether1';
        $safeUplink = self::escapeRouterOsString($uplinkInterface);
        $rosVersion = strtolower((string) ($options['version'] ?? $router->routeros_version ?? 'v7'));
        $isRosV6 = str_contains($rosVersion, '6');

        $appUrl = rtrim((string) config('app.url', 'http://127.0.0.1:8000'), '/');
        $parsedScheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';
        $rawHost = parse_url($appUrl, PHP_URL_HOST) ?? '127.0.0.1';
        $publicHostIp = self::resolvePublicIp($rawHost, '127.0.0.1');

        $isVpn = (!empty($options['connection_mode']) && $options['connection_mode'] === 'vpn');

        if ($isVpn) {
            $radiusHost = '10.200.0.1';
            $vpnServerEndpoint = !empty($options['host']) ? trim((string) $options['host']) : $publicHostIp;
            $billingDomain = $rawHost;
        } elseif (!empty($options['host'])) {
            $customHost = trim((string) $options['host']);
            $billingDomain = $customHost;
            $radiusHost = filter_var($customHost, FILTER_VALIDATE_IP) ? $customHost : gethostbyname($customHost);
        } else {
            $billingDomain = $rawHost;
            $radiusHost = $publicHostIp;
        }

        $billingBaseUrl = $parsedScheme . '://' . $billingDomain;

        $lines = [];
        $lines[] = "# =================================================================";
        $lines[] = "# dsBilling MikroTik Setup & Auto-Provisioning Script";
        $lines[] = "# Router: " . ($router->name ?: 'MikroTik') . " | Target: " . ($isRosV6 ? 'RouterOS v6' : 'RouterOS v7');
        $lines[] = "# Generated at: " . now()->toDateTimeString();
        $lines[] = "# Salin dan tempel perintah ini di: WinBox -> New Terminal";
        $lines[] = "# =================================================================";
        $lines[] = "";

        // 0. Anti-duplikasi pembersihan aturan lama (hanya yang dikelola dsBilling untuk Router, jangan hapus rule OLT)
        $lines[] = ":do { /radius remove [find comment~\"managed-by=dsbilling\"] } on-error={}";
        $lines[] = ":do { /ip firewall filter remove [find comment~\"managed-by=dsbilling\" && !(comment~\"OLT\")] } on-error={}";
        $lines[] = ":do { /ip firewall nat remove [find comment~\"managed-by=dsbilling\" && !(comment~\"OLT\")] } on-error={}";
        $lines[] = ":do { /ip firewall address-list remove [find list=\"ISOLIR_LIST\"] } on-error={}";
        $lines[] = ":do { /ip firewall address-list remove [find list=\"ISOLIR_WHITELIST\"] } on-error={}";
        $lines[] = ":do { /ip proxy access remove [find comment~\"managed-by=dsbilling\"] } on-error={}";
        $lines[] = "";

        // 0.5 VPN Tunnel Client (when router sits behind NAT without public IP)
        $vpnProtocol = strtolower((string) ($options['vpn_protocol'] ?? ($router->vpn_protocol ?: 'pptp')));
        if ($isVpn) {
            $vpnSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $router->name ?: 'router')) ?: 'router';
            $vpnUser = !empty($options['vpn_username'])
                ? (string) $options['vpn_username']
                : (!empty($router->vpn_username) ? (string) $router->vpn_username : $vpnSlug);
            $vpnPass = !empty($options['vpn_password'])
                ? (string) $options['vpn_password']
                : (!empty($router->vpn_password) ? (string) $router->vpn_password : Str::random(14));
            $safeVpnUser = self::escapeRouterOsString($vpnUser);
            $safeVpnPass = self::escapeRouterOsString($vpnPass);
            $safeVpnEndpoint = self::escapeRouterOsString($vpnServerEndpoint);

            if ($vpnProtocol === 'openvpn') {
                $lines[] = "# 0. OpenVPN Client ke VPS dsBilling (TCP 1194 -> Pastikan di VPS sudah menjalankan: dsb-vpn-add \"{$safeVpnUser}\" \"{$safeVpnPass}\")";
                $lines[] = ":do { /interface ovpn-client remove [find name=\"dsb-vpn-tunnel\"] } on-error={}";
                if ($isRosV6) {
                    $lines[] = ":do { /interface ovpn-client add name=\"dsb-vpn-tunnel\" connect-to=\"{$safeVpnEndpoint}\" port=1194 mode=ip user=\"{$safeVpnUser}\" password=\"{$safeVpnPass}\" certificate=none auth=sha1 cipher=aes256 disabled=no comment=\"managed-by=dsbilling: OpenVPN Tunnel\" } on-error={ :put \"OpenVPN tunnel gagal dibuat.\" }";
                } else {
                    $lines[] = ":do { /interface ovpn-client add name=\"dsb-vpn-tunnel\" connect-to=\"{$safeVpnEndpoint}\" port=1194 protocol=tcp mode=ip user=\"{$safeVpnUser}\" password=\"{$safeVpnPass}\" certificate=none auth=sha1 cipher=aes256-cbc verify-server-certificate=no disabled=no comment=\"managed-by=dsbilling: OpenVPN Tunnel\" } on-error={ :put \"OpenVPN tunnel gagal dibuat.\" }";
                }
            } else {
                $pptpUser = str_starts_with($vpnUser, 'dsb-vpn-') ? $vpnUser : 'dsb-vpn-' . $vpnUser;
                $safePptpUser = self::escapeRouterOsString($pptpUser);
                $lines[] = "# 0. Tunnel VPN Client (PPTP) ke VPS dsBilling (Pastikan akun ini didaftarkan di /etc/ppp/chap-secrets VPS)";
                $lines[] = "# Format di VPS: \"{$pptpUser} * {$vpnPass} *\"";
                $lines[] = ":do { /interface pptp-client remove [find comment~\"managed-by=dsbilling\"] } on-error={}";
                $lines[] = ":do { /interface pptp-client add name=\"dsb-vpn-tunnel\" connect-to=\"{$safeVpnEndpoint}\" user=\"{$safePptpUser}\" password=\"{$safeVpnPass}\" allow=mschap2 disabled=no comment=\"managed-by=dsbilling: VPN Tunnel\" } on-error={ :put \"VPN tunnel gagal dibuat, periksa versi/paket PPP.\" }";
            }
            $lines[] = "";
        }

        // 1. API User Creation (non-destructive: buat atau perbarui akun API khusus dsBilling)
        if (!empty($options['create_new_api_user'])) {
            $generatedApi = self::generateApiCredentials($router);
            $apiUsername = $generatedApi['username'];
            $apiPassword = $generatedApi['password'];
        } else {
            $generatedApi = self::generateApiCredentials($router);
            $apiUsername = $router->username ?: $generatedApi['username'];
            $apiPassword = $router->password ?: $generatedApi['password'];
        }

        if ($router->exists && ($router->username !== $apiUsername || $router->password !== $apiPassword)) {
            $router->update([
                'username' => $apiUsername,
                'password' => $apiPassword,
            ]);
        }

        $safeApiUser = self::escapeRouterOsString($apiUsername);
        $safeApiPass = self::escapeRouterOsString($apiPassword);

        $apiPort = (int) ($options['api_port'] ?? ($router->api_port ?: 8728));
        $winboxPort = (int) ($options['winbox_port'] ?? ($router->winbox_port ?: 8291));

        // Hanya cantumkan policy yang diizinkan; policy lain otomatis dinonaktifkan di ROS v6 & v7
        // (menghindari error 'input does not match any value of policy' untuk !dude/!romon di ROS v7).
        $lines[] = "# 1. API User, Group, & Port Service";
        $lines[] = ":do { /user group add name=dsb-api policy=api,read,write,policy,test comment=\"managed-by=dsbilling\" } on-error={ :do { /user group set [find name=dsb-api] policy=api,read,write,policy,test } on-error={} }";
        $lines[] = ":do { /user add name=\"{$safeApiUser}\" password=\"{$safeApiPass}\" group=dsb-api comment=\"managed-by=dsbilling\" } on-error={ :do { /user set [find name=\"{$safeApiUser}\"] password=\"{$safeApiPass}\" group=dsb-api } on-error={} }";
        $lines[] = ":do { /ip service set api port={$apiPort} disabled=no } on-error={ :do { /ip service set api disabled=no } on-error={} }";
        $lines[] = ":do { /ip service set winbox port={$winboxPort} disabled=no } on-error={}";
        $lines[] = "";

        // 2. RADIUS Client Configuration
        $radiusSecret = self::resolveRadiusSecret();
        $actorId = auth()->id() ?? 1;
        if ($router->exists && $router->radius_secret !== $radiusSecret) {
            $router->update(['radius_secret' => $radiusSecret]);
            try {
                $radiusNas = \App\Models\ISP\RadiusNas::withoutGlobalScopes()->firstOrCreate(
                    ['nas_ip_address' => $router->ip_address],
                    [
                        'uuid' => Str::uuid(),
                        'nas_name' => $router->name,
                        'nas_type' => 'mikrotik',
                        'status' => 'active',
                        'created_by' => $actorId,
                        'updated_by' => $actorId,
                    ]
                );
                $radiusNas->update(['nas_secret' => $radiusSecret, 'updated_by' => $actorId]);
            } catch (\Throwable $e) {
            }
        }

        $safeRadiusSecret = self::escapeRouterOsString($radiusSecret);
        $vpnSrcAddr = trim((string) ($options['vpn_ip'] ?? ($router->vpn_ip ?? '')));
        if ($vpnSrcAddr === '' && str_starts_with((string) ($router->ip_address ?? ''), '10.200.')) {
            $vpnSrcAddr = (string) $router->ip_address;
        }
        $radiusSrcSegment = ($isVpn && filter_var($vpnSrcAddr, FILTER_VALIDATE_IP)) ? " src-address={$vpnSrcAddr}" : '';

        if ($isVpn && !empty($options['enable_vpn_failover'])) {
            $backupHost = trim((string) ($options['fallback_vpn_host'] ?? ''));
            $backupEndpoint = $backupHost !== '' ? $backupHost : $vpnServerEndpoint;
            $safeBackupEndpoint = self::escapeRouterOsString($backupEndpoint);
            $ipsecSecret = trim((string) ($options['fallback_vpn_ipsec_secret'] ?? ''));
            $ipsecSegment = '';
            if ($ipsecSecret !== '') {
                $safeIpsec = self::escapeRouterOsString($ipsecSecret);
                $ipsecSegment = " use-ipsec=yes ipsec-secret=\"{$safeIpsec}\"";
            }

            $lines[] = "# 0.1 Backup VPN Client (L2TP) & Scheduler Failover Anti-Flapping";
            $lines[] = ":do { /interface l2tp-client remove [find name=\"dsb-vpn-backup\"] } on-error={}";
            $lines[] = ":do { /system scheduler remove [find name=\"dsb-vpn-failover\"] } on-error={}";
            $lines[] = ":do { /interface l2tp-client add name=\"dsb-vpn-backup\" connect-to=\"{$safeBackupEndpoint}\" user=\"{$safeVpnUser}\" password=\"{$safeVpnPass}\"{$ipsecSegment} allow=mschap2 disabled=yes comment=\"managed-by=dsbilling: L2TP Backup Tunnel\" } on-error={ :put \"L2TP backup tunnel gagal dibuat.\" }";

            $pingSrc = filter_var($vpnSrcAddr, FILTER_VALIDATE_IP) ? " src-address={$vpnSrcAddr}" : '';
            $failoverScript = implode("\r\n", [
                ':global dsbVpnFailCount',
                ':if ([:typeof $dsbVpnFailCount] = "nothing") do={ :set dsbVpnFailCount 0 }',
                ':local targetIP "10.200.0.1"',
                ':local primaryName "dsb-vpn-tunnel"',
                ':local backupName "dsb-vpn-backup"',
                ":local ok [/ping \$targetIP count=3{$pingSrc}]",
                ':if ($ok > 0) do={',
                '    :set dsbVpnFailCount 0',
                '} else={',
                '    :set dsbVpnFailCount ($dsbVpnFailCount + 1)',
                '    :if ($dsbVpnFailCount >= 3) do={',
                '        :set dsbVpnFailCount 0',
                '        :local primaryDisabled [/interface get [find name=$primaryName] disabled]',
                '        :if ($primaryDisabled = false) do={',
                '            /interface set [find name=$primaryName] disabled=yes',
                '            /interface set [find name=$backupName] disabled=no',
                '            :log warning "dsBilling VPN Failover: primary down, aktifkan L2TP backup"',
                '        } else={',
                '            /interface set [find name=$backupName] disabled=yes',
                '            /interface set [find name=$primaryName] disabled=no',
                '            :log warning "dsBilling VPN Failover: L2TP backup down, kembali ke primary"',
                '        }',
                '    }',
                '}',
            ]);
            $escapedFailoverScript = self::escapeRouterOsString($failoverScript);
            $lines[] = ":do { /system scheduler add name=\"dsb-vpn-failover\" interval=30s policy=read,write,test on-event=\"{$escapedFailoverScript}\" comment=\"managed-by=dsbilling: VPN Failover\" } on-error={ :put \"Scheduler failover VPN gagal dibuat.\" }";
            $lines[] = "";
        }

        $lines[] = "# 2. RADIUS Client, CoA, & PPP/Hotspot AAA";
        $lines[] = ":do { /radius add address={$radiusHost}{$radiusSrcSegment} secret=\"{$safeRadiusSecret}\" service=ppp,hotspot,login authentication-port=1812 accounting-port=1813 timeout=3000ms comment=\"managed-by=dsbilling\" } on-error={ :do { /radius set [find comment~\"managed-by=dsbilling\"] address={$radiusHost}{$radiusSrcSegment} secret=\"{$safeRadiusSecret}\" service=ppp,hotspot,login authentication-port=1812 accounting-port=1813 timeout=3000ms } on-error={} }";
        $lines[] = ":do { /radius incoming set accept=yes port=3799 } on-error={ :put \"Radius incoming configured\" }";
        $lines[] = ":do { /ip pool add name=pool-pppoe ranges=10.20.20.2-10.20.20.254 comment=\"managed-by=dsbilling\" } on-error={}";
        $lines[] = ":do { /ppp profile add name=\"dsb-pppoe\" local-address=10.20.20.1 remote-address=pool-pppoe dns-server=8.8.8.8,1.1.1.1 comment=\"managed-by=dsbilling: PPPoE Profile\" } on-error={ /ppp profile set [find name=\"dsb-pppoe\"] local-address=10.20.20.1 remote-address=pool-pppoe dns-server=8.8.8.8,1.1.1.1 }";
        $lines[] = ":do { /ppp aaa set use-radius=yes interim-update=00:02:00 accounting=yes } on-error={ :put \"PPP AAA configured\" }";
        // Pertahankan metode login-by eksisting pada hotspot profile agar http-chap/https tidak mati
        $lines[] = ":do { /ip hotspot profile set use-radius=yes radius-accounting=yes radius-interim-update=00:02:00 [find] } on-error={}";
        $lines[] = ":do { /ip firewall nat add chain=srcnat action=masquerade src-address=10.20.20.0/24 comment=\"managed-by=dsbilling: NAT PPPoE\" } on-error={}";
        $lines[] = "";

        // 3. Network Profiles (VLANs and PPPoE Servers)
        $profiles = $router->id ? NetworkProfile::where('router_id', $router->id)->get() : collect();

        foreach ($profiles as $profile) {
            if ($profile->vlan_id) {
                $vlanName = "dsb-vlan-{$profile->vlan_id}";
                $lines[] = ":do { /interface vlan add name=\"{$vlanName}\" vlan-id={$profile->vlan_id} interface=\"{$safeUplink}\" comment=\"managed-by=dsbilling\" } on-error={ :put \"VLAN {$profile->vlan_id} exists\" }";

                if ($profile->type === 'pppoe') {
                    $serverName = "dsb-pppoe-{$profile->vlan_id}";
                    $lines[] = ":do { /interface pppoe-server server add name=\"{$serverName}\" interface=\"{$vlanName}\" service-name=\"{$serverName}\" authentication=pap,chap,mschap1,mschap2 one-session-per-host=yes default-profile=dsb-pppoe comment=\"managed-by=dsbilling\" disabled=no } on-error={ :put \"PPPoE Server {$serverName} exists\" }";
                } elseif ($profile->type === 'hotspot') {
                    $lines[] = "# Hotspot interface {$vlanName} prepared.";
                }
            }
        }

        $lines[] = "";

        // 4. Walled Garden (Isolir) Setup & Halaman Pembayaran
        $lines[] = "# 4. Walled Garden (Isolir) Setup & Halaman Pembayaran";
        $lines[] = "# 4.1 IP Pool & Profile Isolir";
        $lines[] = ":do { /ip pool add name=pool-isolir ranges=10.100.0.2-10.100.0.254 comment=\"managed-by=dsbilling: Pool Isolir\" } on-error={ :put \"Pool Isolir exists\" }";
        $lines[] = ":do { /ppp profile add name=ISOLIR local-address=10.100.0.1 remote-address=pool-isolir address-list=ISOLIR_LIST dns-server=8.8.8.8,1.1.1.1 comment=\"managed-by=dsbilling: Profile Isolir\" } on-error={ /ppp profile set [find name=ISOLIR] local-address=10.100.0.1 remote-address=pool-isolir address-list=ISOLIR_LIST dns-server=8.8.8.8,1.1.1.1 }";
        $lines[] = ":do { /ip firewall nat add chain=srcnat action=masquerade src-address=10.100.0.0/24 comment=\"managed-by=dsbilling: NAT Isolir\" } on-error={}";
        $lines[] = ":do { /ip firewall address-list add list=ISOLIR_LIST address=\"10.100.0.0/24\" comment=\"managed-by=dsbilling: Subnet Isolir\" } on-error={}";
        $lines[] = "";

        $lines[] = "# 4.2 Web Proxy Internal MikroTik untuk Redirect HTTP ke Halaman Tagihan";
        $lines[] = ":do { /ip proxy set enabled=yes port=8080 max-cache-size=none cache-on-disk=no anonymous=no } on-error={}";
        $lines[] = ":do { /ip firewall filter add chain=input action=drop protocol=tcp dst-port=8080 in-interface=\"{$safeUplink}\" comment=\"managed-by=dsbilling: Block External Web Proxy\" } on-error={}";
        $redirectTarget = self::escapeRouterOsString("{$billingBaseUrl}/bayar-tagihan");
        if ($isRosV6) {
            $lines[] = ":do { /ip proxy access add action=deny redirect-to=\"{$redirectTarget}\" comment=\"managed-by=dsbilling: Redirect Isolir\" } on-error={}";
        } else {
            // RouterOS memvalidasi sintaks seluruh baris sebelum dieksekusi; jangan gabungkan parameter v6 (redirect-to) di blok on-error v7.
            $lines[] = ":do { /ip proxy access add action=redirect action-data=\"{$redirectTarget}\" comment=\"managed-by=dsbilling: Redirect Isolir\" } on-error={}";
        }
        $lines[] = "";

        $lines[] = "# 4.3 Whitelist Billing & Payment Gateway";
        $lines[] = ":do { /ip firewall address-list add list=ISOLIR_WHITELIST address=\"{$billingDomain}\" comment=\"managed-by=dsbilling: Server\" } on-error={}";
        if ($radiusHost !== $billingDomain) {
            $lines[] = ":do { /ip firewall address-list add list=ISOLIR_WHITELIST address=\"{$radiusHost}\" comment=\"managed-by=dsbilling: Host IP\" } on-error={}";
        }
        foreach ([
            'app.midtrans.com' => 'Payment Midtrans',
            'api.midtrans.com' => 'Payment Midtrans API',
            'xendit.co' => 'Payment Xendit',
            'checkout.xendit.co' => 'Payment Xendit Checkout',
            'tripay.co.id' => 'Payment Tripay',
            'whatsapp.com' => 'WA',
            'whatsapp.net' => 'WA Net',
            'fonts.googleapis.com' => 'Fonts',
            'fonts.gstatic.com' => 'Fonts',
            'cdn.jsdelivr.net' => 'CDN',
        ] as $domain => $label) {
            $lines[] = ":do { /ip firewall address-list add list=ISOLIR_WHITELIST address=\"{$domain}\" comment=\"managed-by=dsbilling: {$label}\" } on-error={}";
        }
        $lines[] = "";

        $lines[] = "# 4.4 Redirect HTTP Port 80 Isolir ke Web Proxy internal";
        $lines[] = ":do { /ip firewall nat add chain=dstnat action=redirect to-ports=8080 protocol=tcp src-address-list=ISOLIR_LIST dst-address-list=!ISOLIR_WHITELIST dst-port=80 comment=\"managed-by=dsbilling: Redirect Isolir HTTP to Proxy\" } on-error={}";
        $lines[] = "";

        $lines[] = "# 4.5 Filter Rules: Allow Whitelist, Allow DNS (UDP/TCP), Fast Reject HTTPS, Drop Sisa Trafik";
        $lines[] = ":do { /ip firewall filter add chain=forward action=accept src-address-list=ISOLIR_LIST dst-address-list=ISOLIR_WHITELIST comment=\"managed-by=dsbilling: Allow Isolir Whitelist\" } on-error={}";
        $lines[] = ":do { /ip firewall filter add chain=forward action=accept protocol=udp src-address-list=ISOLIR_LIST dst-port=53 comment=\"managed-by=dsbilling: Allow Isolir DNS UDP\" } on-error={}";
        $lines[] = ":do { /ip firewall filter add chain=forward action=accept protocol=tcp src-address-list=ISOLIR_LIST dst-port=53 comment=\"managed-by=dsbilling: Allow Isolir DNS TCP\" } on-error={}";
        $lines[] = ":do { /ip firewall filter add chain=forward action=reject reject-with=tcp-reset protocol=tcp src-address-list=ISOLIR_LIST dst-address-list=!ISOLIR_WHITELIST dst-port=443 comment=\"managed-by=dsbilling: Fast Reject HTTPS Isolir\" } on-error={}";
        $lines[] = ":do { /ip firewall filter add chain=forward action=drop src-address-list=ISOLIR_LIST comment=\"managed-by=dsbilling: Drop other Isolir Traffic\" } on-error={}";
        $lines[] = "";
        $lines[] = "# 4.6 Walled Garden Hotspot (Akses Bebas Halaman Tagihan Tanpa Voucher)";
        $lines[] = ":do { /ip hotspot walled-garden add dst-host=\"*{$billingDomain}*\" comment=\"managed-by=dsbilling: Walled Garden Domain\" } on-error={}";
        $lines[] = ":do { /ip hotspot walled-garden ip add dst-address-list=ISOLIR_WHITELIST comment=\"managed-by=dsbilling: Walled Garden Whitelist\" } on-error={}";
        $lines[] = "";
        $moveTarget = $isRosV6 ? '0' : 'destination=0';
        $lines[] = "# 4.7 Prioritas Filter & NAT: Pindahkan dari bawah ke index 0 agar urutan tepat 0..4";
        $lines[] = ":do { /ip firewall filter move [find comment=\"managed-by=dsbilling: Drop other Isolir Traffic\"] {$moveTarget} } on-error={}";
        $lines[] = ":do { /ip firewall filter move [find comment=\"managed-by=dsbilling: Fast Reject HTTPS Isolir\"] {$moveTarget} } on-error={}";
        $lines[] = ":do { /ip firewall filter move [find comment=\"managed-by=dsbilling: Allow Isolir DNS TCP\"] {$moveTarget} } on-error={}";
        $lines[] = ":do { /ip firewall filter move [find comment=\"managed-by=dsbilling: Allow Isolir DNS UDP\"] {$moveTarget} } on-error={}";
        $lines[] = ":do { /ip firewall filter move [find comment=\"managed-by=dsbilling: Allow Isolir Whitelist\"] {$moveTarget} } on-error={}";
        $lines[] = ":do { /ip firewall nat move [find comment=\"managed-by=dsbilling: Redirect Isolir HTTP to Proxy\"] {$moveTarget} } on-error={}";
        $lines[] = "";

        if (!empty($options['callback_url'])) {
            $callbackBase = trim((string) $options['callback_url']);
            $callbackSep = str_contains($callbackBase, '?') ? '&' : '?';
            $callbackCertFlag = str_starts_with(strtolower($callbackBase), 'https://') ? ' check-certificate=no' : '';
            $lines[] = "# 5. Heartbeat / Callback Otomatis ke dsBilling (Update IP, Versi ROS, & Status Online)";
            if ($isVpn) {
                $lines[] = ":delay 3s";
            }
            $lines[] = ':local dsbRosVer [/system resource get version];';
            $lines[] = ':local dsbBoard [/system resource get board-name];';
            $lines[] = ':local dsbIdent [/system identity get name];';
            $lines[] = ":do { /tool fetch url=\"{$callbackBase}{$callbackSep}ros=\$dsbRosVer&board=\$dsbBoard&identity=\$dsbIdent\"{$callbackCertFlag} keep-result=no } on-error={}";
            $lines[] = "";
        }

        $lines[] = ":put \"==================================================\";";
        $lines[] = ":put \"[SUCCESS] Konfigurasi dsBilling Berhasil Diterapkan!\";";
        $lines[] = ":put \"==================================================\";";

        return implode("\n", $lines);
    }

    /**
     * Deteksi IP publik server billing (mengabaikan IP privat/NAT hypervisor seperti 10.x, 172.16-31.x, 192.168.x).
     */
    public static function resolvePublicIp(?string $rawHost = null, string $fallback = 'IP_SERVER_BILLING'): string
    {
        $isPublicIp = static fn (?string $ip): bool => !empty($ip)
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        $candidateHost = trim((string) ($rawHost ?: request()->getHost() ?: parse_url((string) config('app.url', ''), PHP_URL_HOST)));
        if ($isPublicIp($candidateHost)) {
            return $candidateHost;
        }

        if ($candidateHost !== '' && $candidateHost !== 'localhost') {
            try {
                $dnsRecords = @dns_get_record($candidateHost, DNS_A);
                if (!empty($dnsRecords[0]['ip']) && $isPublicIp($dnsRecords[0]['ip'])) {
                    return $dnsRecords[0]['ip'];
                }
            } catch (\Throwable $e) {
            }

            $resolved = @gethostbyname($candidateHost);
            if ($isPublicIp($resolved)) {
                return $resolved;
            }
        }

        $serverAddr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        if ($isPublicIp($serverAddr)) {
            return $serverAddr;
        }

        $cachedIp = \Illuminate\Support\Facades\Cache::get('server_public_ip');
        if ($isPublicIp($cachedIp)) {
            return (string) $cachedIp;
        }

        try {
            $ctx = stream_context_create(['http' => ['timeout' => 2]]);
            $res = trim((string) @file_get_contents('https://api.ipify.org', false, $ctx));
            if ($isPublicIp($res)) {
                \Illuminate\Support\Facades\Cache::put('server_public_ip', $res, 86400);
                return $res;
            }
        } catch (\Throwable $e) {
        }

        return $fallback;
    }
}
