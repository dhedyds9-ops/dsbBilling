/* =============================================================================
 * dsBilling Enterprise — PWA Bootstrap
 * -----------------------------------------------------------------------------
 * - Registrasi Service Worker (scope "/")
 * - Prompt instalasi (beforeinstallprompt / appinstalled)
 * - Instruksi instalasi manual untuk iOS (Share -> Add to Home Screen)
 * - Notifikasi pembaruan versi (tidak memaksa reload saat form/transaksi aktif)
 *
 * Tidak mengubah CSRF, session auth, tenant isolation, Livewire, atau Alpine.
 * ========================================================================== */

(function () {
    'use strict';

    var SW_URL = '/service-worker.js';
    var SW_SCOPE = '/';
    var INSTALL_FLAG = 'dsb_pwa_installed';

    var deferredPrompt = null;
    var swRegistration = null;
    var pendingUpdate = null;
    var updateNotified = false;
    var isReloading = false;

    var state = {
        supported: 'serviceWorker' in navigator,
        installable: false,
        installed: false,
        iosManual: false,
        updateAvailable: false,
    };

    // -----------------------------------------------------------------------
    // Environment helpers
    // -----------------------------------------------------------------------

    function isStandaloneDisplay() {
        try {
            return (
                window.matchMedia('(display-mode: standalone)').matches ||
                window.matchMedia('(display-mode: fullscreen)').matches ||
                window.matchMedia('(display-mode: minimal-ui)').matches ||
                window.navigator.standalone === true
            );
        } catch (e) {
            return false;
        }
    }

    function isIOS() {
        var ua = window.navigator.userAgent || '';
        var classicIOS = /iPad|iPhone|iPod/.test(ua) && !window.MSStream;
        // iPadOS 13+ melaporkan diri sebagai macOS.
        var iPadOS = window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1;
        return classicIOS || iPadOS;
    }

    function isSecureContextForSW() {
        return (
            window.isSecureContext === true ||
            window.location.protocol === 'https:' ||
            window.location.hostname === 'localhost' ||
            window.location.hostname === '127.0.0.1'
        );
    }

    function readInstallFlag() {
        try {
            return window.localStorage.getItem(INSTALL_FLAG) === '1';
        } catch (e) {
            return false;
        }
    }

    function writeInstallFlag() {
        try {
            window.localStorage.setItem(INSTALL_FLAG, '1');
        } catch (e) {
            /* ignore */
        }
    }

    /**
     * Deteksi WebAPK yang benar-benar terinstall (bukan shortcut bookmark).
     * Memerlukan "related_applications" pada manifest.json.
     */
    function detectInstalledApp() {
        if (typeof navigator.getInstalledRelatedApps !== 'function') {
            return Promise.resolve(false);
        }

        return navigator
            .getInstalledRelatedApps()
            .then(function (apps) {
                var installed = (apps || []).some(function (app) {
                    return app.platform === 'webapp';
                });

                if (installed) {
                    state.installed = true;
                    state.installable = false;
                    writeInstallFlag();
                    emit('dsb:pwa-installed', {});
                }

                return installed;
            })
            .catch(function () {
                return false;
            });
    }

    /** Event bus sederhana -> didengar komponen Alpine di Blade. */
    function emit(name, detail) {
        try {
            document.dispatchEvent(new CustomEvent(name, { detail: detail || {} }));
        } catch (e) {
            /* ignore */
        }
    }

    /**
     * Deteksi apakah pengguna sedang mengisi formulir / menjalankan transaksi.
     * Dipakai agar notifikasi update TIDAK mengganggu.
     */
    function userIsBusy() {
        var el = document.activeElement;
        if (el) {
            var tag = (el.tagName || '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
            if (el.isContentEditable) return true;
        }
        // Livewire 3/4 menandai elemen saat request berjalan.
        if (document.querySelector('[wire\\:loading], [wire\\:submitting], form[wire\\:submit]')) {
            return true;
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Service Worker
    // -----------------------------------------------------------------------

    function registerServiceWorker() {
        if (!state.supported) return;

        if (!isSecureContextForSW()) {
            console.info('[PWA] Service Worker dilewati: memerlukan HTTPS atau localhost.');
            return;
        }

        navigator.serviceWorker
            .register(SW_URL, { scope: SW_SCOPE })
            .then(function (registration) {
                swRegistration = registration;

                if (registration.waiting && navigator.serviceWorker.controller) {
                    markUpdateAvailable(registration);
                }

                registration.addEventListener('updatefound', function () {
                    var installing = registration.installing;
                    if (!installing) return;
                    installing.addEventListener('statechange', function () {
                        if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                            markUpdateAvailable(registration);
                        }
                    });
                });

                emit('dsb:pwa-ready', { scope: registration.scope });
            })
            .catch(function (error) {
                console.warn('[PWA] Registrasi Service Worker gagal:', error);
            });

        navigator.serviceWorker.addEventListener('controllerchange', function () {
            if (isReloading) return;
            isReloading = true;
            window.location.reload();
        });
    }

    function markUpdateAvailable(registration) {
        pendingUpdate = registration;
        state.updateAvailable = true;
        scheduleUpdateNotice();
    }

    /** Tampilkan notifikasi update hanya ketika pengguna tidak sedang sibuk. */
    function scheduleUpdateNotice() {
        if (!state.updateAvailable || updateNotified) return;

        if (userIsBusy()) {
            window.setTimeout(scheduleUpdateNotice, 4000);
            return;
        }

        updateNotified = true;
        emit('dsb:pwa-update-available', {});
    }

    function applyUpdate() {
        var registration = pendingUpdate || swRegistration;
        updateNotified = false;

        if (registration && registration.waiting) {
            registration.waiting.postMessage({ type: 'SKIP_WAITING' });
            // Reload cadangan bila controllerchange tidak terpicu.
            window.setTimeout(function () {
                if (!isReloading) {
                    isReloading = true;
                    window.location.reload();
                }
            }, 4000);
            return true;
        }

        isReloading = true;
        window.location.reload();
        return true;
    }

    function dismissUpdate() {
        updateNotified = true;
        state.updateAvailable = false;
        emit('dsb:pwa-update-dismissed', {});
    }

    // -----------------------------------------------------------------------
    // Install prompt
    // -----------------------------------------------------------------------

    function promptInstall() {
        if (!deferredPrompt) {
            emit('dsb:pwa-install-dismissed', { outcome: 'unavailable' });
            return Promise.resolve(false);
        }

        var prompt = deferredPrompt;
        deferredPrompt = null;
        state.installable = false;

        var result;
        try {
            result = prompt.prompt();
        } catch (e) {
            result = null;
        }

        var after = result && typeof result.then === 'function' ? result : Promise.resolve();

        return after
            .then(function () {
                return prompt.userChoice || null;
            })
            .then(function (choice) {
                if (choice && choice.outcome === 'accepted') {
                    state.installed = true;
                    writeInstallFlag();
                    emit('dsb:pwa-installed', {});
                    return true;
                }

                // Chrome juga mengembalikan "dismissed" ketika pembuatan WebAPK
                // gagal (ikon tidak dapat diunduh, start_url bermasalah, atau
                // perangkat tidak mendukung WebAPK). Beri tahu UI agar dapat
                // menampilkan panduan instalasi manual.
                emit('dsb:pwa-install-dismissed', { outcome: choice ? choice.outcome : 'unknown' });
                return false;
            })
            .catch(function () {
                emit('dsb:pwa-install-dismissed', { outcome: 'error' });
                return false;
            });
    }

    function bindInstallEvents() {
        window.addEventListener('beforeinstallprompt', function (event) {
            // Cegah banner mini-infobar default; gunakan tombol dsBilling sendiri.
            event.preventDefault();
            deferredPrompt = event;
            state.installable = true;
            emit('dsb:pwa-installable', {});
        });

        window.addEventListener('appinstalled', function () {
            deferredPrompt = null;
            state.installable = false;
            state.iosManual = false;
            state.installed = true;
            writeInstallFlag();
            emit('dsb:pwa-installed', {});
        });
    }

    // -----------------------------------------------------------------------
    // Init
    // -----------------------------------------------------------------------

    function init() {
        state.installed = isStandaloneDisplay() || readInstallFlag();

        if (isIOS() && !isStandaloneDisplay()) {
            state.iosManual = true;
            emit('dsb:pwa-ios-hint', {});
        }

        if (state.installed) {
            emit('dsb:pwa-installed', {});
        }

        bindInstallEvents();
        registerServiceWorker();
        detectInstalledApp();
    }

    // -----------------------------------------------------------------------
    // Public API + Alpine components
    // -----------------------------------------------------------------------

    window.dsPwa = {
        state: state,
        isStandalone: isStandaloneDisplay,
        isIOS: isIOS,
        promptInstall: promptInstall,
        applyUpdate: applyUpdate,
        dismissUpdate: dismissUpdate,
    };

    /** Komponen Alpine: tombol Install App (konsisten dengan desain dsBilling). */
    window.dsbPwaInstall = function () {
        return {
            visible: false,
            installed: state.installed,
            iosManual: state.iosManual,
            showIosPanel: false,
            showManualPanel: false,
            working: false,

            init: function () {
                var self = this;
                document.addEventListener('dsb:pwa-installable', function () {
                    self.installed = false;
                    self.visible = true;
                });
                document.addEventListener('dsb:pwa-ios-hint', function () {
                    self.iosManual = true;
                    if (!self.installed) self.visible = true;
                });
                document.addEventListener('dsb:pwa-installed', function () {
                    self.installed = true;
                    self.visible = false;
                    self.showIosPanel = false;
                    self.showManualPanel = false;
                });
                document.addEventListener('dsb:pwa-install-dismissed', function () {
                    // Instalasi otomatis gagal/dibatalkan (Chrome kerap memakai
                    // "dismissed" saat WebAPK gagal dibuat) -> tampilkan panduan
                    // manual agar pengguna tidak bingung.
                    self.working = false;
                    self.visible = true;
                    self.showIosPanel = false;
                    self.showManualPanel = !self.iosManual;
                });

                // Sinkronkan bila event sudah terjadi sebelum Alpine siap.
                if (state.installed) {
                    self.installed = true;
                    self.visible = false;
                } else if (state.installable || state.iosManual) {
                    self.visible = true;
                }
            },

            onClick: function () {
                var self = this;
                this.showManualPanel = false;

                if (this.iosManual && !deferredPrompt) {
                    this.showIosPanel = !this.showIosPanel;
                    return;
                }

                this.working = true;
                window.dsPwa
                    .promptInstall()
                    .then(function () {
                        self.working = false;
                    })
                    .catch(function () {
                        self.working = false;
                    });
            },

            closeManual: function () {
                this.showManualPanel = false;
            },
        };
    };

    /** Komponen Alpine: notifikasi versi baru. */
    window.dsbPwaUpdate = function () {
        return {
            visible: false,
            applying: false,

            init: function () {
                var self = this;
                document.addEventListener('dsb:pwa-update-available', function () {
                    self.visible = true;
                });
                document.addEventListener('dsb:pwa-update-dismissed', function () {
                    self.visible = false;
                });
            },

            apply: function () {
                this.applying = true;
                window.dsPwa.applyUpdate();
            },

            dismiss: function () {
                this.visible = false;
                window.dsPwa.dismissUpdate();
            },
        };
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
