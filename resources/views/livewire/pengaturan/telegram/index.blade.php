<div class="space-y-4 pb-10">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-800 p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-sky-50 dark:bg-sky-900/40 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined notranslate" style="font-size:22px">send</span>
      </div>
      <div>
        <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100">Pengaturan Telegram</h1>
        <div class="text-xs text-slate-500 dark:text-slate-400">Bot Telegram untuk notifikasi alarm NOC, gangguan jaringan, absensi, dan tiket</div>
      </div>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      @if ($savedStatus)
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 text-xs font-medium">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">check</span>
          Tersimpan
        </span>
      @endif
      <button type="button" wire:click="getBotInfo" class="text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 inline-flex items-center gap-1.5 transition-colors">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">info</span>
        Bot Info
      </button>
      <button type="button" wire:click="setWebhook" class="text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 inline-flex items-center gap-1.5 transition-colors">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">link</span>
        Set Webhook
      </button>
      <button type="button" wire:click="deleteWebhook" class="text-xs px-3 py-2 border border-red-200 dark:border-red-800 text-red-600 dark:text-red-300 rounded-lg hover:bg-red-50 dark:bg-red-900/30 dark:hover:bg-red-900/20 inline-flex items-center gap-1.5 transition-colors">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">link_off</span>
        Del Webhook
      </button>
      <button type="button" wire:click="getWebhookInfo" class="text-xs px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-lg hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 inline-flex items-center gap-1.5 transition-colors">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">webhook</span>
        Webhook Status
      </button>
      <button type="button" wire:click="save" class="px-4 py-2 text-xs sm:text-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-medium inline-flex items-center gap-1.5 transition-colors shadow-sm">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
        Simpan
      </button>
    </div>
  </div>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <form class="xl:col-span-2 space-y-4">
      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 font-semibold text-slate-900 dark:text-slate-100">Konfigurasi Bot</div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
          <div class="md:col-span-2" x-data="{ show: false }">
    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Bot Token *</label>
    <div class="relative">
        <input x-bind:type="show ? 'text' : 'password'" wire:model="bot.bot_token" autocomplete="new-password" class="w-full pl-3 pr-10 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="123456789:AAGf...">
        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 focus:outline-none">
            <span class="material-symbols-outlined notranslate" style="font-size:18px" x-text="show ? 'visibility_off' : 'visibility'">visibility</span>
        </button>
    </div>
</div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Parse Mode <span class="font-normal text-slate-400">(hanya untuk tombol "Kirim Test")</span></label><select wire:model="bot.parse_mode" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 text-sm dark:bg-slate-900 dark:text-slate-100"><option value="HTML">HTML</option><option value="Markdown">Markdown v1</option><option value="MarkdownV2">Markdown v2</option></select></div>
          <div x-data="{ copied: false }">
    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Webhook Callback URL</label>
    <div class="relative">
        <input type="text" id="webhook_url_tg_input" wire:model="bot.webhook_url" autocomplete="off" class="w-full pl-3 pr-12 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100" placeholder="{{ url('/api/telegram/webhook') }}">
        <button type="button" @click="navigator.clipboard.writeText(document.getElementById('webhook_url_tg_input').value); copied = true; setTimeout(() => copied = false, 2000)" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors focus:outline-none" title="Copy URL">
            <span class="material-symbols-outlined notranslate" style="font-size:18px" x-text="copied ? 'check' : 'content_copy'">content_copy</span>
        </button>
    </div>
    <div class="mt-3 p-3 bg-sky-50 dark:bg-sky-900/20 border border-sky-200 dark:border-sky-800 rounded-md">
        <h4 class="text-[12px] font-semibold text-sky-800 dark:text-sky-300 flex items-center gap-1.5 mb-1.5">
            <span class="material-symbols-outlined notranslate" style="font-size:16px">help</span> Panduan Konfigurasi Webhook
        </h4>
        <ul class="list-disc pl-4 text-[11px] text-sky-700 dark:text-sky-400 space-y-1">
            <li>Untuk Telegram, Anda tidak perlu meng-copy paste URL ini secara manual ke @BotFather.</li>
            <li>Cukup klik tombol <strong>"Set Webhook"</strong> di bagian atas menu ini, dan dsBilling akan mendaftarkannya secara otomatis.</li>
            <li>Pastikan dsBilling dapat diakses dari internet menggunakan <strong>HTTPS (SSL)</strong> agar webhook diterima oleh server Telegram.</li>
        </ul>
    </div>
