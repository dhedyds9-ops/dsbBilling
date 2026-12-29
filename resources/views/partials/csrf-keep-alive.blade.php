    <!-- Session Keep-Alive & Auto-Refresh CSRF Token (Prevent 419 Page Expired & BFCache Stale Token) -->
    <script>
        (function() {
            if (window.__dsbCsrfKeepAliveInit) return;
            window.__dsbCsrfKeepAliveInit = true;

            function applyCsrfToken(token) {
                if (!token) return;
                var meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) {
                    meta.setAttribute('content', token);
                }
                var inputs = document.querySelectorAll('input[name="_token"]');
                for (var i = 0; i < inputs.length; i++) {
                    inputs[i].value = token;
                }
                var lwScript = document.querySelector('script[data-csrf]');
                if (lwScript) {
                    lwScript.setAttribute('data-csrf', token);
                }
            }

            function pingSession() {
                fetch('{{ route('session.ping') }}', {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    }
                })
                .then(function(r) {
                    if (!r.ok) return null;
                    return r.json();
                })
                .then(function(data) {
                    if (data && data.csrf) {
                        applyCsrfToken(data.csrf);
                    }
                })
                .catch(function() {
                    // Silent fail if network momentarily disconnected
                });
            }

            window.__dsbPingSession = pingSession;

            // Ping session every 5 minutes while tab is open
            setInterval(pingSession, 5 * 60 * 1000);

            // Refresh CSRF immediately when user switches back to this tab
            document.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'visible') {
                    pingSession();
                }
            });

            // Refresh CSRF when page is restored from mobile BFCache (Back-Forward Cache)
            window.addEventListener('pageshow', function(event) {
                if (event.persisted) {
                    pingSession();
                }
            });

            // Graceful 419 handling for Livewire requests
            document.addEventListener('livewire:init', function() {
                if (window.Livewire && window.Livewire.hook) {
                    window.Livewire.hook('request', function(ctx) {
                        if (ctx && ctx.fail) {
                            ctx.fail(function(payload) {
                                if (payload && payload.status === 419) {
                                    pingSession();
                                }
                            });
                        }
                    });
                }
            });
        })();
    </script>
