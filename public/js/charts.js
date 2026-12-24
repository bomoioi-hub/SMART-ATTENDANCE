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
        Chart.defaults.font.size = 11.5;
        Chart.defaults.color = ink;
        return { responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: false }, tooltip: { padding: 10, cornerRadius: 6, displayColors: true, boxPadding: 4 } }, scales: { x: { grid: { display: false }, border: { color: line } }, y: { beginAtZero: true, grid: { color: line }, border: { display: false }, ticks: { precision: 0 } } } };
    }
    const make = (id, cfg) => { const c = $(id); if (c) made.push(new Chart(c, cfg)); };
    const accent = () => SA.css('--brand-text');

    function draw() {
        made.splice(0).forEach((c) => c.destroy());
        const b = base();
        const t = data.trend?.[period];
        if (t) {
            const labels = t.map((x) => x.label);
            make('c-rate', { type: 'line', data: { labels, datasets: [{ label: 'Kehadiran (%)', data: t.map((x) => x.rate), borderColor: accent(), backgroundColor: accent(), borderWidth: 2, pointRadius: t.length > 20 ? 0 : 3, pointHoverRadius: 5, tension: .25 }] }, options: { ...b, scales: { ...b.scales, y: { ...b.scales.y, beginAtZero: false, suggestedMin: 80, max: 100, ticks: { callback: (v) => `${v}%` } } } } });
            make('c-late', { type: 'bar', data: { labels, datasets: [{ label: 'Terlambat', data: t.map((x) => x.late), backgroundColor: SA.css('--warn'), borderRadius: 3, maxBarThickness: 18 }] }, options: b });
            make('c-absent', { type: 'bar', data: { labels, datasets: [{ label: 'Alpa', data: t.map((x) => x.absent), backgroundColor: SA.css('--bad'), borderRadius: 3, maxBarThickness: 18 }] }, options: b });
        }
        const hbar = (id, rows, key, label, color, max, suffix = '') => rows && make(id, { type: 'bar', data: { labels: rows.map((r) => r.name || r.label || r.feature), datasets: [{ label, data: rows.map((r) => r[key]), backgroundColor: color, borderRadius: 3, maxBarThickness: 16 }] }, options: { ...b, indexAxis: 'y', scales: { x: { ...b.scales.y, max, ticks: { callback: (v) => `${v}${suffix}` } }, y: { grid: { display: false }, border: { display: false }, ticks: { autoSkip: false, callback(v) { const l = this.getLabelForValue(v), max = this.chart.width < 420 ? 20 : 34; return l.length > max ? `${l.slice(0, max - 1).trim()}…` : l; } } } } } });
        hbar('c-units', data.units, 'rate', 'Kehadiran', accent(), 100, '%');
        hbar('c-hours', data.units, 'hours', 'Rata-rata jam kerja per hari', SA.css('--info'), undefined, ' j');
        hbar('c-status', data.status, 'n', 'Hari pegawai', accent());
        hbar('c-anomaly', data.anomalies, 'n', 'Anomali', SA.css('--bad'));
        hbar('c-importance', data.importance, 'importance', 'Pengaruh pada AUC', accent());
    }
    document.querySelectorAll('[data-period]').forEach((x) => x.addEventListener('click', () => {
        period = x.dataset.period;
        document.querySelectorAll('[data-period]').forEach((y) => { const on = y === x; y.classList.toggle('btn-primary', on); y.classList.toggle('btn-line', !on); y.setAttribute('aria-pressed', on); });
        draw();
    }));
    draw();
    document.addEventListener('themechange', draw);

    // Angka hari ini diperbarui tiap 30 detik
    const live = document.querySelector('[data-live]');
    if (live) {
        setInterval(async () => {
            if (document.hidden) return;
            const r = await fetch(live.dataset.live, { headers: { Accept: 'application/json' } }).catch(() => null);
            if (!r?.ok) return;
            const d = await r.json();
            Object.entries(d.today).forEach(([k, v]) => { const e = live.querySelector(`[data-k=${k}]`); if (e) e.textContent = v === null ? '–' : k === 'rate' ? `${String(v).replace('.', ',')}%` : v; });
            const at = document.getElementById('live-at');
            if (at) at.textContent = d.time;
        }, 30000);
    }
})();
