// Dimuat di <head> tanpa defer agar tema terpasang sebelum halaman digambar.
(function () {
    let t = null;
    try { t = localStorage.getItem('theme'); } catch (e) { /* penyimpanan browser dimatikan */ }
    document.documentElement.dataset.bsTheme = t || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
})();
