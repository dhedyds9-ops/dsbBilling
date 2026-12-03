<div class="space-y-4 pb-10"
     x-data="technicianAttendanceMap({
         branches: @js($branches ?? []),
         homeBranch: @js($homeBranch ?? null)
     })"
     @office-location-set.window="applyServerCoords($event.detail)">

    @once
        @push('head')
            <script>
                window.technicianAttendanceMap = function (config) {
                    return {
                        gpsLoading: true,
                        gpsError: false,
                        gpsAccuracy: null,
                        usingOfficeLocation: false,
                        officeBranchName: '',
                        userLat: null,
                        userLng: null,
                        nearestBranchName: null,
                        nearestDistanceMeters: null,
                        withinOfficeRadius: false,
                        scanning: false,
                        scanStatus: '',
                        liveTime: '',
                        liveDate: '',
                        clockTimer: null,
                        watchId: null,
                        map: null,
                        userMarker: null,
                        accuracyCircle: null,
                        branchesData: config.branches || [],
                        homeBranchData: config.homeBranch || null,

                        init() {
                            this.updateClock();
                            this.clockTimer = setInterval(() => this.updateClock(), 1000);

                            this.$nextTick(() => {
                                this.initMap();
                                this.trackLocation();
                            });
                        },

                        destroy() {
                            if (this.clockTimer) {
                                clearInterval(this.clockTimer);
                                this.clockTimer = null;
                            }
                            if (this.watchId !== null && navigator.geolocation) {
                                try {
                                    navigator.geolocation.clearWatch(this.watchId);
                                } catch (e) {}
                                this.watchId = null;
                            }
                        },

                        updateClock() {
                            const now = new Date();
                            const pad = (n) => String(n).padStart(2, '0');
                            this.liveTime = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
                            try {
                                this.liveDate = new Intl.DateTimeFormat('id-ID', {
                                    weekday: 'long',
                                    day: 'numeric',
                                    month: 'short',
                                    year: 'numeric'
                                }).format(now);
                            } catch (e) {
                                this.liveDate = now.toLocaleDateString('id-ID');
                            }
                        },

                        haversineMeters(lat1, lon1, lat2, lon2) {
                            const R = 6371000;
                            const dLat = (lat2 - lat1) * Math.PI / 180;
                            const dLon = (lon2 - lon1) * Math.PI / 180;
                            const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                                Math.sin(dLon / 2) * Math.sin(dLon / 2);
                            return Math.round(R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))));
                        },

                        updateNearestBranch() {
                            if (this.userLat === null || this.userLng === null || !Array.isArray(this.branchesData) || this.branchesData.length === 0) {
                                this.nearestBranchName = null;
                                this.nearestDistanceMeters = null;
                                this.withinOfficeRadius = false;
                                return;
                            }

                            let bestDist = null;
                            let bestName = null;

                            this.branchesData.forEach((br) => {
                                if (br.latitude && br.longitude) {
                                    const dist = this.haversineMeters(
                                        this.userLat,
                                        this.userLng,
                                        parseFloat(br.latitude),
                                        parseFloat(br.longitude)
                                    );
                                    if (bestDist === null || dist < bestDist) {
                                        bestDist = dist;
                                        bestName = br.name || 'Kantor Cabang';
                                    }
                                }
                            });

                            this.nearestBranchName = bestName;
                            this.nearestDistanceMeters = bestDist;
                            this.withinOfficeRadius = bestDist !== null && bestDist <= 150;
                        },

                        syncWireCoords(lat, lng) {
                            try {
                                if (this.$wire) {
                                    this.$wire.latitude = lat;
                                    this.$wire.longitude = lng;
                                }
                            } catch (e) {}
                        },

                        applyServerCoords(detail) {
                            const payload = Array.isArray(detail) ? (detail[0] || {}) : (detail || {});
                            if (payload.lat === undefined || payload.lng === undefined) return;

                            const lat = parseFloat(payload.lat);
                            const lng = parseFloat(payload.lng);
                            if (Number.isNaN(lat) || Number.isNaN(lng)) return;

                            this.userLat = lat;
                            this.userLng = lng;
                            this.gpsAccuracy = 5;
                            this.gpsLoading = false;
                            this.gpsError = false;
                            this.usingOfficeLocation = true;
                            this.officeBranchName = payload.branchName || (this.homeBranchData ? this.homeBranchData.name : 'Kantor');

                            this.syncWireCoords(lat, lng);
                            this.updateNearestBranch();
                            this.renderUserMarker(lat, lng, true);
                        },

                        initMap() {
                            if (this.map || typeof L === 'undefined') return;

                            const defaultLat = this.homeBranchData && this.homeBranchData.latitude ? parseFloat(this.homeBranchData.latitude) : -6.9175;
                            const defaultLng = this.homeBranchData && this.homeBranchData.longitude ? parseFloat(this.homeBranchData.longitude) : 107.6191;

                            this.map = L.map('attendance-map', {
                                zoomControl: false,
                                attributionControl: false
                            }).setView([defaultLat, defaultLng], 16);

                            L.control.zoom({ position: 'topleft' }).addTo(this.map);

                            const googleHybrid = L.tileLayer('https://{s}.google.com/vt/lyrs=s,h&x={x}&y={y}&z={z}', {
                                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                                maxZoom: 20
                            });

                            const osm = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                maxZoom: 19
                            });

                            const cartoDark = L.tileLayer('https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                                subdomains: ['mt0', 'mt1', 'mt2', 'mt3'],
                                maxZoom: 22,
                                className: 'map-tiles-dark'
                            });

                            googleHybrid.addTo(this.map);

                            L.control.layers({
                                'Satelit (Google)': googleHybrid,
                                'Street (OSM)': osm,
                                'Mode Gelap': cartoDark
                            }, null, { position: 'topright', collapsed: true }).addTo(this.map);

                            if (Array.isArray(this.branchesData)) {
                                this.branchesData.forEach((br) => {
                                    if (br.latitude && br.longitude) {
                                        const lat = parseFloat(br.latitude);
                                        const lng = parseFloat(br.longitude);

                                        L.circle([lat, lng], {
                                            radius: 150,
                                            color: '#10B981',
                                            fillColor: '#10B981',
                                            fillOpacity: 0.14,
                                            weight: 1.5,
                                            dashArray: '4, 4'
                                        }).addTo(this.map);

                                        const officeIcon = L.divIcon({
                                            className: 'office-pin-wrapper',
                                            html: '<div class="w-6 h-6 rounded-full bg-emerald-600 border-2 border-white shadow-md flex items-center justify-center text-white text-[10px] font-black"><span class="material-symbols-outlined notranslate text-xs">domain</span></div>',
                                            iconSize: [24, 24],
                                            iconAnchor: [12, 12]
                                        });

                                        L.marker([lat, lng], { icon: officeIcon })
                                            .bindPopup('<b>' + (br.name || 'Kantor Cabang') + '</b><br><span class="text-xs text-slate-500">Radius Kantor: 150m</span>')
                                            .addTo(this.map);
                                    }
                                });
                            }

                            setTimeout(() => {
                                if (this.map) this.map.invalidateSize();
                            }, 250);
                        },

                        trackLocation() {
                            if (!navigator.geolocation) {
                                this.gpsLoading = false;
                                this.gpsError = true;
                                return;
                            }

                            this.gpsLoading = true;
                            this.gpsError = false;

                            const onSuccess = (pos) => this.handlePosition(pos, true);
                            const onFallbackError = () => {
                                this.gpsLoading = false;
                                if (this.userLat === null) {
                                    this.gpsError = true;
                                }
                            };

                            navigator.geolocation.getCurrentPosition(
                                onSuccess,
                                () => {
                                    navigator.geolocation.getCurrentPosition(
                                        onSuccess,
                                        onFallbackError,
                                        { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
                                    );
                                },
                                { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 }
                            );

                            if (this.watchId === null) {
                                try {
                                    this.watchId = navigator.geolocation.watchPosition(
                                        (pos) => this.handlePosition(pos, false),
                                        null,
                                        { enableHighAccuracy: false, maximumAge: 10000 }
                                    );
                                } catch (e) {}
                            }
                        },

                        handlePosition(pos, shouldRecenter = false) {
                            const lat = pos.coords.latitude;
                            const lng = pos.coords.longitude;
                            this.gpsAccuracy = Math.round(pos.coords.accuracy || 10);
                            this.userLat = lat;
                            this.userLng = lng;
                            this.gpsLoading = false;
                            this.gpsError = false;
                            this.usingOfficeLocation = false;

                            this.syncWireCoords(lat, lng);
                            this.updateNearestBranch();
                            this.renderUserMarker(lat, lng, shouldRecenter);
                        },

                        renderUserMarker(lat, lng, shouldRecenter = false) {
                            if (!this.map || typeof L === 'undefined') return;

                            const gpsPulseIcon = L.divIcon({
                                className: 'custom-gps-icon',
                                html: '<div class="relative w-8 h-8 flex items-center justify-center"><div class="absolute inset-0 rounded-full bg-indigo-500/30 animate-ping"></div><div class="w-4 h-4 rounded-full bg-indigo-600 border-2 border-white shadow-lg z-10"></div></div>',
                                iconSize: [32, 32],
                                iconAnchor: [16, 16]
                            });

                            if (!this.userMarker) {
                                this.userMarker = L.marker([lat, lng], { icon: gpsPulseIcon }).addTo(this.map);
                            } else {
                                this.userMarker.setLatLng([lat, lng]);
                            }

                            if (!this.accuracyCircle) {
                                this.accuracyCircle = L.circle([lat, lng], {
                                    radius: this.gpsAccuracy || 10,
                                    color: '#6366F1',
                                    fillColor: '#6366F1',
                                    fillOpacity: 0.12,
                                    weight: 1
                                }).addTo(this.map);
                            } else {
                                this.accuracyCircle.setLatLng([lat, lng]);
                                this.accuracyCircle.setRadius(this.gpsAccuracy || 10);
                            }

                            if (shouldRecenter) {
                                this.map.setView([lat, lng], 17);
                            }
                        },

                        recenter() {
                            if (this.userLat !== null && this.userLng !== null && this.map) {
                                this.map.setView([this.userLat, this.userLng], 17, { animate: true });
                            } else {
                                this.trackLocation();
                            }
                        },

                        fetchQuickLocation(timeoutMs = 1800) {
                            return new Promise((resolve) => {
                                if (!navigator.geolocation || this.userLat !== null) {
                                    resolve();
                                    return;
                                }
                                let done = false;
                                const timer = setTimeout(() => {
                                    if (!done) {
                                        done = true;
                                        resolve();
                                    }
                                }, timeoutMs);

                                navigator.geolocation.getCurrentPosition(
                                    (pos) => {
                                        if (!done) {
                                            done = true;
                                            clearTimeout(timer);
                                            this.handlePosition(pos, true);
                                            resolve();
                                        }
                                    },
                                    () => {
                                        if (!done) {
                                            done = true;
                                            clearTimeout(timer);
                                            resolve();
                                        }
                                    },
                                    { enableHighAccuracy: false, timeout: timeoutMs, maximumAge: 60000 }
                                );
                            });
                        },

                        async triggerFingerScan(action) {
                            if (this.scanning) return;

                            this.scanning = true;
                            this.scanStatus = action === 'checkIn'
                                ? 'Memindai sidik jari...'
                                : 'Memindai sidik jari pulang...';

                            try {
                                if (navigator.vibrate) {
                                    navigator.vibrate([25, 25, 45]);
                                }
                            } catch (e) {}

                            if (this.userLat === null || this.userLng === null) {
                                await this.fetchQuickLocation(1600);
                            } else {
                                await new Promise((r) => setTimeout(r, 380));
                            }

                            this.scanStatus = action === 'checkIn'
                                ? 'Memverifikasi presensi...'
                                : 'Menyimpan absen pulang...';

                            try {
                                if (this.$wire) {
                                    if (action === 'checkIn') {
                                        await this.$wire.checkIn(this.userLat, this.userLng);
                                    } else {
                                        await this.$wire.checkOut(this.userLat, this.userLng);
                                    }
                                }
                            } finally {
                                this.scanning = false;
                                this.scanStatus = '';
                            }
                        }
                    };
                };
            </script>
        @endpush
    @endonce

    <!-- Top Alert Notifications -->
    @if($errorMessage)
        <div class="bg-rose-50 dark:bg-rose-950/40 p-3.5 rounded-2xl border border-rose-200 dark:border-rose-800/60 flex items-start gap-3 text-rose-800 dark:text-rose-300 text-xs shadow-sm">
            <span class="material-symbols-outlined notranslate text-rose-500 shrink-0 text-xl mt-0.5">error</span>
            <p class="font-bold flex-1 leading-relaxed">{{ $errorMessage }}</p>
        </div>
    @endif
    @if(session('success'))
        <div class="bg-emerald-50 dark:bg-emerald-950/40 p-3.5 rounded-2xl border border-emerald-200 dark:border-emerald-800/60 flex items-center gap-3 text-emerald-800 dark:text-emerald-300 text-xs shadow-sm">
            <span class="material-symbols-outlined notranslate text-emerald-500 shrink-0 text-xl">check_circle</span>
            <p class="font-bold flex-1">{{ session('success') }}</p>
        </div>
    @endif

    <!-- 1. INTERACTIVE GEOLOCATION MAP -->
    <div class="relative w-full h-48 sm:h-64 rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-800 shadow-md bg-slate-200 dark:bg-slate-800">
        <div id="attendance-map" class="w-full h-full z-0" wire:ignore></div>

        <!-- Recenter FAB -->
        <button type="button"
                @click="recenter()"
                class="absolute bottom-3 right-3 z-10 w-10 h-10 rounded-full bg-white dark:bg-slate-800 text-indigo-600 dark:text-indigo-400 shadow-lg border border-slate-200 dark:border-slate-700 flex items-center justify-center hover:bg-slate-50 dark:hover:bg-slate-700 active:scale-95 transition-all cursor-pointer"
                title="Pusatkan ke Lokasi Saya">
            <span class="material-symbols-outlined notranslate text-xl">my_location</span>
        </button>

        <!-- Floating GPS + Radius Status Pill -->
        <div class="absolute top-3 left-14 z-10 flex flex-wrap items-center gap-1.5 max-w-[calc(100%-6rem)]">
            <div class="px-2.5 py-1 rounded-full bg-white/95 dark:bg-slate-900/95 backdrop-blur border border-slate-200 dark:border-slate-700 text-[11px] font-bold flex items-center gap-1.5 shadow-sm">
                <span class="w-2 h-2 rounded-full shrink-0"
                      :class="gpsLoading ? 'bg-blue-500 animate-ping' : (gpsError ? 'bg-rose-500' : 'bg-emerald-500')"></span>
                <span class="text-slate-700 dark:text-slate-200 truncate"
                      x-text="gpsLoading ? 'Mencari GPS...' : (usingOfficeLocation ? ('Lokasi Kantor: ' + officeBranchName) : (gpsError ? 'GPS Tidak Aktif' : ('GPS Akurat (±' + (gpsAccuracy || 9) + 'm)')))">
                    Mencari GPS...
                </span>
            </div>

            <template x-if="!gpsError && nearestDistanceMeters !== null">
                <div class="px-2.5 py-1 rounded-full backdrop-blur border text-[11px] font-bold shadow-sm"
                     :class="withinOfficeRadius
                        ? 'bg-emerald-50/95 dark:bg-emerald-950/90 border-emerald-300 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300'
                        : 'bg-amber-50/95 dark:bg-amber-950/90 border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300'">
                    <span x-text="withinOfficeRadius ? ('Radius Kantor (' + nearestDistanceMeters + 'm)') : ('Jarak Kantor: ' + nearestDistanceMeters + 'm')"></span>
                </div>
            </template>
        </div>
    </div>

    <!-- 2. MODERN BIOMETRIC FINGERPRINT CONSOLE -->
    <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-3xl p-5 sm:p-6 border border-slate-200 dark:border-slate-800 shadow-lg">
        <!-- Ambient Subtle Background Gradient -->
        <div class="pointer-events-none absolute -top-24 left-1/2 -translate-x-1/2 w-72 h-48 rounded-full blur-3xl opacity-20
            @if(!$attendance || !$attendance->checked_in_at)
                bg-indigo-500
            @elseif(!$attendance->checked_out_at)
                bg-amber-500
            @else
                bg-emerald-500
            @endif"></div>

        <!-- Top Digital Clock & Shift Status Bar -->
        <div class="relative flex items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
            <div>
                <div class="flex items-baseline gap-1.5">
                    <span class="text-2xl sm:text-3xl font-black tracking-tight text-slate-900 dark:text-white tabular-nums"
                          x-text="liveTime || '{{ now()->format('H:i:s') }}'">{{ now()->format('H:i:s') }}</span>
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">WIB</span>
                </div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5"
                   x-text="liveDate || '{{ now()->translatedFormat('l, d M Y') }}'">{{ now()->translatedFormat('l, d M Y') }}</p>
            </div>

            <div class="text-right">
                @if(!$attendance || !$attendance->checked_in_at)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/70">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                        Belum Absen
                    </span>
                @elseif(!$attendance->checked_out_at)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/70">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Sudah Absen &bull; Dinas
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-extrabold uppercase tracking-wider bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/70">
                        <span class="material-symbols-outlined notranslate text-sm">verified</span>
                        Sudah Absen &bull; Selesai
                    </span>
                @endif
            </div>
        </div>

        <!-- Center Interactive Biometric Fingerprint Sensor -->
        <div class="relative py-6 flex flex-col items-center text-center">
            @if(!$attendance || !$attendance->checked_in_at)
                <!-- CHECK-IN BIOMETRIC SENSOR -->
                <div class="relative flex items-center justify-center">
                    <!-- Outer Radar Pulse Ring -->
                    <span class="absolute w-36 h-36 sm:w-40 sm:h-40 rounded-full border-2 border-indigo-500/25 dark:border-indigo-400/25 animate-ping"
                          style="animation-duration: 2.6s;"></span>
                    <span class="absolute w-32 h-32 sm:w-36 sm:h-36 rounded-full bg-gradient-to-tr from-indigo-500/20 via-cyan-400/15 to-emerald-400/20 blur-md transition-transform duration-300"
                          :class="scanning ? 'scale-125 opacity-100' : 'scale-100 opacity-75'"></span>

                    <button type="button"
                            @click="triggerFingerScan('checkIn')"
                            wire:loading.attr="disabled"
                            wire:target="checkIn"
                            :disabled="scanning"
                            aria-label="ABSEN MASUK"
                            class="finger-sensor-btn group relative w-28 h-28 sm:w-32 sm:h-32 rounded-full bg-gradient-to-br from-indigo-600 via-indigo-600 to-cyan-500 hover:from-indigo-500 hover:to-cyan-400 active:scale-95 text-white shadow-2xl shadow-indigo-600/35 border-4 border-white dark:border-slate-800 flex flex-col items-center justify-center overflow-hidden transition-all duration-200 cursor-pointer disabled:opacity-80">
                        <!-- Holographic Biometric Scan Beam -->
                        <span class="finger-scan-beam" :class="{ 'is-scanning': scanning }" wire:loading.class="is-scanning" wire:target="checkIn"></span>

                        <!-- Sharp Vector Fingerprint Glyph -->
                        <svg class="w-14 h-14 sm:w-16 sm:h-16 text-white/95 drop-shadow transition-transform duration-200 group-hover:scale-105"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
                        </svg>
                    </button>
                </div>

                <div class="mt-4 space-y-1">
                    <button type="button"
                            @click="triggerFingerScan('checkIn')"
                            wire:loading.attr="disabled"
                            wire:target="checkIn"
                            :disabled="scanning"
                            class="inline-flex items-center gap-2 px-5 py-2 rounded-full bg-indigo-600 hover:bg-indigo-700 active:scale-95 text-white text-xs sm:text-sm font-black uppercase tracking-widest shadow-md shadow-indigo-600/25 transition-all cursor-pointer">
                        <span x-show="!scanning" wire:loading.remove wire:target="checkIn">ABSEN MASUK</span>
                        <span x-show="scanning" x-cloak class="flex items-center gap-1.5" x-text="scanStatus || 'Memverifikasi...'"></span>
                        <span wire:loading wire:target="checkIn" class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            Memproses...
                        </span>
                    </button>
                    <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                        Ketuk sensor sidik jari untuk melakukan Check-In presensi
                    </p>
                </div>

            @elseif(!$attendance->checked_out_at)
                <!-- CHECK-OUT BIOMETRIC SENSOR -->
                <div class="mb-4 flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-[11px] font-extrabold tracking-wide">
                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        SUDAH ABSEN MASUK &bull; {{ \Carbon\Carbon::parse($attendance->checked_in_at)->format('H:i') }} WIB
                    </span>
                </div>

                <div class="relative flex items-center justify-center">
                    <span class="absolute w-36 h-36 sm:w-40 sm:h-40 rounded-full border-2 border-amber-500/25 dark:border-amber-400/25 animate-ping"
                          style="animation-duration: 2.6s;"></span>
                    <span class="absolute w-32 h-32 sm:w-36 sm:h-36 rounded-full bg-gradient-to-tr from-amber-500/20 via-orange-500/15 to-rose-500/20 blur-md transition-transform duration-300"
                          :class="scanning ? 'scale-125 opacity-100' : 'scale-100 opacity-75'"></span>

                    <button type="button"
                            @click="triggerFingerScan('checkOut')"
                            wire:loading.attr="disabled"
                            wire:target="checkOut"
                            :disabled="scanning"
                            aria-label="ABSEN PULANG"
                            class="finger-sensor-btn group relative w-28 h-28 sm:w-32 sm:h-32 rounded-full bg-gradient-to-br from-amber-500 via-orange-600 to-rose-600 hover:from-amber-400 hover:to-rose-500 active:scale-95 text-white shadow-2xl shadow-orange-600/35 border-4 border-white dark:border-slate-800 flex flex-col items-center justify-center overflow-hidden transition-all duration-200 cursor-pointer disabled:opacity-80">
                        <span class="finger-scan-beam" :class="{ 'is-scanning': scanning }" wire:loading.class="is-scanning" wire:target="checkOut"></span>

                        <svg class="w-14 h-14 sm:w-16 sm:h-16 text-white/95 drop-shadow transition-transform duration-200 group-hover:scale-105"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
                        </svg>
                    </button>
                </div>

                <div class="mt-4 space-y-1.5">
                    <button type="button"
                            @click="triggerFingerScan('checkOut')"
                            wire:loading.attr="disabled"
                            wire:target="checkOut"
                            :disabled="scanning"
                            class="inline-flex items-center gap-2 px-5 py-2 rounded-full bg-gradient-to-r from-orange-600 to-rose-600 hover:from-orange-500 hover:to-rose-500 active:scale-95 text-white text-xs sm:text-sm font-black uppercase tracking-widest shadow-md shadow-orange-600/25 transition-all cursor-pointer">
                        <span x-show="!scanning" wire:loading.remove wire:target="checkOut">ABSEN PULANG</span>
                        <span x-show="scanning" x-cloak class="flex items-center gap-1.5" x-text="scanStatus || 'Memproses Pulang...'"></span>
                        <span wire:loading wire:target="checkOut" class="flex items-center gap-1.5">
                            <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            Memproses Pulang...
                        </span>
                    </button>

                    @if($cooldownRemaining > 0)
                        <p class="text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                            Pengaman anti salah pencet: Check-Out tersedia dalam {{ $cooldownRemaining }} menit lagi.
                        </p>
                    @else
                        <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                            Ketuk sensor sidik jari saat selesai bertugas untuk Check-Out
                        </p>
                    @endif
                </div>

            @else
                <!-- COMPLETED CHECK-IN & CHECK-OUT -->
                <div class="relative flex items-center justify-center">
                    <div class="w-28 h-28 sm:w-32 sm:h-32 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-white shadow-xl shadow-emerald-600/25 border-4 border-emerald-100 dark:border-emerald-900 flex flex-col items-center justify-center">
                        <svg class="w-12 h-12 sm:w-14 sm:h-14 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
                        </svg>
                        <span class="mt-1 inline-flex items-center gap-1 text-[10px] font-black uppercase tracking-wider bg-white/20 px-2 py-0.5 rounded-full">
                            Terverifikasi
                        </span>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-xs font-extrabold">
                        <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        SUDAH ABSEN MASUK ({{ \Carbon\Carbon::parse($attendance->checked_in_at)->format('H:i') }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-indigo-50 dark:bg-indigo-950/50 border border-indigo-200 dark:border-indigo-800 text-indigo-700 dark:text-indigo-300 text-xs font-extrabold">
                        <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                        SUDAH ABSEN PULANG ({{ \Carbon\Carbon::parse($attendance->checked_out_at)->format('H:i') }})
                    </span>
                </div>
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400 font-medium">
                    Presensi masuk dan pulang hari ini sudah tercatat lengkap.
                </p>
            @endif
        </div>

        <!-- Inline Error Feedback Inside Sensor Card (Always visible near tap target) -->
        @if($errorMessage)
            <div class="mt-2 p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-semibold flex items-start gap-2">
                <span class="material-symbols-outlined notranslate text-rose-500 text-base shrink-0 mt-0.5">warning</span>
                <span class="leading-relaxed">{{ $errorMessage }}</span>
            </div>
        @endif

        <!-- Optional Confirmation Modal State (when triggered programmatically via promptCheckOut) -->
        @if($confirmingCheckOut)
            <div class="mt-3 p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                <span class="font-bold text-amber-900 dark:text-amber-200">Konfirmasi selesaikan dinas &amp; Check-Out sekarang?</span>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" wire:click="cancelCheckOut"
                            class="px-3 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                        Batal
                    </button>
                    <button type="button" @click="triggerFingerScan('checkOut')"
                            class="px-3 py-1.5 rounded-xl bg-orange-600 text-white font-bold cursor-pointer">
                        Ya, Check-Out
                    </button>
                </div>
            </div>
        @endif

        <!-- GPS Fallback / Quick Action Strip -->
        <div x-show="gpsError" x-cloak class="mt-3 p-3 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs text-amber-800 dark:text-amber-300">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined notranslate text-amber-500 text-lg shrink-0">location_disabled</span>
                <span class="font-medium">GPS browser belum aktif. Izinkan akses lokasi atau pakai titik kantor:</span>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button" @click="trackLocation()"
                        class="px-3 py-1.5 bg-amber-600 text-white font-bold rounded-lg hover:bg-amber-700 transition cursor-pointer">
                    Coba Lagi
                </button>
                <button type="button" wire:click="useOfficeLocation"
                        class="px-3 py-1.5 bg-indigo-600 text-white font-bold rounded-lg hover:bg-indigo-700 transition cursor-pointer">
                    Pakai Lokasi Kantor
                </button>
            </div>
        </div>

        <!-- Outside Radius Subtle Live Hint -->
        <div x-show="!gpsError && nearestDistanceMeters !== null && !withinOfficeRadius && !$wire?.isFieldAssignment"
             x-cloak
             class="mt-3 p-3 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl flex items-start gap-2 text-[11px] text-slate-600 dark:text-slate-300">
            <span class="material-symbols-outlined notranslate text-amber-500 text-base shrink-0 mt-0.5">near_me</span>
            <span>
                Terdeteksi <strong x-text="nearestDistanceMeters + 'm'"></strong> dari <strong x-text="nearestBranchName"></strong> (batas 150m).
                Jika sedang bertugas di lapangan, aktifkan <strong>Tugas Luar / Lapangan</strong> di bawah sebelum mengetuk sidik jari.
            </span>
        </div>
    </div>

    <!-- 3. TUGAS LUAR / LAPANGAN CARD -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200 dark:border-slate-800 shadow-sm space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <label for="isFieldAssignment" class="text-sm font-bold text-slate-900 dark:text-white cursor-pointer">
                    Tugas Luar / Lapangan
                </label>
                <p class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">
                    Aktifkan jika ditugaskan langsung ke rumah pelanggan / ODP (wajib isi catatan)
                </p>
            </div>
            <label class="relative inline-flex items-center cursor-pointer shrink-0">
                <input type="checkbox" id="isFieldAssignment" wire:model.live="isFieldAssignment" class="sr-only peer">
                <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-slate-600 peer-checked:bg-indigo-600"></div>
            </label>
        </div>

        <div>
            <input type="text"
                   wire:model="notes"
                   placeholder="{{ $isFieldAssignment ? 'Wajib: Catatan Keperluan / No. SPK Lapangan...' : 'Catatan Keperluan / No. SPK Lapangan (opsional)' }}"
                   class="w-full px-3.5 py-2.5 rounded-xl border {{ $isFieldAssignment ? 'border-indigo-300 dark:border-indigo-700 ring-1 ring-indigo-500/20' : 'border-slate-200 dark:border-slate-700' }} bg-slate-50 dark:bg-slate-800/60 text-slate-900 dark:text-white placeholder:text-slate-400 text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none transition">
        </div>
    </div>

    <!-- 4. RIWAYAT HARI INI CARD -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200 dark:border-slate-800 shadow-sm space-y-3">
        <div class="flex items-center justify-between">
            <h4 class="text-xs font-black text-slate-900 dark:text-white uppercase tracking-wider">
                Riwayat Hari Ini
            </h4>
            <span class="text-[11px] text-slate-400 dark:text-slate-500 font-medium"
                  x-text="'Lokasi: ' + (gpsLoading ? 'Mencari GPS...' : (usingOfficeLocation ? officeBranchName : (gpsError ? 'GPS Non-Aktif' : ('±' + (gpsAccuracy || 9) + ' m'))))">
                Lokasi: Mendeteksi GPS...
            </span>
        </div>

        <!-- Masuk -->
        <div class="flex items-start gap-3 pt-1">
            @if($attendance && $attendance->checked_in_at)
                <div class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-900 dark:text-white">Masuk</span>
                        <span class="text-xs font-bold text-slate-900 dark:text-white">{{ \Carbon\Carbon::parse($attendance->checked_in_at)->format('H:i') }} WIB</span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate leading-tight">
                        {{ $attendance->notes ?: 'Presensi Teknisi Lapangan dsBilling' }}
                        @if($homeBranch)
                            &bull; Lokasi: {{ $homeBranch->name ?? 'Kantor Cabang' }}
                        @endif
                    </p>
                </div>
            @else
                <div class="w-5 h-5 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-400 flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-400">Masuk</span>
                        <span class="text-xs text-slate-400">Belum absen</span>
                    </div>
                </div>
            @endif
        </div>

        <!-- Pulang -->
        <div class="flex items-start gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
            @if($attendance && $attendance->checked_out_at)
                <div class="w-5 h-5 rounded-full bg-indigo-500 text-white flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-900 dark:text-white">Pulang</span>
                        <span class="text-xs font-bold text-slate-900 dark:text-white">{{ \Carbon\Carbon::parse($attendance->checked_out_at)->format('H:i') }} WIB</span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate leading-tight">
                        Check-Out Selesai Dinas
                    </p>
                </div>
            @else
                <div class="w-5 h-5 rounded-full bg-slate-200 dark:bg-slate-700 text-slate-400 flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-400">Pulang</span>
                        <span class="text-xs text-slate-400">Belum absen</span>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <style>
        .map-tiles-dark {
            filter: invert(100%) hue-rotate(180deg) brightness(85%) contrast(90%) !important;
        }
        .finger-scan-beam {
            position: absolute;
            left: 10%;
            right: 10%;
            height: 3px;
            border-radius: 9999px;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.95), transparent);
            box-shadow: 0 0 12px rgba(255, 255, 255, 0.9);
            opacity: 0;
            pointer-events: none;
        }
        .finger-scan-beam.is-scanning {
            opacity: 1;
            animation: fingerBeamSweep 0.75s ease-in-out infinite;
        }
        @keyframes fingerBeamSweep {
            0% { top: 18%; }
            50% { top: 78%; }
            100% { top: 18%; }
        }
    </style>
</div>
