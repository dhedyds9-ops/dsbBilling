<div class="space-y-4 pb-10">
  {{-- Header & Tab Navigation Card --}}
  <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100">Pengaturan Payment Gateway</h1>
        <div class="text-xs text-slate-500 dark:text-slate-400">Midtrans, Xendit, Duitku, Tripay, Manual Bank Transfer & e-Wallet</div>
      </div>
      <div class="flex items-center gap-2">
        @if ($savedStatus === 'saved')
          <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 text-xs font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">check</span>
            Tersimpan
          </span>
        @elseif ($savedStatus === 'error')
          <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 text-xs font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">error</span>
            Gagal Disimpan
          </span>
        @endif
        <span class="text-xs text-slate-400 dark:text-slate-500 italic hidden sm:inline">Simpan dilakukan per tab ↓</span>
      </div>
    </div>

    <div class="px-3 py-2 bg-slate-50/50 dark:bg-slate-900/30 overflow-x-auto no-scrollbar">
      <nav class="flex items-center gap-1.5 text-xs sm:text-sm font-medium min-w-max pb-0.5">
        @foreach(['midtrans'=>'Midtrans','xendit'=>'Xendit','duitku'=>'Duitku','tripay'=>'Tripay','ipaymu'=>'iPaymu','manual'=>'Bank Manual','ewallet'=>'e-Wallet Manual','general'=>'Umum'] as $k=>$l)
          <button type="button" wire:click="setActiveTab('{{$k}}')" class="whitespace-nowrap px-3 py-1.5 rounded-lg transition-colors {{ $activeTab===$k ? 'bg-indigo-600 text-white shadow-sm font-semibold' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200/60 dark:hover:bg-slate-700/60' }}">{{ $l }}</button>
        @endforeach
      </nav>
    </div>
  </div>

  @if (!empty($errorMessage))
    <div class="p-3 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 rounded-xl flex items-start gap-2 text-sm text-red-700 dark:text-red-300">
      <span class="material-symbols-outlined notranslate text-red-500 mt-0.5" style="font-size:18px">error</span>
      <div class="flex-1 font-medium">{{ $errorMessage }}</div>
    </div>
  @endif

  @if (!empty($successMessage))
    <div class="p-3 bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 rounded-xl flex items-start gap-2 text-sm text-emerald-700 dark:text-emerald-300">
      <span class="material-symbols-outlined notranslate text-emerald-500 mt-0.5" style="font-size:18px">check_circle</span>
      <div class="flex-1 font-medium">{{ $successMessage }}</div>
    </div>
  @endif

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-4 text-sm">
      @if($activeTab === 'general')
        <div wire:key="tab-pane-general" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 font-semibold text-slate-900 dark:text-slate-100">Pengaturan Umum Payment</div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mode</label><select wire:model="general.mode" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm dark:bg-slate-900 dark:text-slate-100"><option value="sandbox">Sandbox</option><option value="production">Production</option></select></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Default Expiry (jam)</label><input type="number" wire:model="general.default_expiry_hours" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Invoice Prefix</label><input type="text" wire:model="general.invoice_prefix" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Min. Topup (Rp)</label><input type="number" wire:model="general.minimum_topup_min_amount" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Success URL</label><input type="text" wire:model="general.success_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Pending URL</label><input type="text" wire:model="general.pending_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Error URL</label><input type="text" wire:model="general.error_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Webhook Base URL (untuk Callback / Notification)</label><input type="url" wire:model="general.webhook_base_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100" placeholder="https://billing.domain.com/api/v1/pg/"></div>
            <div class="md:col-span-2 flex flex-wrap items-center gap-6">
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="general.auto_confirm_payment" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Auto-confirm on Valid Callback</label>
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="general.send_receipt_on_success" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Kirim WA/Email Tanda Terima</label>
            </div>
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:click="saveGeneral" wire:loading.attr="disabled" wire:target="saveGeneral" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveGeneral" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveGeneral" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveGeneral">Simpan Pengaturan Umum</span>
                <span wire:loading wire:target="saveGeneral">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'midtrans')
        @php
          $mEnv = $midtrans['environment'] ?? 'sandbox';
        @endphp
        <div wire:key="tab-pane-midtrans" x-data="{ env: '{{ $mEnv }}' }" x-init="env = '{{ $mEnv }}'" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-900 dark:text-slate-100">Midtrans (Pembayaran Indonesia)</span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $mEnv === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}"
                    :class="env === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'"
                    x-text="'Mode Aktif: ' + env.toUpperCase()">
                Mode Aktif: {{ strtoupper($mEnv) }}
              </span>
            </div>
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
              <input type="checkbox" wire:model="midtrans.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
              Aktifkan Midtrans
            </label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            {{-- Mode Midtrans (Radio Buttons) --}}
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1.5">Mode Midtrans</label>
              <div class="grid grid-cols-2 gap-2 sm:gap-3">
                <label class="relative flex items-center gap-2 sm:gap-2.5 p-2 sm:p-2.5 rounded-lg border cursor-pointer transition-all {{ $mEnv === 'sandbox' ? 'border-amber-500 bg-amber-500/10 text-amber-900 dark:text-amber-200 ring-1 ring-amber-500' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 bg-white dark:bg-slate-900/60 text-slate-700 dark:text-slate-300' }}"
                       :class="env === 'sandbox' ? 'border-amber-500 bg-amber-500/10 text-amber-900 dark:text-amber-200 ring-1 ring-amber-500' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 bg-white dark:bg-slate-900/60 text-slate-700 dark:text-slate-300'">
                  <input type="radio" 
                         name="midtrans_environment" 
                         value="sandbox" 
                         wire:model.live="midtrans.environment" 
                         @change="env = 'sandbox'" 
                         class="text-amber-600 focus:ring-amber-500 border-slate-300 dark:border-slate-600 dark:bg-slate-900 cursor-pointer">
                  <div class="flex flex-col min-w-0">
                    <span class="text-xs font-bold leading-tight flex items-center gap-1.5">
                      <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                      <span class="truncate">Sandbox</span>
                    </span>
                    <span class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Uji Coba / Testing</span>
                  </div>
                </label>

                <label class="relative flex items-center gap-2 sm:gap-2.5 p-2 sm:p-2.5 rounded-lg border cursor-pointer transition-all {{ $mEnv === 'production' ? 'border-emerald-500 bg-emerald-500/10 text-emerald-900 dark:text-emerald-200 ring-1 ring-emerald-500' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 bg-white dark:bg-slate-900/60 text-slate-700 dark:text-slate-300' }}"
                       :class="env === 'production' ? 'border-emerald-500 bg-emerald-500/10 text-emerald-900 dark:text-emerald-200 ring-1 ring-emerald-500' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600 bg-white dark:bg-slate-900/60 text-slate-700 dark:text-slate-300'">
                  <input type="radio" 
                         name="midtrans_environment" 
                         value="production" 
                         wire:model.live="midtrans.environment" 
                         @change="env = 'production'" 
                         class="text-emerald-600 focus:ring-emerald-500 border-slate-300 dark:border-slate-600 dark:bg-slate-900 cursor-pointer">
                  <div class="flex flex-col min-w-0">
                    <span class="text-xs font-bold leading-tight flex items-center gap-1.5">
                      <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                      <span class="truncate">Production</span>
                    </span>
                    <span class="text-[10px] sm:text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Live Transaksi</span>
                  </div>
                </label>
              </div>
            </div>

            {{-- Merchant ID --}}
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Merchant ID</label>
              <input type="text" wire:model="midtrans.merchant_id" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100" placeholder="Contoh: G123456789">
            </div>

            {{-- Server Key Sandbox (Tampil saat Sandbox) --}}
            <div x-show="env === 'sandbox'" 
                 @if($mEnv !== 'sandbox') style="display: none;" @endif>
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                Server Key Sandbox <span class="text-amber-500 font-normal text-[11px]">(Testing)</span>
              </label>
              <div class="relative" x-data="{ showKey: false }">
                <input :type="showKey ? 'text' : 'password'" 
                       wire:model="midtrans.server_key_sandbox" 
                       class="w-full pl-3 pr-9 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs focus:ring-1 focus:ring-amber-500 focus:border-amber-500" 
                       placeholder="SB-Mid-server-...">
                <button type="button" 
                        @click="showKey = !showKey" 
                        class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" 
                        tabindex="-1"
                        title="Tampilkan / Sembunyikan Key">
                  <span class="material-symbols-outlined text-[18px]" x-text="showKey ? 'visibility_off' : 'visibility'">visibility</span>
                </button>
              </div>
            </div>

            {{-- Client Key Sandbox (Tampil saat Sandbox) --}}
            <div x-show="env === 'sandbox'" 
                 @if($mEnv !== 'sandbox') style="display: none;" @endif>
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                Client Key Sandbox <span class="text-amber-500 font-normal text-[11px]">(Testing)</span>
              </label>
              <input type="text" wire:model="midtrans.client_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs focus:ring-1 focus:ring-amber-500 focus:border-amber-500" placeholder="SB-Mid-client-...">
            </div>

            {{-- Server Key Production (Tampil saat Production) --}}
            <div x-show="env === 'production'" 
                 @if($mEnv !== 'production') style="display: none;" @endif>
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                Server Key Production <span class="text-emerald-500 font-normal text-[11px]">(Live)</span>
              </label>
              <div class="relative" x-data="{ showKey: false }">
                <input :type="showKey ? 'text' : 'password'" 
                       wire:model="midtrans.server_key_production" 
                       class="w-full pl-3 pr-9 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500" 
                       placeholder="Mid-server-...">
                <button type="button" 
                        @click="showKey = !showKey" 
                        class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" 
                        tabindex="-1"
                        title="Tampilkan / Sembunyikan Key">
                  <span class="material-symbols-outlined text-[18px]" x-text="showKey ? 'visibility_off' : 'visibility'">visibility</span>
                </button>
              </div>
            </div>

            {{-- Client Key Production (Tampil saat Production) --}}
            <div x-show="env === 'production'" 
                 @if($mEnv !== 'production') style="display: none;" @endif>
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">
                Client Key Production <span class="text-emerald-500 font-normal text-[11px]">(Live)</span>
              </label>
              <input type="text" wire:model="midtrans.client_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500" placeholder="Mid-client-...">
            </div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Expiry (satuan)</label><select wire:model="midtrans.expiry_unit" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm dark:bg-slate-900 dark:text-slate-100"><option value="minute">Menit</option><option value="hour">Jam</option><option value="day">Hari</option></select></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Durasi Expiry</label><input type="number" wire:model="midtrans.expiry_duration" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div class="md:col-span-2 flex flex-wrap items-center gap-4">
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="midtrans.enable_3ds" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Enable 3DS Credit Card</label>
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="midtrans.custom_expiry" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Custom Expiry</label>
            </div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Enabled Payment Channels</div>
              <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                @foreach(['bank_transfer'=>'Bank Transfer','credit_card'=>'Credit Card','ewallet'=>'e-Wallet','qris'=>'QRIS','direct_debit'=>'Direct Debit','store'=>'Indomaret/Alfamart','cardless_credit'=>'Cardless (Kredivo/Akulaku)'] as $k=>$l)
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-2 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="midtrans.enabled_channels.{{$k}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $l }}</label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:click="saveMidtrans" wire:loading.attr="disabled" wire:target="saveMidtrans" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveMidtrans" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveMidtrans" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveMidtrans">Simpan Midtrans</span>
                <span wire:loading wire:target="saveMidtrans">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'xendit')
        <div wire:key="tab-pane-xendit" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-900 dark:text-slate-100">Xendit Payment Gateway</span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ ($xendit['environment'] ?? $general['mode']) === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                Mode Aktif: {{ strtoupper($xendit['environment'] ?? $general['mode']) }}
              </span>
            </div>
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="xendit.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktifkan Xendit</label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mode Xendit</label>
              <select wire:model.live="xendit.environment" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm font-semibold">
                <option value="sandbox">Sandbox (Testing / Uji Coba)</option>
                <option value="production">Production (Live / Transaksi Nyata)</option>
              </select>
            </div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Secret Key Sandbox</label><input type="password" wire:model="xendit.secret_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Secret Key Production</label><input type="password" wire:model="xendit.secret_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Public Key Sandbox</label><input type="text" wire:model="xendit.public_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Public Key Production</label><input type="text" wire:model="xendit.public_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Webhook Verify Token</label><input type="password" wire:model="xendit.webhook_token" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Virtual Account Banks</div>
              <div class="grid grid-cols-3 gap-1.5">
                @foreach(array_keys($xendit['va_banks']) as $b)
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="xendit.va_banks.{{$b}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $b }}</label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">e-Wallet Providers</div>
              <div class="grid grid-cols-3 gap-1.5">
                @foreach(array_keys($xendit['ewallet_providers']) as $p)
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="xendit.ewallet_providers.{{$p}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $p }}</label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Retail Outlets</div>
              <div class="grid grid-cols-3 gap-1.5">
                @foreach(array_keys($xendit['retail_providers']) as $p)
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="xendit.retail_providers.{{$p}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $p }}</label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:click="saveXendit" wire:loading.attr="disabled" wire:target="saveXendit" class="px-5 py-2 text-sm bg-lime-600 hover:bg-lime-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveXendit" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveXendit" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveXendit">Simpan Xendit</span>
                <span wire:loading wire:target="saveXendit">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'duitku')
        <div wire:key="tab-pane-duitku" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-900 dark:text-slate-100">Duitku (PT. Dukita Indonesia)</span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ ($duitku['environment'] ?? $general['mode']) === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                Mode Aktif: {{ strtoupper($duitku['environment'] ?? $general['mode']) }}
              </span>
            </div>
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="duitku.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktifkan Duitku</label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mode Duitku</label>
              <select wire:model.live="duitku.environment" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm font-semibold">
                <option value="sandbox">Sandbox (Testing / Uji Coba)</option>
                <option value="production">Production (Live / Transaksi Nyata)</option>
              </select>
            </div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Merchant Code</label><input type="text" wire:model="duitku.merchant_code" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Expiry Period (menit)</label><input type="number" wire:model="duitku.expiry_period" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Sandbox</label><input type="password" wire:model="duitku.api_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Production</label><input type="password" wire:model="duitku.api_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Callback URL</label><input type="text" wire:model="duitku.callback_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Return URL</label><input type="text" wire:model="duitku.return_url" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs"></div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Aktif Channels (Kode Duitku)</div>
              @php $duitkuLabels = ['VC'=>'Kartu Kredit','M2'=>'Mandiri VA','BT'=>'Permata VA','B1'=>'CIMB VA','I1'=>'BNI VA','VA'=>'Maybank VA','A1'=>'Alfamart','DN'=>'DANA','OV'=>'OVO','SFP'=>'ShopeePay','LA'=>'LinkAja','GR'=>'GrabPay','NQ'=>'DOKU Wallet','QR'=>'QRIS','FT'=>'Pegadaian/Pos']; @endphp
              <div class="grid grid-cols-2 md:grid-cols-4 gap-1.5">
                @foreach(array_keys($duitku['enabled_channels']) as $p)
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40">
                    <input type="checkbox" wire:model="duitku.enabled_channels.{{$p}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                    <span><span class="font-mono font-bold">{{ $p }}</span> <span class="text-slate-400 dark:text-slate-500">· {{ $duitkuLabels[$p] ?? $p }}</span></span>
                  </label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:click="saveDuitku" wire:loading.attr="disabled" wire:target="saveDuitku" class="px-5 py-2 text-sm bg-orange-600 hover:bg-orange-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveDuitku" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveDuitku" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveDuitku">Simpan Duitku</span>
                <span wire:loading wire:target="saveDuitku">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'tripay')
        <div wire:key="tab-pane-tripay" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-900 dark:text-slate-100">Tripay (PT. Lini Masa Triyas)</span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ ($tripay['environment'] ?? $general['mode']) === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                Mode Aktif: {{ strtoupper($tripay['environment'] ?? $general['mode']) }}
              </span>
            </div>
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:key="tripay_enabled_chk" wire:model="tripay.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktifkan Tripay</label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mode Tripay</label>
              <select wire:key="tripay_env_sel" wire:model.live="tripay.environment" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm font-semibold">
                <option value="sandbox">Sandbox (Testing / Uji Coba)</option>
                <option value="production">Production (Live / Transaksi Nyata)</option>
              </select>
            </div>
            @if(($tripay['environment'] ?? 'sandbox') === 'sandbox')
              {{-- Kredensial Sandbox hanya tampil saat mode aktif = Sandbox --}}
              <div class="md:col-span-2 mt-1"><div class="text-xs font-bold uppercase tracking-wide text-amber-700 dark:text-amber-300">Kredensial Sandbox (Uji Coba)</div></div>
              <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Merchant Code (Sandbox)</label><input type="text" autocomplete="off" spellcheck="false" wire:key="tripay_merchant_code_sandbox_txt" wire:model="tripay.merchant_code_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
              <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Private Key (Sandbox)</label><input type="password" autocomplete="new-password" spellcheck="false" wire:key="tripay_private_key_sandbox_txt" wire:model="tripay.private_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
              <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Sandbox</label><input type="password" autocomplete="new-password" spellcheck="false" wire:key="tripay_sandbox_key_txt" wire:model="tripay.api_key_sandbox" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            @else
              {{-- Kredensial Production hanya tampil saat mode aktif = Production --}}
              <div class="md:col-span-2 mt-1"><div class="text-xs font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Kredensial Production (Live)</div></div>
              <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Merchant Code (Production)</label><input type="text" autocomplete="off" spellcheck="false" wire:key="tripay_merchant_code_production_txt" wire:model="tripay.merchant_code_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
              <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Private Key (Production)</label><input type="password" autocomplete="new-password" spellcheck="false" wire:key="tripay_private_key_production_txt" wire:model="tripay.private_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
              <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Production</label><input type="password" autocomplete="new-password" spellcheck="false" wire:key="tripay_prod_key_txt" wire:model="tripay.api_key_production" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            @endif
            <div class="md:col-span-2 p-3 bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800/50 rounded-md text-[11px] leading-relaxed text-blue-900 dark:text-blue-200">
              Merchant Code dan Private Key <b>berbeda</b> antara Sandbox dan Production — isi kredensial kedua mode secara terpisah. Mode aktif saat ini: <b>{{ strtoupper($tripay['environment'] ?? $general['mode']) }}</b>. Ambil Merchant Code &amp; Private Key <b>mode {{ strtoupper($tripay['environment'] ?? $general['mode']) }}</b> persis dari Dashboard Tripay &rarr; API &amp; Integrasi &rarr; Merchant &rarr; Detail. <b>Catatan penting:</b> tombol <b>Cek Koneksi Tripay</b> hanya memvalidasi <b>API Key</b>; Merchant Code &amp; Private Key tidak ikut diuji, sehingga status “Koneksi OK” belum menjamin signature transaksi valid. Bila transaksi gagal dengan pesan “Signature … tidak valid”, berarti Merchant Code/Private Key mode aktif salah.
            </div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Expiry Hours</label><input type="number" wire:key="tripay_expiry_txt" wire:model="tripay.expiry_hours" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            @php
              $tripayCallbackUrl = !empty($tripay['callback_url']) ? $tripay['callback_url'] : url('/api/payment/webhook/tripay/' . md5(config('app.key') . 'tripay'));
            @endphp
            <div class="md:col-span-2" x-data="{ copied: false }">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Callback / Webhook URL</label>
              <div class="flex items-stretch gap-2">
                <input type="text"
                       x-ref="tripayCallbackInput"
                       wire:key="tripay_callback_txt"
                       readonly
                       value="{{ $tripayCallbackUrl }}"
                       onclick="this.select()"
                       class="flex-1 min-w-0 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-slate-50 dark:bg-slate-900/50 text-slate-600 dark:text-slate-300 font-mono text-xs cursor-text select-all">
                <button type="button"
                        @click="navigator.clipboard && navigator.clipboard.writeText($refs.tripayCallbackInput.value); copied = true; setTimeout(() => copied = false, 2000)"
                        class="shrink-0 px-3 py-2 text-xs font-medium rounded-md border border-slate-200 dark:border-slate-700 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 inline-flex items-center gap-1 transition-colors">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:15px" x-text="copied ? 'check' : 'content_copy'">content_copy</span>
                  <span x-text="copied ? 'Tersalin' : 'Salin URL'">Salin URL</span>
                </button>
              </div>
              <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                Salin URL ini ke <b>Dashboard Tripay &rarr; Merchant &rarr; URL Callback</b>. Endpoint memverifikasi <code class="font-mono">X-Callback-Event: payment_status</code>, <code class="font-mono">X-Callback-Signature</code> (HMAC-SHA256 dengan Private Key), dan mengembalikan <code class="font-mono">{"success": true}</code>.
              </p>
            </div>
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Aktif Channels (Tripay Kode)</div>
              <div class="grid grid-cols-2 md:grid-cols-4 gap-1.5">
                @foreach(array_keys($tripay['enabled_channels']) as $p)
                  <label wire:key="tripay_channel_{{$p}}" class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="tripay.enabled_channels.{{$p}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $p }}</label>
                @endforeach
              </div>
            </div>
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:key="tripay_save_btn" wire:click="saveTripay" wire:loading.attr="disabled" wire:target="saveTripay" class="px-5 py-2 text-sm bg-rose-600 hover:bg-rose-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveTripay" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveTripay" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveTripay">Simpan Tripay</span>
                <span wire:loading wire:target="saveTripay">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'ipaymu')
        <div wire:key="tab-pane-ipaymu" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-900 dark:text-slate-100">iPaymu Payment Gateway</span>
              <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ ($ipaymu['environment'] ?? $general['mode']) === 'production' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">
                Mode Aktif: {{ strtoupper($ipaymu['environment'] ?? $general['mode']) }}
              </span>
            </div>
            <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:key="ipaymu_enabled_chk" wire:model="ipaymu.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktifkan iPaymu</label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <div class="md:col-span-2">
              <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mode iPaymu</label>
              <select wire:key="ipaymu_env_sel" wire:model.live="ipaymu.environment" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm font-semibold">
                <option value="sandbox">Sandbox (Testing / Uji Coba)</option>
                <option value="production">Production (Live / Transaksi Nyata)</option>
              </select>
            </div>
            <div class="md:col-span-2 p-3.5 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/50 rounded-lg text-xs text-amber-900 dark:text-amber-200 shadow-xs">
              <div class="flex items-start gap-2.5">
                <span class="material-symbols-outlined notranslate text-amber-600 dark:text-amber-400 shrink-0 text-lg mt-0.5" translate="no">shield</span>
                <div class="space-y-1.5 w-full">
                  <div class="font-bold text-amber-900 dark:text-amber-100 flex items-center justify-between">
                    <span>KEAMANAN IP WHITELIST IPAYMU (MODE PRODUCTION)</span>
                  </div>
                  <p class="leading-relaxed text-slate-700 dark:text-slate-300">
                    Untuk mode <b>Production (Live)</b>, iPaymu mewajibkan IP Publik server Anda didaftarkan di <b>Dashboard iPaymu (my.ipaymu.com) &rarr; Integrasi API &rarr; IP Terdaftar</b>.
                  </p>
                  <div class="pt-1.5 flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">IP Publik Server Anda:</span>
                    <span class="font-mono font-bold text-xs bg-white dark:bg-slate-900 px-2.5 py-1 rounded border border-amber-300 dark:border-amber-700 text-indigo-700 dark:text-indigo-300 select-all tracking-wider shadow-xs">
                      {{ $this->getServerPublicIp() }}
                    </span>
                    <button type="button" 
                            onclick="navigator.clipboard && navigator.clipboard.writeText('{{ $this->getServerPublicIp() }}'); alert('IP Publik server disalin: {{ $this->getServerPublicIp() }}');"
                            class="px-2 py-1 text-[11px] font-semibold bg-amber-200/80 hover:bg-amber-300 dark:bg-amber-900/60 dark:hover:bg-amber-900 text-amber-900 dark:text-amber-200 rounded transition-colors inline-flex items-center gap-1">
                      <span class="material-symbols-outlined notranslate text-xs" translate="no">content_copy</span>
                      Salin IP
                    </button>
                  </div>
                  <p class="text-[11px] text-amber-800 dark:text-amber-400 mt-1 italic">
                    &bull; Daftarkan IP di atas ke menu <b>IP Baru</b> di Dashboard iPaymu &rarr; Submit. Setelah itu transaksi pembayaran akan langsung berjalan normal.
                  </p>
                </div>
              </div>
            </div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">VA Number</label><input type="text" wire:key="ipaymu_va_number_txt" wire:model="ipaymu.va_number" placeholder="Contoh: 0000001234567890" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Callback / Webhook URL (notifyUrl)</label><input type="text" wire:key="ipaymu_callback_txt" readonly value="{{ $ipaymu['callback_url'] ?? url('/api/payment/webhook/ipaymu/' . md5(config('app.key') . 'ipaymu')) }}" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-slate-50 dark:bg-slate-900/50 text-slate-600 dark:text-slate-300 font-mono text-xs cursor-text"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Sandbox</label><input type="password" wire:key="ipaymu_sandbox_key_txt" wire:model="ipaymu.api_key_sandbox" placeholder="API Key dari Dashboard Sandbox iPaymu" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">API Key Production</label><input type="password" wire:key="ipaymu_prod_key_txt" wire:model="ipaymu.api_key_production" placeholder="API Key dari Dashboard Production (my.ipaymu.com)" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
            
            <div class="md:col-span-2">
              <div class="text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Aktif Channels (iPaymu)</div>
              <div class="grid grid-cols-2 md:grid-cols-4 gap-1.5">
                @foreach(array_keys($ipaymu['enabled_channels']) as $p)
                  <label wire:key="ipaymu_channel_{{$p}}" class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300 p-1.5 rounded bg-slate-50 dark:bg-slate-700/40"><input type="checkbox" wire:model="ipaymu.enabled_channels.{{$p}}" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> {{ $p }}</label>
                @endforeach
              </div>
            </div>
            
            <div class="md:col-span-2 flex justify-end pt-2 border-t border-slate-100 dark:border-slate-700">
              <button type="button" wire:key="ipaymu_save_btn" wire:click="saveIpaymu" wire:loading.attr="disabled" wire:target="saveIpaymu" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveIpaymu" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveIpaymu" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveIpaymu">Simpan iPaymu</span>
                <span wire:loading wire:target="saveIpaymu">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'manual')
        <div wire:key="tab-pane-manual" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <span class="font-semibold text-slate-900 dark:text-slate-100">Rekening Bank Manual (Transfer)</span>
            <div class="flex items-center gap-4">
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="manualBank.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktifkan</label>
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="manualBank.require_attachment" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Wajib bukti transfer</label>
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="manualBank.auto_approve_manual" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Auto-approve</label>
              <button type="button" wire:click="addBankAccount" class="text-xs px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 transition-colors text-white inline-flex items-center gap-1">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">add</span>
                Tambah Rekening
              </button>
            </div>
          </div>
          <div class="p-4 space-y-3 bg-slate-50 dark:bg-slate-900/10">
            @foreach($manualBank['accounts'] ?? [] as $i => $ac)
              <div class="grid grid-cols-12 gap-2 items-center" wire:key="bank-{{$i}}">
                <div class="col-span-3"><input type="text" wire:model="manualBank.accounts.{{$i}}.bank_name" placeholder="BCA / Mandiri" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 uppercase"></div>
                <div class="col-span-3"><input type="text" wire:model="manualBank.accounts.{{$i}}.account_number" placeholder="No Rekening" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono"></div>
                <div class="col-span-5"><input type="text" wire:model="manualBank.accounts.{{$i}}.account_holder" placeholder="Atas Nama" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100"></div>
                <div class="col-span-1 flex items-center gap-1 justify-end">
                  <label class="inline-flex text-xs"><input type="checkbox" wire:model="manualBank.accounts.{{$i}}.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"></label>
                  <button type="button" wire:click="removeBankAccount({{$i}})" class="p-1 text-slate-400 hover:text-red-600 transition-colors"><span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">close</span></button>
                </div>
              </div>
            @endforeach
            <div class="flex justify-end pt-2 border-t border-slate-200 dark:border-slate-700">
              <button type="button" wire:click="saveManualTransfer" wire:loading.attr="disabled" wire:target="saveManualTransfer" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveManualTransfer" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveManualTransfer" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveManualTransfer">Simpan Rekening Bank</span>
                <span wire:loading wire:target="saveManualTransfer">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>

      @elseif($activeTab === 'ewallet')
        <div wire:key="tab-pane-ewallet" class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
          <div class="px-4 py-3 border-y border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between flex-wrap gap-2">
            <span class="font-semibold text-slate-900 dark:text-slate-100">e-Wallet Manual (GoPay / OVO / DANA / ShopeePay)</span>
            <div class="flex items-center gap-4">
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="ewalletManual.require_attachment" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Wajib bukti</label>
              <button type="button" wire:click="addEwallet" class="text-xs px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 transition-colors text-white inline-flex items-center gap-1">
                <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">add</span>
                Tambah
              </button>
            </div>
          </div>
          <div class="p-4 space-y-3 bg-slate-50 dark:bg-slate-900/10">
            @foreach($ewalletManual['providers'] ?? [] as $i => $ew)
              <div class="grid grid-cols-12 gap-2 items-center" wire:key="ewallet-{{$i}}">
                <div class="col-span-3"><input type="text" wire:model="ewalletManual.providers.{{$i}}.name" placeholder="GOPAY / OVO" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 uppercase dark:bg-slate-900 dark:text-slate-100"></div>
                <div class="col-span-3"><input type="text" wire:model="ewalletManual.providers.{{$i}}.number" placeholder="Nomor / ID" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
                <div class="col-span-5"><input type="text" wire:model="ewalletManual.providers.{{$i}}.holder" placeholder="Atas Nama" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
                <div class="col-span-1 flex items-center gap-1 justify-end">
                  <label class="inline-flex text-xs"><input type="checkbox" wire:model="ewalletManual.providers.{{$i}}.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"></label>
                  <button type="button" wire:click="removeEwallet({{$i}})" class="p-1 text-slate-400 hover:text-red-600 transition-colors"><span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">close</span></button>
                </div>
              </div>
            @endforeach
            <div class="flex justify-end pt-2 border-t border-slate-200 dark:border-slate-700">
              <button type="button" wire:click="saveEwallet" wire:loading.attr="disabled" wire:target="saveEwallet" class="px-5 py-2 text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-md font-medium inline-flex items-center gap-1.5 transition-colors disabled:opacity-60">
                <span wire:loading.remove wire:target="saveEwallet" class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
                <span wire:loading wire:target="saveEwallet" class="material-symbols-outlined notranslate animate-spin" translate="no" style="font-size:16px">sync</span>
                <span wire:loading.remove wire:target="saveEwallet">Simpan e-Wallet</span>
                <span wire:loading wire:target="saveEwallet">Menyimpan...</span>
              </button>
            </div>
          </div>
        </div>
      @endif
    </div>

    <aside class="space-y-4">
        @if(in_array($activeTab, ['midtrans','xendit','tripay','ipaymu']))
          <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
            <div class="font-semibold text-slate-900 dark:text-slate-100 mb-2 flex items-center gap-1.5">
              <span class="material-symbols-outlined notranslate text-indigo-600" translate="no" style="font-size:16px">account_balance_wallet</span>
              Test Balance / Info Saldo
            </div>
            <div class="space-y-1.5">
              @if($activeTab==='midtrans')
                <button wire:click="testMidtransBalance" wire:loading.attr="disabled" wire:target="testMidtransBalance" class="w-full px-3 py-1.5 text-xs bg-indigo-600 hover:bg-indigo-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors disabled:opacity-60">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">monitoring</span>
                  Cek Koneksi Midtrans
                </button>
              @elseif($activeTab==='xendit')
                <button wire:click="testXenditBalance" wire:loading.attr="disabled" wire:target="testXenditBalance" class="w-full px-3 py-1.5 text-xs bg-lime-600 hover:bg-lime-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors disabled:opacity-60">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">monitoring</span>
                  Cek Koneksi Xendit
                </button>
              @elseif($activeTab==='tripay')
                <button wire:click="testTripayBalance" wire:loading.attr="disabled" wire:target="testTripayBalance" class="w-full px-3 py-1.5 text-xs bg-rose-600 hover:bg-rose-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors disabled:opacity-60">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">monitoring</span>
                  Cek Koneksi Tripay
                </button>
              @elseif($activeTab==='ipaymu')
                <button wire:click="testIpaymuBalance" wire:loading.attr="disabled" wire:target="testIpaymuBalance" class="w-full px-3 py-1.5 text-xs bg-blue-600 hover:bg-blue-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors disabled:opacity-60">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">monitoring</span>
                  Cek Koneksi iPaymu
                </button>
              @endif
            </div>
            {{-- ✅ Fixed: balanceInfo sekarang di dalam card, bukan di luar --}}
            @if($balanceInfo)
              <div class="mt-3 p-2 rounded border text-[11px] font-mono whitespace-pre-wrap break-words max-h-40 overflow-auto bg-slate-50 dark:bg-slate-700/40 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200">{{ $balanceInfo }}</div>
            @endif
          </div>
        @endif

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
        <div class="font-semibold text-slate-900 dark:text-slate-100 mb-2">Mode PG Aktif</div>
        <div class="space-y-1.5 text-xs">
          @php
            $pgs = [
              ['midtrans.enabled', 'Midtrans', $midtrans['enabled'] ?? false],
              ['xendit.enabled', 'Xendit', $xendit['enabled'] ?? false],
              ['duitku.enabled', 'Duitku', $duitku['enabled'] ?? false],
              ['tripay.enabled', 'Tripay', $tripay['enabled'] ?? false],
              ['ipaymu.enabled', 'iPaymu', $ipaymu['enabled'] ?? false],
              ['manual.enabled', 'Bank Transfer', $manualBank['enabled'] ?? false],
              ['ewallet', 'e-Wallet Manual', $ewalletManual['enabled'] ?? false],
            ];
          @endphp
          @foreach($pgs as [$k,$l,$on])
            <div class="flex items-center justify-between">
              <span class="text-slate-700 dark:text-slate-200">{{ $l }}</span>
              <span class="inline-flex items-center gap-1 {{ $on ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-400' }}">
                <span class="inline-block w-2 h-2 rounded-full {{ $on ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                {{ $on ? 'AKTIF' : 'OFF' }}
              </span>
            </div>
          @endforeach
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
        <div class="font-semibold text-slate-900 dark:text-slate-100 mb-2">Status Simpan</div>
        @if($savedStatus)
          <div class="inline-flex items-center gap-1.5 px-2 py-1 rounded bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs">Berhasil disimpan pada {{ now()->format('d/m/Y H:i:s') }}</div>
        @else
          <div class="text-xs text-slate-500 dark:text-slate-400">Belum ada perubahan disimpan.</div>
        @endif
      </div>
    </aside>
  </div>
</div>
