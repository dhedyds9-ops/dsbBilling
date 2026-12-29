<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js"></script>
<div class="h-full w-full flex flex-col p-4">
    <div class="bg-[#111827] border border-[#00e5ff]/30 rounded-lg shadow-lg flex-1 flex flex-col overflow-hidden">
        <!-- Toolbar is injected directly into map by JS, so we just need a title or can leave it clean -->
        <div class="px-4 py-3 border-b border-gray-800 flex justify-between items-center bg-[#0a0e1a]/50">
            <h5 class="text-[#00e5ff] font-bold m-0 flex items-center">
                <i class="bi bi-map mr-2"></i> {{ __('Peta Jaringan') }}
            </h5>
        </div>

        <!-- Custom Controls (Smart & Sleek) -->
        <div class="map-smart-toolbar">
            @if(isset($isAdmin) && $isAdmin)
            <select id="areaFilter" class="toolbar-select dark:bg-slate-900 dark:text-slate-100">
                <option value="">{{ __('Semua Area') }}</option>
                @foreach($coordinators as $coord)
                    @if(isset($coord->region) && is_object($coord->region) && !empty($coord->region->name))
                        <option value="{{ $coord->region_id }}">{{ $coord->region->name }} ({{ $coord->name }})</option>
                    @endif
                @endforeach
            </select>
            @endif

            <div class="toolbar-group">
                <button type="button" id="btnAddOltMode" class="tb-btn tb-olt"><i class="fa fa-server"></i> OLT</button>
                <button type="button" id="btnAddOdcMode" class="tb-btn tb-odc"><i class="fa fa-hdd"></i> ODC</button>
                <button type="button" id="btnAddOdpMode" class="tb-btn tb-odp"><i class="fa fa-box"></i> ODP</button>
                <button type="button" id="btnAddHtbMode" class="tb-btn tb-htb"><i class="fa fa-sitemap"></i> HTB</button>
                <button type="button" id="btnAddClosureMode" class="tb-btn tb-closure"><i class="fa fa-archive"></i> Closure</button>
                <button type="button" id="btnAddCustomerMode" class="tb-btn tb-customer" style="background: linear-gradient(135deg, #0284c7, #06b6d4); border-color: #38bdf8;"><i class="fa fa-user-plus"></i> Pelanggan</button>
                <button type="button" id="btnCancelAdd" class="tb-btn tb-cancel" style="display:none;"><i class="fa fa-times"></i> Batal</button>
            </div>
            
            <div style="flex:1;"></div>
            
            <div class="toolbar-group">
                <button type="button" id="btnEditLines" class="tb-icon-btn tb-edit" title="Edit Garis"><i class="fa fa-pencil"></i></button>
                <button type="button" id="btnFullscreen" class="tb-icon-btn tb-full" title="Layar Penuh"><i class="fa fa-expand"></i></button>
                <button type="button" onclick="location.reload()" class="tb-icon-btn tb-refresh" title="Segarkan"><i class="fa fa-refresh"></i></button>
            </div>
        </div>

        <!-- The Map -->
        <div id="map" class="flex-1 w-full bg-[#0a0e1a]"></div>
    </div>

