/* Grafik dashboard dan analitik (Chart.js). Warna dibaca dari CSS agar mengikuti tema. */
(() => {
    const data = SA.json('charts');
    if (!data) return;
    const made = [];
    const $ = (id) => document.getElementById(id);
    let period = 'daily';

    function base() {
        const ink = SA.css('--ink-2'), line = SA.css('--line');
        Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.color = ink;
        return { responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: false }, tooltip: { padding: 10, cornerRadius: 6, displayColors: true, boxPadding: 4 } }, scales: { x: { grid: { display: false }, border: { color: line }, ticks: { maxRotation: 0, autoSkipPadding: 24 } }, y: { beginAtZero: true, grid: { color: line }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } } } };
    }
    const make = (id, cfg) => { const c = $(id); if (c) made.push(new Chart(c, cfg)); };
    const accent = () => SA.css('--brand-text');
    const quiet = () => SA.css('--ink-3');

    function draw() {
        made.splice(0).forEach((c) => c.destroy());
        const b = base();
        const t = data.trend?.[period];
        if (t) {
            const labels = t.map((x) => x.label);
            make('c-rate', { type: 'line', data: { labels, datasets: [{ label: 'Kehadiran (%)', data: t.map((x) => x.rate), borderColor: accent(), backgroundColor: accent(), borderWidth: 2, pointRadius: t.length > 20 ? 0 : 3, pointHoverRadius: 5, tension: .25 }] }, options: { ...b, scales: { ...b.scales, y: { ...b.scales.y, beginAtZero: false, suggestedMin: 80, max: 100, ticks: { maxTicksLimit: 5, callback: (v) => `${v}%` } } } } });
            make('c-late', { type: 'bar', data: { labels, datasets: [{ label: 'Terlambat', data: t.map((x) => x.late), backgroundColor: SA.css('--late'), borderRadius: 3, maxBarThickness: 18 }] }, options: b });
            make('c-absent', { type: 'bar', data: { labels, datasets: [{ label: 'Alpa', data: t.map((x) => x.absent), backgroundColor: SA.css('--bad'), borderRadius: 3, maxBarThickness: 18 }] }, options: b });
        }
        const hbar = (id, rows, key, label, color, max, suffix = '') => rows && make(id, { type: 'bar', data: { labels: rows.map((r) => r.name || r.label || r.feature), datasets: [{ label, data: rows.map((r) => r[key]), backgroundColor: color, borderRadius: 3, maxBarThickness: 16 }] }, options: { ...b, indexAxis: 'y', scales: { x: { ...b.scales.y, max, ticks: { callback: (v) => `${v}${suffix}` } }, y: { grid: { display: false }, border: { display: false }, ticks: { autoSkip: false, callback(v) { const l = this.getLabelForValue(v), max = this.chart.width < 420 ? 20 : 34; return l.length > max ? `${l.slice(0, max - 1).trim()}…` : l; } } } } } });
        hbar('c-units', data.units, 'rate', 'Kehadiran', quiet(), 100, '%');
        hbar('c-hours', data.units, 'hours', 'Rata-rata jam kerja per hari', quiet(), undefined, ' j');
        hbar('c-status', data.status, 'n', 'Hari pegawai', quiet());
        hbar('c-anomaly', data.anomalies, 'n', 'Anomali', quiet());
        hbar('c-importance', data.importance, 'importance', 'Pengaruh pada AUC', accent());
    }
    document.querySelectorAll('[data-period]').forEach((x) => x.addEventListener('click', () => {
        period = x.dataset.period;
        document.querySelectorAll('[data-period]').forEach((y) => { const on = y === x; y.setAttribute('aria-pressed', on); });
        draw();
    }));
    draw();
    document.addEventListener('themechange', draw);

    // Sebaran kedatangan: satu titik satu orang, dalam kolom lima menit terhadap jam masuknya sendiri
    const box = document.querySelector('[data-arrivals]');
    const el = (tag, attrs, text) => { const n = document.createElementNS('http://www.w3.org/2000/svg', tag); Object.entries(attrs).forEach(([k, v]) => n.setAttribute(k, v)); if (text) n.textContent = text; return n; };
    const minutes = (m) => (m >= 60 ? `${Math.floor(m / 60)} jam ${m % 60} menit` : `${m} menit`);
    function arrivals(rows) {
        if (!box || !rows) return;
        const [lede, svg, empty] = box.children;
        [lede, svg].forEach((n) => n.toggleAttribute('hidden', !rows.length));
        empty.hidden = rows.length > 0;
        if (!rows.length) return;
        const late = rows.filter((r) => r.late).length, mid = rows[Math.floor(rows.length / 2)].diff;
        const strong = document.createElement('b');
        strong.textContent = late ? `${late} dari ${rows.length} orang terlambat` : `${rows.length} orang datang, tidak ada yang terlambat`;
        const typical = mid === 0 ? 'tepat pada jam masuk' : `sekitar ${minutes(Math.abs(mid))} ${mid < 0 ? 'sebelum' : 'sesudah'} jam masuk`;
        lede.replaceChildren(strong, `. Umumnya tiba ${typical}`);
        const step = 5, lo = -60, hi = 60, W = svg.clientWidth || 640, H = 264, foot = 32, top = 24;
        const bins = new Map();
        rows.forEach((r) => { const k = Math.max(lo, Math.min(hi - step, Math.floor(r.diff / step) * step)); bins.set(k, [...(bins.get(k) || []), r]); });
        const x = (m) => (m - lo) / (hi - lo) * W, col = W / ((hi - lo) / step), most = Math.max(...[...bins.values()].map((b) => b.length));
        const pitch = Math.min(col, 16, (H - foot - top) / most), dots = pitch >= 6, base = H - foot;
        svg.replaceChildren();
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        svg.setAttribute('aria-label', `${lede.textContent}.`);
        bins.forEach((list, k) => {
            const cx = x(k) + col / 2;
            if (dots) return list.sort((a, b) => a.late - b.late).forEach((r, i) => {
                const c = el('circle', { class: r.late ? 'd late' : 'd', cx, cy: base - pitch / 2 - 2 - i * pitch, r: pitch / 2 - 1 });
                c.append(el('title', {}, `${r.name}, ${r.at}, ${r.diff === 0 ? 'tepat pada jam masuk' : `${minutes(Math.abs(r.diff))} ${r.diff < 0 ? 'lebih awal' : 'setelah jam masuk'}`}`));
                svg.append(c);
            });
            // Institusi besar: titik terlalu kecil, jadi kolom menjadi batang
            const unit = (base - top) / most, l = list.filter((r) => r.late).length, w = col - 4;
            [[list.length - l, 0, 'd'], [l, list.length - l, 'd late']].forEach(([n, from, cls]) => { if (n) { const b = el('rect', { class: cls, x: cx - w / 2, width: w, y: base - (from + n) * unit, height: n * unit }); b.append(el('title', {}, `${n} orang`)); svg.append(b); } });
        });
        svg.append(el('line', { class: 'axis', x1: 0, x2: W, y1: base, y2: base }), el('line', { class: 'zero', x1: x(0), x2: x(0), y1: top - 8, y2: base + 6 }));
        const narrow = W < 480;
        [[-60, narrow ? '−60' : '1 jam lebih awal', 'start'], [-30, '−30', 'middle'], [0, 'Jam masuk', 'middle'], [30, '+30', 'middle'], [60, narrow ? '+60' : '1 jam atau lebih', 'end']].forEach(([m, t, anchor]) => svg.append(el('text', { x: x(m), y: H - 6, 'text-anchor': anchor, class: m === 0 ? 'on' : '' }, t)));
    }
    let arrived = data.arrivals;
    arrivals(arrived);
    let width = window.innerWidth;
    window.addEventListener('resize', () => { if (window.innerWidth !== width) { width = window.innerWidth; arrivals(arrived); } });

    // Angka hari ini diperbarui tiap 30 detik
    const live = document.querySelector('[data-live]');
    if (live) {
        setInterval(async () => {
            if (document.hidden) return;
            const r = await fetch(live.dataset.live, { headers: { Accept: 'application/json' } }).catch(() => null);
            if (!r?.ok) return;
            const d = await r.json();
            Object.entries(d.today).forEach(([k, v]) => { const e = live.querySelector(`[data-k=${k}]`); if (e) e.textContent = v === null ? '–' : k === 'rate' ? `${String(v).replace('.', ',')}%` : v; });
            live.querySelectorAll('.tally b[data-k]').forEach((b) => b.parentElement.classList.toggle('nil', b.textContent === '0'));
            arrivals(arrived = d.today.arrivals);
            const at = document.getElementById('live-at');
            if (at) at.textContent = d.time;
        }, 30000);
    }
})();
