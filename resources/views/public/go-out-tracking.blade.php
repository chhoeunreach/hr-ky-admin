<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>តាមដានការងារចេញក្រៅ · {{ $route['employee'] }}</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <link href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; font-family: 'Kantumruy Pro', system-ui, sans-serif; background: #f4f6fa; color: #1f2937; }
        .wrap { display: flex; flex-direction: column; height: 100%; }
        #map { flex: 1; min-height: 55vh; }
        .card { background: #fff; padding: 14px 16px 18px; box-shadow: 0 -4px 16px rgba(0,0,0,.08); }
        .head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 8px; }
        .head h1 { font-size: 17px; margin: 0; }
        .badge { font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 999px; white-space: nowrap; }
        .badge.active { background: #dbeafe; color: #1d4ed8; }
        .badge.completed { background: #dcfce7; color: #15803d; }
        .badge.cancelled { background: #fee2e2; color: #b91c1c; }
        .row { font-size: 14px; margin: 4px 0; }
        .row b { color: #4b5563; font-weight: 600; }
        .muted { color: #6b7280; font-size: 12px; margin-top: 8px; }
        .dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #22c55e; margin-right: 6px; animation: pulse 1.5s infinite; }
        @keyframes pulse { 50% { opacity: .3; } }
        .empty { position: absolute; z-index: 500; top: 12px; left: 50%; transform: translateX(-50%); background: #fff; padding: 6px 12px; border-radius: 8px; font-size: 13px; box-shadow: 0 2px 8px rgba(0,0,0,.15); }
    </style>
</head>
<body>
<div class="wrap">
    <div id="map"></div>
    <div class="card">
        <div class="head">
            <h1>🧭 {{ $route['employee'] }}</h1>
            <span id="status" class="badge"></span>
        </div>
        <div class="row"><b>🏢 ចេញពី:</b> <span id="origin"></span></div>
        <div class="row"><b>📍 ទៅកាន់:</b> <span id="targets"></span></div>
        <div class="row"><b>🎯 គោលបំណង:</b> <span id="purpose"></span></div>
        <div class="row"><b>⏱ ម៉ោងចេញ-ដល់:</b> <span id="times"></span></div>
        <div class="row"><b>📏 ចម្ងាយ / រយៈពេល:</b> <span id="metrics"></span></div>
        <div class="muted" id="updated"></div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    const pollUrl = @json($pollUrl);
    let data = @json($route);
    const map = L.map('map', { zoomControl: true }).setView([11.5564, 104.9282], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19, attribution: '&copy; OpenStreetMap'
    }).addTo(map);
    const layer = L.layerGroup().addTo(map);
    let fitted = false;
    const statusText = { completed: '✅ បានបញ្ចប់', cancelled: '❌ បានបោះបង់' };

    function esc(v) { const d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
    function text(id, value) { document.getElementById(id).textContent = value || '—'; }

    function render() {
        const status = document.getElementById('status');
        status.className = 'badge ' + (data.is_active ? 'active' : data.status);
        status.textContent = data.is_active ? '🚗 កំពុងធ្វើដំណើរ' : (statusText[data.status] || data.status);
        text('origin', data.origin);
        text('targets', (data.targets || []).join(', '));
        text('purpose', data.purpose);
        text('times', (data.departure_time || '—') + ' ➔ ' + (data.arrival_time || '—'));
        text('metrics', (data.distance || '—') + ' · ' + (data.duration || '—'));
        document.getElementById('updated').innerHTML = (data.is_active ? '<span class="dot"></span>ធ្វើបច្ចុប្បន្នភាពស្វ័យប្រវត្តិ · ' : '')
            + 'ចុងក្រោយ: ' + esc(data.updated_at || '—');

        layer.clearLayers();
        const bounds = [];
        const line = (data.track || []).map(p => [p.lat, p.lng]);
        if (line.length > 1) L.polyline(line, { color: '#2563eb', weight: 5, opacity: .8 }).addTo(layer);
        line.forEach(p => bounds.push(p));

        (data.stops || []).forEach((s, i) => {
            const color = i === 0 ? '#16a34a' : '#f59e0b';
            L.circleMarker([s.lat, s.lng], { radius: 8, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 })
                .bindPopup('<b>' + (i + 1) + '. ' + esc(s.title) + '</b><br>' + esc(s.time))
                .addTo(layer);
            bounds.push([s.lat, s.lng]);
        });

        const last = data.last_point;
        if (last) {
            L.circleMarker([last.lat, last.lng], { radius: 10, color: '#fff', weight: 3, fillColor: data.is_active ? '#2563eb' : '#6b7280', fillOpacity: 1 })
                .bindPopup('📍 ទីតាំងចុងក្រោយ' + (last.at ? '<br>' + new Date(last.at).toLocaleString() : ''))
                .addTo(layer);
        }

        const old = document.querySelector('.empty');
        if (old) old.remove();
        if (bounds.length === 0) {
            const note = document.createElement('div');
            note.className = 'empty';
            note.textContent = 'មិនទាន់មានទីតាំង GPS ទេ';
            document.getElementById('map').appendChild(note);
        } else if (!fitted) {
            map.fitBounds(bounds, { padding: [40, 40], maxZoom: 16 });
            fitted = true;
        } else if (data.is_active && last) {
            map.panTo([last.lat, last.lng]);
        }
    }

    async function poll() {
        if (!data.is_active) return;
        try {
            const res = await fetch(pollUrl, { headers: { Accept: 'application/json' } });
            if (res.ok) { data = await res.json(); render(); }
        } catch (e) { /* retry on next tick */ }
        setTimeout(poll, 20000);
    }

    render();
    setTimeout(poll, 20000);
})();
</script>
</body>
</html>