<!-- OLT Modal (Placement & Quick Edit) -->
<div class="modal fade" id="oltModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-bold" id="oltModalLabel">{{ __('Tempatkan OLT') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="oltForm">
                    <input type="hidden" id="olt_id" name="id">
                    <input type="hidden" id="olt_lat" name="latitude">
                    <input type="hidden" id="olt_lng" name="longitude">

                    {{-- Placement Mode: Dropdown to pick existing unmapped OLT --}}
                    <div id="olt_placement_group" class="mb-3">
                        <p class="text-sm text-slate-500 mb-2">{{ __('Pilih OLT untuk ditempatkan di peta:') }}</p>
                        <label for="olt_select" class="form-label font-semibold">{{ __('Pilih OLT') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_select" name="olt_id">
                            <option value="">{{ __('Pilih OLT') }}</option>
                            @foreach($oltModels ?? [] as $olt)
                                <option value="{{ $olt->id }}" data-has-coord="{{ $olt->latitude ? 'true' : 'false' }}">
                                    {{ $olt->name }} ({{ $olt->ip_address ?? $olt->host ?? 'LAN' }}) {{ $olt->latitude ? '[Terkunci]' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Edit Mode Fields --}}
                    <div id="olt_edit_fields" class="d-none">
                        <div class="mb-3">
                            <label for="olt_name" class="form-label font-semibold">{{ __('Nama OLT') }}</label>
                            <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_name" name="name" placeholder="Contoh: CDATA-KANTOR">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="olt_code" class="form-label font-semibold">{{ __('Kode OLT') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_code" name="code" placeholder="Contoh: OLT-KTR-01">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="olt_status" class="form-label font-semibold">{{ __('Status') }}</label>
                                <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_status" name="status">
                                    <option value="active">Active (Aktif)</option>
                                    <option value="inactive">Inactive (Nonaktif)</option>
                                    <option value="maintenance">Maintenance</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="olt_ip_address" class="form-label font-semibold">{{ __('IP Address / Host') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 font-monospace" id="olt_ip_address" name="ip_address" placeholder="Contoh: 192.168.10.1">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="olt_pon_port_count" class="form-label font-semibold">{{ __('Jumlah Port PON') }}</label>
                                <input type="number" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_pon_port_count" name="pon_port_count" placeholder="Contoh: 8 atau 16" min="1" max="128">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="olt_model" class="form-label font-semibold">{{ __('Model / Tipe') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_model" name="model" placeholder="Contoh: FD1608SN / V1600G">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="olt_address" class="form-label font-semibold">{{ __('Lokasi / Alamat') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_address" name="address" placeholder="Contoh: Ruang NOC Server">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label font-semibold">{{ __('Lintang (Lat)') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 font-monospace text-xs" id="olt_lat_display" readonly>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label font-semibold">{{ __('Bujur (Lng)') }}</label>
                                <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 font-monospace text-xs" id="olt_lng_display" readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="olt_description" class="form-label font-semibold">{{ __('Deskripsi') }}</label>
                            <textarea class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_description" name="description" rows="2" placeholder="Catatan teknis OLT..."></textarea>
                        </div>

                        {{-- Foto Saat Ini & Tombol Hapus --}}
                        <div id="olt_current_photo_container" class="mb-3 p-2 rounded bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 d-none">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <img id="olt_current_photo_img" src="" style="width:50px;height:40px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">
                                    <div>
                                        <span class="text-xs font-bold d-block text-slate-800 dark:text-slate-200">Foto Saat Ini</span>
                                        <span class="text-[10px] text-slate-400">Tersimpan di OLT</span>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2 text-xs" id="olt_delete_photo_btn">
                                    <i class="fa fa-trash"></i> Hapus Foto
                                </button>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="olt_photo_input" class="form-label font-bold text-slate-700 dark:text-slate-200">{{ __('Foto Fisik / Rack OLT') }}</label>
                            <input type="file" class="form-control text-xs dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="olt_photo_input" accept="image/*" capture="environment">
                            <small class="text-slate-500 text-[11px] block mt-1">Pilih foto rack/ruang OLT untuk diunggah langsung ke database OLT.</small>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <a id="oltFullEditBtn" href="#" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 underline font-medium d-none">
                        Buka Formulir Lengkap OLT &rarr;
                    </a>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                    <button type="button" class="btn btn-primary btn-sm font-bold px-4" id="saveOltBtn">
                        <span id="oltBtnSpinner" class="spinner-border spinner-border-sm d-none me-1"></span>
                        <span id="saveOltBtnText">{{ __('Tempatkan OLT') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ODC Modal -->
<div class="modal fade" id="odcModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="odcModalLabel">{{ __('Tambah ODC') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="odcForm">
                    <input type="hidden" id="odc_id" name="id">
                    <div class="mb-3">
                        <label for="odc_name" class="form-label">{{ __('Nama ODC') }}</label>
                        <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_name" name="name" required>
                    </div>
                    <div class="row">
                        
                        <div class="col-md-6 mb-3">
                            <label for="odc_area" class="form-label">{{ __('Area') }}</label>
                            <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_address" name="address" required placeholder="e.g. CI">
                        </div>
                    </div>
                    <div class="row">
                        
                        <div class="col-md-6 mb-3">
                            <label for="odc_cable_no" class="form-label">{{ __('No Kabel') }}</label>
                            <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_code" name="code" required placeholder="e.g. 01">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="odc_lat" class="form-label">{{ __('Lintang') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_lat" name="latitude" required readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="odc_lng" class="form-label">{{ __('Bujur') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_lng" name="longitude" required readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="odc_capacity" class="form-label">{{ __('Kapasitas') }}</label>
                        <input type="number" class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_port_count" name="port_count" value="48" required>
                    </div>
                    <div class="mb-3">
                        <label for="odc_uplink_type" class="form-label font-semibold">{{ __('Tipe Uplink ODC') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odc_uplink_type" name="uplink_type" onchange="toggleOdcUplinkType()">
                            <option value="olt">{{ __('Uplink Langsung ke OLT (Tier-1 Feeder)') }}</option>
                            <option value="odc">{{ __('Uplink ke Induk ODC (Tier-2 Cascade Sub-ODC)') }}</option>
                        </select>
                    </div>
                    <div class="mb-3" id="odc_olt_group">
                        <label for="odc_olt" class="form-label font-semibold">{{ __('OLT') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odc_olt" name="olt_id">
                            <option value="">{{ __('Pilih OLT') }}</option>
                            @foreach($oltModels ?? [] as $olt)
                                <option value="{{ $olt->id }}">{{ $olt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="odc_parent_group">
                        <label for="odc_parent_odc" class="form-label font-semibold">{{ __('Induk ODC (Parent ODC)') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odc_parent_odc" name="parent_odc_id">
                            <option value="">{{ __('Pilih Induk ODC') }}</option>
                            @foreach($odcModels ?? [] as $parentCandidate)
                                <option value="{{ $parentCandidate->id }}">{{ $parentCandidate->name }} ({{ $parentCandidate->code }})</option>
                            @endforeach
                        </select>
                        <small class="text-xs text-slate-400">{{ __('Gunakan untuk topologi ODC cascade (ODC 1:4 ➔ ODC 1:4 / 1:8)') }}</small>
                    </div>
                    <div class="mb-3">
                        <label for="odc_description" class="form-label">{{ __('Deskripsi') }}</label>
                        <textarea class="form-control dark:bg-slate-900 dark:text-slate-100" id="odc_description" name="description"></textarea>
                    </div>

                    {{-- Foto Saat Ini & Tombol Hapus --}}
                    <div id="odc_current_photo_container" class="mb-3 p-2 rounded bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 d-none">
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-2">
                                <img id="odc_current_photo_img" src="" style="width:50px;height:40px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">
                                <div>
                                    <span class="text-xs font-bold d-block text-slate-800 dark:text-slate-200">Foto Saat Ini</span>
                                    <span class="text-[10px] text-slate-400">Tersimpan di ODC</span>
                                </div>
                            </div>
                            <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2 text-xs" id="odc_delete_photo_btn">
                                <i class="fa fa-trash"></i> Hapus Foto
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="odc_photo_input" class="form-label font-bold text-slate-700 dark:text-slate-200">{{ __('Foto Tiang / Perangkat ODC') }}</label>
                        <input type="file" class="form-control text-xs dark:bg-slate-900 dark:text-slate-100" id="odc_photo_input" accept="image/*" capture="environment">
                        <small class="text-slate-500 text-[11px] block mt-1">Pilih foto tiang untuk diunggah dan disesuaikan (crop/rotate).</small>
                    </div>

                    {{-- Interactive Cropper Container --}}
                    <div id="odc_cropper_container" class="mb-3 d-none">
                        <div style="max-height:220px;overflow:hidden;border-radius:8px;background:#0f172a;text-align:center;">
                            <img id="odc_cropper_img" style="max-width:100%;display:block;">
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 p-1 bg-slate-100 dark:bg-slate-900 rounded">
                            <small class="text-slate-400 text-[10px]">Atur Crop:</small>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odc_crop_rotate">🔄 Putar</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odc_crop_zoom_in">🔍+</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odc_crop_zoom_out">🔍-</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odc_crop_reset">🔁 Reset</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <a id="odcFullEditBtn" href="#" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 underline font-medium d-none">
                        Buka Formulir Lengkap ODC &rarr;
                    </a>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                    <button type="button" class="btn btn-primary btn-sm font-bold px-4" id="saveOdcBtn">{{ __('Simpan ODC') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ODP Modal -->
<div class="modal fade" id="odpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-bold" id="odpModalLabel">{{ __('Tambah ODP') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="odpForm">
                    <input type="hidden" id="odp_id" name="id">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="odp_code" class="form-label font-semibold">{{ __('Kode ODP') }}</label>
                            <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_code" name="code" placeholder="Contoh: ODP-01 (Opsional/Otomatis)">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="odp_name" class="form-label font-semibold">{{ __('Nama ODP') }}</label>
                            <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_name" name="name" required placeholder="Contoh: ODP-GUNGGURUNG-01">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="odp_address" class="form-label font-semibold">{{ __('Kampung / Lokasi Area') }}</label>
                        <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_address" name="address" placeholder="Contoh: Kp. Gunggurung RT 02/01">
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="odp_lat" class="form-label font-semibold">{{ __('Lintang (Lat)') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 font-monospace text-xs" id="odp_lat" name="latitude" required readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="odp_lng" class="form-label font-semibold">{{ __('Bujur (Lng)') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 font-monospace text-xs" id="odp_lng" name="longitude" required readonly>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="odp_port_count" class="form-label font-semibold">{{ __('Kapasitas (Port)') }}</label>
                            <input type="number" class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_port_count" name="port_count" value="8" min="1" max="64" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="odp_color" class="form-label font-semibold">{{ __('Warna Tube / Core') }}</label>
                            <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_color" name="color">
                                <option value="blue">Biru (Core 1)</option>
                                <option value="orange">Orange (Core 2)</option>
                                <option value="green">Hijau (Core 3)</option>
                                <option value="brown">Coklat (Core 4)</option>
                                <option value="grey">Abu-abu (Core 5)</option>
                                <option value="white">Putih (Core 6)</option>
                                <option value="red">Merah (Core 7)</option>
                                <option value="black">Hitam (Core 8)</option>
                                <option value="yellow">Kuning (Core 9)</option>
                                <option value="violet">Ungu (Core 10)</option>
                                <option value="pink">Pink (Core 11)</option>
                                <option value="aqua">Toska (Core 12)</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="odp_odc" class="form-label font-semibold">{{ __('Uplink ODC') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_odc" name="odc_id">
                            <option value="">{{ __('Pilih ODC') }}</option>
                            @foreach($odcModels ?? [] as $odc)
                                <option value="{{ $odc->id }}">{{ $odc->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="odp_parent_odp" class="form-label font-semibold">{{ __('Induk ODP (Parent ODP)') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_parent_odp" name="parent_odp_id">
                            <option value="">{{ __('Tanpa Induk (Uplink langsung ke ODC)') }}</option>
                            @foreach($odpModels ?? [] as $parentCandidate)
                                <option value="{{ $parentCandidate->id }}">{{ $parentCandidate->name }} ({{ $parentCandidate->code }})</option>
                            @endforeach
                        </select>
                        <small class="text-xs text-slate-400">{{ __('Gunakan untuk topologi ODP cascade (ODP ➔ ODP splitter)') }}</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="odp_description" class="form-label font-semibold">{{ __('Deskripsi') }}</label>
                        <textarea class="form-control dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_description" name="description" rows="2" placeholder="Catatan splitter / tiang..."></textarea>
                    </div>

                    {{-- Foto Saat Ini & Tombol Hapus --}}
                    <div id="odp_current_photo_container" class="mb-3 p-2 rounded bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 d-none">
                        <div class="d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center gap-2">
                                <img id="odp_current_photo_img" src="" style="width:50px;height:40px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">
                                <div>
                                    <span class="text-xs font-bold d-block text-slate-800 dark:text-slate-200">Foto Saat Ini</span>
                                    <span class="text-[10px] text-slate-400">Tersimpan di ODP</span>
                                </div>
                            </div>
                            <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2 text-xs" id="odp_delete_photo_btn">
                                <i class="fa fa-trash"></i> Hapus Foto
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="odp_photo_input" class="form-label font-semibold text-slate-700 dark:text-slate-200">{{ __('Foto Tiang / Fisik ODP') }}</label>
                        <input type="file" class="form-control text-xs dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="odp_photo_input" accept="image/*" capture="environment">
                        <small class="text-slate-500 text-[11px] block mt-1">Pilih foto tiang untuk diunggah dan disesuaikan (crop/rotate).</small>
                    </div>

                    {{-- Interactive Cropper Container --}}
                    <div id="odp_cropper_container" class="mb-3 d-none">
                        <div style="max-height:220px;overflow:hidden;border-radius:8px;background:#0f172a;text-align:center;">
                            <img id="odp_cropper_img" style="max-width:100%;display:block;">
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 p-1 bg-slate-100 dark:bg-slate-900 rounded">
                            <small class="text-slate-400 text-[10px]">Atur Crop:</small>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odp_crop_rotate">🔄 Putar</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odp_crop_zoom_in">🔍+</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odp_crop_zoom_out">🔍-</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="odp_crop_reset">🔁 Reset</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <a id="odpFullEditBtn" href="#" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 underline font-medium d-none">
                        Buka Formulir Lengkap ODP &rarr;
                    </a>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                    <button type="button" class="btn btn-primary btn-sm font-bold px-4" id="saveOdpBtn">{{ __('Simpan ODP') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- HTB Modal -->
<div class="modal fade" id="htbModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="htbModalLabel">{{ __('Tambah HTB') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="htbForm">
                    <input type="hidden" id="htb_id" name="id">
                    <div class="mb-3">
                        <label for="htb_name" class="form-label">{{ __('Nama HTB') }}</label>
                        <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100" id="htb_name" name="name" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="htb_lat" class="form-label">{{ __('Lintang') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="htb_lat" name="latitude" required readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="htb_lng" class="form-label">{{ __('Bujur') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="htb_lng" name="longitude" required readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="htb_uplink_type" class="form-label">{{ __('Tipe Uplink') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" id="htb_uplink_type" name="uplink_type" required>
                            <option value="odp">ODP</option>
                            <option value="htb">Parent HTB</option>
                        </select>
                    </div>
                    <div class="mb-3" id="htb_odp_group">
                        <label for="htb_odp" class="form-label">{{ __('Uplink ODP') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" id="htb_odp" name="odp_id">
                            <option value="">{{ __('Pilih ODP') }}</option>
                            @foreach($odps as $odp)
                                <option value="{{ $odp->id }}">{{ $odp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3 d-none" id="htb_parent_group">
                        <label for="htb_parent" class="form-label">{{ __('Induk HTB') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" id="htb_parent" name="parent_htb_id">
                            <option value="">{{ __('Pilih Induk HTB') }}</option>
                            @foreach($htbs as $htb)
                                <option value="{{ $htb->id }}">{{ $htb->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="htb_description" class="form-label">{{ __('Deskripsi') }}</label>
                        <textarea class="form-control dark:bg-slate-900 dark:text-slate-100" id="htb_description" name="description"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                <button type="button" class="btn btn-primary" id="saveHtbBtn">{{ __('Simpan HTB') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- Closure Modal -->
<div class="modal fade" id="closureModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="closureModalLabel">{{ __('Tambah Closure') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="closureForm">
                    <input type="hidden" id="closure_id" name="id">
                    <div class="mb-3">
                        <label for="closure_name" class="form-label">{{ __('Nama Closure') }}</label>
                        <input type="text" class="form-control dark:bg-slate-900 dark:text-slate-100" id="closure_name" name="name" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="closure_lat" class="form-label">{{ __('Lintang') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="closure_lat" name="latitude" required readonly>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="closure_lng" class="form-label">{{ __('Bujur') }}</label>
                            <input type="number" step="any" class="form-control dark:bg-slate-900 dark:text-slate-100" id="closure_lng" name="longitude" required readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="closure_capacity" class="form-label">{{ __('Kapasitas Core Optik') }}</label>
                        <div class="input-group mb-1">
                            <input type="number" class="form-control dark:bg-slate-900 dark:text-slate-100" id="closure_capacity" name="port_count" value="24" min="1" max="1000" required>
                            <span class="input-group-text dark:bg-slate-800 dark:text-slate-300">Core</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            <span class="small text-muted me-1 align-self-center">Preset:</span>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=4">4C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=6">6C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=8">8C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=12">12C</button>
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=24">24C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=48">48C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=96">96C</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('closure_capacity').value=144">144C</button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="closure_type" class="form-label">{{ __('Model Enclosure') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700" id="closure_type" name="type">
                            <option value="Dome">Dome (Kubah Tiang)</option>
                            <option value="Inline">Inline (Horizontal Jalur)</option>
                            <option value="Wall Mount">Wall Mount (Dinding / Handhole)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="closure_region" class="form-label">{{ __('Wilayah') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" id="closure_region" name="region_id">
                            <option value="">{{ __('Pilih Wilayah') }}</option>
                            @foreach($regions as $region)
                                <option value="{{ $region->id }}">{{ $region->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="closure_odc" class="form-label">{{ __('Uplink ODC') }}</label>
                        <select class="form-select dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" id="closure_odc" name="odc_id">
                            <option value="">{{ __('Pilih ODC') }}</option>
                            @foreach($odcModels ?? [] as $odc)
                                <option value="{{ $odc->id }}">{{ $odc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="closure_description" class="form-label">{{ __('Deskripsi') }}</label>
                        <textarea class="form-control dark:bg-slate-900 dark:text-slate-100" id="closure_description" name="description"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Tutup') }}</button>
                <button type="button" class="btn btn-primary" id="saveClosureBtn">{{ __('Simpan Closure') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- WiFi Modal -->
<div class="modal fade" id="wifiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-bold"><i data-lucide="wifi" class="w-5 h-5 inline-block mr-2"></i>Ganti WiFi Pelanggan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="wifiForm">
                    <input type="hidden" id="wifi_customer_id">
                    <div class="mb-3">
                        <label class="form-label">Nama SSID</label>
                        <div class="input-group">
                            <span class="input-group-text"><i data-lucide="signal" class="w-4 h-4"></i></span>
                            <input type="text" id="wifi_ssid" class="form-control dark:bg-slate-900 dark:text-slate-100" placeholder="Masukkan SSID baru" required maxlength="32">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password WiFi</label>
                        <div class="input-group">
                            <span class="input-group-text"><i data-lucide="key" class="w-4 h-4"></i></span>
                            <input type="text" id="wifi_password" class="form-control dark:bg-slate-900 dark:text-slate-100" placeholder="Minimal 8 karakter" required minlength="8">
                        </div>
                        <div class="form-text mt-2">
                            <i data-lucide="info" class="w-3 h-3 inline-block mr-1"></i> Perubahan akan dikirim ke GenieACS dan diupdate ke router pelanggan.
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="button" id="saveWifiBtn" class="btn btn-primary btn-sm font-bold px-4">
                    <span id="wifiBtnSpinner" class="spinner-border spinner-border-sm d-none me-2"></span>
                    Simpan Perubahan
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Optical Link Budget Diagnostic Modal -->
<div class="modal fade" id="opticalBudgetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-slate-900 text-slate-100 border border-slate-700 shadow-2xl rounded-xl">
            <div class="modal-header border-b border-slate-800 py-3 px-4 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-teal-500/20 text-teal-400 flex items-center justify-center font-bold text-sm">
                        <i class="fa fa-chart-line"></i>
                    </div>
                    <div>
                        <h5 class="modal-title font-bold text-sm text-slate-100 mb-0">Diagnostik Link Budget & Pelacakan Gangguan Optik</h5>
                        <p class="text-xs text-slate-400 mb-0" id="opticalModalCustomerTitle">Memuat informasi pelanggan...</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnRefreshOpticalLive" class="btn btn-sm btn-outline-info text-xs flex items-center gap-1.5 py-1 px-2.5 rounded-lg border-teal-500/50 text-teal-300 hover:bg-teal-500/20" title="Refresh Live Telemetri via TR-069 GenieACS">
                        <i class="fa fa-sync-alt" id="refreshOpticalIcon"></i>
                        <span>Live Refresh (TR-069)</span>
                    </button>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body p-4 max-h-[75vh] overflow-y-auto space-y-4">
                <!-- Loading State -->
                <div id="opticalModalLoading" class="py-12 text-center">
                    <div class="spinner-border text-teal-400 w-8 h-8" role="status"></div>
                    <p class="text-xs text-slate-400 mt-2">Menganalisis topologi jalur pasif OLT ➔ ODC ➔ ODP ➔ ONU...</p>
                </div>

                <!-- Error State -->
                <div id="opticalModalError" class="hidden p-3 rounded-lg bg-rose-950/40 border border-rose-500/40 text-rose-200 text-xs"></div>

                <!-- Content Container -->
                <div id="opticalModalContent" class="hidden space-y-4">
                    <!-- Diagnosis Box -->
                    <div id="opticalDiagBox" class="p-3.5 rounded-xl border space-y-2">
                        <div class="flex items-center justify-between">
                            <div class="font-bold text-sm flex items-center gap-2" id="opticalDiagTitle">
                                Status Normal
                            </div>
                            <span class="text-[10px] uppercase font-mono px-2 py-0.5 rounded bg-black/40 text-slate-300">Automated RCA</span>
                        </div>
                        <p class="text-xs leading-relaxed mb-0" id="opticalDiagRec"></p>
                    </div>

                    <!-- Key Metrics Grid -->
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
                        <div class="p-2.5 rounded-lg bg-slate-800/80 border border-slate-700/60">
                            <div class="text-[10px] text-slate-400 uppercase font-semibold">Optical Tx OLT</div>
                            <div class="text-sm font-bold text-teal-300 mt-0.5" id="m_tx_olt">+4.5 dBm</div>
                        </div>
                        <div class="p-2.5 rounded-lg bg-slate-800/80 border border-slate-700/60">
                            <div class="text-[10px] text-slate-400 uppercase font-semibold">Total Estimasi Loss</div>
                            <div class="text-sm font-bold text-rose-300 mt-0.5" id="m_total_loss">-19.6 dB</div>
                        </div>
                        <div class="p-2.5 rounded-lg bg-slate-800/80 border border-slate-700/60">
                            <div class="text-[10px] text-slate-400 uppercase font-semibold">Estimasi Teoretis Rx</div>
                            <div class="text-sm font-bold text-cyan-300 mt-0.5" id="m_theoretical_rx">-15.1 dBm</div>
                        </div>
                        <div class="p-2.5 rounded-lg bg-slate-800/80 border border-slate-700/60">
                            <div class="text-[10px] text-slate-400 uppercase font-semibold">Actual Rx (Deviasi)</div>
                            <div class="text-sm font-bold flex items-center gap-1.5 mt-0.5">
                                <span id="m_actual_rx" class="text-slate-100">-19.2 dBm</span>
                                <span id="m_deviation" class="text-xs font-bold">(-4.1 dB)</span>
                            </div>
                        </div>
                    </div>

                    <!-- Distance Crosscheck -->
                    <div class="p-2.5 rounded-lg bg-slate-800/40 border border-slate-700/40 flex items-center justify-between text-xs">
                        <div class="flex items-center gap-2 text-slate-400">
                            <i class="fa fa-route text-cyan-400"></i>
                            <span>Jarak Jalur Kabel (GIS Peta): <strong class="text-slate-200" id="m_gis_dist">0 m</strong></span>
                        </div>
                        <div class="text-slate-400">
                            <span>Jarak Optik Laser: <strong class="text-cyan-300" id="m_rtt_dist">0 m (OLT RTT)</strong></span>
                        </div>
                    </div>

                    <!-- Breakdown Segmen Pasif -->
                    <div class="space-y-2">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-400 flex items-center justify-between">
                            <span>Rincian Redaman Jalur Pasif (Step-by-Step)</span>
                            <span class="text-[10px] font-normal text-slate-500">Standar ITU-T G.652.D</span>
                        </div>
                        <div id="opticalSegmentsList" class="space-y-1.5"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-t border-slate-800 py-2.5 px-4 flex justify-between items-center">
                <span class="text-[11px] text-slate-500">
                    <i class="fa fa-shield-alt text-teal-400 mr-1"></i> dsBilling Optical Diagnostic Engine
                </span>
                <button type="button" class="btn btn-secondary btn-sm px-4 text-xs font-semibold" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Customer Modal (Quick Edit & Tambah Pelanggan / ONU) -->
<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-bold" id="customerModalLabel"><i data-lucide="user-check" class="w-5 h-5 inline-block mr-2"></i>Quick Edit Pelanggan / ONU</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="customerForm">
                    <input type="hidden" id="customer_node_id">
                    <div class="mb-3">
                        <label class="form-label font-bold text-xs uppercase text-slate-400">Nama Pelanggan / Nama ONU</label>
                        <input type="text" id="customer_node_name" name="name" class="form-control dark:bg-slate-900 dark:text-slate-100" placeholder="e.g. Bpk. Ahmad" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">No. WhatsApp / HP</label>
                            <input type="text" id="customer_node_phone" name="phone" class="form-control dark:bg-slate-900 dark:text-slate-100" placeholder="08xxxxxxxxxx">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">Uplink ODP Terhubung</label>
                            <select id="customer_node_odp" name="odp_id" class="form-select dark:bg-slate-900 dark:text-slate-100">
                                <option value="">-- Pilih ODP (Opsional) --</option>
                                @foreach($odpModels as $odpItem)
                                    <option value="{{ $odpItem->id }}">{{ $odpItem->name }} (Port: {{ $odpItem->port_count ?? 8 }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">Serial Number (SN) ONU</label>
                            <input type="text" id="customer_node_sn" name="serial_number" class="form-control font-mono dark:bg-slate-900 dark:text-slate-100" placeholder="e.g. ZTEGCXXXXXX">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">Alamat Singkat</label>
                            <input type="text" id="customer_node_address" name="address" class="form-control dark:bg-slate-900 dark:text-slate-100" placeholder="e.g. Jl. Melati No. 12">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">Latitude</label>
                            <input type="text" id="customer_node_lat" name="latitude" class="form-control font-mono text-xs dark:bg-slate-900 dark:text-slate-100" readonly>
                        </div>
                        <div class="col-6">
                            <label class="form-label font-bold text-xs uppercase text-slate-400">Longitude</label>
                            <input type="text" id="customer_node_lng" name="longitude" class="form-control font-mono text-xs dark:bg-slate-900 dark:text-slate-100" readonly>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-between">
                <div>
                    <a id="customerFullEditBtn" href="#" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 underline font-medium">
                        Buka Formulir Lengkap CRM &rarr;
                    </a>
                </div>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="saveCustomerBtn" class="btn btn-primary btn-sm font-bold px-4">
                        <span id="customerBtnSpinner" class="spinner-border spinner-border-sm d-none me-1"></span>
                        Simpan Pelanggan
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('styles')
<!-- Leaflet CSS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<!-- FontAwesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #map {
        height: 80vh;
        width: 100%;
        border-radius: 8px;
    }
    /* Clean dark basemap filter without Carto watermark */
    .map-tiles-dark {
        filter: invert(100%) hue-rotate(180deg) brightness(85%) contrast(90%) !important;
    }
    .modern-map-popup .leaflet-popup-content-wrapper {
        background: #0f172a !important; /* Very dark navy/slate */
        padding: 0 !important;
        box-shadow: 0 20px 25px -5px rgb(0 0 0 / 0.5), 0 8px 10px -6px rgb(0 0 0 / 0.5) !important;
        border: 1px solid #1e293b !important;
        border-radius: 12px !important;
    }
    .modern-map-popup .leaflet-popup-content {
        margin: 0 !important;
        width: 320px !important;
    }
    .modern-map-popup .leaflet-popup-tip {
        background: #0f172a !important;
    }
    .modern-map-popup .leaflet-popup-close-button {
        color: #94a3b8 !important;
        padding: 10px 10px 0 0 !important;
        font-size: 18px !important;
        z-index: 100 !important;
    }
    .modern-map-popup .leaflet-popup-close-button:hover {
        color: #ffffff !important;
        background: transparent !important;
    }
    .lucide-icon {
        display: inline-block;
        vertical-align: middle;
    }
    .leaflet-container a.leaflet-popup-close-button {
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    /* --- SMART MAP TOOLBAR --- */
    .map-smart-toolbar {
        display: flex; align-items: center; gap: 12px;
        padding: 10px 16px; background: rgba(15, 23, 42, 0.85);
        backdrop-filter: blur(8px);
        border-bottom: 1px solid rgba(0, 229, 255, 0.2);
    }
    .toolbar-select {
        background: #1e293b; color: #e2e8f0; border: 1px solid #334155;
        border-radius: 6px; padding: 6px 12px; font-size: 13px; outline: none;
    }
    .toolbar-select:focus { border-color: #00e5ff; box-shadow: 0 0 0 2px rgba(0, 229, 255, 0.2); }
    .toolbar-group { display: flex; gap: 8px; align-items: center; }
    
    .tb-btn {
        display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600;
        padding: 6px 14px; border-radius: 20px; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s; color: white; text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .tb-icon-btn {
        width: 32px; height: 32px; border-radius: 8px; border: 1px solid transparent;
        display: flex; align-items: center; justify-content: center; cursor: pointer;
        transition: all 0.2s; color: white;
    }
    .tb-olt { background: linear-gradient(135deg, #1e3a8a, #3b82f6); border-color: #60a5fa; box-shadow: 0 0 10px rgba(59, 130, 246, 0.4); }
    .tb-olt:hover { box-shadow: 0 0 15px rgba(59, 130, 246, 0.8); transform: translateY(-1px); }
    
    .tb-odc { background: linear-gradient(135deg, #78350f, #f59e0b); border-color: #fbbf24; box-shadow: 0 0 10px rgba(245, 158, 11, 0.4); color: #fff; }
    .tb-odc:hover { box-shadow: 0 0 15px rgba(245, 158, 11, 0.8); transform: translateY(-1px); }
    
    .tb-odp { background: linear-gradient(135deg, #064e3b, #10b981); border-color: #34d399; box-shadow: 0 0 10px rgba(16, 185, 129, 0.4); }
    .tb-odp:hover { box-shadow: 0 0 15px rgba(16, 185, 129, 0.8); transform: translateY(-1px); }
    
    .tb-htb { background: linear-gradient(135deg, #4c1d95, #8b5cf6); border-color: #a78bfa; }
    .tb-closure { background: #334155; border-color: #64748b; }
    .tb-cancel { background: #991b1b; border-color: #f87171; box-shadow: 0 0 10px rgba(239, 68, 68, 0.6); }
    
    .tb-edit { background: rgba(249, 115, 22, 0.2); color: #f97316; border-color: rgba(249, 115, 22, 0.5); }
    .tb-edit:hover { background: #f97316; color: white; }
    .tb-full { background: rgba(148, 163, 184, 0.2); color: #cbd5e1; border-color: rgba(148, 163, 184, 0.5); }
    .tb-full:hover { background: #cbd5e1; color: #0f172a; }
    .tb-refresh { background: rgba(6, 182, 212, 0.2); color: #06b6d4; border-color: rgba(6, 182, 212, 0.5); }
    .tb-refresh:hover { background: #06b6d4; color: white; }

    /* --- SMART MAP ICONS --- */
    .custom-icon {
        display: flex; align-items: center; justify-content: center;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(0,0,0,0.5);
        transition: transform 0.2s, box-shadow 0.2s;
        z-index: 500 !important;
    }
    .custom-icon i { filter: drop-shadow(0 2px 2px rgba(0,0,0,0.5)); }
    .custom-icon:hover { transform: scale(1.15); z-index: 1000 !important; }

    /* OLT: Server Core - Circular Glowing Blue */
    .custom-icon.icon-olt { 
        background: radial-gradient(circle, #3b82f6 0%, #1e3a8a 100%);
        border: 2px solid #93c5fd; 
        border-radius: 50%; /* Circle */
        box-shadow: 0 0 15px #3b82f6, inset 0 0 10px rgba(255,255,255,0.5);
    }
    
    /* ODC: Distribution Center - Hexagon-like Orange */
    .custom-icon.icon-odc { 
        background: linear-gradient(135deg, #f59e0b 0%, #92400e 100%);
        border: 2px solid #fde68a; 
        border-radius: 8px; /* Slightly rounded */
        transform: rotate(45deg);
        box-shadow: 0 0 15px #f59e0b;
    }
    .custom-icon.icon-odc i { transform: rotate(-45deg); } /* Unrotate the icon */
    
    /* ODP: Box - Sharp Square Neon Green */
    .custom-icon.icon-odp { 
        background: linear-gradient(to bottom right, #10b981, #065f46);
        border: 2px solid #a7f3d0; 
        border-radius: 2px; /* Sharp Square */
        box-shadow: 0 0 12px #10b981;
    }

    /* HTB: Purple Polygon */
    .custom-icon.icon-htb { 
        background: #8b5cf6; border: 2px solid #ddd6fe; border-radius: 50% 10% 50% 10%; 
        box-shadow: 0 0 10px #8b5cf6;
    }
    
    /* Closure: Dark Cylinder */
    .custom-icon.icon-closure { 
        background: #334155; border: 2px solid #94a3b8; border-radius: 12px 12px 4px 4px; 
    }

    /* Customer Online: Teardrop Drop Pin Cyan */
    .custom-icon.icon-customer-online { 
        background: #06b6d4; border: 2px solid #cffafe; 
        border-radius: 50% 50% 50% 0; /* Teardrop map pin */
        transform: rotate(-45deg);
        box-shadow: 0 0 10px #06b6d4;
    }
    .custom-icon.icon-customer-online i { transform: rotate(45deg); }

    /* Customer Offline: Teardrop Red/Yellow */
    .custom-icon.icon-customer-offline { 
        background: #ef4444; border: 2px solid #fecaca; color: white;
        border-radius: 50% 50% 50% 0;
        transform: rotate(-45deg);
        box-shadow: 0 0 10px #ef4444;
    }
    .custom-icon.icon-customer-offline i { transform: rotate(45deg); }
    /* Unified Modern Map Popup Styling */
    .modern-map-popup .network-card,
    .modern-map-popup .customer-card {
        width: 320px;
        padding: 0;
        color: #cbd5e1;
        font-family: "Inter", "Segoe UI", Tahoma, sans-serif;
        font-size: 12px;
        line-height: 1.4;
        background: #0f172a;
        border-radius: 12px;
        overflow: hidden;
    }
    .modern-map-popup .network-header,
    .modern-map-popup .customer-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        border-bottom: 1px solid #1e293b;
        background: rgba(30, 41, 59, 0.5);
    }
    .modern-map-popup .network-header-left,
    .modern-map-popup .customer-header-left {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        flex: 1;
    }
    .modern-map-popup .network-title-group {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }
    .modern-map-popup .network-title,
    .modern-map-popup .customer-header-title {
        font-size: 14px;
        font-weight: 700;
        color: #f1f5f9;
        letter-spacing: 0.01em;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 195px;
    }
    .modern-map-popup .network-subtitle {
        font-size: 10px;
        color: #94a3b8;
        font-family: "Consolas", monospace;
    }
    .modern-map-popup .network-badge,
    .modern-map-popup .customer-badge {
        font-size: 10px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        white-space: nowrap;
    }
    .modern-map-popup .badge-olt { background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: #fff; border: 1px solid #60a5fa; }
    .modern-map-popup .badge-odc { background: linear-gradient(135deg, #78350f, #f59e0b); color: #fff; border: 1px solid #fbbf24; }
    .modern-map-popup .badge-odp { background: linear-gradient(135deg, #064e3b, #10b981); color: #fff; border: 1px solid #34d399; }
    .modern-map-popup .badge-htb { background: linear-gradient(135deg, #4c1d95, #8b5cf6); color: #fff; border: 1px solid #a78bfa; }
    .modern-map-popup .badge-closure { background: #334155; color: #cbd5e1; border: 1px solid #64748b; }
    .modern-map-popup .badge-asset { background: linear-gradient(135deg, #0e7490, #06b6d4); color: #fff; border: 1px solid #22d3ee; }
    .modern-map-popup .badge-onu { background: #2563eb; color: #fff; }

    .modern-map-popup .network-content,
    .modern-map-popup .customer-content {
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .modern-map-popup .node-panel {
        background: rgba(30, 41, 59, 0.45);
        border: 1px solid rgba(71, 85, 105, 0.4);
        border-radius: 8px;
        padding: 8px 10px;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    .modern-map-popup .node-kv {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        font-size: 11px;
    }
    .modern-map-popup .node-kv-label {
        color: #94a3b8;
        font-weight: 500;
        white-space: nowrap;
    }
    .modern-map-popup .node-kv-value {
        color: #f1f5f9;
        font-weight: 600;
        text-align: right;
        word-break: break-word;
    }
    .modern-map-popup .node-progress-bg {
        width: 100%;
        height: 6px;
        background: #1e293b;
        border-radius: 999px;
        overflow: hidden;
        margin-top: 3px;
        margin-bottom: 2px;
    }
    .modern-map-popup .node-progress-bar {
        height: 100%;
        border-radius: 999px;
        transition: width 0.3s;
    }
    .modern-map-popup .node-note {
        font-size: 11px;
        color: #94a3b8;
        background: rgba(15, 23, 42, 0.6);
        border: 1px dashed rgba(71, 85, 105, 0.5);
        border-radius: 6px;
        padding: 6px 8px;
    }
    .modern-map-popup .node-actions {
        display: flex;
        gap: 6px;
        margin-top: 4px;
    }
    .modern-map-popup .node-btn {
        flex: 1;
        padding: 7px 6px;
        border-radius: 6px;
        border: none;
        font-size: 10px;
        font-weight: 700;
        text-align: center;
        text-decoration: none !important;
        text-transform: uppercase;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
        transition: all 0.15s ease;
        line-height: 1.2;
    }
    .modern-map-popup .node-btn:hover { filter: brightness(1.15); transform: translateY(-1px); }
    .modern-map-popup .node-btn-primary { background: #2563eb; color: #fff !important; }
    .modern-map-popup .node-btn-amber { background: #d97706; color: #fff !important; }
    .modern-map-popup .node-btn-emerald { background: #059669; color: #fff !important; }
    .modern-map-popup .node-btn-purple { background: #7c3aed; color: #fff !important; }
    .modern-map-popup .node-btn-secondary { background: #334155; color: #e2e8f0 !important; }
    .modern-map-popup .node-btn-danger { background: #dc2626; color: #fff !important; }

    .modern-map-popup .status-dot {
        font-size: 16px;
        font-weight: 700;
        line-height: 1;
    }
    .modern-map-popup .top-row {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .modern-map-popup .ip-box {
        flex: 1;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 8px 10px;
        border-radius: 10px;
        background: rgba(30, 41, 59, 0.55);
        border: 1px solid rgba(71, 85, 105, 0.5);
    }
    .modern-map-popup .ip-text {
        font-family: "Consolas", "Menlo", monospace;
        font-size: 12px;
        font-weight: 700;
        color: #38bdf8;
    }
    .modern-map-popup .status-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 12px;
    }
    .modern-map-popup .status-label {
        color: #94a3b8;
        font-weight: 600;
    }
    .modern-map-popup .status-value {
        font-size: 13px;
        font-weight: 800;
        letter-spacing: 0.08em;
    }
    .modern-map-popup .status-online { color: #22c55e; }
    .modern-map-popup .status-offline { color: #ef4444; }
    .modern-map-popup .acs-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
    }
    .modern-map-popup .acs-title {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #c084fc;
        font-weight: 700;
    }
    .modern-map-popup .acs-up {
        color: #94a3b8;
        font-size: 11px;
        font-weight: 600;
    }
    .modern-map-popup .acs-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    .modern-map-popup .acs-item {
        text-align: center;
        background: rgba(15, 23, 42, 0.35);
        border-radius: 8px;
        padding: 6px 4px;
    }
    .modern-map-popup .acs-label {
        font-size: 9px;
        color: #64748b;
        font-weight: 700;
        text-transform: uppercase;
    }
    .modern-map-popup .acs-value {
        margin-top: 2px;
        font-size: 13px;
        font-weight: 800;
    }
    .modern-map-popup .acs-value-start { color: #facc15; }
    .modern-map-popup .acs-value-now-online { color: #22c55e; }
    .modern-map-popup .acs-value-now-offline { color: #64748b; }
    .modern-map-popup .btn-grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    .modern-map-popup .btn-grid-3 {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 8px;
    }
    .modern-map-popup .traffic-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 8px;
    }
    .modern-map-popup .traffic-title {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #e2e8f0;
        font-weight: 700;
        font-size: 12px;
    }
    .modern-map-popup .traffic-legend {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        color: #cbd5e1;
        font-size: 10px;
        font-weight: 700;
    }
    .modern-map-popup .traffic-dot {
        width: 8px;
        height: 8px;
        border-radius: 999px;
        display: inline-block;
        margin-right: 4px;
    }
    .modern-map-popup .traffic-dot-tx { background: #3b82f6; }
    .modern-map-popup .traffic-dot-rx { background: #22c55e; }
    .modern-map-popup .traffic-chart {
        height: 68px;
        border-radius: 8px;
        background: rgba(15, 23, 42, 0.5);
        border: 1px solid rgba(71, 85, 105, 0.4);
        position: relative;
        overflow: hidden;
    }
    .modern-map-popup .traffic-foot {
        margin-top: 6px;
        display: flex;
        justify-content: space-between;
        color: #94a3b8;
        font-size: 10px;
        font-weight: 700;
    }
    .modern-map-popup .distance-row {
        text-align: center;
        border-top: 1px solid #1f2937;
        padding-top: 8px;
        color: #22d3ee;
        font-weight: 800;
        font-size: 14px;
    }
    .modern-map-popup .customer-badge {
        background: #2563ebcc;
        color: #fff;
        font-size: 10px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 999px;
    }
    .modern-map-popup .card-panel {
        background: rgba(30, 41, 59, 0.45);
        border: 1px solid rgba(71, 85, 105, 0.45);
        border-radius: 10px;
    }
    .modern-map-popup .kv-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
    }
    .modern-map-popup .popup-btn {
        border: 0;
        border-radius: 10px;
        color: #fff;
        font-weight: 700;
        font-size: 10px;
        letter-spacing: 0.01em;
        text-transform: uppercase;
        /* padding: 9px 10px; */
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all .15s ease;
        width: 100%;
        min-height: 36px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.12);
        cursor: pointer;
    }
    .modern-map-popup .popup-btn:hover { filter: brightness(1.08); }
    .modern-map-popup .popup-btn:active { transform: scale(0.98); }
    .modern-map-popup .popup-btn.icon-top {
        flex-direction: column;
        gap: 2px;
        min-height: 48px;
        font-size: 10px;
    }
    .modern-map-popup .popup-btn.main-action {
        min-height: 40px;
        font-size: 12px;
    }
    .modern-map-popup .btn-cyan { background: #06b6d4; }
    .modern-map-popup .btn-green { background: #16a34a; }
    .modern-map-popup .btn-emerald { background: #10b981; }
    .modern-map-popup .btn-red { background: #dc2626; }
    .modern-map-popup .btn-blue { background: #2563eb; }
    .modern-map-popup .btn-slate { background: #334155; }
    .custom-icon.icon-modem {
        background: #7c3aed !important;
        border-color: #6d28d9 !important;
        color: #ffffff !important;
        box-shadow: 0 4px 12px rgba(124, 58, 237, 0.45);
    }

    /* Always dark popup */
    .modern-map-popup, .leaflet-popup-content-wrapper {
        --mp-bg: #0f172a;
        --mp-border: #1e293b;
        --mp-text: #cbd5e1;
        --mp-muted: #94a3b8;
        --mp-title: #f1f5f9;
        --mp-panel: rgba(30, 41, 59, 0.45);
        --mp-panel-border: rgba(71, 85, 105, 0.45);
        --mp-chip: #2563ebcc;
        --mp-distance: #22d3ee;
    }

    .modern-map-popup .leaflet-popup-content-wrapper {
        background: var(--mp-bg) !important;
        border-color: var(--mp-border) !important;
    }
    .modern-map-popup .leaflet-popup-tip { background: var(--mp-bg) !important; }
    .modern-map-popup .leaflet-popup-close-button { color: var(--mp-muted) !important; }
    .modern-map-popup .customer-card { color: var(--mp-text); }
    .modern-map-popup .customer-header { border-bottom-color: var(--mp-border); }
    .modern-map-popup .customer-header-title { color: var(--mp-title); }
    .modern-map-popup .status-label,
    .modern-map-popup .acs-up,
    .modern-map-popup .traffic-foot,
    .modern-map-popup .acs-label { color: var(--mp-muted); }
    .modern-map-popup .ip-box,
    .modern-map-popup .card-panel,
    .modern-map-popup .acs-item,
    .modern-map-popup .traffic-chart {
        background: var(--mp-panel);
        border-color: var(--mp-panel-border);
    }
    .modern-map-popup .ip-text,
    .modern-map-popup .traffic-title,
    .modern-map-popup .traffic-legend { color: var(--mp-text); }
    .modern-map-popup .distance-row {
        border-top-color: var(--mp-border);
        color: var(--mp-distance);
    }
    .modern-map-popup .customer-badge {
        background: var(--mp-chip);
        color: var(--mp-title);
    }

    /* --- SMART MAP TOOLBAR --- */
    .map-smart-toolbar {
        display: flex; align-items: center; gap: 12px;
        padding: 10px 16px; background: rgba(15, 23, 42, 0.85);
        backdrop-filter: blur(8px);
        border-bottom: 1px solid rgba(0, 229, 255, 0.2);
    }
    .toolbar-select {
        background: #1e293b; color: #e2e8f0; border: 1px solid #334155;
        border-radius: 6px; padding: 6px 12px; font-size: 13px; outline: none;
    }
    .toolbar-select:focus { border-color: #00e5ff; box-shadow: 0 0 0 2px rgba(0, 229, 255, 0.2); }
    .toolbar-group { display: flex; gap: 8px; align-items: center; }
    
    .tb-btn {
        display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600;
        padding: 6px 14px; border-radius: 20px; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s; color: white; text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .tb-icon-btn {
        width: 32px; height: 32px; border-radius: 8px; border: 1px solid transparent;
        display: flex; align-items: center; justify-content: center; cursor: pointer;
        transition: all 0.2s; color: white;
    }
    .tb-olt { background: linear-gradient(135deg, #1e3a8a, #3b82f6); border-color: #60a5fa; box-shadow: 0 0 10px rgba(59, 130, 246, 0.4); }
    .tb-olt:hover { box-shadow: 0 0 15px rgba(59, 130, 246, 0.8); transform: translateY(-1px); }
    
    .tb-odc { background: linear-gradient(135deg, #78350f, #f59e0b); border-color: #fbbf24; box-shadow: 0 0 10px rgba(245, 158, 11, 0.4); color: #fff; }
    .tb-odc:hover { box-shadow: 0 0 15px rgba(245, 158, 11, 0.8); transform: translateY(-1px); }
    
    .tb-odp { background: linear-gradient(135deg, #064e3b, #10b981); border-color: #34d399; box-shadow: 0 0 10px rgba(16, 185, 129, 0.4); }
    .tb-odp:hover { box-shadow: 0 0 15px rgba(16, 185, 129, 0.8); transform: translateY(-1px); }
    
    .tb-htb { background: linear-gradient(135deg, #4c1d95, #8b5cf6); border-color: #a78bfa; }
    .tb-closure { background: #334155; border-color: #64748b; }
    .tb-cancel { background: #991b1b; border-color: #f87171; box-shadow: 0 0 10px rgba(239, 68, 68, 0.6); }
    
    .tb-edit { background: rgba(249, 115, 22, 0.2); color: #f97316; border-color: rgba(249, 115, 22, 0.5); }
    .tb-edit:hover { background: #f97316; color: white; }
    .tb-full { background: rgba(148, 163, 184, 0.2); color: #cbd5e1; border-color: rgba(148, 163, 184, 0.5); }
    .tb-full:hover { background: #cbd5e1; color: #0f172a; }
    .tb-refresh { background: rgba(6, 182, 212, 0.2); color: #06b6d4; border-color: rgba(6, 182, 212, 0.5); }
    .tb-refresh:hover { background: #06b6d4; color: white; }

    /* --- SMART MAP ICONS --- */
    .custom-icon {
        display: flex; align-items: center; justify-content: center;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(0,0,0,0.5);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .custom-icon i { filter: drop-shadow(0 2px 2px rgba(0,0,0,0.5)); }
    .custom-icon:hover { transform: scale(1.1); z-index: 1000 !important; }

    /* OLT: Server Core - Circular Glowing Blue */
    .custom-icon.icon-olt { 
        background: radial-gradient(circle, #3b82f6 0%, #1e3a8a 100%);
        border: 3px solid #93c5fd; 
        border-radius: 50%; /* Circle */
        box-shadow: 0 0 15px #3b82f6, inset 0 0 10px rgba(255,255,255,0.5);
    }
    
    /* ODC: Distribution Center - Diamond/Hexagon Orange */
    .custom-icon.icon-odc { 
        background: linear-gradient(135deg, #f59e0b 0%, #92400e 100%);
        border: 2px solid #fde68a; 
        border-radius: 8px; /* Slightly rounded */
        transform: rotate(45deg);
        box-shadow: 0 0 15px #f59e0b;
    }
    .custom-icon.icon-odc i { transform: rotate(-45deg); } /* Unrotate the icon */
    
    /* ODP: Box - Sharp Square Neon Green */
    .custom-icon.icon-odp { 
        background: linear-gradient(to bottom right, #10b981, #065f46);
        border: 2px solid #a7f3d0; 
        border-radius: 2px; /* Sharp Square */
        box-shadow: 0 0 12px #10b981;
    }

    /* HTB: Purple Polygon */
    .custom-icon.icon-htb { 
        background: #8b5cf6; border: 2px solid #ddd6fe; border-radius: 50% 10% 50% 10%; 
        box-shadow: 0 0 10px #8b5cf6;
    }
    
    /* Closure: Dark Cylinder */
    .custom-icon.icon-closure { 
        background: #334155; border: 2px solid #94a3b8; border-radius: 12px 12px 4px 4px; 
    }

    /* Customer Online: Teardrop Drop Pin Cyan */
    .custom-icon.icon-customer-online { 
        background: #06b6d4; border: 2px solid #cffafe; 
        border-radius: 50% 50% 50% 0; /* Teardrop map pin */
        transform: rotate(-45deg);
        box-shadow: 0 0 10px #06b6d4;
    }
    .custom-icon.icon-customer-online i { transform: rotate(45deg); }

    /* Customer Offline: Teardrop Red/Yellow */
    .custom-icon.icon-customer-offline { 
        background: #ef4444; border: 2px solid #fecaca; color: white;
        border-radius: 50% 50% 50% 0;
        transform: rotate(-45deg);
        box-shadow: 0 0 10px #ef4444;
    }
    .custom-icon.icon-customer-offline i { transform: rotate(45deg); }

    
    /* Override default Leaflet padding for full control */
    .leaflet-popup-content {
        margin: 0 !important;
        padding: 0 !important;
    }

    /* Styles for legacy map-popup (OLT, ODC, ODP) */
    .map-popup {
        font-family: "Inter", sans-serif;
        padding: 16px 20px;
        color: #e2e8f0;
        min-width: 240px;
    }
    .map-popup-title {
        color: #00e5ff;
        font-size: 15px;
        font-weight: 700;
        margin-top: 0;
        margin-bottom: 16px;
        border-bottom: 1px solid #1e293b;
        padding-bottom: 12px;
    }
    .map-popup-table { width: 100%; font-size: 12px; margin-bottom: 16px; border-collapse: separate; border-spacing: 0 8px; }
    .map-popup-label { color: #94a3b8; padding-right: 12px; vertical-align: top; }
    .map-popup-value { font-weight: 600; color: #f8fafc; vertical-align: top; line-height: 1.4; }
    .map-popup-actions { display: flex; gap: 12px; margin-top: 16px; padding-top: 4px; }
    .map-popup-btn {
        flex: 1;
        padding: 6px;
        border-radius: 6px;
        border: none;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
        text-align: center;
        text-decoration: none;
    }
    .btn-outline-primary { 
        background: #3b82f6; 
        border: 1px solid #3b82f6; 
        color: #fbffffff; }
    .btn-outline-primary:hover { background: #3b82f6; color: white; }
    .btn-danger { background: #ef4444; color: white; }
    .btn-danger:hover { background: #dc2626; }

    /* --- BOOTSTRAP MODAL POLYFILL FOR TAILWIND --- */
    .modal {
        position: fixed; top: 0; left: 0; width: 100vw; height: 100vh;
        background: rgba(15, 23, 42, 0.75); z-index: 9999;
        display: none; align-items: center; justify-content: center;
        backdrop-filter: blur(4px);
    }
    .modal.show { display: flex !important; }
    .modal-dialog {
        background: #1e293b !important; color: #f8fafc !important; border-radius: 12px;
        width: 100%; max-width: 500px; padding: 0;
        box-shadow: 0 20px 25px -5px rgba(0,0,0,0.5), 0 8px 10px -6px rgba(0,0,0,0.5);
        max-height: 90vh; overflow-y: auto; border: 1px solid #334155;
        margin: 1.75rem auto; position: relative;
    }
    .modal-content { 
        padding: 20px; 
        background: transparent !important; /* Rely on modal-dialog */
        color: #f8fafc !important;
        border: none !important;
    }
    .modal-body {
        background: transparent !important;
        color: #f8fafc !important;
    }
    .modal-header { 
        display: flex; justify-content: space-between; align-items: center;
        border-bottom: 1px solid #334155; padding-bottom: 15px; margin-bottom: 20px; 
    }
    .modal-title { font-size: 1.25rem; font-weight: 700; margin: 0; color: #00e5ff; }
    .btn-close { 
        background: transparent; border: none; font-size: 1.5rem; 
        color: #94a3b8; cursor: pointer; line-height: 1; padding: 0;
    }
    .btn-close:hover { color: #f8fafc; }
    .btn-close::before { content: "\00d7"; } /* multiplication sign */
    
    .form-control, .form-select {
        width: 100%; padding: 10px 12px; margin-top: 4px; margin-bottom: 16px;
        background: #0f172a; border: 1px solid #475569; color: #f8fafc;
        border-radius: 6px; outline: none; transition: border-color 0.2s;
    }
    .form-control:focus, .form-select:focus { border-color: #00e5ff; box-shadow: 0 0 0 2px rgba(0,229,255,0.2); }
    
    .form-label, label { display: block; font-size: 0.875rem; color: #142c48ff; font-weight: 500; }
    .mb-3 { margin-bottom: 0; }
    .d-none { display: none !important; }
    
    .modal-footer { 
        display: flex; justify-content: flex-end; gap: 12px; 
        margin-top: 10px; border-top: 1px solid #334155; padding-top: 15px; 
    }
    .btn { 
        border-radius: 6px; 
        cursor: pointer; border: none; 
        font-weight: 600; 
        font-size: 0.875rem; 
        transition: background 0.2s;
    }
    .btn-primary { background: #06b6d4; color: white; padding: 8px 16px; }
    .btn-primary:hover { background: #0891b2; }
    .btn-secondary { background: #334155; color: white; padding: 8px 16px; }
    .btn-secondary:hover { background: #1e293b; }

    /* Modal Dark Theme Overrides */
    .modal-content { 
        padding: 20px; 
        background: #0f172a !important; 
        color: #f8fafc !important;
        border: 1px solid #1e293b !important;
        border-radius: 12px;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
    }
    .modal-header {
        border-bottom: 1px solid #1e293b;
        padding-bottom: 15px;
        margin-bottom: 15px;
    }
    .modal-footer {
        border-top: 1px solid #1e293b;
        padding-top: 15px;
        margin-top: 15px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }
    .form-control, .form-select {
        background-color: #1e293b !important;
        border-color: #334155 !important;
        color: #f8fafc !important;
    }
    .form-control:focus, .form-select:focus {
        border-color: #06b6d4 !important;
        box-shadow: 0 0 0 0.25rem rgba(6, 182, 212, 0.25) !important;
    }

    /* Leaflet Popup Dark Theme */
    .leaflet-popup-content-wrapper {
        background-color: #0f172a !important;
        color: #f8fafc !important;
        border: 1px solid #1e293b;
        border-radius: 12px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
    }
    .leaflet-popup-tip {
        background-color: #0f172a !important;
        border: 1px solid #1e293b;
    }
    
    /* Legacy Popup Button Fixes */
    .map-popup-btn {
        flex: 1;
        padding: 8px 12px;
        border-radius: 8px !important;
        border: none !important;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        text-align: center;
        text-decoration: none;
        text-transform: uppercase;
        color: white !important;
    }
    .btn-outline-primary.map-popup-btn { background: #3b82f6 !important; }
    .btn-outline-primary.map-popup-btn:hover { background: #2563eb !important; }
    .btn-outline-secondary.map-popup-btn { background: #475569 !important; }
    .btn-outline-secondary.map-popup-btn:hover { background: #334155 !important; }
    .btn-danger.map-popup-btn { background: #ef4444 !important; }
    .btn-danger.map-popup-btn:hover { background: #dc2626 !important; }

</style>
@endpush
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Bulletproof Bootstrap Modal Polyfill for dark theme NOC
    window.bootstrap = window.bootstrap || {};
    window.bootstrap.Modal = function(el) {
        this.el = typeof el === 'string' ? document.querySelector(el) : el;
        this.show = function() {
            if (this.el) {
                this.el.classList.add('show');
                this.el.style.display = 'flex';
                this.el.style.zIndex = '99999';
            }
        };
        this.hide = function() {
            if (this.el) {
                this.el.classList.remove('show');
                this.el.style.display = 'none';
            }
        };
    };
    window.bootstrap.Modal.getInstance = function(el) {
        var element = typeof el === 'string' ? document.querySelector(el) : el;
        return {
            hide: function() {
                if (element) {
                    element.classList.remove('show');
                    element.style.display = 'none';
                }
            }
        };
    };
    document.addEventListener('click', function(e) {
        if (e.target.closest('[data-bs-dismiss="modal"]')) {
            var m = e.target.closest('.modal');
            if (m) {
                m.classList.remove('show');
                m.style.display = 'none';
            }
        }
    });
</script>

<!-- Leaflet JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet-polylinedecorator@1.6.0/dist/leaflet.polylineDecorator.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/leaflet-ant-path@1.3.0/dist/leaflet-ant-path.min.js"></script>
<!-- Lucide Icons -->
<script src="https://unpkg.com/lucide@latest"></script>
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Data from Controller
        var customers = @json($customers) || [];
        var odps = @json($odps) || [];
        var htbs = @json($htbs) || [];
        var closures = @json($closures) || [];
        var odcs = @json($odcs) || [];
        var olts = @json($olts) || [];
        var assets = @json($assets) || [];
        var modemDataRecords = @json($modemDataRecords ?? []) || [];
        var coordinatorRegionId = @json($coordinatorRegionId ?? null);
        var canManageMap = @json($canManageMap ?? false);
        var canEditCustomer = @json($canEditCustomer ?? false);

        function formatGisPhotoUrl(url) {
            if (!url || typeof url !== 'string') return '';
            if (url.startsWith('data:')) return url;
            // Normalize absolute URL containing /storage/ to relative /storage/ to avoid HTTP Mixed Content on HTTPS
            url = url.replace(/^https?:\/\/[^\/]+(\/storage\/.*)$/, '$1');
            if (url.startsWith('http://') || url.startsWith('https://')) return url;
            if (url.startsWith('/storage/')) return url;
            if (url.startsWith('storage/')) return '/' + url;
            if (url.startsWith('/')) return url;
            return '/storage/' + url;
        }

        // Initialize map
        // Server Location: -6.800278, 105.939159
        var defaultLat = -6.800278;
        var defaultLng = 105.939159;
        var initialZoom = 20; // Adjusted zoom for better initial view of the area

        function hasCoord(o) {
            return o && typeof o.latitude !== 'undefined' && typeof o.longitude !== 'undefined' && o.latitude !== null && o.longitude !== null;
        }
        function firstWithCoord(arr) {
            for (var i = 0; i < arr.length; i++) {
                if (hasCoord(arr[i])) return arr[i];
            }
            return null;
        }
        function toNumber(value) {
            var num = parseFloat(value);
            return Number.isFinite(num) ? num : null;
        }
        function calculateDistanceMeters(lat1, lng1, lat2, lng2) {
            var aLat = toNumber(lat1);
            var aLng = toNumber(lng1);
            var bLat = toNumber(lat2);
            var bLng = toNumber(lng2);
            if (aLat === null || aLng === null || bLat === null || bLng === null) {
                return null;
            }
            var toRad = function(v) { return v * Math.PI / 180; };
            var earthRadius = 6371000;
            var dLat = toRad(bLat - aLat);
            var dLng = toRad(bLng - aLng);
            var sinDLat = Math.sin(dLat / 2);
            var sinDLng = Math.sin(dLng / 2);
            var h = sinDLat * sinDLat + Math.cos(toRad(aLat)) * Math.cos(toRad(bLat)) * sinDLng * sinDLng;
            var c = 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
            return earthRadius * c;
        }
        function formatDistance(value) {
            if (value === null || !Number.isFinite(value)) {
                return '-';
            }
            if (value < 1000) {
                return Math.round(value) + ' m';
            }
            return (value / 1000).toFixed(2) + ' km';
        }
        function calculatePolylineDistanceMeters(pathPoints) {
            if (!Array.isArray(pathPoints) || pathPoints.length < 2) {
                return null;
            }
            var total = 0;
            for (var i = 1; i < pathPoints.length; i++) {
                var prev = pathPoints[i - 1];
                var curr = pathPoints[i];
                var segment = calculateDistanceMeters(prev[0], prev[1], curr[0], curr[1]);
                if (segment === null) {
                    return null;
                }
                total += segment;
            }
            return total;
        }
        function getLineDistanceMeters(startLat, startLng, endLat, endLng, key) {
            var pathPoints = [[startLat, startLng]];
            if (key && Array.isArray(waypoints[key])) {
                waypoints[key].forEach(function(p) {
                    pathPoints.push([p.lat, p.lng]);
                });
            }
            pathPoints.push([endLat, endLng]);
            return calculatePolylineDistanceMeters(pathPoints);
        }
        // Auto-center logic commented out to prioritize server location
        /*
        var picked = firstWithCoord(customers) || firstWithCoord(olts) || firstWithCoord(odcs);
        if (picked) {
            defaultLat = picked.latitude;
            defaultLng = picked.longitude;
        }
        */

        var map = L.map('map').setView([defaultLat, defaultLng], initialZoom);
        var isPickerMode = new URLSearchParams(window.location.search).get('picker') === '1';

        var googleHybrid = L.tileLayer('https://mt1.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
            maxZoom: 22,
            subdomains: ['mt0','mt1','mt2','mt3'],
            attribution: '&copy; Google Hybrid Satellite HD'
        });

        var googleRoad = L.tileLayer('https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
            maxZoom: 22,
            subdomains: ['mt0','mt1','mt2','mt3'],
            attribution: '&copy; Google Road Clean HD'
        });

        var osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        });
        
        var darkLayer = L.tileLayer('https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
            maxZoom: 22,
            subdomains: ['mt0','mt1','mt2','mt3'],
            className: 'map-tiles-dark',
            attribution: '&copy; dsBilling Night Mode (Google)'
        });

        // Default to Google Hybrid Satellite HD
        googleHybrid.addTo(map);

        var baseMaps = {
            "🛰️ Google Satellite Hybrid": googleHybrid,
            "🗺️ Google Road Clean": googleRoad,
            "🌐 OpenStreetMap": osm,
            "🌙 Mode Gelap (Clean Dark)": darkLayer
        };
        L.control.layers(baseMaps).addTo(map);

        var onlineColor = '#00f2ff';
        var onlinePulseColor = '#00d8ff';

        // Listen for theme changes to auto-switch map layer
        window.addEventListener('themeChanged', function(e) {
            if (e.detail.theme === 'dark') {
                if (map.hasLayer(osm)) map.removeLayer(osm);
                if (map.hasLayer(googleRoad)) map.removeLayer(googleRoad);
                // Keep hybrid if user prefers satellite, otherwise switch to darkLayer
                if (!map.hasLayer(googleHybrid) && !map.hasLayer(darkLayer)) darkLayer.addTo(map);
            } else {
                if (map.hasLayer(darkLayer)) {
                    map.removeLayer(darkLayer);
                    googleHybrid.addTo(map);
                }
            }
        });

        // Feature Groups for bounds
        var markers = L.featureGroup().addTo(map);
        var lines = L.featureGroup().addTo(map);
        var onlineOverlay = L.featureGroup().addTo(map);
        var editLayer = L.featureGroup().addTo(map);
        var markerMap = {}; // Store markers for easy access
        var allMarkerObjs = []; // Store all marker objects for filtering
        window.arrowIntervals = []; // Track moving arrow intervals
        var editMode = false;
        var waypoints = {};

        // Helper for visibility
        function isVisible(item, type) {
            var areaFilter = document.getElementById('areaFilter');
            var selectedRegionId = areaFilter ? areaFilter.value : "";
            if (selectedRegionId === "" && coordinatorRegionId) {
                selectedRegionId = String(coordinatorRegionId);
            }
            
            if (selectedRegionId === "") return true;
            
            // Infrastructure always visible
            if (['olt', 'odc', 'asset', 'closure', 'modem'].includes(type)) return true;

            if (type === 'odp') return item.region_id == selectedRegionId;
            if (type === 'htb') {
                return item.odp && item.odp.region_id == selectedRegionId;
            }
            if (type === 'customer') {
                if (!selectedRegionId) return true;
                var matchedOdp = item.odp_id ? odps.find(o => o.id == item.odp_id) : (item.odp || null);
                if (!matchedOdp) return true;
                return matchedOdp.region_id == selectedRegionId;
            }
            
            return true;
        }

        function updateMapVisibility() {
            markers.clearLayers();
            
            allMarkerObjs.forEach(function(obj) {
                if (isVisible(obj.data, obj.type)) {
                    obj.marker.addTo(markers);
                }
            });
            
            drawLines();
        }

        // Color Mapping for Cables
        const colorMap = {
            'BLUE': 'blue', 'BIRU': 'blue',
            'ORANGE': 'orange', 'ORANYE': 'orange',
            'GREEN': 'green', 'HIJAU': 'green',
            'BROWN': 'brown', 'COKLAT': 'brown',
            'SLATE': 'slategray', 'ABU-ABU': 'gray', 'ABU': 'gray',
            'WHITE': 'white', 'PUTIH': 'white',
            'RED': 'red', 'MERAH': 'red',
            'BLACK': 'black', 'HITAM': 'black',
            'YELLOW': 'yellow', 'KUNING': 'yellow',
            'VIOLET': 'violet', 'UNGU': 'purple',
            'ROSE': 'pink', 'MERAH MUDA': 'pink',
            'AQUA': 'aqua', 'TOSCA': 'turquoise'
        };
        const colorLabelMap = {
            'BLUE': 'Blue (Biru)',
            'BIRU': 'Blue (Biru)',
            'ORANGE': 'Orange (Oranye)',
            'ORANYE': 'Orange (Oranye)',
            'GREEN': 'Green (Hijau)',
            'HIJAU': 'Green (Hijau)',
            'BROWN': 'Brown (Coklat)',
            'COKLAT': 'Brown (Coklat)',
            'SLATE': 'Slate',
            'ABU-ABU': 'Abu-abu',
            'ABU': 'Abu-abu',
            'WHITE': 'White (Putih)',
            'PUTIH': 'White (Putih)',
            'RED': 'Red (Merah)',
            'MERAH': 'Red (Merah)',
            'BLACK': 'Black (Hitam)',
            'HITAM': 'Black (Hitam)',
            'YELLOW': 'Yellow (Kuning)',
            'KUNING': 'Yellow (Kuning)',
            'VIOLET': 'Violet (Ungu)',
            'UNGU': 'Violet (Ungu)',
            'ROSE': 'Rose (Merah Muda)',
            'MERAH MUDA': 'Rose (Merah Muda)',
            'AQUA': 'Aqua (Tosca)',
            'TOSCA': 'Aqua (Tosca)'
        };
        const colorHexLabelMap = {
            '#0000FF': 'Blue (Biru)',
            '#FFA500': 'Orange (Oranye)',
            '#00FF00': 'Green (Hijau)',
            '#A52A2A': 'Brown (Coklat)',
            '#708090': 'Slate',
            '#808080': 'Abu-abu',
            '#FFFFFF': 'White (Putih)',
            '#FF0000': 'Red (Merah)',
            '#000000': 'Black (Hitam)',
            '#FFFF00': 'Yellow (Kuning)',
            '#800080': 'Violet (Ungu)',
            '#FFC0CB': 'Rose (Merah Muda)',
            '#00FFFF': 'Aqua (Tosca)',
            '#40E0D0': 'Aqua (Tosca)'
        };
        const colorPalette = [
            { hex: '#0000FF', label: 'Blue (Biru)' },
            { hex: '#FFA500', label: 'Orange (Oranye)' },
            { hex: '#00FF00', label: 'Green (Hijau)' },
            { hex: '#A52A2A', label: 'Brown (Coklat)' },
            { hex: '#708090', label: 'Slate' },
            { hex: '#808080', label: 'Abu-abu' },
            { hex: '#FFFFFF', label: 'White (Putih)' },
            { hex: '#FF0000', label: 'Red (Merah)' },
            { hex: '#000000', label: 'Black (Hitam)' },
            { hex: '#FFFF00', label: 'Yellow (Kuning)' },
            { hex: '#800080', label: 'Violet (Ungu)' },
            { hex: '#FFC0CB', label: 'Rose (Merah Muda)' },
            { hex: '#00FFFF', label: 'Aqua (Tosca)' }
        ];
        function normalizeHexColor(value) {
            var raw = String(value || '').trim().toUpperCase();
            if (!raw.startsWith('#')) {
                return raw;
            }
            if (/^#[0-9A-F]{3}$/.test(raw)) {
                return '#' + raw[1] + raw[1] + raw[2] + raw[2] + raw[3] + raw[3];
            }
            if (/^#[0-9A-F]{6}$/.test(raw)) {
                return raw;
            }
            return raw;
        }
        function hexToRgb(hex) {
            var normalized = normalizeHexColor(hex);
            if (!/^#[0-9A-F]{6}$/.test(normalized)) {
                return null;
            }
            return {
                r: parseInt(normalized.slice(1, 3), 16),
                g: parseInt(normalized.slice(3, 5), 16),
                b: parseInt(normalized.slice(5, 7), 16)
            };
        }
        function nearestColorLabelFromHex(hex) {
            var rgb = hexToRgb(hex);
            if (!rgb) {
                return null;
            }
            var nearestLabel = null;
            var nearestDistance = Infinity;
            colorPalette.forEach(function(color) {
                var sample = hexToRgb(color.hex);
                if (!sample) {
                    return;
                }
                var dr = rgb.r - sample.r;
                var dg = rgb.g - sample.g;
                var db = rgb.b - sample.b;
                var distance = dr * dr + dg * dg + db * db;
                if (distance < nearestDistance) {
                    nearestDistance = distance;
                    nearestLabel = color.label;
                }
            });
            return nearestLabel;
        }
        function formatFiberColorLabel(rawColor) {
            var raw = String(rawColor || '').trim();
            if (raw === '') {
                return '-';
            }
            var key = raw.toUpperCase();
            if (colorLabelMap[key]) {
                return colorLabelMap[key];
            }
            var normalizedHex = normalizeHexColor(raw);
            if (colorHexLabelMap[normalizedHex]) {
                return colorHexLabelMap[normalizedHex];
            }
            var nearest = nearestColorLabelFromHex(raw);
            return nearest || raw;
        }

        function getFiberHex(rawColor) {
            var c = String(rawColor || '').toLowerCase().trim();
            var map = {
                'blue': '#3b82f6', 'biru': '#3b82f6',
                'orange': '#f97316', 'oranye': '#f97316',
                'green': '#22c55e', 'hijau': '#22c55e',
                'brown': '#b45309', 'cokelat': '#b45309', 'coklat': '#b45309',
                'grey': '#94a3b8', 'gray': '#94a3b8', 'abu-abu': '#94a3b8',
                'white': '#f8fafc', 'putih': '#f8fafc',
                'red': '#ef4444', 'merah': '#ef4444',
                'black': '#334155', 'hitam': '#334155',
                'yellow': '#eab308', 'kuning': '#eab308',
                'violet': '#a855f7', 'ungu': '#a855f7',
                'pink': '#ec4899', 'merah muda': '#ec4899',
                'aqua': '#06b6d4', 'toska': '#06b6d4'
            };
            if (map[c]) return map[c];
            if (c.startsWith('#')) return c;
            return '#10b981';
        }

        function getConnectionKey(fromType, fromId, toType, toId) {
            return `${fromType}_${fromId}__${toType}_${toId}`;
        }

        function parseConnectionKey(key) {
            var parts = key.split('__');
            var fromParts = parts[0].split('_');
            var toParts = parts[1].split('_');
            return {
                fromType: fromParts[0],
                fromId: fromParts[1],
                toType: toParts[0],
                toId: toParts[1]
            };
        }

        function saveConnectionByKey(key) {
            var meta = parseConnectionKey(key);
            // Fix type names if needed
            var toType = meta.toType === 'cust' ? 'customer' : meta.toType;
            
            var points = (waypoints[key] || []).map(function(p) {
                return { lat: p.lat, lng: p.lng };
            });

            fetch('{{ route("map.connections.save") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    from_type: meta.fromType,
                    from_id: meta.fromId,
                    to_type: toType,
                    to_id: meta.toId,
                    waypoints: points
                })
            })
            .then(res => res.json())
            .then(data => {
                if (!data.success) console.error('Failed to save waypoints', data);
            })
            .catch(err => console.error('Error saving waypoints', err));
        }

        function addWaypointMarker(key, latlng) {
            if (!waypoints[key]) waypoints[key] = [];
            
            // Create marker first
            var icon = L.divIcon({ html: "<span style='color:#00f2ff; font-size: 16px; text-shadow: 0 0 3px black;'>●</span>", className: 'bg-transparent border-0', iconSize: [16,16], iconAnchor: [8,8] });
            var m = L.marker(latlng, { draggable: true, icon: icon }).addTo(editLayer);
            
            // Add to data structure
            var pointData = { lat: latlng.lat, lng: latlng.lng, _m: m };
            waypoints[key].push(pointData);

            m.on('drag', function(e) {
                pointData.lat = e.latlng.lat;
                pointData.lng = e.latlng.lng;
                // Redraw lines immediately for smooth drag
                // But full redraw might be heavy. For now, it's fine.
                drawLines(true); // pass true to skip clearing edit markers to avoid flickering? No, clearing is needed.
            });
            
            m.on('dragend', function() { 
                drawLines(); 
                saveConnectionByKey(key);
            });
            
            m.on('click', function(e) {
                L.DomEvent.stopPropagation(e); // Prevent line click
            });

            m.on('dblclick', function(e){
                L.DomEvent.stopPropagation(e);
                waypoints[key] = (waypoints[key] || []).filter(function(p){ return p._m !== m; });
                editLayer.removeLayer(m);
                drawLines();
                saveConnectionByKey(key);
            });
            
            saveConnectionByKey(key);
        }

        function clearEditMarkers() {
            // We only clear markers if we are re-initializing. 
            // If we are just dragging, we want to keep them.
            // But drawLines calls this. 
            // We need to re-add them if they exist in waypoints[key] but not on map?
            // Actually, existing logic re-clears and we lose reference if we are not careful.
            // The existing logic: `addWaypointMarker` adds to `editLayer`. `drawLines` clears `editLayer`.
            // This means every `drawLines` call REMOVES all edit handles.
            // This is bad for "drag" event.
            // We should Separate drawing lines from drawing edit handles.
            editLayer.clearLayers();
        }

        // We need to restore edit markers after clear
        function restoreEditMarkers() {
            if (!editMode) return;
            Object.keys(waypoints).forEach(function(key) {
                (waypoints[key] || []).forEach(function(p) {
                    var icon = L.divIcon({ html: "<span style='color:#00f2ff; font-size: 16px; text-shadow: 0 0 3px black;'>●</span>", className: 'bg-transparent border-0', iconSize: [16,16], iconAnchor: [8,8] });
                    var m = L.marker([p.lat, p.lng], { draggable: true, icon: icon }).addTo(editLayer);
                    p._m = m; // Update reference

                    m.on('drag', function(e) {
                        p.lat = e.latlng.lat;
                        p.lng = e.latlng.lng;
                        drawLines(true); // Pass flag to avoid clearing edit markers?
                    });
                    m.on('dragend', function() { 
                        drawLines(); 
                        saveConnectionByKey(key);
                    });
                    m.on('click', function(e) { L.DomEvent.stopPropagation(e); });
                    m.on('dblclick', function(e){
                        L.DomEvent.stopPropagation(e);
                        waypoints[key] = waypoints[key].filter(function(wp){ return wp !== p; });
                        editLayer.removeLayer(m);
                        drawLines();
                        saveConnectionByKey(key);
                    });
                });
            });
        }

        document.getElementById('btnEditLines').addEventListener('click', function() {
            editMode = !editMode;
            this.classList.toggle('btn-warning', !editMode);
            this.classList.toggle('btn-success', editMode);
            drawLines();
        });

        function loadConnections() {
            fetch('{{ route("map.connections.index") }}')
            .then(res => res.json())
            .then(data => {
                data.forEach(conn => {
                    // Reconstruct key
                    // conn.to_type might be 'customer' but key expects 'cust'? 
                    // Let's standardize on 'cust' for customer in key if that was previous convention, 
                    // OR switch to 'customer'. 
                    // Previous code used 'odp_' + odpId + '__cust_' + customerId
                    // Let's stick to 'cust' for customer to match existing pattern if we want minimal change, 
                    // BUT 'customer' is cleaner.
                    // Let's use 'customer' everywhere.
                    
                    var toType = conn.to_type === 'customer' ? 'cust' : conn.to_type;
                    var key = getConnectionKey(conn.from_type, conn.from_id, toType, conn.to_id);
                    
                    if (conn.waypoints && Array.isArray(conn.waypoints)) {
                        waypoints[key] = conn.waypoints.map(p => ({ lat: p.lat, lng: p.lng }));
                    }
                });
                drawLines();
            })
            .catch(err => console.error('Error loading connections', err));
        }

        // Redraw lines function
        function drawLines(skipClearEdit) {
            lines.clearLayers();
            if (window.arrowIntervals && window.arrowIntervals.length) {
                window.arrowIntervals.forEach(function(id){ try { clearInterval(id); } catch(e){} });
                window.arrowIntervals = [];
            }
            
            // If skipClearEdit is true (during drag), we don't clear editLayer.
            // But actually, we need to re-render lines. 
            // If we don't clear editLayer, we don't need to restore them.
            if (!skipClearEdit) {
                editLayer.clearLayers();
            }

            // OLT -> ODC & Parent ODC -> Child ODC (Cascade)
            odcs.forEach(function(odc) {
                if (odc.latitude && odc.longitude) {
                    var uplinkNode = null;
                    var uplinkType = 'olt';
                    if (odc.joint_closure_id) {
                        uplinkNode = closures.find(c => c.id == odc.joint_closure_id);
                        uplinkType = 'closure';
                    } else if (odc.parent_odc_id) {
                        uplinkNode = odcs.find(o => o.id == odc.parent_odc_id);
                        uplinkType = 'odc';
                    } else if (odc.olt_id) {
                        uplinkNode = olts.find(o => o.id == odc.olt_id);
                        uplinkType = 'olt';
                    }

                    if (uplinkNode && uplinkNode.latitude && uplinkNode.longitude) {
                        var colorKey = (odc.color || '').toUpperCase();
                        var lineColor = colorMap[colorKey] || odc.color || (uplinkType === 'closure' ? '#0d9488' : (uplinkType === 'odc' ? '#00e5ff' : '#6f42c1'));
                        
                        var key = getConnectionKey(uplinkType, uplinkNode.id, 'odc', odc.id);
                        var pathPoints = [[uplinkNode.latitude, uplinkNode.longitude]];
                        (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                        pathPoints.push([odc.latitude, odc.longitude]);

                        var distanceRaw = calculatePolylineDistanceMeters(pathPoints); var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null;
                        
                        var poly;
                        if (L.polyline && L.polyline.antPath) {
                            poly = L.polyline.antPath(pathPoints, {
                                color: lineColor,
                                weight: 5,
                                opacity: 0.9,
                                pulseColor: '#ffffff',
                                delay: 400
                            }).addTo(lines);
                        } else {
                            poly = L.polyline(pathPoints, {
                                color: lineColor,
                                weight: 5,
                                opacity: 0.9
                            }).addTo(lines);
                        }
                        
                        if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                        if (editMode) {
                            poly.on('click', function(e) {
                                addWaypointMarker(key, e.latlng);
                                drawLines(); 
                            });
                        }
                    }
                }
            });

            // Joint Closures Connections (OLT -> Closure, Parent Closure -> Closure, or ODC -> Closure)
            closures.forEach(function(closure) {
                if (isVisible(closure, 'closure') && closure.latitude && closure.longitude) {
                    var uplinkNode = null;
                    var uplinkType = null;
                    var lineColor = '#0d9488'; // Teal

                    if (closure.parent_closure_id) {
                        uplinkNode = closures.find(c => c.id == closure.parent_closure_id);
                        uplinkType = 'closure';
                        lineColor = '#14b8a6';
                    } else if (closure.odc_id) {
                        uplinkNode = odcs.find(o => o.id == closure.odc_id);
                        uplinkType = 'odc';
                        lineColor = '#0d9488';
                    } else if (closure.olt_id) {
                        uplinkNode = olts.find(o => o.id == closure.olt_id);
                        uplinkType = 'olt';
                        lineColor = '#0284c7';
                    }

                    if (uplinkNode && uplinkNode.latitude && uplinkNode.longitude) {
                        var key = getConnectionKey(uplinkType, uplinkNode.id, 'closure', closure.id);
                        var pathPoints = [[uplinkNode.latitude, uplinkNode.longitude]];
                        (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                        pathPoints.push([closure.latitude, closure.longitude]);

                        var distanceRaw = calculatePolylineDistanceMeters(pathPoints);
                        var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null;

                        var poly;
                        if (L.polyline && L.polyline.antPath) {
                            poly = L.polyline.antPath(pathPoints, {
                                color: lineColor,
                                weight: 4,
                                opacity: 0.85,
                                dashArray: [4, 8],
                                pulseColor: '#ffffff',
                                delay: 400
                            }).addTo(lines);
                        } else {
                            poly = L.polyline(pathPoints, {
                                color: lineColor,
                                weight: 4,
                                opacity: 0.85
                            }).addTo(lines);
                        }

                        if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                        if (editMode) {
                            poly.on('click', function(e) {
                                addWaypointMarker(key, e.latlng);
                                drawLines();
                            });
                        }
                    }
                }
            });

            // ODC / Closure -> ODP
            odps.forEach(function(odp) {
                if (isVisible(odp, 'odp') && odp.latitude && odp.longitude) {
                    var uplinkNode = null;
                    var uplinkType = 'odc';
                    var defaultColor = '#fd7e14';

                    if (odp.joint_closure_id) {
                        uplinkNode = closures.find(c => c.id == odp.joint_closure_id);
                        uplinkType = 'closure';
                        defaultColor = '#10b981'; // Emerald branch from Joint Closure
                    }
                    if (!uplinkNode && odp.odc_id) {
                        uplinkNode = odcs.find(o => o.id == odp.odc_id);
                        uplinkType = 'odc';
                        defaultColor = '#fd7e14';
                    }

                    if (uplinkNode && uplinkNode.latitude && uplinkNode.longitude) {
                        var colorKey = (odp.color || '').toUpperCase();
                        var lineColor = colorMap[colorKey] || odp.color || defaultColor;
                        
                        var key = getConnectionKey(uplinkType, uplinkNode.id, 'odp', odp.id);
                        var pathPoints = [[uplinkNode.latitude, uplinkNode.longitude]];
                        (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                        pathPoints.push([odp.latitude, odp.longitude]);

                        var distanceRaw = calculatePolylineDistanceMeters(pathPoints); var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null;
                        
                        var poly;
                        if (L.polyline && L.polyline.antPath) {
                            poly = L.polyline.antPath(pathPoints, {
                                color: lineColor,
                                weight: 4,
                                opacity: 0.8,
                                pulseColor: '#ffffff',
                                delay: 400
                            }).addTo(lines);
                        } else {
                            poly = L.polyline(pathPoints, {
                                color: lineColor,
                                weight: 4,
                                opacity: 0.8
                            }).addTo(lines);
                        }
                        
                        if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                        if (editMode) {
                            poly.on('click', function(e) {
                                addWaypointMarker(key, e.latlng);
                                drawLines();
                            });
                        }
                    }
                }
            });

            // HTB Connections
            htbs.forEach(function(htb) {
                if (isVisible(htb, 'htb') && htb.latitude && htb.longitude) {
                    // Connect to ODP
                    if (htb.odp_id) {
                        var uplinkOdp = odps.find(o => o.id == htb.odp_id);
                        if (uplinkOdp && uplinkOdp.latitude && uplinkOdp.longitude) {
                            var key = getConnectionKey('odp', uplinkOdp.id, 'htb', htb.id);
                            var pathPoints = [[uplinkOdp.latitude, uplinkOdp.longitude]];
                            (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                            pathPoints.push([htb.latitude, htb.longitude]);

                            var poly = L.polyline(pathPoints, {
                                color: '#6610f2',
                                weight: 3,
                                opacity: 0.8,
                                dashArray: '5, 5'
                            }).addTo(lines);
                            var distanceRaw = calculatePolylineDistanceMeters(pathPoints); var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null; if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                            if (editMode) {
                                poly.on('click', function(e) {
                                    addWaypointMarker(key, e.latlng);
                                    drawLines();
                                });
                            }
                        }
                    } 
                    // Connect to Parent HTB
                    else if (htb.parent_htb_id) {
                        var parentHtb = htbs.find(h => h.id == htb.parent_htb_id);
                        if (parentHtb && parentHtb.latitude && parentHtb.longitude) {
                            var key = getConnectionKey('htb', parentHtb.id, 'htb', htb.id);
                            var pathPoints = [[parentHtb.latitude, parentHtb.longitude]];
                            (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                            pathPoints.push([htb.latitude, htb.longitude]);

                            var poly = L.polyline(pathPoints, {
                                color: '#6610f2',
                                weight: 3,
                                opacity: 0.8,
                                dashArray: '5, 5'
                            }).addTo(lines);
                            var distanceRaw = calculatePolylineDistanceMeters(pathPoints); var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null; if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                            if (editMode) {
                                poly.on('click', function(e) {
                                    addWaypointMarker(key, e.latlng);
                                    drawLines();
                                });
                            }
                        }
                    }
                }
            });

            // ODP -> Customer
            customers.forEach(function(customer) {
                if (isVisible(customer, 'customer') && customer.latitude && customer.longitude) {
                    var isOnline = customer.is_online;
                    var uplinkOdp = odps.find(o => o.id == customer.odp_id);
                    if (uplinkOdp && uplinkOdp.latitude && uplinkOdp.longitude) {
                        
                        var lineOptions = {};
                        if (isOnline) {
                            lineOptions = {
                                color: '#00f2fff3', // Cyan Neon
                                weight: 4,
                                opacity: 1.0,
                                className: 'connection-online'
                            };
                        } else {
                            lineOptions = {
                                color: '#dc3545', // Red
                                weight: 3,
                                opacity: 0.6,
                                dashArray: '5, 10' // Red Dashed
                            };
                        }

                        var key = getConnectionKey('odp', uplinkOdp.id, 'cust', customer.id);
                        var pathPoints = [[uplinkOdp.latitude, uplinkOdp.longitude]];
                        (waypoints[key] || []).forEach(function(p){ pathPoints.push([p.lat, p.lng]); });
                        pathPoints.push([customer.latitude, customer.longitude]);
                        
                        var distanceRaw = calculatePolylineDistanceMeters(pathPoints); var distanceStr = (distanceRaw !== null && distanceRaw > 0) ? formatDistance(distanceRaw) : null;

                        var poly;
                        if (isOnline && L.polyline && L.polyline.antPath) {
                            poly = L.polyline.antPath(pathPoints, {
                                color: onlineColor,
                                weight: 4,
                                opacity: 1.0,
                                dashArray: [2, 12],
                                delay: 320,
                                pulseColor: onlinePulseColor,
                                paused: false,
                                reverse: false
                            }).addTo(lines);
                        } else {
                            poly = L.polyline(pathPoints, lineOptions).addTo(lines);
                        }
                        
                        if (distanceStr) poly.bindTooltip(distanceStr, {permanent: true, direction: 'center', className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'});

                        if (editMode) {
                            poly.on('click', function(e) {
                                addWaypointMarker(key, e.latlng);
                                drawLines();
                            });
                        }
                        
                        // Moving Arrow Icon along the online connection
                        if (isOnline) {
                            var points = pathPoints.map(function(pt){ return L.latLng(pt[0], pt[1]); });
                            var arrowIcon = L.divIcon({
                                html: "<div class='laser-glow'></div>",
                                className: 'bg-transparent border-0',
                                iconSize: [12, 12],
                                iconAnchor: [6, 6]
                            });
                            var arrowMarker = L.marker(points[0], { icon: arrowIcon, interactive: false }).addTo(lines);
                            var t = 0;
                            var stepMs = 30;
                            var durationMs = 3000;
                            var delta = stepMs / durationMs;
                            var intervalId = setInterval(function() {
                                t += delta;
                                if (t >= 1) t = 0;
                                var totalSegments = points.length - 1;
                                var segPos = t * totalSegments;
                                var segIndex = Math.min(totalSegments - 1, Math.floor(segPos));
                                var localT = segPos - segIndex;
                                var A = points[segIndex];
                                var B = points[segIndex + 1];
                                var lat = A.lat + (B.lat - A.lat) * localT;
                                var lng = A.lng + (B.lng - A.lng) * localT;
                                arrowMarker.setLatLng([lat, lng]);
                            }, stepMs);
                            window.arrowIntervals.push(intervalId);
                        }
                    }
                }
            });
            
            if (!skipClearEdit) {
                restoreEditMarkers();
            }
        }
        
        // Initial load
        loadConnections();

        fetch('{{ route("api.network.online-paths") }}')
            .then(function(r){ return r.json(); })
            .then(function(data){
                if (!data || !data.paths) return;
                data.paths.forEach(function(p){
                    if (L.polyline && L.polyline.antPath) {
                        L.polyline.antPath(p.path, {
                            color: onlineColor,
                            weight: 4,
                            opacity: 1.0,
                            dashArray: [2, 12],
                            delay: 320,
                            pulseColor: onlinePulseColor,
                            paused: false
                        }).addTo(onlineOverlay);
                    } else {
                        L.polyline(p.path, {
                            color: onlineColor,
                            weight: 4,
                            opacity: 0.95,
                            dashArray: '2, 12',
                            lineCap: 'round',
                            lineJoin: 'round',
                            className: 'connection-online'
                        }).addTo(onlineOverlay);
                    }
                });
            })
            .catch(function(e){ console.error('online-paths', e); });

        function deleteLocation(type, id, marker) {
            if (!confirm('Apakah Anda yakin ingin menghapus titik koordinat ini?')) {
                return;
            }

            var url = `/map/location/${type}/${id}`;
            var data = { latitude: null, longitude: null, _method: 'PUT' };

            fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => {
                if (!response.ok) {
                     return response.text().then(text => {
                         let msg = 'Server Error ' + response.status;
                         try {
                             const json = JSON.parse(text);
                             msg = json.message || msg;
                         } catch (e) {
                             msg += ': ' + text.substring(0, 100);
                         }
                         throw new Error(msg);
                     });
                }
                return response.json();
            })
            .then(result => {
                if (result.success || result.id) {
                    if (type === 'olt') {
                        var item = olts.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    } else if (type === 'odc') {
                        var item = odcs.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    } else if (type === 'odp') {
                        var item = odps.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    } else if (type === 'htb') {
                        var item = htbs.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    } else if (type === 'closure') {
                        var item = closures.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    } else if (type === 'asset') {
                        var item = assets.find(i => i.id == id);
                        if (item) { item.latitude = null; item.longitude = null; }
                    }
                    
                    map.removeLayer(marker);
                    drawLines();
                    alert('Lokasi berhasil dihapus!');
                } else {
                    var msg = result.message || JSON.stringify(result);
                    if (result.errors) {
                        msg += '\n' + JSON.stringify(result.errors);
                    }
                    alert('Gagal menghapus lokasi: ' + msg);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error: ' + error.message);
            });
        }

        // Update Location
        function updateLocation(type, id, lat, lng, oldLat, oldLng, marker) {
            if (!confirm('{{ __('Perbarui lokasi ke koordinat baru?') }}')) {
                marker.setLatLng([oldLat, oldLng]);
                drawLines(); // Revert lines if needed
                return;
            }

            var url = `/map/location/${type}/${id}`;
            var data = {
                latitude: lat,
                longitude: lng,
                _method: 'PUT'
            };

            fetch(url, {
                method: 'POST', // POST with _method=PUT
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => {
                        let msg = 'Server Error ' + response.status;
                        try {
                            const json = JSON.parse(text);
                            msg = json.message || msg;
                        } catch (e) {
                            msg += ': ' + text.substring(0, 100);
                        }
                        throw new Error(msg);
                    });
                }
                return response.json();
            })
            .then(result => {
                if (result.success || result.id) {
                    // Update internal array
                    if (type === 'olt') {
                        var item = olts.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'odc') {
                        var item = odcs.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'odp') {
                        var item = odps.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'htb') {
                        var item = htbs.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'closure') {
                        var item = closures.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'customer') {
                        var item = customers.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    } else if (type === 'asset') {
                        var item = assets.find(i => i.id == id);
                        if (item) { item.latitude = lat; item.longitude = lng; }
                    }
                    drawLines(); // Redraw lines with new position
                    alert('{{ __('Lokasi berhasil diperbarui!') }}');
                } else {
                    var msg = result.message || JSON.stringify(result);
                    if (result.errors) {
                        msg += '\n' + JSON.stringify(result.errors);
                    }
                    alert('{{ __('Gagal memperbarui lokasi:') }} ' + msg);
                    marker.setLatLng([oldLat, oldLng]);
                    drawLines();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('{{ __('Gagal memperbarui lokasi:') }} ' + error.message);
                marker.setLatLng([oldLat, oldLng]);
                drawLines();
            });
        }

        // Icons
        function createIcon(type) {
            let iconClass = 'fa-user';
            let colorClass = 'icon-customer-offline';
            let size = 26;

            if (type === 'olt') { iconClass = 'fa-server'; colorClass = 'icon-olt'; size = 40; }
            else if (type === 'odc') { iconClass = 'fa-hdd'; colorClass = 'icon-odc'; size = 36; }
            else if (type === 'odp') { iconClass = 'fa-box'; colorClass = 'icon-odp'; size = 32; }
            else if (type === 'htb') { iconClass = 'fa-sitemap'; colorClass = 'icon-htb'; size = 30; }
            else if (type === 'closure') { iconClass = 'fa-archive'; colorClass = 'icon-closure'; size = 30; }
            else if (type === 'asset') { iconClass = 'fa-tools'; colorClass = 'icon-asset'; size = 28; }
            else if (type === 'modem') { iconClass = 'fa-wifi'; colorClass = 'icon-modem'; size = 30; }
            else if (type === 'online') { iconClass = 'fa-wifi'; colorClass = 'icon-customer-online'; size = 26; }
            else { iconClass = 'fa-user-slash'; colorClass = 'icon-customer-offline'; size = 26; }

            const onlineClass = type === 'online' ? 'neon-online' : '';
            return L.divIcon({
                html: `<i class="fa ${iconClass}" style="font-size: ${size/1.5}px;"></i>`,
                className: `custom-icon ${colorClass} ${onlineClass}`,
                iconSize: [size, size],
                iconAnchor: [size/2, size/2],
                popupAnchor: [0, -size/2]
            });
        }

        // Draw OLTs
        olts.forEach(function(olt) {
            if (olt.latitude && olt.longitude) {
                var connectedOdcsCount = odcs.filter(o => o.olt_id == olt.id).length;
                var totalOnusCount = olt.onus_count || olt.onu_active_count || (typeof customers !== 'undefined' ? customers.filter(c => c.olt_id == olt.id).length : 0);
                var ipDisplay = olt.ip_address || olt.host || '-';
                var ponPortsDisplay = (olt.pon_port_count || olt.port_count || '-') + (olt.pon_port_count || olt.port_count ? ' Port' : '');
                var modelVendor = [olt.vendor?.name, olt.model].filter(Boolean).join(' - ') || '-';
                var isOltActive = (olt.status === 'active' || olt.status === 'online' || !olt.status);

                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <span class="status-dot ${isOltActive ? 'status-online' : 'status-offline'}">●</span>
                                <div class="network-title-group">
                                    <div class="network-title" title="${olt.name}">${olt.name}</div>
                                    <div class="network-subtitle">${olt.code || 'OLT-NODE'}</div>
                                </div>
                            </div>
                            <div class="network-badge badge-olt">OLT</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">IP Address:</span>
                                    <span class="node-kv-value font-mono text-emerald-400 font-bold">${ipDisplay !== '-' ? `<a href="http://${ipDisplay}" target="_blank" rel="noopener noreferrer" class="ip-direct-link text-emerald-400 hover:text-emerald-300" style="text-decoration:none !important;">${ipDisplay}</a>` : ipDisplay}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Port PON:</span>
                                    <span class="node-kv-value text-sky-400 font-bold">${ponPortsDisplay}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Model/Vendor:</span>
                                    <span class="node-kv-value">${modelVendor}</span>
                                </div>
                            </div>
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">ODC Terhubung:</span>
                                    <span class="node-kv-value font-bold text-amber-300">${connectedOdcsCount} ODC</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Pelanggan/ONU:</span>
                                    <span class="node-kv-value font-bold text-emerald-400">${totalOnusCount} Terhubung</span>
                                </div>
                                ${olt.address ? `
                                <div class="node-kv">
                                    <span class="node-kv-label">Lokasi:</span>
                                    <span class="node-kv-value">${olt.address}</span>
                                </div>` : ''}
                            </div>
                            ${(olt.photos && olt.photos.length > 0) ? `<div style="margin:8px 0;"><img src="${formatGisPhotoUrl(olt.photos[0])}" onclick="window.open(this.src, '_blank')" style="width:100%;height:95px;object-fit:cover;border-radius:8px;border:1px solid #334155;cursor:pointer;" title="Klik untuk perbesar"></div>` : ''}
                            ${olt.description ? `<div class="node-note">${olt.description}</div>` : ''}
                            <div class="node-actions">
                                <button type="button" class="node-btn node-btn-primary btn-edit-olt"><i class="fa fa-pencil-alt"></i> Edit</button>
                                <a href="/isp/olts/${olt.id}/edit" target="_blank" class="node-btn node-btn-secondary"><i class="fa fa-external-link-alt"></i> Lengkap</a>
                                <button type="button" class="node-btn node-btn-danger btn-del-olt"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-edit-olt').onclick = function() { editOlt(olt.id); };
                popupContent.querySelector('.btn-del-olt').onclick = function() { deleteLocation('olt', olt.id, marker); };

                var marker = L.marker([olt.latitude, olt.longitude], {
                    icon: createIcon('olt'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'olt', data: olt });

                var oldLat = olt.latitude;
                var oldLng = olt.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('olt', olt.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw ODCs
        odcs.forEach(function(odc) {
            if (odc.latitude && odc.longitude) {
                var oltName = 'N/A';
                var odcToServerDistance = '-';
                if (odc.parent_odc_id) {
                    var parentOdc = odcs.find(o => o.id == odc.parent_odc_id);
                    if (parentOdc) {
                        oltName = 'Induk ODC: ' + parentOdc.name;
                        var odcLineKey = getConnectionKey('odc', parentOdc.id, 'odc', odc.id);
                        odcToServerDistance = formatDistance(getLineDistanceMeters(
                            parentOdc.latitude,
                            parentOdc.longitude,
                            odc.latitude,
                            odc.longitude,
                            odcLineKey
                        ));
                    }
                } else if (odc.olt_id) {
                    var olt = olts.find(o => o.id == odc.olt_id);
                    if (olt) {
                        oltName = olt.name;
                        var odcLineKey = getConnectionKey('olt', olt.id, 'odc', odc.id);
                        odcToServerDistance = formatDistance(getLineDistanceMeters(
                            olt.latitude,
                            olt.longitude,
                            odc.latitude,
                            odc.longitude,
                            odcLineKey
                        ));
                    }
                }
                var connectedOdpsInOdc = odps.filter(o => o.odc_id == odc.id).length;
                var odcCapacity = odc.port_count || odc.capacity || 48;

                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <i class="fa fa-hdd text-amber-400" style="font-size:14px;"></i>
                                <div class="network-title-group">
                                    <div class="network-title" title="${odc.name}">${odc.name}</div>
                                    <div class="network-subtitle">${odc.code || 'ODC-NODE'}</div>
                                </div>
                            </div>
                            <div class="network-badge badge-odc">ODC</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Uplink OLT:</span>
                                    <span class="node-kv-value text-sky-400 font-bold">${oltName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Port PON:</span>
                                    <span class="node-kv-value font-mono text-emerald-400">${odc.pon_port || '-'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Kapasitas:</span>
                                    <span class="node-kv-value font-bold">${odcCapacity} Port</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">ODP Terhubung:</span>
                                    <span class="node-kv-value text-amber-300 font-bold">${connectedOdpsInOdc} ODP</span>
                                </div>
                            </div>
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Area / Lokasi:</span>
                                    <span class="node-kv-value">${odc.address || odc.area || '-'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">No Kabel / Tube:</span>
                                    <span class="node-kv-value">${odc.cable_no || '-'} / ${odc.color || '-'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Jarak ke Server:</span>
                                    <span class="node-kv-value text-cyan-400 font-mono">${odcToServerDistance}</span>
                                </div>
                            </div>
                            ${(odc.photos && odc.photos.length > 0) ? `<div style="margin:8px 0;"><img src="${formatGisPhotoUrl(odc.photos[0])}" onerror="this.onerror=null; this.src='/node-photo/odc/${odc.id}';" onclick="window.open('/node-photo/odc/${odc.id}', '_blank')" style="width:100%;height:95px;object-fit:cover;border-radius:8px;border:1px solid #334155;cursor:pointer;" title="Klik untuk perbesar"></div>` : `<div style="margin:8px 0;"><img src="/node-photo/odc/${odc.id}" onclick="editOdc(${odc.id})" style="width:100%;height:65px;object-fit:cover;border-radius:8px;border:1px dashed #475569;cursor:pointer;" title="Klik untuk upload foto tiang ODC"></div>`}
                            ${odc.description ? `<div class="node-note">${odc.description}</div>` : ''}
                            <div class="node-actions">
                                <button type="button" class="node-btn node-btn-amber btn-edit-odc"><i class="fa fa-camera"></i> Edit / Foto</button>
                                <a href="/isp/odcs/${odc.id}/edit" target="_blank" class="node-btn node-btn-secondary"><i class="fa fa-external-link-alt"></i> Lengkap</a>
                                <button type="button" class="node-btn node-btn-danger btn-del-odc"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-edit-odc').onclick = function() { editOdc(odc.id); };
                popupContent.querySelector('.btn-del-odc').onclick = function() { deleteLocation('odc', odc.id, marker); };

                var marker = L.marker([odc.latitude, odc.longitude], {
                    icon: createIcon('odc'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'odc', data: odc });

                var oldLat = odc.latitude;
                var oldLng = odc.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('odc', odc.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw ODPs
        odps.forEach(function(odp) {
            if (odp.latitude && odp.longitude) {
                var odcName = 'N/A';
                var odpColorLabel = formatFiberColorLabel(odp.color);
                var odpColorHex = getFiberHex(odp.color);
                var odpToOdcDistance = '-';
                if (odp.odc_id) {
                    var odc = odcs.find(o => o.id == odp.odc_id);
                    if (odc) {
                        odcName = odc.name;
                        var odpLineKey = getConnectionKey('odc', odc.id, 'odp', odp.id);
                        odpToOdcDistance = formatDistance(getLineDistanceMeters(
                            odp.latitude,
                            odp.longitude,
                            odc.latitude,
                            odc.longitude,
                            odpLineKey
                        ));
                    }
                }

                var odpTotal = parseInt(odp.port_count) || 8;
                var odpUsed = parseInt(odp.used_port_count) || 0;
                var odpReserved = parseInt(odp.reserved_port_count) || 0;
                var odpAvailable = Math.max(0, odpTotal - odpUsed - odpReserved);
                var odpUtilPercent = Math.min(100, Math.round((odpUsed / odpTotal) * 100));
                var odpBarColor = odpUtilPercent > 90 ? '#ef4444' : (odpUtilPercent > 70 ? '#f59e0b' : '#10b981');
                var lossDb = odpTotal == 4 ? 7.2 : (odpTotal == 8 ? 10.5 : (odpTotal == 16 ? 13.5 : (odpTotal == 32 ? 17.0 : 0)));

                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <i class="fa fa-box text-emerald-400" style="font-size:14px;"></i>
                                <div class="network-title-group">
                                    <div class="network-title" title="${odp.name}">${odp.name}</div>
                                    <div class="network-subtitle">${odp.code || 'ODP-NODE'}</div>
                                </div>
                            </div>
                            <div class="network-badge badge-odp">ODP</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Splitter Ratio:</span>
                                    <span class="node-kv-value font-mono text-sky-400 font-bold">1:${odpTotal} <span class="text-xs text-slate-400 font-normal">(-${lossDb} dB)</span></span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Port Terpakai:</span>
                                    <span class="node-kv-value"><b>${odpUsed}</b> / ${odpTotal} (${odpUtilPercent}%)</span>
                                </div>
                                <div class="node-progress-bg">
                                    <div class="node-progress-bar" style="width: ${odpUtilPercent}%; background: ${odpBarColor};"></div>
                                </div>
                                <div class="node-kv mt-1">
                                    <span class="node-kv-label">Port Tersedia:</span>
                                    <span class="node-kv-value text-emerald-400 font-bold">${odpAvailable} Port ONU</span>
                                </div>
                            </div>
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Uplink ODC:</span>
                                    <span class="node-kv-value text-amber-300 font-bold">${odcName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Tube / Core:</span>
                                    <span class="node-kv-value">
                                        <span style="display:inline-flex;align-items:center;gap:5px;">
                                            <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:${odpColorHex};border:1px solid rgba(255,255,255,0.4);"></span>
                                            <span>${odpColorLabel}</span>
                                        </span>
                                    </span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Area / Lokasi:</span>
                                    <span class="node-kv-value">${odp.address || odp.kampung || '-'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Jarak ke ODC:</span>
                                    <span class="node-kv-value text-cyan-400 font-mono">${odpToOdcDistance}</span>
                                </div>
                            </div>
                            ${(odp.photos && odp.photos.length > 0) ? `<div style="margin:8px 0;"><img src="${formatGisPhotoUrl(odp.photos[0])}" onerror="this.onerror=null; this.src='/node-photo/odp/${odp.id}';" onclick="window.open('/node-photo/odp/${odp.id}', '_blank')" style="width:100%;height:95px;object-fit:cover;border-radius:8px;border:1px solid #334155;cursor:pointer;" title="Klik untuk perbesar"></div>` : `<div style="margin:8px 0;"><img src="/node-photo/odp/${odp.id}" onclick="editOdp(${odp.id})" style="width:100%;height:65px;object-fit:cover;border-radius:8px;border:1px dashed #475569;cursor:pointer;" title="Klik untuk upload foto tiang ODP"></div>`}
                            ${odp.description ? `<div class="node-note">${odp.description}</div>` : ''}
                            <div class="node-actions">
                                <button type="button" class="node-btn node-btn-emerald btn-edit-odp"><i class="fa fa-camera"></i> Edit / Foto</button>
                                <a href="/isp/odps/${odp.id}/edit" target="_blank" class="node-btn node-btn-secondary"><i class="fa fa-external-link-alt"></i> Lengkap</a>
                                <button type="button" class="node-btn node-btn-danger btn-del-odp"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-edit-odp').onclick = function() { editOdp(odp.id); };
                popupContent.querySelector('.btn-del-odp').onclick = function() { deleteLocation('odp', odp.id, marker); };

                var marker = L.marker([odp.latitude, odp.longitude], {
                    icon: createIcon('odp'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'odp', data: odp });

                var oldLat = odp.latitude;
                var oldLng = odp.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('odp', odp.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw HTBs
        htbs.forEach(function(htb) {
            if (htb.latitude && htb.longitude) {
                var uplinkName = 'N/A';
                if (htb.odp_id) {
                    var odp = odps.find(o => o.id == htb.odp_id);
                    if (odp) uplinkName = 'ODP: ' + odp.name;
                } else if (htb.parent_htb_id) {
                    var parent = htbs.find(h => h.id == htb.parent_htb_id);
                    if (parent) uplinkName = 'HTB: ' + parent.name;
                }
                var htbArea = (htb.odp && htb.odp.kampung) ? htb.odp.kampung : (htb.address || '-');

                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <i class="fa fa-sitemap text-purple-400" style="font-size:14px;"></i>
                                <div class="network-title-group">
                                    <div class="network-title" title="${htb.name}">${htb.name}</div>
                                    <div class="network-subtitle">${htb.code || 'HTB-BOX'}</div>
                                </div>
                            </div>
                            <div class="network-badge badge-htb">HTB</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Uplink:</span>
                                    <span class="node-kv-value text-purple-300 font-bold">${uplinkName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Area / Lokasi:</span>
                                    <span class="node-kv-value">${htbArea}</span>
                                </div>
                            </div>
                            ${htb.description ? `<div class="node-note">${htb.description}</div>` : ''}
                            <div class="node-actions">
                                <button type="button" class="node-btn node-btn-purple btn-edit-htb"><i class="fa fa-pencil-alt"></i> Edit</button>
                                <button type="button" class="node-btn node-btn-danger btn-del-htb"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-edit-htb').onclick = function() { editHtb(htb.id); };
                popupContent.querySelector('.btn-del-htb').onclick = function() { deleteLocation('htb', htb.id, marker); };

                var marker = L.marker([htb.latitude, htb.longitude], {
                    icon: createIcon('htb'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'htb', data: htb });

                var oldLat = htb.latitude;
                var oldLng = htb.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('htb', htb.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw Closures
        closures.forEach(function(closure) {
            if (closure.latitude && closure.longitude) {
                var odcName = 'N/A';
                if (closure.odc_id) {
                    var odc = odcs.find(o => o.id == closure.odc_id);
                    if (odc) odcName = odc.name;
                }

                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <i class="fa fa-archive text-slate-400" style="font-size:14px;"></i>
                                <div class="network-title-group">
                                    <div class="network-title" title="${closure.name}">${closure.name}</div>
                                    <div class="network-subtitle">Joint Closure</div>
                                </div>
                            </div>
                            <div class="network-badge badge-closure">CLOSURE</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Kapasitas Core:</span>
                                    <span class="node-kv-value font-bold text-sky-400">${closure.filled || 0} / ${closure.capacity || 24} Core</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Uplink ODC:</span>
                                    <span class="node-kv-value text-amber-300 font-bold">${odcName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Wilayah:</span>
                                    <span class="node-kv-value">${closure.region ? closure.region.name : '-'}</span>
                                </div>
                            </div>
                            ${(closure.photos && closure.photos.length > 0) ? `<div style="margin:8px 0;"><img src="${formatGisPhotoUrl(closure.photos[0])}" onclick="window.open(this.src, '_blank')" style="width:100%;height:95px;object-fit:cover;border-radius:8px;border:1px solid #334155;cursor:pointer;" title="Klik untuk perbesar"></div>` : ''}
                            ${closure.description ? `<div class="node-note">${closure.description}</div>` : ''}
                            <div class="node-actions">
                                <button type="button" class="node-btn node-btn-secondary btn-edit-closure"><i class="fa fa-pencil-alt"></i> Edit</button>
                                <button type="button" class="node-btn node-btn-danger btn-del-closure"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-edit-closure').onclick = function() { editClosure(closure.id); };
                popupContent.querySelector('.btn-del-closure').onclick = function() { deleteLocation('closure', closure.id, marker); };

                var marker = L.marker([closure.latitude, closure.longitude], {
                    icon: createIcon('closure'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'closure', data: closure });

                var oldLat = closure.latitude;
                var oldLng = closure.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('closure', closure.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw Assets
        assets.forEach(function(asset) {
            if (asset.latitude && asset.longitude) {
                var itemName = asset.item ? asset.item.name : 'Unknown Item';
                var holderName = asset.holder ? asset.holder.name : 'Unknown Holder';
                var status = asset.status || 'N/A';
                
                var popupContent = document.createElement('div');
                popupContent.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <i class="fa fa-tools text-cyan-400" style="font-size:14px;"></i>
                                <div class="network-title-group">
                                    <div class="network-title" title="${itemName}">${itemName}</div>
                                    <div class="network-subtitle font-mono">${asset.serial_number || 'ASET'}</div>
                                </div>
                            </div>
                            <div class="network-badge badge-asset">ASET</div>
                        </div>
                        <div class="network-content">
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label">Pemegang:</span>
                                    <span class="node-kv-value text-cyan-300 font-bold">${holderName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Status:</span>
                                    <span class="node-kv-value">${status}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label">Kondisi:</span>
                                    <span class="node-kv-value">${asset.condition || '-'}</span>
                                </div>
                            </div>
                            ${asset.description ? `<div class="node-note">${asset.description}</div>` : ''}
                            <div class="node-actions">
                                <a href="/inventory/assets/${asset.id}/edit" target="_blank" class="node-btn node-btn-primary"><i class="fa fa-pencil-alt"></i> Edit</a>
                                <button type="button" class="node-btn node-btn-danger btn-del-asset"><i class="fa fa-trash-alt"></i> Hapus</button>
                            </div>
                        </div>
                    </div>`;

                popupContent.querySelector('.btn-del-asset').onclick = function() { deleteLocation('asset', asset.id, marker); };

                var marker = L.marker([asset.latitude, asset.longitude], {
                    icon: createIcon('asset'),
                    draggable: !!canManageMap
                }).bindPopup(popupContent, { maxWidth: 320, className: 'modern-map-popup' }).addTo(markers);

                allMarkerObjs.push({ marker: marker, type: 'asset', data: asset });

                var oldLat = asset.latitude;
                var oldLng = asset.longitude;

                marker.on('dragstart', function(e) {
                    oldLat = e.target.getLatLng().lat;
                    oldLng = e.target.getLatLng().lng;
                });

                marker.on('dragend', function(e) {
                    var newLat = e.target.getLatLng().lat;
                    var newLng = e.target.getLatLng().lng;
                    updateLocation('asset', asset.id, newLat, newLng, oldLat, oldLng, marker);
                });
            }
        });

        // Draw Customers
        customers.forEach(function(customer) {
            var lat = parseFloat(customer.latitude);
            var lng = parseFloat(customer.longitude);
            if (isNaN(lat) || isNaN(lng) || (lat === 0 && lng === 0)) return;
            customer.latitude = lat;
            customer.longitude = lng;
            var isOnline = customer.is_online; // Assumed passed from controller
            var iconType = isOnline ? 'online' : 'offline';
            var tr069Ip = customer.tr069_ip || 'unknown';
            var ssidName = customer.ssid_name || null;
            var lastInform = customer.last_inform || null;
            var lastReason = customer.last_reason || (isOnline ? 'Online di OLT' : 'Modem Offline');
            var serialNumber = customer.serial_number && customer.serial_number !== '-' ? customer.serial_number : null;
            var customerToOdpDistance = '-';

            function formatLastInform(value) {
                if (!value) return 'Belum pernah inform';
                const date = new Date(value);
                if (Number.isNaN(date.getTime())) return 'Belum pernah inform';
                const diffMs = Date.now() - date.getTime();
                if (diffMs < 0) return date.toLocaleString('id-ID');
                const totalMinutes = Math.floor(diffMs / 60000);
                if (totalMinutes < 1) return 'baru saja';
                if (totalMinutes < 60) return `${totalMinutes} menit lalu`;
                const hours = Math.floor(totalMinutes / 60);
                if (hours < 24) return `${hours} jam lalu`;
                const days = Math.floor(hours / 24);
                return `${days} hari lalu`;
            }

            // Find ODP name
            var odpName = 'N/A';
            var matchedOdp = null;
            if (customer.odp_id) {
                matchedOdp = odps.find(o => o.id == customer.odp_id) || null;
            } else if (customer.odp && typeof customer.odp === 'object' && customer.odp.id) {
                matchedOdp = odps.find(o => o.id == customer.odp.id) || null;
            }
            if (matchedOdp) {
                odpName = matchedOdp.name;
                var customerLineKey = getConnectionKey('odp', matchedOdp.id, 'cust', customer.id);
                customerToOdpDistance = formatDistance(getLineDistanceMeters(
                    matchedOdp.latitude,
                    matchedOdp.longitude,
                    customer.latitude,
                    customer.longitude,
                    customerLineKey
                ));
            } else if (customer.odp) {
                odpName = customer.odp.name || customer.odp;
            }
            
            var marker = L.marker([customer.latitude, customer.longitude], {
                icon: createIcon(iconType),
                draggable: !!canManageMap || !!canEditCustomer
            })
            .addTo(markers)
            .bindPopup(function() {
                const popupDiv = document.createElement('div');
                popupDiv.className = 'custom-customer-popup';
                popupDiv.innerHTML = `
                    <div class="network-card">
                        <div class="network-header">
                            <div class="network-header-left">
                                <span class="status-dot ${isOnline ? 'status-online' : 'status-offline'}" id="popup-status-dot-${customer.id}">●</span>
                                <div class="network-title-group">
                                    <div class="network-title" title="${customer.name}">${customer.name}</div>
                                    <div class="network-subtitle">${customer.username || customer.code || customer.id}</div>
                                </div>
                            </div>
                            <span class="network-badge ${isOnline ? 'badge-odp' : 'badge-closure'}">${customer.service_type || 'ONU'}</span>
                        </div>

                        <div class="network-content">
                            <!-- Network & TR069 Panel -->
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-barcode text-slate-400 mr-1"></i> SN ONU:</span>
                                    <span class="node-kv-value font-mono font-bold text-amber-300" id="popup-sn-${customer.id}">${serialNumber ? serialNumber : '<span class="text-slate-500 font-normal italic">Belum Tertaut</span>'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-network-wired text-slate-400 mr-1"></i> IP TR-069:</span>
                                    <span class="node-kv-value font-mono text-cyan-400 font-bold" id="popup-ip-text-${customer.id}">${(tr069Ip !== '-' && tr069Ip !== '0.0.0.0' && tr069Ip !== 'unknown') ? `<a href="http://${tr069Ip}" target="_blank" rel="noopener noreferrer" class="ip-direct-link text-cyan-400 hover:text-cyan-300" style="text-decoration:none !important;">${tr069Ip}</a>` : '<span class="text-slate-500 font-normal italic">unknown</span>'}</span>
                                </div>
                                <span id="popup-acs-ip-${customer.id}" class="d-none">${tr069Ip}</span>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-signal text-slate-400 mr-1"></i> Status:</span>
                                    <span class="node-kv-value status-value ${isOnline ? 'status-online' : 'status-offline'}" id="popup-status-text-${customer.id}">
                                        ${isOnline ? 'ONLINE' : 'OFFLINE'}
                                    </span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-info-circle text-slate-400 mr-1"></i> Alasan:</span>
                                    <span class="node-kv-value text-slate-300 text-xs truncate max-w-[160px] acs-value ${isOnline ? 'acs-value-now-online' : 'acs-value-now-offline'}" id="popup-last-reason-${customer.id}" title="${lastReason}">
                                        ${lastReason}
                                    </span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-clock text-slate-400 mr-1"></i> Terakhir Aktif:</span>
                                    <span class="node-kv-value text-slate-400 text-xs" id="popup-last-inform-${customer.id}">
                                        ${lastInform ? `Last Inform: ${formatLastInform(lastInform)}` : 'Belum pernah inform'}
                                    </span>
                                </div>
                                <div class="node-kv mt-1 pt-1 border-t border-slate-700/50">
                                    <span class="node-kv-label"><i class="fa fa-bolt text-amber-400 mr-1"></i> Redaman:</span>
                                    <span class="node-kv-value d-flex gap-1" id="popup-optical-power-${customer.id}">
                                        <span class="px-1.5 py-0.5 bg-slate-800 border ${customer.rx_power ? 'border-emerald-500/30 text-emerald-400' : 'border-slate-700 text-slate-400'} rounded text-xs font-mono font-bold" id="popup-rx-power-${customer.id}">RX: ${customer.rx_power || '-'}</span>
                                        <span class="px-1.5 py-0.5 bg-slate-800 border ${customer.rdm_power ? 'border-yellow-500/30 text-yellow-400' : 'border-slate-700 text-slate-400'} rounded text-xs font-mono font-bold" id="popup-tx-power-${customer.id}">TX: ${customer.rdm_power || '-'}</span>
                                    </span>
                                </div>
                            </div>

                            <!-- WiFi & Device Info Panel -->
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-wifi text-slate-400 mr-1"></i> SSID:</span>
                                    <span class="node-kv-value font-bold text-yellow-300 font-mono truncate max-w-[170px]" id="popup-ssid-${customer.id}" title="${ssidName || '-'}">${ssidName && ssidName !== 'N/A' && ssidName !== '-' ? ssidName : '<span class="text-slate-400 font-normal italic">Belum Sinkron TR-069</span>'}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-key text-slate-400 mr-1"></i> Sandi:</span>
                                    <span class="node-kv-value font-mono d-flex align-items-center gap-1">
                                        <span class="text-yellow-300 font-bold" id="pass-text-${customer.id}" data-password="${customer.ssid_password || ''}">${customer.ssid_password ? '••••••••' : '<span class="text-slate-500 font-normal">-</span>'}</span>
                                        ${customer.ssid_password ? `
                                        <button type="button" onclick="window.togglePassword(${customer.id}, this)" data-visible="0" class="btn btn-xs py-0 px-1 btn-dark border border-slate-600 text-slate-300 hover:text-white" title="Lihat/Sembunyikan Sandi">
                                            <span id="pass-icon-${customer.id}"><i class="fa fa-eye"></i></span>
                                        </button>` : ''}
                                    </span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-laptop text-slate-400 mr-1"></i> Klien Aktif:</span>
                                    <span class="node-kv-value">
                                        <span class="px-2 py-0.5 bg-emerald-950/70 border border-emerald-500/40 text-emerald-400 rounded-full font-bold text-xs" id="wlan-clients-${customer.id}">...</span>
                                    </span>
                                </div>
                            </div>

                            <!-- Uplink & Distance Panel -->
                            <div class="node-panel">
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-box text-emerald-400 mr-1"></i> Uplink ODP:</span>
                                    <span class="node-kv-value text-emerald-300 font-bold">${odpName}</span>
                                </div>
                                <div class="node-kv">
                                    <span class="node-kv-label"><i class="fa fa-route text-cyan-400 mr-1"></i> Jarak Drop Core:</span>
                                    <span class="node-kv-value font-mono text-cyan-300 font-bold">${customerToOdpDistance}</span>
                                </div>
                            </div>

                            <!-- Ping Output Container -->
                            <div id="ping-result-${customer.id}" class="card-panel p-2 text-xs font-mono hidden bg-black/70 border border-slate-700 text-emerald-400 overflow-auto max-h-24"></div>

                            <!-- Optical Link Budget Button -->
                            <div class="node-actions" style="margin-top:4px;margin-bottom:2px;">
                                <button type="button" onclick="window.openOpticalDiagnosticModal('${customer.id}')" class="node-btn" style="width:100%;background:linear-gradient(135deg, #0284c7, #0d9488);color:#fff;font-weight:700;padding:6px;border-radius:6px;box-shadow:0 2px 6px rgba(13,148,136,0.25);">
                                    <i class="fa fa-chart-line mr-1"></i> Analisis Link Budget Optik
                                </button>
                            </div>

                            <!-- Action Toolbar Row 1: Network Commands -->
                            <div class="node-actions" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:5px;">
                                <button type="button" onclick="window.openWifiModal(${customer.id})" class="node-btn node-btn-emerald">
                                    <i class="fa fa-wifi"></i> WiFi
                                </button>
                                <button type="button" onclick="window.rebootCustomer(${customer.id})" class="node-btn node-btn-danger">
                                    <i class="fa fa-power-off"></i> Reboot
                                </button>
                                <button type="button" onclick="window.pingCustomer(document.getElementById('popup-ip-text-${customer.id}').innerText, ${customer.id})" class="node-btn node-btn-primary">
                                    <i class="fa fa-terminal" id="ping-icon-${customer.id}"></i> <span id="ping-text-${customer.id}">Ping</span>
                                </button>
                            </div>

                            <!-- Action Toolbar Row 2: Communication & Quick Tools -->
                            <div class="node-actions" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:5px;">
                                <button type="button" onclick="window.copyToClipboard('${customer.name}\\n${tr069Ip}')" class="node-btn node-btn-secondary" title="Salin info">
                                    <i class="fa fa-copy"></i> Salin
                                </button>
                                <button type="button" onclick="window.openInMaps(${customer.latitude}, ${customer.longitude})" class="node-btn node-btn-secondary" title="Buka Google Maps">
                                    <i class="fa fa-map-marker-alt text-rose-400"></i> Maps
                                </button>
                                <button type="button" onclick="window.openWA('${customer.phone}')" class="node-btn node-btn-secondary" title="Chat WhatsApp">
                                    <i class="fab fa-whatsapp text-emerald-400"></i> WA
                                </button>
                            </div>

                            <!-- Action Toolbar Row 3: Edit & CRM Links -->
                            <div class="node-actions" style="display:grid;grid-template-columns:1fr 1fr;gap:5px;">
                                <button type="button" onclick="window.editCustomer('${customer.id}')" class="node-btn node-btn-primary">
                                    <i class="fa fa-edit"></i> Edit & ODP
                                </button>
                                <a href="/customers/${String(customer.id).replace('onu-', '')}/edit" target="_blank" class="node-btn node-btn-secondary">
                                    <i class="fa fa-external-link-alt"></i> Detail CRM
                                </a>
                            </div>
                        </div>
                    </div>`;

                return popupDiv;
            }, {
                maxWidth: 320,
                minWidth: 320,
                className: 'modern-map-popup'
            });


            allMarkerObjs.push({ marker: marker, type: 'customer', data: customer });

            marker.on('popupopen', function() {
                var clientSpan = document.getElementById(`wlan-clients-${customer.id}`);
                if (clientSpan && (clientSpan.innerText === '...' || clientSpan.innerText === 'N/A')) {
                    fetch(`/map/wlan-status/${customer.id}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                clientSpan.innerText = (data.total_clients || 0) + ' Perangkat';
                                
                                // Update SN
                                const snEl = document.getElementById(`popup-sn-${customer.id}`);
                                if (snEl && data.serial_number && data.serial_number !== '-') {
                                    snEl.innerText = data.serial_number;
                                }

                                // Update RX & TX
                                const rxEl = document.getElementById(`popup-rx-power-${customer.id}`);
                                if (rxEl) {
                                    rxEl.innerText = 'RX: ' + (data.rx_power || '-');
                                    rxEl.className = 'px-1.5 py-0.5 bg-slate-800 border ' + (data.rx_power ? 'border-emerald-500/30 text-emerald-400' : 'border-slate-700 text-slate-400') + ' rounded text-xs font-mono font-bold';
                                }
                                const txEl = document.getElementById(`popup-tx-power-${customer.id}`);
                                if (txEl) {
                                    txEl.innerText = 'TX: ' + (data.rdm_power || '-');
                                    txEl.className = 'px-1.5 py-0.5 bg-slate-800 border ' + (data.rdm_power ? 'border-yellow-500/30 text-yellow-400' : 'border-slate-700 text-slate-400') + ' rounded text-xs font-mono font-bold';
                                }

                                // Update SSID/password from live ONU data
                                const ssidElement = document.getElementById(`popup-ssid-${customer.id}`);
                                if (ssidElement) {
                                    if (data.ssid_name && data.ssid_name !== '-' && data.ssid_name !== 'N/A') {
                                        ssidElement.innerText = data.ssid_name;
                                    } else {
                                        ssidElement.innerHTML = '<span class="text-slate-400 font-normal italic">Belum Sinkron TR-069</span>';
                                    }
                                }
                                const passText = document.getElementById(`pass-text-${customer.id}`);
                                if (passText) {
                                    if (data.ssid_password) {
                                        passText.setAttribute('data-password', data.ssid_password || '');
                                        passText.innerText = '••••••••';
                                    } else {
                                        passText.innerHTML = '<span class="text-slate-500 font-normal">-</span>';
                                    }
                                }

                                // Update Live Status (Bypass Stale DB)
                                const statusDot = document.getElementById(`popup-status-dot-${customer.id}`);
                                const statusText = document.getElementById(`popup-status-text-${customer.id}`);
                                const ipText = document.getElementById(`popup-ip-text-${customer.id}`);
                                const acsIp = document.getElementById(`popup-acs-ip-${customer.id}`);
                                const lastInform = document.getElementById(`popup-last-inform-${customer.id}`);
                                const lastReason = document.getElementById(`popup-last-reason-${customer.id}`);

                                if (data.is_online) {
                                    statusDot.className = 'status-dot status-online';
                                    statusText.className = 'status-value status-online';
                                    statusText.innerText = 'ONLINE';
                                    if (lastReason) {
                                        lastReason.className = 'acs-value acs-value-now-online';
                                        lastReason.innerText = data.reason || 'Online di OLT';
                                        lastReason.setAttribute('title', data.reason || 'Online di OLT');
                                    }
                                } else {
                                    statusDot.className = 'status-dot status-offline';
                                    statusText.className = 'status-value status-offline';
                                    statusText.innerText = 'OFFLINE';
                                    if (lastReason) {
                                        lastReason.className = 'acs-value acs-value-now-offline';
                                        lastReason.innerText = data.reason || 'Modem Offline';
                                        lastReason.setAttribute('title', data.reason || 'Modem Offline');
                                    }
                                }

                                if (data.tr069_ip) {
                                    ipText.innerHTML = (data.tr069_ip !== '-' && data.tr069_ip !== '0.0.0.0' && data.tr069_ip !== 'unknown')
                                        ? `<a href="http://${data.tr069_ip}" target="_blank" rel="noopener noreferrer" class="ip-direct-link text-cyan-400 hover:text-cyan-300" style="text-decoration:none !important;">${data.tr069_ip}</a>`
                                        : '<span class="text-slate-500 font-normal italic">unknown</span>';
                                    if (acsIp) acsIp.innerText = data.tr069_ip;
                                }

                                if (lastInform) {
                                    lastInform.innerText = data.last_inform ? `Last Inform: ${formatLastInform(data.last_inform)}` : 'Belum pernah inform';
                                }
                            } else {
                                clientSpan.innerText = '0 Perangkat';
                            }
                        })
                        .catch(err => {
                            console.error('Error fetching WLAN status:', err);
                            clientSpan.innerText = '-';
                        });
                }
            });

            var oldLat = customer.latitude;
            var oldLng = customer.longitude;

            marker.on('dragstart', function(e) {
                oldLat = e.target.getLatLng().lat;
                oldLng = e.target.getLatLng().lng;
            });

            marker.on('dragend', function(e) {
                var newLat = e.target.getLatLng().lat;
                var newLng = e.target.getLatLng().lng;
                updateLocation('customer', customer.id, newLat, newLng, oldLat, oldLng, marker);
            });
        });

        // Draw Modem Data Records (hasil input form pendataan modem)
        modemDataRecords.forEach(function(record) {
            if (!record.latitude || !record.longitude) return;
            var linkedCustomer = record.customer_id ? customers.find(c => c.id == record.customer_id) : null;
            // If modem record is already linked to an existing customer marker,
            // rely on customer marker so icon + popup model stay consistent.
            if (linkedCustomer) return;

            var marker = L.marker([record.latitude, record.longitude], {
                icon: createIcon('offline'),
                zIndexOffset: 1200,
                draggable: false
            }).addTo(markers);

            marker.bindPopup(`
                <div class="customer-card">
                    <div class="customer-header">
                        <div class="customer-header-left">
                            <span class="status-dot status-offline">✕</span>
                            <span class="customer-header-title">Unlinked - ${record.customer_name || 'Data Modem'}</span>
                        </div>
                        <span class="customer-badge">ONU</span>
                    </div>
                    <div class="customer-content">
                        <div class="card-panel p-2.5 space-y-1.5">
                            <div class="kv-row"><span class="status-label">Type</span><span class="text-yellow-400 font-bold">${record.modem_type || '-'}</span></div>
                            <div class="kv-row"><span class="status-label">MAC</span><span class="text-yellow-400 font-bold">${record.mac_address || '-'}</span></div>
                            <div class="kv-row"><span class="status-label">SN</span><span class="text-yellow-400 font-bold">${record.serial_number || '-'}</span></div>
                        </div>
                    </div>
                </div>
            `, { className: 'modern-map-popup' });

            allMarkerObjs.push({ marker: marker, type: 'modem', data: record });
        });

        // Filter Listener
        var areaFilter = document.getElementById('areaFilter');
        if (areaFilter) {
            areaFilter.addEventListener('change', function() {
                updateMapVisibility();
            });
        }

        // Initial Map Update
        updateMapVisibility();

        // Fit bounds - Disabled to respect default center/zoom
        /*
        if (markers.getLayers().length > 0) {
            map.fitBounds(markers.getBounds().pad(0.1));
        }
        */

        // --- Add Mode Logic ---
        var addMode = null; // 'olt', 'odc', 'odp', or null
        var btnAddOlt = document.getElementById('btnAddOltMode');
        var btnAddOdc = document.getElementById('btnAddOdcMode');
        var btnAddOdp = document.getElementById('btnAddOdpMode');
        var btnAddHtb = document.getElementById('btnAddHtbMode');
        var btnAddClosure = document.getElementById('btnAddClosureMode');
        var btnAddCustomer = document.getElementById('btnAddCustomerMode');
        var btnCancel = document.getElementById('btnCancelAdd');
        var mapContainer = document.getElementById('map');

        function setMode(mode) {
            addMode = mode;
            if (mode) {
                mapContainer.style.cursor = 'crosshair';
                btnCancel.classList.remove('d-none');
                btnAddOlt.disabled = true;
                btnAddOdc.disabled = true;
                btnAddOdp.disabled = true;
                btnAddHtb.disabled = true;
                btnAddClosure.disabled = true;
                if (btnAddCustomer) btnAddCustomer.disabled = true;
            } else {
                mapContainer.style.cursor = 'default';
                btnCancel.classList.add('d-none');
                btnAddOlt.disabled = false;
                btnAddOdc.disabled = false;
                btnAddOdp.disabled = false;
                btnAddHtb.disabled = false;
                btnAddClosure.disabled = false;
                if (btnAddCustomer) btnAddCustomer.disabled = false;
            }
        }

        btnAddOlt.addEventListener('click', function() { setMode('olt'); });
        btnAddOdc.addEventListener('click', function() { setMode('odc'); });
        btnAddOdp.addEventListener('click', function() { setMode('odp'); });
        btnAddHtb.addEventListener('click', function() { setMode('htb'); });
        btnAddClosure.addEventListener('click', function() { setMode('closure'); });
        if (btnAddCustomer) btnAddCustomer.addEventListener('click', function() { setMode('customer'); });
        btnCancel.addEventListener('click', function() { setMode(null); });

        map.on('click', function(e) {
            var lat = e.latlng.lat;
            var lng = e.latlng.lng;

            if (isPickerMode) {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage({
                        type: 'mstore-map-picked',
                        lat: lat,
                        lng: lng,
                    }, window.location.origin);
                }
                window.close();
                return;
            }

            if (!addMode) return;

            if (addMode === 'olt') {
                document.getElementById('oltForm').reset();
                document.getElementById('olt_id').value = '';
                document.getElementById('olt_lat').value = lat;
                document.getElementById('olt_lng').value = lng;
                if (document.getElementById('olt_lat_display')) {
                    document.getElementById('olt_lat_display').value = Number(lat).toFixed(6);
                }
                if (document.getElementById('olt_lng_display')) {
                    document.getElementById('olt_lng_display').value = Number(lng).toFixed(6);
                }
                document.getElementById('olt_placement_group').classList.remove('d-none');
                document.getElementById('olt_edit_fields').classList.add('d-none');
                var fullEditBtn = document.getElementById('oltFullEditBtn');
                if (fullEditBtn) fullEditBtn.classList.add('d-none');

                document.getElementById('oltModalLabel').innerText = '{{ __('Tempatkan OLT') }}';
                document.getElementById('saveOltBtnText').innerText = '{{ __('Tempatkan OLT') }}';

                var oltModal = new bootstrap.Modal(document.getElementById('oltModal'));
                oltModal.show();
            } else if (addMode === 'odc') {
                document.getElementById('odcForm').reset(); // Reset form
                document.getElementById('odc_id').value = ''; // Clear ID for new
                document.getElementById('odc_lat').value = lat;
                document.getElementById('odc_lng').value = lng;
                safeSetVal('odc_uplink_type', 'olt');
                safeSetVal('odc_parent_odc', '');
                if (typeof toggleOdcUplinkType === 'function') toggleOdcUplinkType();
                var odcFullBtn = document.getElementById('odcFullEditBtn');
                if (odcFullBtn) odcFullBtn.classList.add('d-none');
                document.getElementById('odcModalLabel').innerText = '{{ __('Tambah ODC') }}'; // Set title
                var odcModal = new bootstrap.Modal(document.getElementById('odcModal'));
                odcModal.show();
            } else if (addMode === 'odp') {
                document.getElementById('odpForm').reset(); // Reset form
                document.getElementById('odp_id').value = ''; // Clear ID for new
                document.getElementById('odp_lat').value = lat;
                document.getElementById('odp_lng').value = lng;
                var odpFullBtn = document.getElementById('odpFullEditBtn');
                if (odpFullBtn) odpFullBtn.classList.add('d-none');
                document.getElementById('odpModalLabel').innerText = '{{ __('Tambah ODP') }}'; // Set title
                var odpModal = new bootstrap.Modal(document.getElementById('odpModal'));
                odpModal.show();
            } else if (addMode === 'htb') {
                document.getElementById('htbForm').reset();
                document.getElementById('htb_id').value = '';
                document.getElementById('htb_lat').value = lat;
                document.getElementById('htb_lng').value = lng;
                document.getElementById('htbModalLabel').innerText = '{{ __('Tambah HTB') }}';
                
                // Reset uplink type logic
                document.getElementById('htb_uplink_type').value = 'odp';
                document.getElementById('htb_odp_group').classList.remove('d-none');
                document.getElementById('htb_parent_group').classList.add('d-none');
                
                var htbModal = new bootstrap.Modal(document.getElementById('htbModal'));
                htbModal.show();
            } else if (addMode === 'closure') {
                document.getElementById('closureForm').reset();
                document.getElementById('closure_id').value = '';
                document.getElementById('closure_lat').value = lat;
                document.getElementById('closure_lng').value = lng;
                document.getElementById('closureModalLabel').innerText = '{{ __('Tambah Closure') }}';
                
                var closureModal = new bootstrap.Modal(document.getElementById('closureModal'));
                closureModal.show();
            } else if (addMode === 'customer') {
                document.getElementById('customerForm').reset();
                document.getElementById('customer_node_id').value = '';
                document.getElementById('customer_node_lat').value = lat;
                document.getElementById('customer_node_lng').value = lng;
                document.getElementById('customerModalLabel').innerText = '{{ __('Tambah Pelanggan / ONU') }}';
                var fullEditBtn = document.getElementById('customerFullEditBtn');
                if (fullEditBtn) fullEditBtn.style.display = 'none';
                var customerModal = new bootstrap.Modal(document.getElementById('customerModal'));
                customerModal.show();
            }
            
            setMode(null); // Reset mode after click
        });

        // --- Edit Functions ---
        window.editOlt = function(id) {
            var olt = olts.find(o => o.id == id);
            if (olt) {
                document.getElementById('olt_id').value = olt.id;
                document.getElementById('olt_lat').value = olt.latitude;
                document.getElementById('olt_lng').value = olt.longitude;
                if (document.getElementById('olt_lat_display')) {
                    document.getElementById('olt_lat_display').value = Number(olt.latitude).toFixed(6);
                }
                if (document.getElementById('olt_lng_display')) {
                    document.getElementById('olt_lng_display').value = Number(olt.longitude).toFixed(6);
                }
                document.getElementById('olt_name').value = olt.name || '';
                document.getElementById('olt_code').value = olt.code || '';
                document.getElementById('olt_ip_address').value = olt.ip_address || olt.host || '';
                document.getElementById('olt_pon_port_count').value = olt.pon_port_count || olt.port_count || '';
                document.getElementById('olt_model').value = olt.model || '';
                document.getElementById('olt_address').value = olt.address || '';
                document.getElementById('olt_status').value = olt.status || 'active';
                document.getElementById('olt_description').value = olt.description || '';

                // Show edit fields, hide placement dropdown
                document.getElementById('olt_placement_group').classList.add('d-none');
                document.getElementById('olt_edit_fields').classList.remove('d-none');

                var fullEditBtn = document.getElementById('oltFullEditBtn');
                if (fullEditBtn) {
                    fullEditBtn.href = '/isp/olts/' + olt.id + '/edit';
                    fullEditBtn.classList.remove('d-none');
                }

                var curPhotoContainer = document.getElementById('olt_current_photo_container');
                var curPhotoImg = document.getElementById('olt_current_photo_img');
                var deletePhotoBtn = document.getElementById('olt_delete_photo_btn');
                var photoInput = document.getElementById('olt_photo_input');
                if (photoInput) photoInput.value = '';

                if (olt.photos && olt.photos.length > 0 && olt.photos[0]) {
                    if (curPhotoContainer) curPhotoContainer.classList.remove('d-none');
                    if (curPhotoImg) curPhotoImg.src = formatGisPhotoUrl(olt.photos[0]);
                    if (deletePhotoBtn) {
                        deletePhotoBtn.onclick = function() {
                            if (confirm('Yakin ingin menghapus foto OLT ini?')) {
                                deletePhotoBtn.disabled = true;
                                deletePhotoBtn.innerText = 'Menghapus...';
                                fetch('/map/node/olt/' + olt.id + '/photo', {
                                    method: 'DELETE',
                                    headers: { 'X-CSRF-TOKEN': csrfToken }
                                }).finally(() => location.reload());
                            }
                        };
                    }
                } else {
                    if (curPhotoContainer) curPhotoContainer.classList.add('d-none');
                }

                document.getElementById('oltModalLabel').innerText = '{{ __('Edit OLT') }}';
                document.getElementById('saveOltBtnText').innerText = '{{ __('Simpan OLT') }}';

                var oltModal = new bootstrap.Modal(document.getElementById('oltModal'));
                oltModal.show();
            }
        };

        function safeSetVal(elemId, val) {
            var el = document.getElementById(elemId);
            if (el) {
                el.value = (val !== null && val !== undefined) ? val : '';
            }
        }

        window.toggleOdcUplinkType = function() {
            var el = document.getElementById('odc_uplink_type');
            var uplinkType = el ? el.value : 'olt';
            var oltGroup = document.getElementById('odc_olt_group');
            var parentGroup = document.getElementById('odc_parent_group');
            if (uplinkType === 'odc') {
                if (oltGroup) oltGroup.classList.add('d-none');
                if (parentGroup) parentGroup.classList.remove('d-none');
            } else {
                if (oltGroup) oltGroup.classList.remove('d-none');
                if (parentGroup) parentGroup.classList.add('d-none');
            }
        };

        window.editOdc = function(id) {
            var odc = odcs.find(o => o.id == id);
            if (odc) {
                safeSetVal('odc_id', odc.id);
                safeSetVal('odc_name', odc.name);
                safeSetVal('odc_lat', odc.latitude);
                safeSetVal('odc_lng', odc.longitude);
                safeSetVal('odc_port_count', odc.port_count || odc.capacity || 48);
                safeSetVal('odc_olt', odc.olt_id || '');
                safeSetVal('odc_parent_odc', odc.parent_odc_id || '');
                if (odc.parent_odc_id) {
                    safeSetVal('odc_uplink_type', 'odc');
                } else {
                    safeSetVal('odc_uplink_type', 'olt');
                }
                toggleOdcUplinkType();
                safeSetVal('odc_description', odc.description || '');
                safeSetVal('odc_address', odc.address || odc.area || '');
                safeSetVal('odc_code', odc.code || odc.cable_no || '');

                var fullEditBtn = document.getElementById('odcFullEditBtn');
                if (fullEditBtn) {
                    fullEditBtn.href = '/isp/odcs/' + odc.id + '/edit';
                    fullEditBtn.classList.remove('d-none');
                }

                var curPhotoContainer = document.getElementById('odc_current_photo_container');
                var curPhotoImg = document.getElementById('odc_current_photo_img');
                var deletePhotoBtn = document.getElementById('odc_delete_photo_btn');
                var cropperContainer = document.getElementById('odc_cropper_container');
                var photoInput = document.getElementById('odc_photo_input');
                if (photoInput) photoInput.value = '';
                if (cropperContainer) cropperContainer.classList.add('d-none');
                if (window.odcCropper) { window.odcCropper.destroy(); window.odcCropper = null; }

                if (odc.photos && odc.photos.length > 0 && odc.photos[0]) {
                    if (curPhotoContainer) curPhotoContainer.classList.remove('d-none');
                    if (curPhotoImg) curPhotoImg.src = formatGisPhotoUrl(odc.photos[0]);
                    if (deletePhotoBtn) {
                        deletePhotoBtn.onclick = function() {
                            if (confirm('Yakin ingin menghapus foto tiang ODC ini?')) {
                                deletePhotoBtn.disabled = true;
                                deletePhotoBtn.innerText = 'Menghapus...';
                                fetch('/map/node/odc/' + odc.id + '/photo', {
                                    method: 'DELETE',
                                    headers: { 'X-CSRF-TOKEN': csrfToken }
                                }).finally(() => location.reload());
                            }
                        };
                    }
                } else {
                    if (curPhotoContainer) curPhotoContainer.classList.add('d-none');
                }

                document.getElementById('odcModalLabel').innerText = '{{ __('Edit ODC') }}';
                var odcModal = new bootstrap.Modal(document.getElementById('odcModal'));
                odcModal.show();
            }
        };

        window.editOdp = function(id) {
            var odp = odps.find(o => o.id == id);
            if (odp) {
                safeSetVal('odp_id', odp.id);
                safeSetVal('odp_code', odp.code || '');
                safeSetVal('odp_name', odp.name || '');
                safeSetVal('odp_lat', odp.latitude);
                safeSetVal('odp_lng', odp.longitude);
                safeSetVal('odp_port_count', odp.port_count || 8);
                safeSetVal('odp_odc', odp.odc_id || '');
                safeSetVal('odp_parent_odp', odp.parent_odp_id || '');
                safeSetVal('odp_color', odp.color || 'blue');
                safeSetVal('odp_description', odp.description || '');
                safeSetVal('odp_address', odp.address || odp.kampung || '');
                if (odp.region_id) safeSetVal('odp_region', odp.region_id);

                var fullEditBtn = document.getElementById('odpFullEditBtn');
                if (fullEditBtn) {
                    fullEditBtn.href = '/isp/odps/' + odp.id + '/edit';
                    fullEditBtn.classList.remove('d-none');
                }

                var curPhotoContainer = document.getElementById('odp_current_photo_container');
                var curPhotoImg = document.getElementById('odp_current_photo_img');
                var deletePhotoBtn = document.getElementById('odp_delete_photo_btn');
                var cropperContainer = document.getElementById('odp_cropper_container');
                var photoInput = document.getElementById('odp_photo_input');
                if (photoInput) photoInput.value = '';
                if (cropperContainer) cropperContainer.classList.add('d-none');
                if (window.odpCropper) { window.odpCropper.destroy(); window.odpCropper = null; }

                if (odp.photos && odp.photos.length > 0 && odp.photos[0]) {
                    if (curPhotoContainer) curPhotoContainer.classList.remove('d-none');
                    if (curPhotoImg) curPhotoImg.src = formatGisPhotoUrl(odp.photos[0]);
                    if (deletePhotoBtn) {
                        deletePhotoBtn.onclick = function() {
                            if (confirm('Yakin ingin menghapus foto tiang ODP ini?')) {
                                deletePhotoBtn.disabled = true;
                                deletePhotoBtn.innerText = 'Menghapus...';
                                fetch('/map/node/odp/' + odp.id + '/photo', {
                                    method: 'DELETE',
                                    headers: { 'X-CSRF-TOKEN': csrfToken }
                                }).finally(() => location.reload());
                            }
                        };
                    }
                } else {
                    if (curPhotoContainer) curPhotoContainer.classList.add('d-none');
                }

                document.getElementById('odpModalLabel').innerText = '{{ __('Edit ODP') }}';
                var odpModal = new bootstrap.Modal(document.getElementById('odpModal'));
                odpModal.show();
            }
        };

        window.editHtb = function(id) {
            var htb = htbs.find(h => h.id == id);
            if (htb) {
                safeSetVal('htb_id', htb.id);
                safeSetVal('htb_name', htb.name);
                safeSetVal('htb_lat', htb.latitude);
                safeSetVal('htb_lng', htb.longitude);
                safeSetVal('htb_description', htb.description || '');

                // Handle uplink
                if (htb.parent_htb_id) {
                    safeSetVal('htb_uplink_type', 'htb');
                    var grpOdp = document.getElementById('htb_odp_group');
                    var grpParent = document.getElementById('htb_parent_group');
                    if (grpOdp) grpOdp.classList.add('d-none');
                    if (grpParent) grpParent.classList.remove('d-none');
                    safeSetVal('htb_parent', htb.parent_htb_id);
                    safeSetVal('htb_odp', '');
                } else {
                    safeSetVal('htb_uplink_type', 'odp');
                    var grpOdp = document.getElementById('htb_odp_group');
                    var grpParent = document.getElementById('htb_parent_group');
                    if (grpOdp) grpOdp.classList.remove('d-none');
                    if (grpParent) grpParent.classList.add('d-none');
                    safeSetVal('htb_odp', htb.odp_id || '');
                    safeSetVal('htb_parent', '');
                }

                document.getElementById('htbModalLabel').innerText = '{{ __('Edit HTB') }}';
                var htbModal = new bootstrap.Modal(document.getElementById('htbModal'));
                htbModal.show();
            }
        };

        window.editClosure = function(id) {
            var closure = closures.find(c => c.id == id);
            if (closure) {
                safeSetVal('closure_id', closure.id);
                safeSetVal('closure_name', closure.name);
                safeSetVal('closure_lat', closure.latitude);
                safeSetVal('closure_lng', closure.longitude);
                safeSetVal('closure_capacity', closure.capacity || 24);
                safeSetVal('closure_type', closure.type || 'Dome');
                safeSetVal('closure_region', closure.region_id || '');
                safeSetVal('closure_odc', closure.odc_id || '');
                safeSetVal('closure_description', closure.description || '');

                document.getElementById('closureModalLabel').innerText = '{{ __('Edit Closure') }}';
                var closureModal = new bootstrap.Modal(document.getElementById('closureModal'));
                closureModal.show();
            }
        };

        window.editCustomer = function(id) {
            var cust = customers.find(c => String(c.id) === String(id));
            if (cust) {
                document.getElementById('customer_node_id').value = cust.id;
                document.getElementById('customer_node_name').value = cust.name || '';
                document.getElementById('customer_node_phone').value = cust.phone || '';
                document.getElementById('customer_node_lat').value = cust.latitude || '';
                document.getElementById('customer_node_lng').value = cust.longitude || '';
                document.getElementById('customer_node_address').value = cust.address || '';
                document.getElementById('customer_node_sn').value = cust.serial_number || cust.sn || '';
                document.getElementById('customer_node_odp').value = cust.odp_id || '';
                
                var realCustId = String(cust.id).replace('onu-', '');
                var fullEditBtn = document.getElementById('customerFullEditBtn');
                if (fullEditBtn) {
                    fullEditBtn.href = '/customers/' + realCustId + '/edit';
                    fullEditBtn.style.display = String(cust.id).startsWith('onu-') ? 'none' : 'inline-block';
                }

                document.getElementById('customerModalLabel').innerText = '{{ __('Quick Edit Pelanggan / ONU') }}';
                var customerModal = new bootstrap.Modal(document.getElementById('customerModal'));
                customerModal.show();
            }
        };

        // --- Save Functions (AJAX) ---
        var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        document.getElementById('saveOltBtn').addEventListener('click', function() {
            var oltId = document.getElementById('olt_id').value;
            var spinner = document.getElementById('oltBtnSpinner');
            var saveBtn = document.getElementById('saveOltBtn');

            if (oltId) {
                // EDIT OLT MODE
                var name = document.getElementById('olt_name').value.trim();
                if (!name) {
                    alert('Nama OLT wajib diisi');
                    return;
                }
                var url = `/map/node/olt/${oltId}`;
                var data = {
                    id: oltId,
                    name: name,
                    code: document.getElementById('olt_code').value,
                    ip_address: document.getElementById('olt_ip_address').value,
                    host: document.getElementById('olt_ip_address').value,
                    pon_port_count: document.getElementById('olt_pon_port_count').value,
                    model: document.getElementById('olt_model').value,
                    address: document.getElementById('olt_address').value,
                    status: document.getElementById('olt_status').value,
                    description: document.getElementById('olt_description').value,
                    latitude: document.getElementById('olt_lat').value,
                    longitude: document.getElementById('olt_lng').value,
                    _method: 'PUT'
                };

                if (spinner) spinner.classList.remove('d-none');
                saveBtn.disabled = true;

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success || data.id) {
                        var oId = data.id || oltId;
                        var pInput = document.getElementById('olt_photo_input');
                        if (pInput && pInput.files && pInput.files.length > 0 && oId) {
                            var fd = new FormData();
                            fd.append('photo', pInput.files[0]);
                            fd.append('_token', csrfToken);
                            fetch('/map/node/olt/' + oId + '/photo', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken },
                                body: fd
                            }).finally(() => { location.reload(); });
                        } else {
                            location.reload();
                        }
                    } else {
                        alert('Gagal menyimpan OLT: ' + (data.message || JSON.stringify(data)));
                        if (spinner) spinner.classList.add('d-none');
                        saveBtn.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat menyimpan OLT.');
                    if (spinner) spinner.classList.add('d-none');
                    saveBtn.disabled = false;
                });
            } else {
                // PLACEMENT MODE
                var id = document.getElementById('olt_select').value;
                if (!id) {
                    alert('{{ __('Please select an OLT') }}');
                    return;
                }

                var lat = document.getElementById('olt_lat').value;
                var lng = document.getElementById('olt_lng').value;
                var item = olts.find(i => i.id == id);
                
                if (!item) {
                     alert('{{ __('OLT not found') }}');
                     return;
                }

                var url = `/map/location/olt/${id}`;
                var data = {
                    latitude: lat,
                    longitude: lng,
                    _method: 'PUT'
                };

                if (spinner) spinner.classList.remove('d-none');
                saveBtn.disabled = true;

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success || data.id) {
                        var oId = data.id || id;
                        var pInput = document.getElementById('olt_photo_input');
                        if (pInput && pInput.files && pInput.files.length > 0 && oId) {
                            var fd = new FormData();
                            fd.append('photo', pInput.files[0]);
                            fd.append('_token', csrfToken);
                            fetch('/map/node/olt/' + oId + '/photo', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken },
                                body: fd
                            }).finally(() => { location.reload(); });
                        } else {
                            location.reload();
                        }
                    } else {
                        alert('{{ __('Error placing OLT:') }} ' + (data.message || JSON.stringify(data)));
                        if (spinner) spinner.classList.add('d-none');
                        saveBtn.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('{{ __('An error occurred while saving.') }}');
                    if (spinner) spinner.classList.add('d-none');
                    saveBtn.disabled = false;
                });
            }
        });

        var saveCustBtn = document.getElementById('saveCustomerBtn');
        if (saveCustBtn) {
            saveCustBtn.addEventListener('click', function() {
                var id = document.getElementById('customer_node_id').value;
                var url = id ? '/map/node/customer/' + id : '/map/node/customer';
                var method = id ? 'PUT' : 'POST';
                var formData = new FormData(document.getElementById('customerForm'));
                var data = Object.fromEntries(formData.entries());

                var spinner = document.getElementById('customerBtnSpinner');
                if (spinner) spinner.classList.remove('d-none');
                saveCustBtn.disabled = true;

                fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success || data.id) {
                        location.reload();
                    } else {
                        alert('Gagal menyimpan: ' + (data.message || JSON.stringify(data)));
                        if (spinner) spinner.classList.add('d-none');
                        saveCustBtn.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Terjadi kesalahan saat menyimpan.');
                    if (spinner) spinner.classList.add('d-none');
                    saveCustBtn.disabled = false;
                });
            });
        }

        document.getElementById('saveClosureBtn').addEventListener('click', function() {
            var id = document.getElementById('closure_id').value;
            var url = id ? `/map/node/closure/${id}` : '/map/node/closure';
            var method = id ? 'PUT' : 'POST';
            var formData = new FormData(document.getElementById('closureForm'));
            var data = Object.fromEntries(formData.entries());

            fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => { throw new Error(text) });
                }
                return response.json();
            })
            .then(data => {
                if (data.success || data.id) {
                    location.reload();
                } else {
                    alert('{{ __('Error saving Closure:') }} ' + (data.message || JSON.stringify(data)));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                let errorMsg = error.message;
                try {
                    const errorObj = JSON.parse(error.message);
                    if (errorObj.message) errorMsg = errorObj.message;
                } catch(e) {}
                alert('{{ __('An error occurred while saving:') }} ' + errorMsg);
            });
        });

        function compressImageFile(file, cb) {
            if (!file) return cb(null);
            var reader = new FileReader();
            reader.onload = function(e) {
                var img = new Image();
                img.onload = function() {
                    var canvas = document.createElement('canvas');
                    var maxDim = 1200;
                    var w = img.width, h = img.height;
                    if (w > maxDim || h > maxDim) {
                        var ratio = Math.min(maxDim / w, maxDim / h);
                        w = Math.round(w * ratio);
                        h = Math.round(h * ratio);
                    }
                    canvas.width = w;
                    canvas.height = h;
                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, w, h);
                    cb(canvas.toDataURL('image/jpeg', 0.82));
                };
                img.onerror = function() { cb(e.target.result); };
                img.src = e.target.result;
            };
            reader.readAsDataURL(file);
        }

        window.odcCropper = null;
        window.odpCropper = null;

        var odcPhotoInput = document.getElementById('odc_photo_input');
        if (odcPhotoInput) {
            odcPhotoInput.addEventListener('change', function(e) {
                var file = e.target.files[0];
                if (!file) return;
                var container = document.getElementById('odc_cropper_container');
                var img = document.getElementById('odc_cropper_img');
                if (container) container.classList.remove('d-none');
                var reader = new FileReader();
                reader.onload = function(evt) {
                    if (window.odcCropper) window.odcCropper.destroy();
                    img.src = evt.target.result;
                    if (typeof Cropper !== 'undefined') {
                        window.odcCropper = new Cropper(img, {
                            aspectRatio: 16 / 10,
                            viewMode: 1,
                            autoCropArea: 0.9,
                            responsive: true
                        });
                    }
                };
                reader.readAsDataURL(file);
            });
        }
        var btnOdcRotate = document.getElementById('odc_crop_rotate');
        if (btnOdcRotate) btnOdcRotate.onclick = function() { if (window.odcCropper) window.odcCropper.rotate(90); };
        var btnOdcZoomIn = document.getElementById('odc_crop_zoom_in');
        if (btnOdcZoomIn) btnOdcZoomIn.onclick = function() { if (window.odcCropper) window.odcCropper.zoom(0.1); };
        var btnOdcZoomOut = document.getElementById('odc_crop_zoom_out');
        if (btnOdcZoomOut) btnOdcZoomOut.onclick = function() { if (window.odcCropper) window.odcCropper.zoom(-0.1); };
        var btnOdcReset = document.getElementById('odc_crop_reset');
        if (btnOdcReset) btnOdcReset.onclick = function() { if (window.odcCropper) window.odcCropper.reset(); };

        var odpPhotoInput = document.getElementById('odp_photo_input');
        if (odpPhotoInput) {
            odpPhotoInput.addEventListener('change', function(e) {
                var file = e.target.files[0];
                if (!file) return;
                var container = document.getElementById('odp_cropper_container');
                var img = document.getElementById('odp_cropper_img');
                if (container) container.classList.remove('d-none');
                var reader = new FileReader();
                reader.onload = function(evt) {
                    if (window.odpCropper) window.odpCropper.destroy();
                    img.src = evt.target.result;
                    if (typeof Cropper !== 'undefined') {
                        window.odpCropper = new Cropper(img, {
                            aspectRatio: 16 / 10,
                            viewMode: 1,
                            autoCropArea: 0.9,
                            responsive: true
                        });
                    }
                };
                reader.readAsDataURL(file);
            });
        }
        var btnOdpRotate = document.getElementById('odp_crop_rotate');
        if (btnOdpRotate) btnOdpRotate.onclick = function() { if (window.odpCropper) window.odpCropper.rotate(90); };
        var btnOdpZoomIn = document.getElementById('odp_crop_zoom_in');
        if (btnOdpZoomIn) btnOdpZoomIn.onclick = function() { if (window.odpCropper) window.odpCropper.zoom(0.1); };
        var btnOdpZoomOut = document.getElementById('odp_crop_zoom_out');
        if (btnOdpZoomOut) btnOdpZoomOut.onclick = function() { if (window.odpCropper) window.odpCropper.zoom(-0.1); };
        var btnOdpReset = document.getElementById('odp_crop_reset');
        if (btnOdpReset) btnOdpReset.onclick = function() { if (window.odpCropper) window.odpCropper.reset(); };

        document.getElementById('saveOdcBtn').addEventListener('click', function() {
            var saveBtn = document.getElementById('saveOdcBtn');
            var originalText = saveBtn.innerText;
            saveBtn.disabled = true;
            saveBtn.innerText = 'Menyimpan...';

            var id = document.getElementById('odc_id').value;
            var url = id ? `/map/node/odc/${id}` : '/map/node/odc';
            var method = id ? 'PUT' : 'POST';
            var formData = new FormData(document.getElementById('odcForm'));
            var data = Object.fromEntries(formData.entries());
            if (data.uplink_type === 'odc') {
                data.olt_id = '';
            } else {
                data.parent_odc_id = '';
            }

            fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success || data.id) {
                    var odcId = data.id || id;
                    var pInput = document.getElementById('odc_photo_input');
                    if (window.odcCropper) {
                        saveBtn.innerText = 'Menyimpan Hasil Crop...';
                        var canvas = window.odcCropper.getCroppedCanvas({ maxWidth: 1200, maxHeight: 800 });
                        var base64Data = canvas.toDataURL('image/jpeg', 0.82);
                        var fd = new FormData();
                        fd.append('photo_base64', base64Data);
                        fd.append('_token', csrfToken);
                        fetch('/map/node/odc/' + odcId + '/photo', {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrfToken },
                            body: fd
                        }).finally(() => { location.reload(); });
                    } else if (pInput && pInput.files && pInput.files.length > 0 && odcId) {
                        saveBtn.innerText = 'Mengunggah Foto...';
                        compressImageFile(pInput.files[0], function(base64Data) {
                            var fd = new FormData();
                            fd.append('photo', pInput.files[0]);
                            if (base64Data) fd.append('photo_base64', base64Data);
                            fd.append('_token', csrfToken);
                            fetch('/map/node/odc/' + odcId + '/photo', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken },
                                body: fd
                            }).finally(() => { location.reload(); });
                        });
                    } else {
                        location.reload();
                    }
                } else {
                    saveBtn.disabled = false;
                    saveBtn.innerText = originalText;
                    alert('{{ __('Error saving ODC:') }} ' + (data.message || JSON.stringify(data)));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                saveBtn.disabled = false;
                saveBtn.innerText = originalText;
                alert('{{ __('An error occurred while saving.') }}');
            });
        });

        document.getElementById('saveOdpBtn').addEventListener('click', function() {
            var saveBtn = document.getElementById('saveOdpBtn');
            var originalText = saveBtn.innerText;
            saveBtn.disabled = true;
            saveBtn.innerText = 'Menyimpan...';

            var id = document.getElementById('odp_id').value;
            var url = id ? `/map/node/odp/${id}` : '/map/node/odp';
            var method = id ? 'PUT' : 'POST';
            var formData = new FormData(document.getElementById('odpForm'));
            var data = Object.fromEntries(formData.entries());

            fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success || data.id) {
                    var odpId = data.id || id;
                    var pInput = document.getElementById('odp_photo_input');
                    if (window.odpCropper) {
                        saveBtn.innerText = 'Menyimpan Hasil Crop...';
                        var canvas = window.odpCropper.getCroppedCanvas({ maxWidth: 1200, maxHeight: 800 });
                        var base64Data = canvas.toDataURL('image/jpeg', 0.82);
                        var fd = new FormData();
                        fd.append('photo_base64', base64Data);
                        fd.append('_token', csrfToken);
                        fetch('/map/node/odp/' + odpId + '/photo', {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrfToken },
                            body: fd
                        }).finally(() => { location.reload(); });
                    } else if (pInput && pInput.files && pInput.files.length > 0 && odpId) {
                        saveBtn.innerText = 'Mengunggah Foto...';
                        compressImageFile(pInput.files[0], function(base64Data) {
                            var fd = new FormData();
                            fd.append('photo', pInput.files[0]);
                            if (base64Data) fd.append('photo_base64', base64Data);
                            fd.append('_token', csrfToken);
                            fetch('/map/node/odp/' + odpId + '/photo', {
                                method: 'POST',
                                headers: { 'X-CSRF-TOKEN': csrfToken },
                                body: fd
                            }).finally(() => { location.reload(); });
                        });
                    } else {
                        location.reload();
                    }
                } else {
                    saveBtn.disabled = false;
                    saveBtn.innerText = originalText;
                    alert('{{ __('Error saving ODP:') }} ' + (data.message || JSON.stringify(data)));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                saveBtn.disabled = false;
                saveBtn.innerText = originalText;
                alert('{{ __('An error occurred while saving.') }}');
            });
        });

        document.getElementById('htb_uplink_type').addEventListener('change', function() {
            if (this.value === 'odp') {
                document.getElementById('htb_odp_group').classList.remove('d-none');
                document.getElementById('htb_parent_group').classList.add('d-none');
            } else {
                document.getElementById('htb_odp_group').classList.add('d-none');
                document.getElementById('htb_parent_group').classList.remove('d-none');
            }
        });

        document.getElementById('saveHtbBtn').addEventListener('click', function() {
            var id = document.getElementById('htb_id').value;
            var url = id ? `/map/node/htb/${id}` : '/map/node/htb';
            var method = id ? 'PUT' : 'POST';
            var formData = new FormData(document.getElementById('htbForm'));
            var data = Object.fromEntries(formData.entries());

            // Handle uplink logic for submission
            if (data.uplink_type === 'odp') {
                data.parent_htb_id = '';
            } else {
                data.odp_id = '';
            }

            fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success || data.id) {
                    location.reload();
                } else {
                    alert('{{ __('Error saving HTB:') }} ' + (data.message || JSON.stringify(data)));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('{{ __('An error occurred while saving.') }}');
            });
        });

        // Fullscreen
        document.getElementById('btnFullscreen').addEventListener('click', function() {
            var mapElement = document.getElementById('map');
            if (!document.fullscreenElement) {
                mapElement.requestFullscreen().catch(err => {
                    alert(`Error attempting to enable full-screen mode: ${err.message} (${err.name})`);
                });
            } else {
                document.exitFullscreen();
            }
        });

        // --- Customer Popup Helper Functions ---
        window.pingCustomer = function(ip, customerId) {
            if (!ip || ip === '-') {
                alert('IP tidak valid');
                return;
            }

            const resultDiv = document.getElementById(`ping-result-${customerId}`);
            const pingBtn = resultDiv.previousElementSibling.querySelector('button');
            const pingText = document.getElementById(`ping-text-${customerId}`);
            const pingIcon = document.getElementById(`ping-icon-${customerId}`);

            resultDiv.classList.remove('hidden');
            resultDiv.innerHTML = `<span class="text-blue-400">Pinging ${ip}...</span>`;
            pingText.innerText = 'Pinging...';
            pingIcon.classList.add('animate-spin');

            fetch('/map/ping', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ target: ip })
            })
            .then(response => response.json())
            .then(data => {
                pingText.innerText = 'Ping';
                pingIcon.classList.remove('animate-spin');
                
                if (data.success) {
                    resultDiv.innerHTML = `<pre class="text-green-400 mb-0">${data.output}</pre>`;
                } else {
                    resultDiv.innerHTML = `<pre class="text-red-400 mb-0">${data.output || data.message}</pre>`;
                }
            })
            .catch(err => {
                pingText.innerText = 'Ping';
                pingIcon.classList.remove('animate-spin');
                resultDiv.innerHTML = `<span class="text-red-500">Error: ${err.message}</span>`;
            });
        };

        window.togglePassword = function(id, btnEl) {
            const textEl = document.getElementById(`pass-text-${id}`);
            const iconEl = document.getElementById(`pass-icon-${id}`);
            if (!textEl) return;
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }

            const actualPass = textEl.getAttribute('data-password') || '';
            const isVisible = btnEl && btnEl.getAttribute('data-visible') === '1';
            
            if (!isVisible) {
                textEl.innerText = actualPass || '-';
                if (btnEl) {
                    btnEl.setAttribute('data-visible', '1');
                    btnEl.setAttribute('title', 'Sembunyikan Password');
                }
                if (iconEl) {
                    iconEl.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>`;
                }
            } else {
                textEl.innerText = '••••••••';
                if (btnEl) {
                    btnEl.setAttribute('data-visible', '0');
                    btnEl.setAttribute('title', 'Tampilkan Password');
                }
                if (iconEl) {
                    iconEl.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>`;
                }
            }
        };

        window.openWifiModal = function(id) {
            const ssidEl = document.getElementById(`popup-ssid-${id}`);
            const passEl = document.getElementById(`pass-text-${id}`);
            const customer = customers.find(c => c.id == id) || {};
            const ssid = ssidEl ? ssidEl.innerText : (customer.ssid_name || '');
            const password = passEl ? (passEl.getAttribute('data-password') || '') : (customer.ssid_password || '');

            document.getElementById('wifi_customer_id').value = id;
            document.getElementById('wifi_ssid').value = ssid;
            document.getElementById('wifi_password').value = password;
            
            const wifiModal = new bootstrap.Modal(document.getElementById('wifiModal'));
            wifiModal.show();
        };

        document.getElementById('saveWifiBtn').addEventListener('click', function() {
            const id = document.getElementById('wifi_customer_id').value;
            const ssid = document.getElementById('wifi_ssid').value;
            const password = document.getElementById('wifi_password').value;
            const btn = this;
            const spinner = document.getElementById('wifiBtnSpinner');

            if (!ssid || password.length < 8) {
                alert('SSID harus diisi dan password minimal 8 karakter');
                return;
            }

            btn.disabled = true;
            spinner.classList.remove('d-none');

            fetch(`/map/wlan-update/${id}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ ssid, password })
            })
            .then(response => response.json())
            .then(data => {
                btn.disabled = false;
                spinner.classList.add('d-none');
                
                if (data.success) {
                    alert('Pengaturan WiFi berhasil diperbarui');
                    bootstrap.Modal.getInstance(document.getElementById('wifiModal')).hide();
                    // Update data in map without reload if possible
                    const customer = customers.find(c => c.id == id);
                    if (customer) {
                        customer.ssid_name = ssid;
                        customer.ssid_password = password;
                    }
                    // Refresh marker popup if it's open
                    location.reload(); 
                } else {
                    alert('Gagal: ' + data.message);
                }
            })
            .catch(err => {
                btn.disabled = false;
                spinner.classList.add('d-none');
                alert('Terjadi kesalahan: ' + err.message);
            });
        });

        window.rebootCustomer = function(id) {
            if (confirm('Apakah Anda yakin ingin me-reboot ONU ini?')) {
                alert('Reboot perintah dikirim untuk ID: ' + id);
            }
        };

        window.copyToClipboard = function(text) {
            navigator.clipboard.writeText(text).then(() => {
                alert('Informasi disalin ke clipboard');
            }).catch(err => {
                console.error('Gagal menyalin: ', err);
            });
        };

        window.openInMaps = function(lat, lng) {
            if (!lat || !lng) return;
            window.open(`https://www.google.com/maps?q=${lat},${lng}`, '_blank');
        };

        window.openWA = function(phone) {
            if (!phone || phone === '-') {
                alert('Nomor telepon tidak tersedia');
                return;
            }
            var cleanPhone = phone.replace(/\D/g, '');
            if (cleanPhone.startsWith('0')) cleanPhone = '62' + cleanPhone.substring(1);
            window.open(`https://wa.me/${cleanPhone}`, '_blank');
        };

        window.duplicateCustomer = function(id) {
            if (confirm('Duplikat data pelanggan ini?')) {
                // Implement duplicate logic or redirect
                alert('Fitur duplikat untuk ID: ' + id);
            }
        };

        // Optical Link Budget Diagnostic Handler
        window.openOpticalDiagnosticModal = function(id, fresh = false) {
            const modalEl = document.getElementById('opticalBudgetModal');
            if (!modalEl) return;
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            const loadingEl = document.getElementById('opticalModalLoading');
            const contentEl = document.getElementById('opticalModalContent');
            const errorEl = document.getElementById('opticalModalError');
            const titleEl = document.getElementById('opticalModalCustomerTitle');
            const btnRefresh = document.getElementById('btnRefreshOpticalLive');
            const refreshIcon = document.getElementById('refreshOpticalIcon');

            if (loadingEl) loadingEl.classList.remove('hidden');
            if (contentEl) contentEl.classList.add('hidden');
            if (errorEl) errorEl.classList.add('hidden');
            if (refreshIcon && fresh) refreshIcon.classList.add('fa-spin');

            if (btnRefresh) {
                btnRefresh.setAttribute('data-customer-id', id);
            }

            fetch(`/map/optical-budget/${id}?fresh=${fresh ? '1' : '0'}`)
                .then(r => r.json())
                .then(data => {
                    if (loadingEl) loadingEl.classList.add('hidden');
                    if (refreshIcon) refreshIcon.classList.remove('fa-spin');

                    if (!data.success) {
                        if (errorEl) {
                            errorEl.innerText = data.message || 'Gagal memuat kalkulasi link budget optik.';
                            errorEl.classList.remove('hidden');
                        }
                        return;
                    }

                    if (contentEl) contentEl.classList.remove('hidden');
                    if (titleEl) {
                        const name = data.customer ? `${data.customer.name} (${data.customer.code})` : (data.onu ? `ONU ${data.onu.serial_number}` : 'Pelanggan');
                        titleEl.innerText = name;
                    }

                    // Render Diagnosis Badge & Recommendation
                    const diag = data.diagnosis || {};
                    const diagTitleEl = document.getElementById('opticalDiagTitle');
                    const diagRecEl = document.getElementById('opticalDiagRec');
                    const diagBoxEl = document.getElementById('opticalDiagBox');

                    if (diagTitleEl) diagTitleEl.innerText = diag.title || 'Status Normal';
                    if (diagRecEl) diagRecEl.innerText = diag.recommendation || '-';
                    if (diagBoxEl) {
                        diagBoxEl.className = `p-3.5 rounded-xl border space-y-2 ${
                            diag.status === 'ideal' ? 'bg-emerald-950/40 border-emerald-500/40 text-emerald-200' :
                            (diag.status === 'marginal' ? 'bg-amber-950/40 border-amber-500/40 text-amber-200' : 'bg-rose-950/40 border-rose-500/40 text-rose-200')
                        }`;
                    }

                    // Render Key Metrics
                    const m = data.metrics || {};
                    const oltTx = data.olt ? data.olt.tx_power_dbm : 4.5;
                    document.getElementById('m_tx_olt').innerText = `+${Number(oltTx).toFixed(1)} dBm`;
                    document.getElementById('m_total_loss').innerText = `-${Number(m.total_estimated_loss_db || 0).toFixed(1)} dB`;
                    document.getElementById('m_theoretical_rx').innerText = `${Number(m.theoretical_rx_dbm || 0).toFixed(1)} dBm`;
                    document.getElementById('m_actual_rx').innerText = `${Number(m.actual_rx_dbm || 0).toFixed(1)} dBm`;

                    const devEl = document.getElementById('m_deviation');
                    const devVal = Number(m.deviation_db || 0);
                    devEl.innerText = `(${devVal > 0 ? '+' : ''}${devVal.toFixed(1)} dB)`;
                    devEl.className = `text-xs font-bold ${Math.abs(devVal) <= 1.8 ? 'text-emerald-400' : (devVal < -2.5 ? 'text-rose-400' : 'text-amber-400')}`;

                    // Distances
                    document.getElementById('m_gis_dist').innerText = `${m.total_gis_distance_meters || 0} m`;
                    document.getElementById('m_rtt_dist').innerText = m.rtt_distance_meters ? `${m.rtt_distance_meters} m (OLT RTT)` : 'N/A';

                    // Render Step-by-Step Segments
                    const segListEl = document.getElementById('opticalSegmentsList');
                    if (segListEl) {
                        segListEl.innerHTML = '';
                        (data.segments || []).forEach((seg, idx) => {
                            const isLoss = seg.node_type !== 'active_source';
                            const row = document.createElement('div');
                            row.className = 'flex items-center justify-between p-2.5 rounded-lg bg-slate-800/60 border border-slate-700/60 text-xs';
                            row.innerHTML = `
                                <div class="flex items-center gap-2.5">
                                    <span class="w-6 h-6 flex items-center justify-center rounded-full bg-slate-700/70 text-[11px] font-bold text-slate-300 font-mono">${idx + 1}</span>
                                    <div>
                                        <div class="font-bold text-slate-200">${seg.name}</div>
                                        <div class="text-[11px] text-slate-400">${seg.details}</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="font-mono font-bold text-xs ${isLoss ? 'text-rose-300' : 'text-teal-300'}">
                                        ${isLoss ? `-${Number(seg.loss_db).toFixed(2)} dB` : `+${Number(seg.value).toFixed(2)} dBm`}
                                    </div>
                                    <div class="text-[10px] text-slate-500">${seg.device_name || ''}</div>
                                </div>
                            `;
                            segListEl.appendChild(row);
                        });
                    }
                })
                .catch(err => {
                    if (loadingEl) loadingEl.classList.add('hidden');
                    if (refreshIcon) refreshIcon.classList.remove('fa-spin');
                    if (errorEl) {
                        errorEl.innerText = 'Terjadi kendala jaringan saat memuat data diagnostik.';
                        errorEl.classList.remove('hidden');
                    }
                });
        };

        document.getElementById('btnRefreshOpticalLive')?.addEventListener('click', function() {
            const custId = this.getAttribute('data-customer-id');
            if (custId) {
                window.openOpticalDiagnosticModal(custId, true);
            }
        });
    });
</script>
@endpush
</div>










