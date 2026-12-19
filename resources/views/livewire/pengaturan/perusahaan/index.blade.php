<div class="space-y-4 pb-10">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-800 p-4 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined notranslate" style="font-size:22px">business</span>
      </div>
      <div>
        <h1 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100">Pengaturan Perusahaan & Identitas</h1>
        <div class="text-xs text-slate-500 dark:text-slate-400">Identitas, logo, kontak, dan informasi legal perusahaan billing ISP</div>
      </div>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      @if ($savedStatus === 'saved')
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 text-xs font-medium">
          <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">check</span>
          Berhasil disimpan
        </span>
      @endif
      <button type="button" wire:click="testEmail" class="px-3 py-2 text-xs sm:text-sm border border-slate-200 dark:border-slate-700 rounded-lg text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 inline-flex items-center gap-1.5 transition-colors">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">mail</span>
        Test Email
      </button>
      <button type="button" wire:click="save" wire:loading.attr="disabled" class="px-4 py-2 text-xs sm:text-sm bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white rounded-lg font-medium inline-flex items-center gap-1.5 transition-colors shadow-sm">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:16px">save</span>
        Simpan Pengaturan
      </button>
    </div>
  </div>

  <!-- Tampilkan error validasi jika ada -->
  @if(session('success'))
    <div class="p-4 rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
      <div class="font-bold flex items-center gap-2 text-sm">
        <span class="material-symbols-outlined notranslate" translate="no" style="font-size:20px">check_circle</span>
        {{ session('success') }}
      </div>
    </div>
  @endif
  @if($errors->any())
    <div class="p-4 rounded-xl bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300 border border-rose-200 dark:border-rose-800">
      <div class="font-bold mb-1 text-sm">Gagal menyimpan, silakan periksa kembali:</div>
      <ul class="list-disc pl-5 text-xs sm:text-sm">
        @foreach($errors->all() as $err)
          <li>{{ $err }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <form class="xl:col-span-2 space-y-4">
      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Identitas Perusahaan</div>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
          <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nama Perusahaan *</label><input type="text" wire:model="company.name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:bg-slate-900 dark:text-slate-100" placeholder="PT Internet Cepat Terpercaya"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Badan Hukum</label><input type="text" wire:model="company.legal_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="PT / CV / UD / Yayasan"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">NPWP</label><input type="text" wire:model="company.npwp" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="00.000.000.0-000.000"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha)</label><input type="text" wire:model="company.nib" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="123456789012345"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">SIUP / NIB Perdagangan</label><input type="text" wire:model="company.siup" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">SPPL / Izin Penyelenggaraan</label><input type="text" wire:model="company.sppl" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="No. SPPL Kominfo"></div>
          <div class="md:col-span-2"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Alamat Kantor *</label><textarea wire:model="company.address" rows="2" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Jl. Raya ..."></textarea></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">RT / RW</label><div class="flex gap-2"><input type="text" wire:model="company.rt" class="flex-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="RT"><input type="text" wire:model="company.rw" class="flex-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="RW"></div></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kelurahan / Desa</label><input type="text" wire:model="company.village" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kecamatan</label><input type="text" wire:model="company.district" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kota / Kabupaten</label><input type="text" wire:model="company.city" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Provinsi</label><input type="text" wire:model="company.province" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kode Pos</label><input type="text" wire:model="company.postal_code" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100"></div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Kontak & Komunikasi</div>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Telepon</label><input type="text" wire:model="company.phone" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="(021) xxx xxxx"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Mobile / WhatsApp</label><input type="text" wire:model="company.mobile" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="08xx-xxxx-xxxx"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Umum</label><input type="email" wire:model="company.email" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="info@perusahaan.co.id"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Website</label><input type="url" wire:model="company.website" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="https://www.perusahaan.co.id"></div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">DNS Name / URL Login Hotspot (Voucher)</label>
            <input type="text" wire:model="company.hotspot_dns_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono" placeholder="winets.id atau http://hotspot.local/login">
            <span class="text-[11px] text-slate-400 mt-1 block">Digunakan oleh <code>$voucher.login_url</code> jika router/NAS belum memiliki DNS Name tersendiri (terpisah dari Website aplikasi).</span>
          </div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Billing</label><input type="email" wire:model="company.billing_email" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="billing@perusahaan.co.id"></div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Struktur Organisasi</div>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Direktur Utama / CEO</label><input type="text" wire:model="company.ceo_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Direktur / Operational</label><input type="text" wire:model="company.director_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kepala Keuangan</label><input type="text" wire:model="company.finance_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kepala NOC</label><input type="text" wire:model="company.head_noc_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Tanggal Berdiri</label><input type="date" wire:model="company.established_date" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100"></div>
          <div class="md:col-span-3"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Jam Operasional Layanan</label><input type="text" wire:model="company.operational_hours" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Senin - Sabtu 08:00 - 20:00 WIB · Minggu 09:00 - 15:00 WIB"></div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Informasi Perbankan (Virtual Account / Transfer Bank)</div>
        </div>
        <div class="p-4 grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
          <div>
          <div class="mb-2">
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Bank 1</label>
            <input type="text" wire:model="company.bank_1_name" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Bank BCA">
            <input type="text" wire:model="company.bank_1_account" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="No. Rekening">
            <input type="text" wire:model="company.bank_1_holder" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Atas Nama">
          </div>
        </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Bank 2</label>
            <input type="text" wire:model="company.bank_2_name" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Bank BRI">
            <input type="text" wire:model="company.bank_2_account" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="No. Rekening">
            <input type="text" wire:model="company.bank_2_holder" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Atas Nama">
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Bank 3 / KPP Pajak</label>
            <input type="text" wire:model="company.bank_3_name" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Bank Mandiri - KPP Pajak">
            <input type="text" wire:model="company.bank_3_account" class="w-full mb-1 px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="No. Rekening">
            <input type="text" wire:model="company.bank_3_holder" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="Atas Nama">
          </div>
          <div class="md:col-span-3"><label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Kantor Pelayanan Pajak (KPP) Terdaftar</label><input type="text" wire:model="company.tax_office" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 dark:bg-slate-900 dark:text-slate-100" placeholder="KPP Pratama Jakarta ..."></div>
        </div>
      </div>
      
      <!-- IDENTITAS MITRA / PARTNER -->
      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden mt-4">
          <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30 flex items-center justify-between">
            <div>
              <div class="font-semibold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                <span class="material-symbols-outlined text-blue-600 dark:text-blue-400 text-lg">handshake</span>
                Kemitraan ISP &amp; Upstream Provider (Powered by)
              </div>
              <div class="text-xs text-slate-500 dark:text-slate-400">Atur ISP upstream yang Anda langgani untuk ditampilkan secara resmi di Landing Page dan Invoice</div>
            </div>
            <label class="inline-flex items-center gap-2 cursor-pointer">
              <input type="checkbox" wire:model="company.partner_show_on_landing" class="rounded border-slate-300 dark:border-slate-600 text-blue-600 shadow-sm focus:ring-blue-500 dark:bg-slate-900">
              <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Tampilkan di Landing Page</span>
            </label>
          </div>
          <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nama Mitra ISP / Upstream Utama <span class="text-red-500">*</span></label>
                <input type="text" wire:model="company.partner_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Contoh: Telkom Astinet / PT Mitra Solusi">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nama Badan Hukum / Brand</label>
                <input type="text" wire:model="company.partner_legal_name" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Contoh: PT Telkom Indonesia (Persero) Tbk">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Jenis Layanan / Sambungan Upstream</label>
                <input type="text" wire:model="company.partner_service_type" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Contoh: Dedicated Internet 1:1 / Metro-E FTTH">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Nomor Izin / Akreditasi Resmi</label>
                <input type="text" wire:model="company.partner_license_no" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Contoh: Izin Penyelenggara Jasa Internet (ISP) Kominfo RI / APJII">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">ISP Cadangan / Backup Upstream (Opsional)</label>
                <input type="text" wire:model="company.partner_upstream_backup" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Kosongkan jika hanya 1 ISP, contoh: Biznet Networks">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Website Resmi Mitra ISP</label>
                <input type="url" wire:model="company.partner_website" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="https://isp-mitra.co.id">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Telepon / WhatsApp Mitra ISP</label>
                <input type="text" wire:model="company.partner_mobile" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="08xxx / 021-xxx">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Email Mitra ISP</label>
                <input type="email" wire:model="company.partner_email" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="noc@isp-mitra.co.id">
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Deskripsi / Ringkasan Kerjasama (Opsional)</label>
                <textarea wire:model="company.partner_description" rows="2" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-blue-500 text-xs" placeholder="Koneksi internet diselenggarakan secara resmi bekerja sama dengan penyedia ISP berlisensi untuk menjamin kestabilan dan kepatuhan hukum telekomunikasi."></textarea>
            </div>
          </div>
      </div>
    </form>

    <aside class="space-y-4">
      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Logo, Stampel & TTD Digital</div>
        </div>
        <div class="p-4 space-y-3 text-sm">
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Logo Perusahaan</label>
            <div class="flex items-start gap-3">
              <div class="w-24 h-24 rounded-lg flex items-center justify-center overflow-hidden">
              @if ($company['logo_url'] ?? false)
                <img src="{{ \App\Services\Pengaturan\CompanySettingsService::sanitizeUrl($company['logo_url']) }}" class="w-full h-full object-contain" alt="logo">
              @else
                <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:32px">image</span>
              @endif
            </div>
            <div class="flex-1">
              <form action="{{ route('pengaturan.perusahaan.upload-logo') }}" method="POST" enctype="multipart/form-data" class="inline-block">
                @csrf
                <input type="file" name="logo" id="logoUploadNative" class="hidden" onchange="this.form.submit()">
                <label for="logoUploadNative" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-md cursor-pointer hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition-colors">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">upload</span>Pilih & Simpan Logo
                </label>
              </form>
              @if ($company['logo_url'] ?? false)
                <button wire:click="resetLogo" type="button" class="ml-2 text-xs text-slate-500 dark:text-slate-400 hover:text-red-600">Hapus</button>
              @endif
              <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Format PNG/JPG · Max 2MB · Resolusi ≥ 512x512</div>
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Logo Mitra / Partner</label>
            <div class="flex items-start gap-3">
              <div class="w-24 h-24 rounded-lg flex items-center justify-center overflow-hidden">
              @if ($company['partner_logo_url'] ?? false)
                <img src="{{ \App\Services\Pengaturan\CompanySettingsService::sanitizeUrl($company['partner_logo_url']) }}" class="w-full h-full object-contain" alt="partner logo">
              @else
                <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:32px">handshake</span>
              @endif
              </div>
              <div class="flex-1">
                <form action="{{ route('pengaturan.perusahaan.upload-logo') }}?type=partner" method="POST" enctype="multipart/form-data" class="inline-block">
                @csrf
                <input type="file" name="logo" id="partnerLogoUploadNative" class="hidden" onchange="this.form.submit()">
                <label for="partnerLogoUploadNative" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-md cursor-pointer hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition-colors">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">upload</span>Pilih & Simpan Logo Mitra
                </label>
              </form>
                @if ($company['partner_logo_url'] ?? false)
                  <button wire:click="resetPartnerLogo" type="button" class="ml-2 text-xs text-slate-500 dark:text-slate-400 hover:text-red-600">Hapus</button>
                @endif
                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Format PNG/JPG ? Max 2MB</div>
              </div>
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Cap / Stempel Perusahaan</label>
            <div class="flex items-start gap-3">
              <div class="w-24 h-24 rounded-lg flex items-center justify-center overflow-hidden">
              @if ($company['stamp_url'] ?? false)
                <img src="{{ \App\Services\Pengaturan\CompanySettingsService::sanitizeUrl($company['stamp_url']) }}" class="w-full h-full object-contain" alt="stamp">
              @else
                <span class="material-symbols-outlined notranslate text-slate-300 dark:text-slate-600 dark:text-slate-400" translate="no" style="font-size:32px">verified</span>
              @endif
            </div>
            <div class="flex-1">
              <form action="{{ route('pengaturan.perusahaan.upload-logo') }}?type=stamp" method="POST" enctype="multipart/form-data" class="inline-block">
                @csrf
                <input type="file" name="logo" id="stampUploadNative" class="hidden" onchange="this.form.submit()">
                <label for="stampUploadNative" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs border border-slate-200 dark:border-slate-700 rounded-md cursor-pointer hover:bg-slate-50 dark:bg-slate-900/50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition-colors">
                  <span class="material-symbols-outlined notranslate" translate="no" style="font-size:14px">upload</span>Pilih & Simpan Cap
                </label>
              </form>
              @if ($company['stamp_url'] ?? false)
                <button wire:click="resetStamp" type="button" class="ml-2 text-xs text-slate-500 dark:text-slate-400 hover:text-red-600">Hapus</button>
              @endif
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300 mb-1">Tanda Tangan Digital</label>
            <textarea wire:model="company.signature" rows="3" class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 font-mono text-xs dark:bg-slate-900 dark:text-slate-100" placeholder="/Nama Direktur/  atau &#10;Teks TTD ASCII"></textarea>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/30">
          <div class="font-semibold text-slate-900 dark:text-slate-100">Preview Quick Look</div>
        </div>
        <div class="p-4 space-y-2 text-xs text-slate-600 dark:text-slate-300">
          <div class="flex items-center gap-3 pb-2 border-b border-slate-100 dark:border-slate-700">
            <div class="w-12 h-12 rounded bg-indigo-600 text-white flex items-center justify-center font-bold">
              {{ strtoupper(substr($company['name'] ?? 'D', 0, 1)) }}
            </div>
            <div>
              <div class="font-bold text-sm text-slate-900 dark:text-slate-100">{{ $company['name'] ?? 'Nama Perusahaan' }}</div>
              <div class="text-slate-500 dark:text-slate-400">{{ $company['legal'] ?? '' }} · NPWP {{ $company['npwp'] ?? '-' }}</div>
            </div>
          </div>
          <div>📞 {{ $company['phone'] ?? '-' }}</div>
          <div>📱 {{ $company['mobile'] ?? '-' }}</div>
          <div>✉️ {{ $company['email'] ?? '-' }}</div>
          <div>🌐 {{ $company['website'] ?? '-' }}</div>
          <div>📍 {{ $company['alamat'] ?? '-' }}</div>
          <div class="pt-2 mt-2 border-t border-slate-100 dark:border-slate-700 text-[11px] text-slate-500 dark:text-slate-400">Preview di atas adalah tampilan di faktur, kwitansi, dan surat keluar.</div>
        </div>
      </div>
    </aside>
  </div>
</div>
