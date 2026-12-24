<div class="{{ $isNocLayout ? 'noc-bg noc-text min-h-screen' : '' }}" style="{{ $isNocLayout ? 'background-color: #0a0e1a !important;' : '' }}">
  @include('livewire.acs._tabs')

  <div class="space-y-5 pb-10 max-w-7xl mx-auto">
    {{-- HEADER BANNER --}}
    <div class="rounded-2xl p-6 sm:p-8 shadow-lg relative overflow-hidden" style="background: linear-gradient(135deg, #020617 0%, #1e1b4b 55%, #312e81 100%) !important; color: #ffffff !important;">
      <div class="absolute -right-6 -bottom-8 opacity-10 pointer-events-none" style="color: #ffffff;">
        <span class="material-symbols-outlined" style="font-size:180px">router</span>
      </div>
      <div class="relative z-10 space-y-2">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-semibold" style="background-color: rgba(99, 102, 241, 0.25); border: 1px solid rgba(129, 140, 248, 0.4); color: #c7d2fe;">
          <span class="material-symbols-outlined" style="font-size:15px">menu_book</span>
          <span>Panduan Penggunaan GenieACS (TR-069)</span>
        </div>
        <h1 class="text-2xl sm:text-3xl font-black tracking-tight" style="color: #ffffff !important;">
          Cara Menggunakan Modul ACS dsBilling
        </h1>
        <p class="text-xs sm:text-sm max-w-2xl leading-relaxed" style="color: #cbd5e1 !important;">
          Panduan operasional untuk mengelola modem/ONT pelanggan secara terpusat: provisioning otomatis (ZTP), konfigurasi WAN & WiFi, port binding, hingga profil pemetaan parameter per vendor.
        </p>
      </div>
    </div>

    {{-- TAB NAVIGATION --}}
    <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} p-2 rounded-2xl shadow-sm flex items-center gap-1.5 overflow-x-auto text-xs font-bold">
      @php
        $tabList = [
          'umum' => ['icon' => 'info', 'label' => '1. Ringkasan & Alur'],
          'device' => ['icon' => 'router', 'label' => '2. Kelola Perangkat'],
          'wan' => ['icon' => 'lan', 'label' => '3. WAN & Port Binding'],
          'paramconfig' => ['icon' => 'tune', 'label' => '4. Parameter Config'],
          'faq' => ['icon' => 'help_center', 'label' => '5. FAQ & Troubleshooting'],
        ];
      @endphp
      @foreach($tabList as $key => $meta)
        <button type="button" wire:click="setTab('{{ $key }}')"
                class="px-4 py-2.5 rounded-xl transition-all flex items-center gap-2 shrink-0 {{ $activeTab === $key ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-700/50' }}">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">{{ $meta['icon'] }}</span>
          <span>{{ $meta['label'] }}</span>
        </button>
      @endforeach
    </div>

    {{-- CONTENT --}}
    <div class="{{ $isNocLayout ? 'noc-panel-bg noc-border' : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700' }} rounded-2xl p-6 sm:p-8 shadow-sm space-y-6 text-sm text-slate-600 dark:text-slate-300">

      {{-- TAB: UMUM --}}
      @if($activeTab === 'umum')
      <div class="space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700 pb-4">
          <span class="px-2.5 py-1 bg-indigo-50 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 font-bold rounded-lg text-[11px] uppercase">Overview</span>
          <h2 class="text-xl font-black text-slate-900 dark:text-white mt-2">GenieACS di dsBilling</h2>
          <p class="mt-1">Modul ini menghubungkan dsBilling ke server GenieACS (protokol TR-069) untuk mengelola perangkat pelanggan tanpa perlu login ke halaman web masing-masing modem.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-1.5">
            <div class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
              <span class="material-symbols-outlined text-indigo-600" style="font-size:20px">bolt</span>
              Zero-Touch Provisioning
            </div>
            <p class="text-xs leading-relaxed">Saat modem baru terhubung (mengirim <em>Inform</em>), dsBilling otomatis mem-push konfigurasi PPPoE, VLAN, SSID, dan sandi WiFi.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-1.5">
            <div class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
              <span class="material-symbols-outlined text-emerald-600" style="font-size:20px">published_with_changes</span>
              Remote Management
            </div>
            <p class="text-xs leading-relaxed">Reboot, ganti WiFi, dan perbaikan WAN dilakukan dari dashboard — tidak perlu kirim teknisi atau akses GUI modem.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-1.5">
            <div class="flex items-center gap-2 font-bold text-slate-900 dark:text-slate-100">
              <span class="material-symbols-outlined text-amber-600" style="font-size:20px">system_update</span>
              Firmware Batch
            </div>
            <p class="text-xs leading-relaxed">Upgrade firmware dapat dijadwalkan massal pada jam sepi (mis. dini hari) untuk ratusan perangkat sekaligus.</p>
          </div>
        </div>

        <div class="p-4 rounded-xl border border-indigo-200 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-950/30 space-y-2">
          <div class="font-bold text-indigo-800 dark:text-indigo-300 flex items-center gap-2">
            <span class="material-symbols-outlined" style="font-size:18px">info</span>
            Hal penting yang perlu dipahami
          </div>
          <ul class="list-disc pl-5 space-y-1 text-xs leading-relaxed">
            <li>Perubahan yang dikirim ke perangkat bersifat <strong>asinkron</strong>. GenieACS membuat <em>task</em> dan menunggu perangkat mengirim Inform berikutnya (biasanya menit ke menit). Cek progres di menu <strong>Tasks</strong>.</li>
            <li>Nama path parameter berbeda antar model. Modem lama memakai skema <strong>TR-098</strong> (<code>InternetGatewayDevice.*</code>), modem baru memakai <strong>TR-181</strong> (<code>Device.*</code>). Pemetaan ini diatur di <strong>Parameter Config</strong>.</li>
            <li>Jika sebuah nilai tidak mau tersimpan, kemungkinan path tersebut <strong>tidak ada/read-only</strong> pada model itu. Sistem otomatis memilih kandidat path yang tersedia.</li>
          </ul>
        </div>

        <a href="{{ route($isNocLayout ? 'noc.acs.devices.index' : 'acs.devices.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-sm transition">
          <span class="material-symbols-outlined" style="font-size:16px">router</span>
          <span>Buka Daftar Perangkat</span>
        </a>
      </div>
      @endif

      {{-- TAB: DEVICE --}}
      @if($activeTab === 'device')
      <div class="space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700 pb-4">
          <span class="px-2.5 py-1 bg-cyan-50 dark:bg-cyan-900/40 text-cyan-700 dark:text-cyan-300 font-bold rounded-lg text-[11px] uppercase">Perangkat</span>
          <h2 class="text-xl font-black text-slate-900 dark:text-white mt-2">Mencari & Mengelola Perangkat</h2>
          <p class="mt-1">Setiap modem pelanggan yang sudah terhubung akan muncul di menu <strong>Devices</strong>.</p>
        </div>

        <div class="space-y-3">
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Langkah Umum</h3>
            <ol class="list-decimal pl-5 space-y-1 text-xs leading-relaxed">
              <li>Buka menu <strong>Devices</strong>, cari berdasarkan nomor seri, MAC, atau nama pelanggan.</li>
              <li>Klik perangkat untuk membuka halaman <strong>Detail</strong>. Di sana tersedia tab: Overview, WAN, Hardware, Optical, WiFi, Klien, Topology, dan Tasks.</li>
              <li>Gunakan tombol aksi di header: <strong>Inform</strong> (paksa perangkat mengirim data terbaru), <strong>Reboot</strong>, dan <strong>Reset WiFi</strong> bila diperlukan.</li>
            </ol>
          </div>

          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Tab WiFi</h3>
            <p class="text-xs leading-relaxed">Untuk mengganti SSID dan sandi, buka tab <strong>WiFi</strong>, ubah nilai, lalu simpan. Perubahan dikirim sebagai task; tunggu perangkat mengirim Inform berikutnya.</p>
          </div>

          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Jika Perangkat Tidak Muncul</h3>
            <ul class="list-disc pl-5 space-y-1 text-xs leading-relaxed">
              <li>Pastikan perangkat benar-benar terhubung ke jaringan dan bisa menghubungi server GenieACS (cek indikator internet).</li>
              <li>Cek konfigurasi URL ACS pada modem (biasanya otomatis dari OLT/OMCI untuk ONT baru).</li>
              <li>Perangkat dengan nilai yang baru berubah bisa perlu waktu; gunakan tombol <strong>Inform</strong> untuk mempercepat sinkronisasi.</li>
            </ul>
          </div>
        </div>

        <a href="{{ route($isNocLayout ? 'noc.acs.devices.index' : 'acs.devices.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-700 text-white font-bold text-xs shadow-sm transition">
          <span class="material-symbols-outlined" style="font-size:16px">router</span>
          <span>Buka Devices</span>
        </a>
      </div>
      @endif

      {{-- TAB: WAN --}}
      @if($activeTab === 'wan')
      <div class="space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700 pb-4">
          <span class="px-2.5 py-1 bg-emerald-50 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 font-bold rounded-lg text-[11px] uppercase">WAN & Port Binding</span>
          <h2 class="text-xl font-black text-slate-900 dark:text-white mt-2">Konfigurasi WAN, VLAN & Port Binding</h2>
          <p class="mt-1">Menu ini mengatur koneksi internet (PPPoE / Bridge / DHCP), VLAN, dan pemetaan port fisik (LAN & SSID) ke koneksi WAN.</p>
        </div>

        <div class="space-y-3">
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Menambah / Mengubah Koneksi WAN</h3>
            <ol class="list-decimal pl-5 space-y-1 text-xs leading-relaxed">
              <li>Buka <strong>Detail Perangkat &rarr; tab WAN</strong>, klik <strong>Tambah WAN</strong>.</li>
              <li>Pilih mode: <strong>PPPoE Routed</strong> (internet biasa), <strong>Bridge PPP</strong> / <strong>Bridge IP</strong> (modem diteruskan sebagai bridge), atau <strong>DHCP Routed</strong>.</li>
              <li>Isi <strong>VLAN ID</strong> sesuai layanan ISP, dan <strong>Service List</strong> (mis. <code>INTERNET</code>, <code>TR069</code>).</li>
              <li>Atur <strong>NAT</strong>: aktif untuk routing, nonaktif untuk bridge murni.</li>
              <li>Pada bagian <strong>Port Binding</strong>, centang port LAN dan SSID yang ingin diikat ke koneksi ini, lalu simpan.</li>
            </ol>
          </div>

          <div class="p-4 rounded-xl border border-amber-200 dark:border-amber-900/50 bg-amber-50/60 dark:bg-amber-950/30 space-y-2">
            <div class="font-bold text-amber-800 dark:text-amber-300 flex items-center gap-2">
              <span class="material-symbols-outlined" style="font-size:18px">memory</span>
              Khusus modem ZTE F6201B — kenapa port binding dulu harus di-set manual?
            </div>
            <p class="text-xs leading-relaxed">
              Modem ZTE F6201B (firmware V9.3.x) merealisasikan port binding fisik melalui tabel standar
              <code>InternetGatewayDevice.Layer2Bridging.*</code> (objek <strong>Bridge / Port / Filter</strong>),
              <strong>bukan</strong> lewat tabel vendor <code>X_ZTE-COM_PortBinding</code>.
            </p>
            <p class="text-xs leading-relaxed">
              dsBilling kini menulis <strong>kedua jalur</strong>: tetap mengisi <code>X_ZTE-COM_PortBinding</code> (untuk model ZTE lain yang mendukungnya)
              <em>dan</em> mengaktifkan port yang dipilih pada <code>Layer2Bridging.Bridge.&lt;n&gt;.Port.&lt;m&gt;.PortEnable</code>.
              Setting fisik baru tersimpan di perangkat setelah task di GenieACS berhasil dijalankan.
            </p>
            <p class="text-xs leading-relaxed">
              Pemetaan port pada F6201B: <strong>LAN1–4 &rarr; BRPORT2–5</strong>, <strong>SSID1–8 &rarr; BRPORT6–13</strong>, dan <strong>WAN &rarr; BRPORT14</strong> (uplink). BRPORT1 dicadangkan.
              Karena itu, cukup centang port di form dsBilling — tidak perlu lagi membuka web modem (192.168.11.1) untuk mengatur Port Binding.
            </p>
          </div>

          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Jika Port Binding Tetap Tidak Tersimpan</h3>
            <ul class="list-disc pl-5 space-y-1 text-xs leading-relaxed">
              <li>Periksa menu <strong>Tasks</strong>: pastikan task <em>setParameterValues</em> berstatus <strong>Success</strong>. Jika gagal, jalankan ulang.</li>
              <li>Pastikan pemetaan path benar untuk model tersebut. Cek di <strong>Parameter Config</strong> apakah ada profil khusus vendor/model perangkat.</li>
              <li>Beberapa firmware memerlukan <strong>reboot</strong> setelah perubahan bridge. Reboot perangkat lalu cek kembali.</li>
            </ul>
          </div>
        </div>
      </div>
      @endif

      {{-- TAB: PARAM CONFIG --}}
      @if($activeTab === 'paramconfig')
      <div class="space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700 pb-4">
          <span class="px-2.5 py-1 bg-purple-50 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300 font-bold rounded-lg text-[11px] uppercase">Parameter Config</span>
          <h2 class="text-xl font-black text-slate-900 dark:text-white mt-2">Profil Pemetaan Parameter TR-069</h2>
          <p class="mt-1">Halaman ini menentukan <strong>path parameter</strong> yang dipakai saat mengirim konfigurasi WAN, WiFi, dan ONT ke tiap vendor/model perangkat.</p>
        </div>

        <div class="space-y-3">
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Cara Profil Dipilih (Scoring)</h3>
            <p class="text-xs leading-relaxed">Sistem memilih profil paling spesifik berdasarkan kecocokan metadata perangkat:</p>
            <ul class="list-disc pl-5 space-y-1 text-xs font-mono">
              <li>Kecocokan <strong>vendor</strong> &rarr; +20</li>
              <li>Kecocokan <strong>model</strong> &rarr; +40</li>
              <li>Kecocokan <strong>product_class</strong> &rarr; +30</li>
              <li>Profil tanpa vendor/model (wildcard) menjadi fallback umum.</li>
            </ul>
          </div>

          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Muat Preset Default</h3>
            <p class="text-xs leading-relaxed">
              Tombol <strong>Muat Preset Default</strong> mengisi profil siap pakai untuk vendor umum (ZTE, Huawei, FiberHome, VSOL, Nokia, dan fallback TR-181/TR-098).
              Jalankan sekali saat pertama kali menyiapkan sistem, lalu sesuaikan bila ada model khusus.
            </p>
          </div>

          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 space-y-2">
            <h3 class="font-bold text-slate-900 dark:text-slate-100">Kapan Perlu Membuat Profil Baru?</h3>
            <ul class="list-disc pl-5 space-y-1 text-xs leading-relaxed">
              <li>Muncul model modem baru yang path parameternya berbeda dari profil yang ada.</li>
              <li>Nilai tertentu tidak tersimpan karena path vendor berbeda (mis. objek <code>X_&lt;VENDOR&gt;-COM_*</code>).</li>
              <li>Ingin memisahkan konfigurasi per tipe layanan (mis. PPPoE vs Bridge).</li>
            </ul>
          </div>
        </div>

        <a href="{{ route($isNocLayout ? 'noc.acs.parameter-config.index' : 'acs.parameter-config.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs shadow-sm transition">
          <span class="material-symbols-outlined" style="font-size:16px">tune</span>
          <span>Buka Parameter Config</span>
        </a>
      </div>
      @endif

      {{-- TAB: FAQ --}}
      @if($activeTab === 'faq')
      <div class="space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700 pb-4">
          <span class="px-2.5 py-1 bg-rose-50 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300 font-bold rounded-lg text-[11px] uppercase">FAQ</span>
          <h2 class="text-xl font-black text-slate-900 dark:text-white mt-2">Pertanyaan Umum & Troubleshooting</h2>
        </div>

        <div class="space-y-3 text-xs">
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <p class="font-bold text-slate-900 dark:text-slate-100 mb-1">Perubahan tidak langsung terlihat di modem. Kenapa?</p>
            <p class="leading-relaxed">Task dikirim ke perangkat dan baru dieksekusi saat perangkat mengirim <em>Inform</em>. Cek progress di menu <strong>Tasks</strong>. Gunakan tombol <strong>Inform</strong> untuk mempercepat.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <p class="font-bold text-slate-900 dark:text-slate-100 mb-1">Task berstatus "Fault" / gagal. Apa artinya?</p>
            <p class="leading-relaxed">Biasanya path parameter tidak ada atau bertipe beda di perangkat tersebut. Periksa profil <strong>Parameter Config</strong> untuk vendor/model itu, atau pilih kandidat path lain.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <p class="font-bold text-slate-900 dark:text-slate-100 mb-1">Port binding ZTE F6201B masih harus di-set manual dari web modem?</p>
            <p class="leading-relaxed">Tidak lagi. dsBilling kini menulis ke <code>Layer2Bridging</code> yang direalisasikan firmware F6201B. Pastikan task sukses dan, bila perlu, reboot perangkat sekali.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <p class="font-bold text-slate-900 dark:text-slate-100 mb-1">Apa bedanya TR-098 dan TR-181?</p>
            <p class="leading-relaxed">TR-098 memakai root <code>InternetGatewayDevice.*</code> (modem lama), TR-181 memakai root <code>Device.*</code> (modem baru). dsBilling meng-deteksi otomatis dan memilih profil yang sesuai.</p>
          </div>
          <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700">
            <p class="font-bold text-slate-900 dark:text-slate-100 mb-1">Saya mengubah pengaturan tapi tidak punya akses menyimpan (Read-only).</p>
            <p class="leading-relaxed">Beberapa menu (Firmware, Parameter Config, Pengaturan) hanya untuk Administrator/Manager. Minta admin memberikan izin bila Anda memerlukannya.</p>
          </div>
        </div>
      </div>
      @endif

    </div>
  </div>
</div>
