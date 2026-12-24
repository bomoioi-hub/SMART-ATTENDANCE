/* Perilaku bersama seluruh halaman. */
window.SA = {
    csrf: document.querySelector('meta[name=csrf-token]')?.content,
    json: (id) => { const el = document.getElementById(id); return el ? JSON.parse(el.textContent) : null; },
    async post(url, body, method = 'POST') {
        const r = await fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': SA.csrf }, body: JSON.stringify(body || {}), credentials: 'same-origin' });
        const data = await r.json().catch(() => ({}));
        if (!r.ok) {
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            throw Object.assign(new Error(first || data.message || `Permintaan gagal (${r.status}).`), { status: r.status, data });
        }
        return data;
    },
    css: (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim(),
    el(tag, props = {}, ...kids) { const e = Object.assign(document.createElement(tag), props); e.append(...kids); return e; },
};

(() => {
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];

    // Tema
    $('[data-theme-toggle]')?.addEventListener('click', () => {
        const t = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.bsTheme = t;
        try { localStorage.setItem('theme', t); } catch (e) { /* abaikan */ }
        document.dispatchEvent(new Event('themechange'));
    });

    // Menu samping pada layar kecil
    $('[data-menu]')?.addEventListener('click', () => document.body.classList.toggle('menu-open'));
    $('.scrim')?.addEventListener('click', () => document.body.classList.remove('menu-open'));
    document.addEventListener('keydown', (e) => e.key === 'Escape' && document.body.classList.remove('menu-open'));
    $('.side nav a.on')?.scrollIntoView({ block: 'nearest' });

    // Jam server: selisih dihitung sekali dari waktu yang dikirim server
    const clocks = $$('[data-clock]');
    if (clocks.length) {
        const offset = Number(document.body.dataset.now) - Date.now();
        const f = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23', timeZone: document.body.dataset.tz });
        const tick = () => clocks.forEach((c) => { c.textContent = f.format(new Date(Date.now() + offset)).replaceAll('.', ':'); });
        tick();
        setInterval(tick, 1000);
    }

    // Konfirmasi dan pencegahan kirim ganda
    document.addEventListener('submit', (e) => {
        const f = e.target;
        const msg = e.submitter?.dataset.confirm || f.dataset.confirm;
        if (msg && !confirm(msg)) return e.preventDefault();
        if (f.method.toLowerCase() === 'post' && !f.dataset.multi) {
            setTimeout(() => $$('button[type=submit], button:not([type])', f).forEach((b) => { b.disabled = true; }), 0);
        }
    });
    window.addEventListener('pageshow', (e) => e.persisted && $$('button:disabled').forEach((b) => { b.disabled = false; }));
    $$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
    $$('[data-print]').forEach((b) => b.addEventListener('click', () => print()));
    $$('[data-copy]').forEach((b) => b.addEventListener('click', async () => { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Tersalin'; }));

    // Baris berulang (alur persetujuan, pola shift)
    $$('[data-repeat]').forEach((box) => {
        const tpl = $('template', box);
        const list = $('[data-items]', box);
        const renumber = () => $$('[data-item]', list).forEach((row, i) => $$('[name]', row).forEach((x) => { x.name = x.name.replace(/\[(\d+|__i__)\]/, `[${i}]`); }));
        box.addEventListener('click', (e) => {
            if (e.target.closest('[data-add]')) { list.append(tpl.content.cloneNode(true)); renumber(); initPickers(list); toggles(list); }
            if (e.target.closest('[data-remove]') && $$('[data-item]', list).length > 1) { e.target.closest('[data-item]').remove(); renumber(); }
        });
    });
    function toggles(root) {
        $$('[data-switch]', root).forEach((s) => {
            const run = () => $$('[data-when]', s.closest('[data-item]') || document).forEach((x) => { x.hidden = x.dataset.when !== s.value; });
            s.onchange = run;
            run();
        });
    }
    toggles(document);

    // Pemilih pegawai dengan pencarian ke server
    function initPickers(root) {
        $$('.picker:not([data-ready])', root).forEach((p) => {
            p.dataset.ready = 1;
            const multi = p.dataset.multi === '1';
            const input = $('input[type=text]', p);
            const hidden = $('input[type=hidden]', p);
            const chips = $('.chips', p);
            const menu = SA.el('div', { className: 'menu', hidden: true });
            menu.setAttribute('role', 'listbox');
            p.append(menu);
            let timer, items = [], cur = -1;
            const chosen = () => $$('input[type=hidden]', chips || p).map((x) => x.value);
            const choose = (it) => {
                if (multi) {
                    if (!chosen().includes(String(it.id))) chips.append(chip(it));
                    input.value = '';
                } else { hidden.value = it.id; input.value = it.text; input.dataset.text = it.text; }
                menu.hidden = true;
                p.dispatchEvent(new CustomEvent('pick', { detail: it }));
            };
            const chip = (it) => {
                const s = SA.el('span', {}, it.text, SA.el('input', { type: 'hidden', name: p.dataset.name, value: it.id }));
                const b = SA.el('button', { type: 'button', textContent: '×' });
                b.setAttribute('aria-label', `Hapus ${it.text}`);
                b.onclick = () => s.remove();
                s.append(b);
                return s;
            };
            $$('.chips button', p).forEach((b) => { b.onclick = () => b.parentElement.remove(); });
            const load = async () => {
                const u = new URL(p.dataset.url, location);
                u.searchParams.set('q', input.value === input.dataset.text ? '' : input.value);
                if (p.dataset.except) u.searchParams.set('except_tree', p.dataset.except);
                items = await (await fetch(u, { headers: { Accept: 'application/json' } })).json();
                cur = -1;
                menu.replaceChildren(...(items.length ? items.map((it) => {
                    const b = SA.el('button', { type: 'button', textContent: it.text }, SA.el('small', { textContent: it.sub }));
                    b.onmousedown = (e) => { e.preventDefault(); choose(it); };
                    return b;
                }) : [SA.el('div', { className: 'p-2 text-muted-2', textContent: 'Tidak ditemukan' })]));
                menu.hidden = false;
            };
            input.addEventListener('focus', load);
            input.addEventListener('input', () => { if (!multi) hidden.value = ''; clearTimeout(timer); timer = setTimeout(load, 220); });
            input.addEventListener('blur', () => { menu.hidden = true; if (!multi && !hidden.value) { input.value = ''; input.dataset.text = ''; } });
            input.addEventListener('keydown', (e) => {
                const bs = $$('button', menu);
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); cur = (cur + (e.key === 'ArrowDown' ? 1 : -1) + bs.length) % bs.length; bs.forEach((b, i) => b.classList.toggle('cur', i === cur)); bs[cur]?.scrollIntoView({ block: 'nearest' }); }
                if (e.key === 'Enter' && !menu.hidden && items[cur]) { e.preventDefault(); choose(items[cur]); }
                if (e.key === 'Escape') menu.hidden = true;
            });
        });
    }
    initPickers(document);

    // Notifikasi
    const bell = $('[data-bell]');
    if (bell) {
        const list = $('[data-bell-list]');
        const dot = $('.dot', bell);
        const refresh = async () => {
            if (document.hidden) return;
            const r = await fetch(bell.dataset.bell, { headers: { Accept: 'application/json' } }).catch(() => null);
            if (!r?.ok) return;
            const d = await r.json();
            dot.hidden = !d.unread;
            dot.textContent = d.unread > 9 ? '9+' : d.unread;
            list.replaceChildren(...(d.items.length ? d.items.map((n) => {
                const a = SA.el('a', { className: 'dropdown-item text-wrap py-2', href: n.url }, SA.el('b', { className: 'd-block', textContent: n.title }), SA.el('span', { className: 'small text-muted-2', textContent: `${n.body} · ${n.time}` }));
                if (n.read) a.style.opacity = .7;
                return a;
            }) : [SA.el('div', { className: 'p-3 text-muted-2', textContent: 'Belum ada notifikasi.' })]));
        };
        refresh();
        setInterval(refresh, 60000);
    }

    // PWA dan web push
    if ('serviceWorker' in navigator && isSecureContext) {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
        const btn = $('[data-push-key]');
        if (btn && 'PushManager' in window) {
            btn.hidden = false;
            btn.addEventListener('click', async () => {
                try {
                    if (await Notification.requestPermission() !== 'granted') throw new Error('Izin notifikasi tidak diberikan.');
                    const reg = await navigator.serviceWorker.ready;
                    const raw = atob(btn.dataset.pushKey.replace(/-/g, '+').replace(/_/g, '/'));
                    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from(raw, (c) => c.charCodeAt(0)) });
                    await SA.post(btn.dataset.url, sub.toJSON());
                    btn.textContent = 'Notifikasi perangkat aktif';
                    btn.disabled = true;
                } catch (e) { alert(e.message); }
            });
        }
    }
})();