</div>
          <div x-data="{ show: false }">
    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Webhook Secret</label>
    <div class="relative">
        <input x-bind:type="show ? 'text' : 'password'" wire:model="bot.webhook_secret" autocomplete="new-password" class="w-full pl-3 pr-10 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100">
        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 focus:outline-none">
            <span class="material-symbols-outlined notranslate" style="font-size:18px" x-text="show ? 'visibility_off' : 'visibility'">visibility</span>
        </button>
    </div>
</div>
          <div class="md:col-span-2 p-3 bg-slate-50 dark:bg-slate-900/30 border border-slate-200 dark:border-slate-700 rounded-md text-[11px] text-slate-600 dark:text-slate-400">
            Mode koneksi: <strong>Webhook</strong> (satu-satunya mode yang didukung). Klik <strong>"Set Webhook"</strong> di bagian atas untuk mendaftarkan URL ke Telegram.
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Daftar Chat ID Tujuan</div>
          <button type="button" wire:click="addChatId" class="text-xs px-2.5 py-1 rounded bg-indigo-600 text-white inline-flex items-center gap-1">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">add</span>
            Tambah Chat ID
          </button>
        </div>
        <div class="p-4 space-y-2">
          {{-- Judul kolom: tanpanya input hanya bersandar pada placeholder yang hilang saat terisi. --}}
          <div class="grid grid-cols-12 gap-2 px-2 pb-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
            <div class="col-span-4">Chat ID</div>
            <div class="col-span-4">Label / Nama Group</div>
            <div class="col-span-3">Events (kategori notifikasi)</div>
            <div class="col-span-1 text-right">Aktif</div>
          </div>
          @foreach($chatIds as $i => $c)
            <div class="grid grid-cols-12 gap-2 items-center p-2 rounded bg-slate-50 dark:bg-slate-700/40 border border-slate-100 dark:border-slate-700">
              <div class="col-span-4"><input type="text" wire:model="chatIds.{{$i}}.id" placeholder="-100xxxxxx (Group) / id pribadi" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
              <div class="col-span-4"><input type="text" wire:model="chatIds.{{$i}}.name" placeholder="Label (Nama Group)" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
              <div class="col-span-3"><input type="text" wire:model="chatIds.{{$i}}.events" placeholder="olt,router,onu,ticket" class="w-full px-2.5 py-1.5 text-xs border border-slate-200 dark:border-slate-600 rounded bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
              <div class="col-span-1 flex items-center gap-1 justify-end">
                <label class="inline-flex text-xs" title="Aktif/nonaktifkan tujuan ini"><input type="checkbox" wire:model="chatIds.{{$i}}.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"></label>
                <button type="button" wire:click="removeChatId({{$i}})" class="p-1 text-slate-400 hover:text-red-600 transition-colors">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">close</span>
                </button>
              </div>
            </div>
          @endforeach
        </div>
        <div class="px-4 py-2.5 bg-slate-50 dark:bg-slate-900/40 border-t border-slate-200 dark:border-slate-700 text-[11px] text-slate-500 dark:text-slate-400 flex items-start gap-2">
          <span class="material-symbols-outlined text-sm text-indigo-500 shrink-0">info</span>
          <span><b>Filter Events per chat:</b> kosongkan (atau isi <code>all</code>) untuk menerima <b>semua</b> notifikasi. Isi satu/lebih keyword dipisah koma agar chat ini hanya menerima jenis tertentu: <code>olt</code> (Server OLT), <code>router</code> (Router MikroTik), <code>onu</code> (Status ONU Pelanggan), <code>alarm</code> (Perangkat ACS &amp; aktivasi gagal), <code>outage</code> (perangkat jaringan lain/cadangan), <code>pppoe</code> (Sesi PPPoE), <code>hotspot</code> (Sesi Hotspot), <code>attendance</code> (Absensi), <code>ticket</code> (Tiket), <code>installation</code> (Pemasangan), <code>workorder</code> (SPK selesai), <code>sla_warning</code> (Peringatan SLA), <code>sla_breached</code> (Eskalasi SLA).</span>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 font-semibold text-slate-900 dark:text-slate-100">Kategori Notifikasi</div>
        <div class="p-4 space-y-3">
          <p class="text-[11px] text-slate-500 dark:text-slate-400">
            Saklar global <b>per jenis notifikasi</b>. Sebuah notifikasi hanya terkirim jika saklar di sini <b>Aktif</b> <span class="font-semibold">DAN</span> ada Chat ID dengan keyword <b>Events</b> yang cocok (lihat tabel di bawah).
          </p>
          @php
            $notifyOptions = [
              'notify_olt' => ['Server OLT', 'Status Online/Offline & gangguan host OLT.'],
              'notify_onu' => ['Status ONU Pelanggan', 'ONU/LOS berubah status (jalur OLT & ACS/TR-069).'],
              'notify_hotspot_sessions' => ['Sesi Hotspot', 'Sesi Hotspot pelanggan terhubung/terputus (sumber: sesi MikroTik).'],
              'notify_acs_alarms' => ['Alarm Perangkat ACS', 'Perangkat ACS masuk kondisi offline/alarm.'],
              'notify_acs_online' => ['Recovery ACS', 'Notifikasi saat perangkat ACS kembali online. Default nonaktif agar tidak bising (opsional).'],
              'notify_pppoe_sessions' => ['Sesi PPPoE', 'Sesi PPPoE pelanggan terhubung/terputus.'],
            ];
          @endphp
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
            @foreach($notifyOptions as $key => [$label, $desc])
              <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-slate-100 dark:border-slate-700 bg-slate-50 dark:bg-slate-700/30 cursor-pointer">
                <input type="checkbox" wire:model="notifications.{{ $key }}" class="mt-0.5 rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100">
                <span class="min-w-0">
                  <span class="block text-xs font-semibold text-slate-800 dark:text-slate-100">{{ $label }}</span>
                  <span class="block text-[11px] text-slate-500 dark:text-slate-400">{{ $desc }}</span>
                </span>
              </label>
            @endforeach
          </div>

          <div class="overflow-hidden rounded-md border border-slate-200 dark:border-slate-700">
            <table class="w-full text-[11px]">
              <thead class="bg-slate-50 dark:bg-slate-900/40 text-slate-500 dark:text-slate-400">
                <tr>
                  <th class="text-left px-3 py-1.5 font-medium">Kategori di atas</th>
                  <th class="text-left px-3 py-1.5 font-medium">Keyword <code>Events</code> pada Chat ID</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60 text-slate-600 dark:text-slate-300">
                <tr><td class="px-3 py-1.5">Server OLT</td><td class="px-3 py-1.5"><code>olt</code></td></tr>
                <tr><td class="px-3 py-1.5">Router MikroTik</td><td class="px-3 py-1.5"><code>router</code></td></tr>
                <tr><td class="px-3 py-1.5">Status ONU Pelanggan</td><td class="px-3 py-1.5"><code>onu</code></td></tr>
                <tr><td class="px-3 py-1.5">Alarm Perangkat ACS</td><td class="px-3 py-1.5"><code>alarm</code></td></tr>
                <tr><td class="px-3 py-1.5">Recovery ACS</td><td class="px-3 py-1.5"><code>alarm</code></td></tr>
                <tr><td class="px-3 py-1.5">Sesi Hotspot</td><td class="px-3 py-1.5"><code>hotspot</code></td></tr>
                <tr><td class="px-3 py-1.5">Sesi PPPoE</td><td class="px-3 py-1.5"><code>pppoe</code></td></tr>
              </tbody>
            </table>
          </div>
          <p class="text-[11px] text-slate-500 dark:text-slate-400">
            <b>Catatan:</b> notifikasi <b>Server OLT</b>, <b>Router MikroTik</b>, dan <b>Status ONU</b> kini memakai keyword <b>terpisah</b> (<code>olt</code> / <code>router</code> / <code>onu</code>) sehingga bisa diarahkan ke grup berbeda. Hanya <b>Alarm Perangkat ACS</b> dan <b>Recovery ACS</b> yang masih berbagi keyword <code>alarm</code>.
          </p>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between gap-2 flex-wrap">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Template Pesan</div>
          <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300 text-[11px] font-medium">
            <span class="material-symbols-outlined notranslate" translate="no" style="font-size:13px">tune</span>
            Opsional
          </span>
        </div>
        <div class="px-4 py-2.5 bg-sky-50 dark:bg-sky-900/20 border-b border-sky-200 dark:border-sky-800 text-[11px] text-sky-800 dark:text-sky-300 flex items-start gap-2">
          <span class="material-symbols-outlined text-sm shrink-0">info</span>
          <span>Centang <b>Aktif</b> untuk memakai template ini <b>menggantikan format baku</b> pesan notifikasi tersebut. Jika tidak dicentang, sistem memakai format bawaan. Token seperti <code>&#123;&#123;device_name&#125;&#125;</code> otomatis diganti dengan nilai sebenarnya saat pesan dikirim. Mendukung format <b>HTML</b>.</span>
        </div>
        <div class="divide-y divide-slate-100 dark:divide-slate-700/60">
          @foreach($templates as $i => $t)
            <div class="p-4">
              <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
                <div class="flex items-center gap-2">
                  <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300"><input type="checkbox" wire:model="templates.{{$i}}.enabled" class="rounded border-slate-300 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100"> Aktif</label>
                  <span class="text-[11px] px-1.5 py-0.5 rounded bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-mono">{{ $t['code'] }}</span>
                  <span class="font-semibold text-slate-800 dark:text-slate-100 text-sm">{{ $t['name'] }}</span>
                </div>
              </div>
              <textarea wire:model="templates.{{$i}}.content" rows="4" class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono leading-relaxed dark:bg-slate-900 dark:text-slate-100"></textarea>
              <div class="mt-1.5 text-[10px] text-slate-500 dark:text-slate-400">
                Variabel tersedia:
                <span class="inline-flex flex-wrap gap-1 align-middle ml-1">
                  @foreach(($t['variables'] ?? []) as $var)
                    <code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-mono">&#123;&#123;{{ $var }}&#125;&#125;</code>
                  @endforeach
                </span>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </form>

    <aside class="space-y-4">
      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
        <div class="font-semibold text-slate-900 dark:text-slate-100 mb-3">Kirim Test Message</div>
        <div class="space-y-2 text-sm">
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Chat ID Tujuan</label><input type="text" wire:model="testChatId" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="-100xxxx / id user"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Pesan</label><textarea wire:model="testMessage" rows="3" class="w-full px-3 py-2 text-xs border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></textarea></div>
          <div class="grid grid-cols-2 gap-2 pt-1">
            <button wire:click="sendTest" type="button" class="w-full px-3 py-1.5 text-xs bg-emerald-600 hover:bg-emerald-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors">
              <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">send</span>
              Kirim Test
            </button>
            <button wire:click="sendTestAttendance" type="button" class="w-full px-3 py-1.5 text-xs bg-indigo-600 hover:bg-indigo-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors" title="Uji coba format notifikasi absensi ke Telegram">
              <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">badge</span>
              Test Absensi
            </button>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <button wire:click="sendTestNetworkAlert" type="button" class="w-full px-3 py-1.5 text-xs bg-rose-600 hover:bg-rose-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors" title="Uji coba format notifikasi Router/Server Offline & Online ke Telegram">
              <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">router</span>
              Test Alert Router
            </button>
            <button wire:click="sendTestRedaman" type="button" class="w-full px-3 py-1.5 text-xs bg-amber-600 hover:bg-amber-700 text-white rounded-md inline-flex items-center justify-center gap-1.5 transition-colors" title="Uji coba format notifikasi Redaman Tinggi (daya RX ONU) ke Telegram">
              <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">network_check</span>
              Test Redaman
            </button>
          </div>
          @if($testResult)
            <div class="p-2 rounded {{ str_contains(strtolower($testResult),'ok') || str_contains(strtolower($testResult),'true') || str_contains(strtolower($testResult),'berhasil') ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800' }} text-[11px] font-mono whitespace-pre-wrap break-words max-h-40 overflow-auto">{{ $testResult }}</div>
          @endif
        </div>
      </div>

      @if($botInfo)
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
          <div class="font-semibold text-slate-900 dark:text-slate-100 mb-2">Bot Info (getMe)</div>
          <pre class="text-[11px] font-mono text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-slate-700/40 rounded p-2 overflow-auto max-h-40 whitespace-pre-wrap">{{ $botInfo }}</pre>
        </div>
      @endif

      @if($webhookInfo)
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-4">
          <div class="font-semibold text-slate-900 dark:text-slate-100 mb-2">Webhook Info</div>
          <pre class="text-[11px] font-mono text-slate-700 dark:text-slate-200 bg-slate-50 dark:bg-slate-700/40 rounded p-2 overflow-auto max-h-40 whitespace-pre-wrap">{{ $webhookInfo }}</pre>
        </div>
      @endif

      <div class="bg-gradient-to-br from-sky-50 to-blue-50 dark:from-sky-900/30 dark:to-blue-900/30 border border-sky-200 dark:border-sky-800 rounded-lg p-4 text-xs text-sky-800 dark:text-sky-200 space-y-1.5">
        <div class="font-semibold text-sm text-sky-900 dark:text-sky-100">💡 Catatan Penting</div>
        <ol class="list-decimal pl-4 space-y-0.5">
          <li>Buat bot via <span class="font-mono">@BotFather</span> Telegram</li>
          <li>Chat ID grup: tambahkan bot ke grup, kirim <span class="font-mono">/getidsbot</span> di grup</li>
          <li>Webhook wajib HTTPS port 443/80/88/8443 untuk Telegram API</li>
          <li>Koneksi hanya mendukung mode <b>Webhook</b> (tanpa Long Polling)</li>
          <li>Notifikasi sistem dikirim dengan format <span class="font-mono">HTML</span>; pilihan <b>Parse Mode</b> hanya berlaku untuk tombol "Kirim Test"</li>
        </ol>
      </div>
    </aside>
  </div>
</div>

