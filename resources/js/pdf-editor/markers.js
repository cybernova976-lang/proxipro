import {position} from './surface.js';

export const labels = {
    print: 'Texte imprimé', handwriting: 'Manuscrit', logo: 'Logo', signature: 'Signature', image: 'Image',
};

export function showRegions(page, inspect) {
    const layer = document.getElementById('regions');
    const list = document.getElementById('breakdown');
    const toggle = document.getElementById('toggle-regions');
    layer.replaceChildren();
    list.replaceChildren();
    function highlight(show) {
        toggle.setAttribute('aria-pressed', String(show));
        toggle.textContent = show ? 'Masquer' : 'Voir les zones';
        layer.classList.toggle('visible', show);
    }
    toggle.onclick = () => {
        highlight(toggle.getAttribute('aria-pressed') !== 'true');
        document.getElementById('scroll').scrollIntoView({block:'nearest'});
    };
    toggle.disabled = !page.regions.length;
    for (const area of page.regions) {
        const mark = document.createElement('span');
        mark.dataset.kind = area.kind;
        position(mark, area, page.viewport);
        layer.append(mark);
    }
    for (const [kind,label] of Object.entries(labels)) {
        const areas = page.regions.filter(area => area.kind === kind);
        if (!areas.length) continue;
        const group = document.createElement('button');
        group.dataset.kind = kind;
        let next = 0;
        group.textContent = label;
        const count = document.createElement('span');
        count.textContent = areas.length;
        group.append(count);
        group.title = 'Sélectionner la zone suivante · ' + label;
        group.onclick = () => {
            inspect(areas[next]);
            next = (next + 1) % areas.length;
        };
        list.append(group);
    }
    highlight(false);
}
