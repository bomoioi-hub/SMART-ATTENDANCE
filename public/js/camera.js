/*
 * Verifikasi video langsung. Browser hanya merekam dan mengirim rangkaian frame; seluruh penilaian (wajah, liveness,
 * kecocokan, lokasi) dilakukan server. Tidak ada jalur untuk mengunggah foto atau mengirim hasil "lolos" dari sini.
 */
(() => {
    const root = document.getElementById('camera');
    if (!root) return;
    const cfg = SA.json('camera-config');
    const $ = (id) => document.getElementById(id);
    const video = $('video');
    const overlay = $('overlay');
    const grab = document.createElement('canvas');
    const enrollment = cfg.purpose === 'enrollment';
    const STEPS = {
        blink: ['Kedipkan mata', 'Tutup lalu buka kembali kedua mata Anda.', 'bi-eye'],
        turn_left: ['Menoleh ke kiri', 'Putar kepala perlahan ke arah kiri Anda.', 'bi-arrow-left-circle'],
        turn_right: ['Menoleh ke kanan', 'Putar kepala perlahan ke arah kanan Anda.', 'bi-arrow-right-circle'],
        center: ['Hadap kamera', 'Kembali menghadap lurus dan tahan sebentar.', 'bi-person-bounding-box'],
        hold: ['Tahan sebentar', 'Mengumpulkan beberapa gambar yang jelas.', 'bi-hourglass-split'],
        wait: ['Memeriksa…', 'Server sedang memverifikasi.', 'bi-shield-check'],
    };
    const LIGHT = { good: ['Baik', 'ok'], dark: ['Terlalu gelap', 'bad'], bright: ['Terlalu terang', 'bad'], flat: ['Kurang kontras', 'warn'] };
    let stream = null, gps = { state: 'wait' }, running = false, map = null;

    const signal = (name, text, state) => { const li = root.querySelector(`[data-signal=${name}]`); if (li) { li.dataset.s = state || ''; li.querySelector('b').textContent = text; } };
    const say = (step) => { const [a, b, i] = STEPS[step]; $('step-title').textContent = a; $('step-help').textContent = b; $('step-icon').className = `bi ${i}`; };
    const notice = (text, tone = 'danger', links = []) => { const n = $('notice'); n.hidden = !text; n.className = `alert alert-${tone}`; n.replaceChildren(SA.el('span', { textContent: text || '' }), ...links); };

    function locate() {
        if (enrollment) return;
        if (!navigator.geolocation) { gps = { state: 'none' }; return signal('gps', 'Tidak didukung', 'bad'); }
        navigator.geolocation.watchPosition((p) => {
            const { latitude, longitude, accuracy } = p.coords;
            gps = { state: 'ok', latitude, longitude, accuracy, timestamp: Math.round(p.timestamp) };
            signal('gps', `±${Math.round(accuracy)} m`, accuracy <= cfg.maxAccuracy ? 'ok' : 'warn');
            const inside = cfg.mode !== 'office' ? null : cfg.areas.find((a) => contains(a.geometry, latitude, longitude));
            signal('area', cfg.mode === 'remote' ? 'Kerja jarak jauh' : cfg.mode === 'travel' ? 'Dinas luar' : inside ? inside.name : cfg.areas.length ? 'Di luar area' : 'Belum ada area', cfg.mode !== 'office' || inside ? 'ok' : 'bad');
            map ??= $('map')?.saMap;
            map?.position(latitude, longitude, accuracy);
        }, (e) => {
            gps = { state: 'none' };
            signal('gps', e.code === 1 ? 'Izin ditolak' : 'Tidak tersedia', 'bad');
            signal('area', 'Belum diketahui', 'warn');
        }, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 });
    }
    // Hanya petunjuk di layar. Keputusan area selalu dihitung ulang di server.
    function contains(g, lat, lng) {
        const ring = (r) => { let c = false; for (let i = 0, j = r.length - 1; i < r.length; j = i++) { const [xi, yi] = r[i], [xj, yj] = r[j]; if ((yi > lat) !== (yj > lat) && lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) c = !c; } return c; };
        return (g.type === 'Polygon' ? [g.coordinates] : g.coordinates).some((p) => ring(p[0]) && !p.slice(1).some(ring));
    }

    async function openCamera() {
        if (!isSecureContext || !navigator.mediaDevices?.getUserMedia) throw new Error('Kamera hanya dapat dipakai lewat HTTPS atau localhost. Hubungi admin untuk alamat yang aman.');
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 }, frameRate: { ideal: 24 } } });
        } catch (e) {
            throw new Error({ NotAllowedError: 'Izin kamera ditolak. Izinkan kamera pada pengaturan situs, lalu coba lagi.', NotFoundError: 'Kamera tidak ditemukan pada perangkat ini.', NotReadableError: 'Kamera sedang dipakai aplikasi lain.' }[e.name] || 'Kamera tidak dapat dibuka.');
        }
        video.srcObject = stream;
        await video.play();
        $('idle').hidden = true;
        $('live').hidden = false;
    }
    function closeCamera() { stream?.getTracks().forEach((t) => t.stop()); stream = null; video.srcObject = null; $('idle').hidden = false; $('live').hidden = true; overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height); }

    const frame = () => {
        const k = Math.min(1, 640 / Math.max(video.videoWidth, video.videoHeight));
        grab.width = Math.round(video.videoWidth * k);
        grab.height = Math.round(video.videoHeight * k);
        grab.getContext('2d').drawImage(video, 0, 0, grab.width, grab.height);
        return grab.toDataURL('image/jpeg', .82).split(',')[1];
    };
    function draw(r) {
        // Samakan sistem koordinat dengan object-fit: cover pada elemen video.
        const cw = overlay.width = overlay.clientWidth, ch = overlay.height = overlay.clientHeight, x = overlay.getContext('2d');
        if (!r.box) return;
        const [fw, fh] = r.frame, s = Math.max(cw / fw, ch / fh), dx = (cw - fw * s) / 2, dy = (ch - fh * s) / 2;
        const [bx, by, bw, bh] = r.box;
        x.strokeStyle = r.faces === 1 ? '#6fd3a6' : '#ff9c93';
        x.lineWidth = 3;
        x.lineCap = 'round';
        const X = bx * s + dx, Y = by * s + dy, W = bw * s, H = bh * s, c = Math.min(W, H) * .22;
        x.beginPath();
        [[X, Y, 1, 1], [X + W, Y, -1, 1], [X, Y + H, 1, -1], [X + W, Y + H, -1, -1]].forEach(([a, b, h, v]) => { x.moveTo(a + c * h, b); x.lineTo(a, b); x.lineTo(a, b + c * v); });
        x.stroke();
    }
    function show(r) {
        signal('face', r.faces === 0 ? 'Tidak terdeteksi' : r.faces > 1 ? `${r.faces} wajah` : 'Terdeteksi', r.faces === 1 ? 'ok' : 'bad');
        if (r.lighting) signal('light', ...LIGHT[r.lighting]);
        if (r.faces === 1) signal('pose', r.size < .16 ? 'Dekatkan wajah' : !r.centered ? 'Ke tengah bingkai' : 'Sesuai', r.centered && r.size >= .16 ? 'ok' : 'warn');
        signal('live', r.challenge_done ? 'Gerakan lengkap' : `Langkah ${r.step_index + 1} dari ${r.steps_total}`, r.challenge_done ? 'ok' : 'warn');
        $('bar').style.width = `${(r.step_index / r.steps_total) * 100}%`;
        $('left').textContent = `${r.seconds_left} dtk`;
        say(r.challenge_done ? 'hold' : r.step);
        draw(r);
    }

    async function run() {
        if (running) return;
        running = true;
        notice('');
        $('start').disabled = true;
        let ok = false;
        try {
            await openCamera();
            const s = await SA.post(cfg.urls.start, { purpose: cfg.purpose });
            say(s.sequence[0]);
            signal('match', 'Menunggu', '');
            const url = `${cfg.urls.start}/${s.id}`;
            const t0 = performance.now();
            const deadline = t0 + s.expires_in * 1000;
            let batch = 0, ready = false, last = -1;
            // Perekaman berjalan terus sementara kiriman sebelumnya diproses, supaya kedipan tidak terlewat.
            let buffer = [];
            const timer = setInterval(() => {
                last = Math.max(last + 1, performance.now() - t0);
                buffer.push({ t: Math.round(last * 10) / 10, data: frame() });
                if (buffer.length > 8) buffer.shift();
            }, 110);
            try {
                while (!ready && performance.now() < deadline) {
                    if (buffer.length < 4) { await new Promise((r) => setTimeout(r, 60)); continue; }
                    const frames = buffer;
                    buffer = [];
                    const r = await SA.post(`${url}/frames`, { nonce: s.nonce, batch: ++batch, frames });
                    show(r);
                    ready = r.ready;
                }
            } finally { clearInterval(timer); }
            say('wait');
            const body = { nonce: s.nonce, enrollment };
            if (!enrollment && gps.state === 'ok') Object.assign(body, { latitude: gps.latitude, longitude: gps.longitude, accuracy: gps.accuracy, timestamp: gps.timestamp });
            const done = await SA.post(`${url}/complete`, body);
            ok = true;
            $('bar').style.width = '100%';
            signal('match', enrollment ? 'Terdaftar' : 'Cocok', 'ok');
            notice(done.message, done.status === 'pending' ? 'warning' : 'success');
            setTimeout(() => { location.href = done.redirect; }, 900);
        } catch (e) {
            const code = e.data?.code;
            if (code === 'face_mismatch') signal('match', 'Tidak cocok', 'bad');
            if (code === 'liveness_failed') signal('live', 'Gagal', 'bad');
            if (code === 'outside') { signal('match', 'Cocok', 'ok'); signal('area', 'Di luar area', 'bad'); }
            const links = e.data?.receipt_url ? [SA.el('a', { href: e.data.receipt_url, className: 'ms-auto fw-semibold text-nowrap', textContent: 'Lihat di peta' })] : [];
            notice(e.message, 'danger', links);
            if ((e.data?.outage || code === 'too_many_attempts') && $('manual')) $('manual').open = true;
        } finally {
            closeCamera();
            running = false;
            $('start').disabled = ok;
            $('start-label').textContent = 'Coba lagi';
        }
    }

    // Formulir verifikasi manual ikut membawa GPS
    $('manual-form')?.addEventListener('submit', (e) => { if (gps.state === 'ok') ['latitude', 'longitude', 'accuracy', 'timestamp'].forEach((k) => { e.target.elements[k].value = gps[k]; }); });
    $('start')?.addEventListener('click', run);
    addEventListener('pagehide', closeCamera);
    locate();
})();
