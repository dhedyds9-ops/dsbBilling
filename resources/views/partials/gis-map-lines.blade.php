{{--
    SSOT: Modul bersama logika GARIS PETA JARINGAN (waypoint + edit + simpan).
    Dipakai identik oleh portal NOC (gis/components/map), Reseller
    (reseller-portal/network/map/index), dan Teknisi (isp/technician/odp/nearest).

    API publik (window.GisMapLines):
      configure({ map, editLayer?, routes:{index,save}, redraw, colorMap? })
      load()                              -> ambil waypoint dari server lalu redraw
      key(fromType, fromId, toType, toId) -> string kunci koneksi
      parseKey(key) / normalizeType(t)
      buildPath(uplink, node, key)        -> [[lat,lng], ...] menyisipkan waypoint
      getWaypoints(key) / save(key)
      addWaypoint(key, latlng) / clearEdit() / restoreEdit()
      setEditMode(bool) / toggleEditMode() / isEditMode()
      styleFor(kind, overrides?) / resolveColor(name, fallback)
      draw({ layer, uplink, node, key|from/to, style, tooltip? }) -> polyline
      redraw(skipEdit?)
--}}
<script>
window.GisMapLines = (function () {
    'use strict';

    var state = {
        map: null,
        editLayer: null,
        redraw: null,
        routes: { index: '', save: '' },
        editMode: false,
        waypoints: {},
        enabled: false,
        colorMap: {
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
        }
    };

    // Palet gaya garis SSOT — dipakai seragam di tiga portal.
    var PALETTE = {
        olt_odc:          { color: '#6f42c1', weight: 5, opacity: 0.9 },
        odc_odc:          { color: '#00e5ff', weight: 5, opacity: 0.9 },
        closure:          { color: '#0d9488', weight: 4, opacity: 0.85, dashArray: [4, 8] },
        closure_parent:   { color: '#14b8a6', weight: 4, opacity: 0.85, dashArray: [4, 8] },
        closure_olt:      { color: '#0284c7', weight: 4, opacity: 0.85, dashArray: [4, 8] },
        odc_odp:          { color: '#fd7e14', weight: 4, opacity: 0.8 },
        closure_odp:      { color: '#10b981', weight: 4, opacity: 0.8 },
        htb:              { color: '#6610f2', weight: 3, opacity: 0.8, dashArray: '5, 5', ant: false },
        customer_online:  { color: '#00f2ff', weight: 4, opacity: 1.0, dashArray: [2, 12], pulseColor: '#00d8ff', delay: 320 },
        customer_offline: { color: '#dc3545', weight: 3, opacity: 0.6, dashArray: '5, 10', ant: false }
    };

    function copy(obj) {
        var out = {};
        for (var k in obj) { if (Object.prototype.hasOwnProperty.call(obj, k)) out[k] = obj[k]; }
        return out;
    }

    function styleFor(kind, overrides) {
        var base = copy(PALETTE[kind] || PALETTE.odc_odp);
        if (overrides) { for (var k in overrides) { base[k] = overrides[k]; } }
        return base;
    }

    function resolveColor(name, fallback) {
        if (!name) return fallback;
        var raw = String(name).trim();
        if (state.colorMap[raw.toLowerCase()]) return state.colorMap[raw.toLowerCase()];
        if (raw.charAt(0) === '#') return raw;
        return fallback;
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function normalizeType(type) { return type === 'customer' ? 'cust' : type; }

    function key(fromType, fromId, toType, toId) {
        return fromType + '_' + fromId + '__' + toType + '_' + toId;
    }

    function parseKey(k) {
        var parts = String(k).split('__');
        var from = (parts[0] || '').split('_');
        var to = (parts[1] || '').split('_');
        return { fromType: from[0], fromId: from[1], toType: to[0], toId: to[1] };
    }

    function configure(opts) {
        opts = opts || {};
        if (opts.map) state.map = opts.map;
        if (opts.editLayer) {
            state.editLayer = opts.editLayer;
        } else if (state.map && window.L) {
            state.editLayer = window.L.featureGroup().addTo(state.map);
        }
        if (opts.routes) {
            if (opts.routes.index) state.routes.index = opts.routes.index;
            if (opts.routes.save) state.routes.save = opts.routes.save;
        }
        if (typeof opts.redraw === 'function') state.redraw = opts.redraw;
        if (opts.colorMap) {
            for (var k in opts.colorMap) { state.colorMap[k.toLowerCase()] = opts.colorMap[k]; }
        }
        state.enabled = !!state.map;
        return state;
    }

    function redraw(skipEdit) {
        if (typeof state.redraw === 'function') state.redraw(skipEdit);
    }

    function load() {
        if (!state.routes.index) { redraw(); return Promise.resolve(); }
        return fetch(state.routes.index, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (list) {
                for (var k in state.waypoints) { delete state.waypoints[k]; }
                (list || []).forEach(function (conn) {
                    var toType = normalizeType(conn.to_type);
                    var connKey = key(conn.from_type, conn.from_id, toType, conn.to_id);
                    if (Array.isArray(conn.waypoints)) {
                        state.waypoints[connKey] = conn.waypoints.map(function (p) {
                            return { lat: p.lat, lng: p.lng };
                        });
                    }
                });
                redraw();
            })
            .catch(function (err) { console.error('[GisMapLines] gagal memuat garis', err); });
    }

    function getWaypoints(k) { return state.waypoints[k] || []; }

    function buildPath(uplink, node, k) {
        var points = [];
        if (uplink && uplink[0] != null && uplink[1] != null) {
            points.push([Number(uplink[0]), Number(uplink[1])]);
        }
        getWaypoints(k).forEach(function (p) { points.push([p.lat, p.lng]); });
        if (node && node[0] != null && node[1] != null) {
            points.push([Number(node[0]), Number(node[1])]);
        }
        return points;
    }

    function save(k) {
        if (!state.routes.save) return;
        var meta = parseKey(k);
        var toType = meta.toType === 'cust' ? 'customer' : meta.toType;
        var points = getWaypoints(k).map(function (p) { return { lat: p.lat, lng: p.lng }; });

        fetch(state.routes.save, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken()
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                from_type: meta.fromType,
                from_id: meta.fromId,
                to_type: toType,
                to_id: meta.toId,
                waypoints: points
            })
        })
        .then(function (res) { return res.json(); })
        .then(function (data) { if (!data || !data.success) console.error('[GisMapLines] simpan gagal', data); })
        .catch(function (err) { console.error('[GisMapLines] simpan error', err); });
    }

    function handleIcon() {
        return window.L.divIcon({
            html: "<span style='color:#00f2ff; font-size:16px; text-shadow:0 0 3px black;'>●</span>",
            className: 'bg-transparent border-0',
            iconSize: [16, 16],
            iconAnchor: [8, 8]
        });
    }

    function bindHandle(k, point) {
        if (!state.editLayer || !window.L) return;
        var marker = window.L.marker([point.lat, point.lng], { draggable: true, icon: handleIcon() }).addTo(state.editLayer);
        point._m = marker;

        marker.on('drag', function (e) {
            point.lat = e.latlng.lat;
            point.lng = e.latlng.lng;
            redraw(true);
        });
        marker.on('dragend', function (e) {
            var ll = e.target.getLatLng();
            point.lat = ll.lat;
            point.lng = ll.lng;
            redraw();
            save(k);
        });
        marker.on('click', function (e) { window.L.DomEvent.stopPropagation(e); });
        marker.on('dblclick', function (e) {
            window.L.DomEvent.stopPropagation(e);
            state.waypoints[k] = (state.waypoints[k] || []).filter(function (w) { return w !== point; });
            state.editLayer.removeLayer(marker);
            redraw();
            save(k);
        });
    }

    function addWaypoint(k, latlng) {
        if (!state.waypoints[k]) state.waypoints[k] = [];
        var point = { lat: latlng.lat, lng: latlng.lng };
        state.waypoints[k].push(point);
        bindHandle(k, point);
        save(k);
    }

    function clearEdit() { if (state.editLayer) state.editLayer.clearLayers(); }

    function restoreEdit() {
        if (!state.editMode || !state.editLayer) return;
        Object.keys(state.waypoints).forEach(function (k) {
            (state.waypoints[k] || []).forEach(function (p) { bindHandle(k, p); });
        });
    }

    function setEditMode(on) {
        state.editMode = !!on;
        clearEdit();
        if (state.editMode) restoreEdit();
        redraw();
        return state.editMode;
    }

    function toggleEditMode() { return setEditMode(!state.editMode); }
    function isEditMode() { return state.editMode; }

    function createPolyline(points, style) {
        var L = window.L;
        style = style || {};
        var weight = style.weight != null ? style.weight : 4;
        var opacity = style.opacity != null ? style.opacity : 0.85;

        if (style.ant !== false && L.polyline && L.polyline.antPath) {
            return L.polyline.antPath(points, {
                color: style.color,
                weight: weight,
                opacity: opacity,
                dashArray: style.dashArray,
                pulseColor: style.pulseColor || '#ffffff',
                delay: style.delay || 400
            });
        }
        return L.polyline(points, {
            color: style.color,
            weight: weight,
            opacity: opacity,
            dashArray: style.dashArray,
            className: style.className
        });
    }

    function haversineMeters(lat1, lng1, lat2, lng2) {
        var toRad = function (v) { return v * Math.PI / 180; };
        var radius = 6371000;
        var dLat = toRad(lat2 - lat1);
        var dLng = toRad(lng2 - lng1);
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return radius * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    }

    function polylineDistance(points) {
        if (!Array.isArray(points) || points.length < 2) return null;
        var total = 0;
        for (var i = 1; i < points.length; i++) {
            total += haversineMeters(Number(points[i - 1][0]), Number(points[i - 1][1]), Number(points[i][0]), Number(points[i][1]));
        }
        return total;
    }

    function formatDistance(meters) {
        if (meters === null || !isFinite(meters)) return '';
        if (meters < 1000) return Math.round(meters) + ' m';
        return (meters / 1000).toFixed(2) + ' km';
    }

    function draw(opts) {
        var L = window.L;
        if (!L || !opts || !opts.layer || !opts.uplink || !opts.node) return null;

        var connKey = opts.key || key(opts.fromType, opts.fromId, opts.toType, opts.toId);
        var points = buildPath(opts.uplink, opts.node, connKey);
        var poly = createPolyline(points, opts.style || {}).addTo(opts.layer);

        if (opts.tooltip !== false) {
            var meters = polylineDistance(points);
            if (meters && meters > 0) {
                poly.bindTooltip(formatDistance(meters), {
                    permanent: true,
                    direction: 'center',
                    className: 'distance-tooltip text-[10px] font-bold bg-white/70 px-1 py-0 border-none shadow-none rounded text-gray-800'
                });
            }
        }

        if (state.editMode) {
            poly.on('click', function (e) {
                addWaypoint(connKey, e.latlng);
                redraw();
            });
        }

        return poly;
    }

    return {
        state: state,
        PALETTE: PALETTE,
        configure: configure,
        load: load,
        key: key,
        parseKey: parseKey,
        normalizeType: normalizeType,
        styleFor: styleFor,
        resolveColor: resolveColor,
        buildPath: buildPath,
        getWaypoints: getWaypoints,
        save: save,
        addWaypoint: addWaypoint,
        clearEdit: clearEdit,
        restoreEdit: restoreEdit,
        setEditMode: setEditMode,
        toggleEditMode: toggleEditMode,
        isEditMode: isEditMode,
        createPolyline: createPolyline,
        haversineMeters: haversineMeters,
        polylineDistance: polylineDistance,
        formatDistance: formatDistance,
        draw: draw,
        redraw: redraw
    };
})();
</script>
