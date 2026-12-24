/* Penggantian shift per sel pada tabel penugasan. */
document.querySelectorAll('.shift-cell').forEach((s) => {
    const paint = () => { const c = s.selectedOptions[0].dataset.color; s.classList.toggle('set', !!c); s.style.setProperty('--c', c || ''); };
    let before = s.value;
    paint();
    s.addEventListener('change', async () => {
        s.disabled = true;
        try {
            await SA.post(s.closest('table').dataset.url, { employee_id: s.dataset.employee, date: s.dataset.date, value: s.value }, 'PUT');
            before = s.value;
        } catch (e) { s.value = before; alert(e.message); }
        s.disabled = false;
        paint();
    });
});
