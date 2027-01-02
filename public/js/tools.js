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
    const directory = document.getElementById('outils-pro');
    const guides = directory.querySelector('.biz-guides');
    const grid = document.querySelector('.tool-shortcuts');
    const categories = document.querySelectorAll('.catalog-bar [data-category]');
    let category = 'all';
    const normalize = value => value.toLowerCase().normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '').replace(/jpeg/g, 'jpg')
        .replace(/\b(photo|image)s?\b/g, 'image')
        .replace(/\b(compres\w*|alleger|reduire|diminuer)\b/g, 'compresser')
        .replace(/\b(editer|retoucher|corriger)\b/g, 'modifier')
        .replace(/\bconvert(ir|isseur|issez|is)\b/g, 'convertir');
    const entries = Array.from(document.querySelectorAll('[data-search]'), card => {
        const label = card.querySelector('h2')?.textContent || card.textContent;
        return [card, normalize(label + ' ' + card.dataset.search), (card.dataset.groups || 'pro').split(' ')];
    });
    const filter = () => {
        const words = normalize(input.value).replace(/\b\d+(?:[.,]\d+)?\s*(mo|ko|mb|kb)\b/g, 'taille maximale')
            .split(/[^a-z0-9]+/).filter(w => w && !['comment','un','une','en','le','la','de','du','des','fichier','fichiers',
                'gratuit','gratuite','gratuitement','ligne','a','sous','moins','mon','ma','sans','inscription'].includes(w));
        let found = 0;
        for (const [card, keywords, groups] of entries) {
            card.hidden = (category !== 'all' && !groups.includes(category)) ||
                !words.every(word => keywords.includes(word));
            if (!card.hidden) found++;
        }
        if (guides) guides.open = found === 1 && !guides.hidden;
        directory.hidden = !directory.querySelector('[data-search]:not([hidden])');
        grid.hidden = !grid.querySelector('[data-search]:not([hidden])');
        document.querySelector('.hub-documents').hidden = directory.hidden || !!words.length;
        empty.hidden = found > 0;
    };
    const choose = selected => {
        category = selected;
        for (const button of categories) button.setAttribute('aria-pressed', String(button.dataset.category === category));
        filter();
    };
    for (const button of categories) button.onclick = () => choose(button.dataset.category);
    // The global menu can link back to this section even while filtered.
    document.querySelectorAll('a[href$="#outils-pro"]').forEach(link => link.addEventListener('click', () => {
        input.value = '';
        choose('pro');
    }));
    input.closest('.catalog-bar').hidden = false;
    input.addEventListener('input', filter);
    empty.querySelector('button').addEventListener('click', () => {
        input.value = '';
        choose('all');
        input.focus();
    });
    filter();
})();
