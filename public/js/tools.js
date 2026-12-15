(() => {
    const menus = document.querySelectorAll('.tool-menu');
    const closeOutside = event => {
        for (const menu of menus) {
            if (!menu.contains(event.target)) menu.open = false;
        }
    };
    document.addEventListener('click', closeOutside);
    document.addEventListener('focusin', closeOutside);
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        for (const menu of menus) {
            if (menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        }
    });

    const input = document.getElementById('tool-filter');
    if (!input) return;
    const empty = document.getElementById('tool-empty');
    const normalize = value => value.toLowerCase().normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '').replace(/jpeg/g, 'jpg')
        .replace(/\b(photo|image)s?\b/g, 'image').replace(/\bcompres\w+|\balleger|\breduire/g, 'compresser');
    const entries = Array.from(document.querySelectorAll('[data-search]'), card =>
        [card, normalize(card.textContent + ' ' + card.dataset.search)]);
    const filter = () => {
        const words = normalize(input.value).split(/[^a-z0-9]+/).filter(w => w && !['comment','un','une','en','le','la','de','du','des','fichier','fichiers'].includes(w));
        let found = 0;
        for (const [card, keywords] of entries) {
            card.hidden = !words.every(word => keywords.includes(word));
            if (!card.hidden) found++;
        }
        empty.hidden = found > 0;
    };
    input.closest('label').hidden = false;
    input.addEventListener('input', filter);
    empty.querySelector('button').addEventListener('click', () => {
        input.value = '';
        filter();
        input.focus();
    });
    filter();
})();
