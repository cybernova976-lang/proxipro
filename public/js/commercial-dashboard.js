(() => {
    const filters = document.querySelector('.wb-filters');
    if (!filters) return;
    filters.hidden = false;
    const search = filters.querySelector('input');
    const select = filters.querySelector('select');
    const rows = document.querySelectorAll('.workbench li[data-filter]');
    const clean = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
    function filter() {
        let any = false;
        rows.forEach(row => {
            row.hidden = !(clean(row.textContent).includes(clean(search.value))
                && (!select.value || row.dataset.filter.split('|').includes(select.value)));
            if (!row.hidden) any = true;
        });
        document.querySelector('.wb-none').hidden = any;
    }
    filters.addEventListener('input', filter);
    filter();
})();
