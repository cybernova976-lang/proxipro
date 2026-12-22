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

    // A real image link also works if JavaScript or native dialogs are unavailable.
    const preview = document.getElementById('model-dialog');
    if (preview && typeof preview.showModal === 'function') {
        const image = preview.querySelector('img');
        const action = preview.querySelector('a');
        const scroll = preview.querySelector('.model-scroll');
        const zoom = preview.querySelector('[aria-pressed]');
        const setZoom = active => {
            scroll.classList.toggle('zoomed', active);
            zoom.setAttribute('aria-pressed', String(active));
            scroll.scrollTo(0, 0);
        };
        zoom.addEventListener('click', () => setZoom(!scroll.classList.contains('zoomed')));
        for (const link of document.querySelectorAll('[data-model]')) {
            link.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
                event.preventDefault();
                const title = link.querySelector('img').alt;
                preview.querySelector('h2').textContent = title;
                image.alt = title;
                image.src = link.href;
                const cta = link.closest('.template-card')?.querySelector('.template-action');
                action.hidden = !cta;
                if (cta) {
                    action.href = cta.href;
                    action.textContent = cta.textContent.trim();
                }
                preview.showModal();
                setZoom(false);
            });
        }
        preview.querySelector('[autofocus]').addEventListener('click', () => preview.close());
        preview.addEventListener('click', event => {
            if (event.target === preview) preview.close();
        });
    }

    const cases = document.getElementById('cas-particuliers');
    if (cases) {
        const revealCase = () => {
            const target = document.getElementById(location.hash.slice(1));
            if (target instanceof HTMLDetailsElement && cases.contains(target)) target.open = true;
        };
        revealCase();
        window.addEventListener('hashchange', revealCase);
    }

    const input = document.getElementById('tool-filter');
    if (!input) return;
    const empty = document.getElementById('tool-empty');
    const normalize = value => value.toLowerCase().normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '').replace(/jpeg/g, 'jpg')
        .replace(/\b(photo|image)s?\b/g, 'image')
        .replace(/\b(compres\w*|alleger|reduire|diminuer)\b/g, 'compresser')
        .replace(/\b(editer|retoucher|corriger)\b/g, 'modifier')
        .replace(/\bconvert(ir|isseur|issez|is)\b/g, 'convertir');
    const entries = Array.from(document.querySelectorAll('[data-search]'), card =>
        [card, normalize(card.textContent + ' ' + card.dataset.search)]);
    const filter = () => {
        const words = normalize(input.value).replace(/\b\d+(?:[.,]\d+)?\s*(mo|ko|mb|kb)\b/g, 'taille maximale')
            .split(/[^a-z0-9]+/).filter(w => w && !['comment','un','une','en','le','la','de','du','des','fichier','fichiers',
                'gratuit','gratuite','gratuitement','ligne','a','sous','moins','mon','ma','sans','inscription'].includes(w));
        let found = 0;
        for (const [card, keywords] of entries) {
            card.hidden = !words.every(word => keywords.includes(word));
            if (!card.hidden) found++;
        }
        const directory = document.getElementById('outils-pro');
        if (directory) {
            const guides = directory.querySelector('.biz-guides');
            if (guides) guides.open = found === 1 && !guides.hidden;
            directory.hidden = !directory.querySelector('[data-search]:not([hidden])');
            document.querySelector('.biz-jump').hidden = directory.hidden;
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
