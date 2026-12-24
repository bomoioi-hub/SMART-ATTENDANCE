/* Peta Leaflet: tampilan area/titik (data-map) dan editor polygon (#editor). */
(() => {
    const tiles = (map) => L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; kontributor OpenStreetMap' }).addTo(map);
    const text = (...lines) => { const d = document.createElement('div'); lines.filter(Boolean).forEach((l, i) => { const x = document.createElement(i ? 'div' : 'b'); x.textContent = l; d.append(x); }); return d; };
    const area = (a) => L.geoJSON(a.geometry, { style: { color: a.color, weight: 2.5, fillOpacity: .14 } }).bindTooltip(text(a.name), { sticky: true });
    const home = [3.5859, 98.6728];

    window.SAMap = {
        create(el, data) {
            const map = L.map(el, { scrollWheelZoom: el.dataset.wheel === '1' });
            tiles(map);
            const group = L.featureGroup().addTo(map);
            (data.areas || []).forEach((a) => area(a).addTo(group));
            const colors = { accepted: '#1c7a4d', pending: '#b7791f', rejected: '#b3261e' };
            (data.points || []).forEach((p) => {
                if (p.accuracy) L.circle([p.lat, p.lng], { radius: Math.min(p.accuracy, 1000), color: colors[p.status] || '#235d9c', weight: 1, fillOpacity: .06, interactive: false }).addTo(group);
                L.circleMarker([p.lat, p.lng], { radius: 6, color: '#fff', weight: 2, fillColor: colors[p.status] || '#235d9c', fillOpacity: 1 }).bindPopup(text(p.name, p.type && `${p.type} pukul ${p.time}`, p.unit, p.accuracy && `Akurasi ${Math.round(p.accuracy)} m`)).addTo(group);
            });
            const fit = () => (group.getLayers().length ? map.fitBounds(group.getBounds().pad(.15), { maxZoom: 18 }) : map.setView(home, 13));
            fit();
            let me = null;
            return {
                map,
                position(lat, lng, acc) {
                    if (me) me.remove();
                    me = L.featureGroup([L.circle([lat, lng], { radius: Math.min(acc || 5, 2000), color: '#235d9c', weight: 1, fillOpacity: .1 }), L.circleMarker([lat, lng], { radius: 7, color: '#fff', weight: 2.5, fillColor: '#235d9c', fillOpacity: 1 }).bindTooltip('Posisi Anda')]).addTo(map);
                    map.fitBounds(L.featureGroup([group, me]).getBounds().pad(.15), { maxZoom: 18 });
                },
            };
        },
    };
    document.querySelectorAll('[data-map]').forEach((el) => { el.saMap = SAMap.create(el, SA.json(el.dataset.map)); });

    // Editor polygon
    const el = document.getElementById('editor');
    if (!el) return;
    const data = SA.json('editor-data');
    const field = document.getElementById('geojson');
    const color = document.querySelector('[name=color]');
    const map = L.map(el);
    tiles(map);
    (data.others || []).forEach((a) => L.geoJSON(a.geometry, { pmIgnore: true, style: { color: '#6f7b75', weight: 1.5, dashArray: '5 5', fillOpacity: .05 } }).bindTooltip(text(a.name)).addTo(map));
    const drawn = L.featureGroup().addTo(map);
    map.pm.setLang('id', {}, 'en');
    map.pm.addControls({ position: 'topleft', drawMarker: false, drawCircle: false, drawCircleMarker: false, drawPolyline: false, drawText: false, drawRectangle: true, drawPolygon: true, editMode: true, dragMode: true, cutPolygon: true, removalMode: true, rotateMode: false });
    map.pm.setGlobalOptions({ layerGroup: drawn, allowSelfIntersection: false, snappable: true });
    const paint = () => drawn.eachLayer((l) => l.setStyle?.({ color: color.value, fillOpacity: .18, weight: 3 }));
    color.addEventListener('input', paint);

    const R = 6371008.8;
    const rad = Math.PI / 180;
    const ringArea = (r) => { let a = 0; for (let i = 1; i < r.length; i++) a += (r[i][0] - r[i - 1][0]) * rad * (2 + Math.sin(r[i - 1][1] * rad) + Math.sin(r[i][1] * rad)); return Math.abs(a * R * R / 2); };
    const sync = () => {
        const polys = [];
        drawn.eachLayer((l) => { const g = l.toGeoJSON?.(); if (!g) return; (g.type === 'FeatureCollection' ? g.features : [g]).forEach((f) => polys.push(...(f.geometry.type === 'MultiPolygon' ? f.geometry.coordinates : [f.geometry.coordinates]))); });
        field.value = polys.length ? JSON.stringify(polys.length === 1 ? { type: 'Polygon', coordinates: polys[0] } : { type: 'MultiPolygon', coordinates: polys }) : '';
        const m2 = polys.reduce((s, p) => s + ringArea(p[0]) - p.slice(1).reduce((h, r) => h + ringArea(r), 0), 0);
        document.getElementById('area-size').textContent = polys.length ? (m2 >= 10000 ? `${(m2 / 10000).toLocaleString('id-ID', { maximumFractionDigits: 2 })} ha` : `${Math.round(m2).toLocaleString('id-ID')} m²`) : 'belum digambar';
        document.getElementById('area-parts').textContent = polys.length > 1 ? `${polys.length} bagian (MultiPolygon)` : polys.length ? '1 bagian' : '–';
        document.getElementById('coords').value = polys.flatMap((p, i) => p[0].slice(0, -1).map((c, k) => `${polys.length > 1 ? `${i + 1}.` : ''}${k + 1}  ${c[1].toFixed(7)}, ${c[0].toFixed(7)}`)).join('\n');
        paint();
    };
    const watch = (l) => l.on('pm:edit pm:update pm:dragend pm:cut pm:remove pm:markerdragend pm:vertexadded pm:vertexremoved', () => setTimeout(sync, 0));
    if (data.geometry) {
        const g = data.geometry;
        (g.type === 'MultiPolygon' ? g.coordinates : [g.coordinates]).forEach((c) => { const l = L.polygon(c.map((r) => r.slice(0, -1).map(([lng, lat]) => [lat, lng]))); drawn.addLayer(l); watch(l); });
        map.fitBounds(drawn.getBounds().pad(.3));
    } else map.setView(home, 15);
    map.on('pm:create', (e) => { drawn.addLayer(e.layer); watch(e.layer); sync(); });
    map.on('pm:cut', (e) => { e.originalLayer && drawn.removeLayer(e.originalLayer); drawn.addLayer(e.layer); watch(e.layer); sync(); });
    map.on('pm:remove', (e) => { drawn.removeLayer(e.layer); sync(); });
    sync();

    // Pencarian lokasi lewat Nominatim; hanya saat pengguna menekan tombol (sesuai kebijakan pemakaiannya)
    const q = document.getElementById('place');
    const results = document.getElementById('place-results');
    const search = async () => {
        if (q.value.trim().length < 3) return;
        const m = q.value.trim().match(/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/);
        if (m) return map.setView([+m[1], +m[2]], 18);
        results.replaceChildren(SA.el('div', { className: 'p-2 text-muted-2', textContent: 'Mencari…' }));
        results.hidden = false;
        try {
            const r = await (await fetch(`https://nominatim.openstreetmap.org/search?format=json&limit=6&accept-language=id&q=${encodeURIComponent(q.value)}`)).json();
            results.replaceChildren(...(r.length ? r.map((x) => { const b = SA.el('button', { type: 'button', textContent: x.display_name }); b.onclick = () => { map.setView([+x.lat, +x.lon], 17); results.hidden = true; }; return b; }) : [SA.el('div', { className: 'p-2 text-muted-2', textContent: 'Lokasi tidak ditemukan.' })]));
        } catch { results.replaceChildren(SA.el('div', { className: 'p-2 text-muted-2', textContent: 'Pencarian butuh internet. Anda juga dapat mengetik koordinat, misalnya 3.5859, 98.6728.' })); }
    };
    document.getElementById('place-go').addEventListener('click', search);
    q.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
    document.getElementById('my-place').addEventListener('click', () => navigator.geolocation?.getCurrentPosition((p) => map.setView([p.coords.latitude, p.coords.longitude], 18), () => alert('Lokasi perangkat tidak tersedia.')));

    // Uji titik lewat validasi server
    const test = document.getElementById('test-point');
    if (test) {
        let on = false, mark = null;
        const out = document.getElementById('test-result');
        test.addEventListener('click', () => { on = !on; test.classList.toggle('btn-primary', on); test.classList.toggle('btn-line', !on); out.textContent = on ? 'Klik sebuah titik di peta.' : ''; });
        map.on('click', async (e) => {
            if (!on) return;
            mark?.remove();
            mark = L.circleMarker(e.latlng, { radius: 7, color: '#fff', weight: 2, fillColor: '#235d9c', fillOpacity: 1, pmIgnore: true }).addTo(map);
            try {
                const r = await SA.post(test.dataset.url, { latitude: e.latlng.lat, longitude: e.latlng.lng });
                out.textContent = r.inside ? `Di dalam area, ${r.distance} m dari batas.` : `Di luar area sejauh ${r.distance} m${r.distance <= r.tolerance ? ', masih dalam toleransi' : ', akan ditolak'}.`;
            } catch (x) { out.textContent = x.message; }
        });
    }
})();
