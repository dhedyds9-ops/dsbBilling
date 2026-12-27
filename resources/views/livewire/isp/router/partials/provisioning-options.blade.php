<div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-xl border border-slate-200 dark:border-slate-700 space-y-3">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Metode Koneksi Router ke Server dsBilling</label>
        <button type="button" wire:click="regenerateProvisioningApiCredentials" class="text-xs text-indigo-600 dark:text-indigo-400 hover:underline font-semibold inline-flex items-center gap-1 cursor-pointer">
            <span class="material-symbols-outlined notranslate text-[14px]" translate="no">vpn_key</span>
            Buat Akun API Baru (api.dsb.*)
        </button>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <label class="flex items-center gap-2.5 p-2 rounded-lg border cursor-pointer transition-colors {{ $provisioningMode === 'public' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 font-bold' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 bg-white dark:bg-slate-800' }}">
            <input type="radio" wire:model.live="provisioningMode" value="public" class="text-indigo-600">
            <div class="text-xs">
                <div>IP Publik / Jaringan Lokal</div>
                <div class="text-[10px] font-normal text-slate-500">RADIUS langsung ke IP VPS ({{ $provisioningHost }})</div>
            </div>
        </label>
        <label class="flex items-center gap-2.5 p-2 rounded-lg border cursor-pointer transition-colors {{ $provisioningMode === 'vpn' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 font-bold' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 bg-white dark:bg-slate-800' }}">
            <input type="radio" wire:model.live="provisioningMode" value="vpn" class="text-indigo-600">
            <div class="text-xs">
                <div>VPN dsBilling (Tanpa IP Publik)</div>
                <div class="text-[10px] font-normal text-slate-500">RADIUS privat lewat tunnel (10.200.0.1)</div>
            </div>
        </label>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-2 border-t border-slate-200 dark:border-slate-700">
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Versi RouterOS</label>
            <select wire:model.live="provisioningVersion" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-bold text-slate-900 dark:text-slate-100">
                <option value="v7">RouterOS v7 (Default)</option>
                <option value="v6">RouterOS v6</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Interface WAN / Uplink</label>
            <input type="text" wire:model.live="provisioningUplink" placeholder="ether1" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-900 dark:text-slate-100">
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $provisioningMode === 'vpn' ? 'Host/IP VPS Endpoint' : 'Host/IP RADIUS Server' }}</label>
            <input type="text" wire:model.live="provisioningHost" placeholder="winets.dsbill.web.id" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-900 dark:text-slate-100">
        </div>
    </div>

    @if($provisioningMode === 'vpn')
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2 border-t border-slate-200 dark:border-slate-700">
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Protokol Tunnel VPN</label>
            <select wire:model.live="provisioningVpnProtocol" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold text-slate-900 dark:text-slate-100">
                <option value="openvpn">OpenVPN TCP 1194 (Direkomendasikan)</option>
                <option value="pptp">PPTP (Legacy)</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">IP Tunnel Router (RADIUS src-address)</label>
            <input type="text" wire:model.live="provisioningVpnIp" placeholder="10.200.0.6" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-900 dark:text-slate-100">
        </div>
    </div>

    <div class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-2.5">
        <label class="flex items-start gap-2 cursor-pointer">
            <input type="checkbox" wire:model.live="provisioningVpnFailover" class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
            <div class="text-xs">
                <span class="font-semibold text-slate-800 dark:text-slate-200">Aktifkan Failover VPN L2TP + Scheduler Anti-Flapping</span>
                <p class="text-[10px] text-slate-500 dark:text-slate-400">Menambahkan interface cadangan <code class="font-mono">dsb-vpn-backup</code> (L2TP) &amp; scheduler cek ping tiap 30 detik (pindah setelah 3× gagal berturut-turut).</p>
            </div>
        </label>

        @if($provisioningVpnFailover)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pl-6">
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Host/IP VPS Cadangan L2TP <span class="font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" wire:model.live.debounce.400ms="provisioningFallbackHost" placeholder="Kosong = VPS sama ({{ $provisioningHost }})" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-900 dark:text-slate-100">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">IPsec Secret L2TP <span class="font-normal text-slate-400">(Opsional)</span></label>
                <input type="text" wire:model.live.debounce.400ms="provisioningFallbackIpsecSecret" placeholder="Kosong = tanpa IPsec" class="w-full px-2.5 py-1.5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-900 dark:text-slate-100">
            </div>
        </div>
        @endif
    </div>
    @endif
</div>
