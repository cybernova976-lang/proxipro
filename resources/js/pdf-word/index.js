import { Reader, ConversionError } from './reader.js';
import { allowDownload, exampleFile } from '../tool-download.js';
import { matchLines } from './layout.js';
import { documentKind } from '../document-kind.js';

const el = id => document.getElementById(id);
let reader, count, index, language, source;
let pages = [];
let edited = false;
let previewId = 0;
let lineCursor = -1;
let downloadUrl;

function show(panel) {
    for (const id of ['choose', 'busy', 'workspace']) el(id).hidden = panel !== id;
    el('notice').hidden = true;
}

function warn(message) {
    el('notice').textContent = message;
    el('notice').hidden = false;
    el('notice').scrollIntoView({block: 'nearest'});
}

function busy(title, info) {
    show('busy');
    el('stage').textContent = title;
    el('wait-text').textContent = info;
    el('progress').removeAttribute('value');
    el('stage').focus();
}

function clear() {
    reader?.close();
    reader = null;
    source = null;
    previewId++;
    pages = [];
    index = count = 0;
    edited = false;
    el('preview').replaceChildren();
    el('detail').querySelector('canvas').width = 0;
    el('full-page').replaceChildren();
    el('transcript').value = el('document-file').value = '';
    el('filename').textContent = '';
    el('saved').hidden = true;
    if (downloadUrl) URL.revokeObjectURL(downloadUrl);
    show('choose');
}

function reset() {
    if (edited && !confirm('Retirer ce document et perdre les corrections en cours ?')) return;
    clear();
    el('browse').focus();
}

async function openFile(file, example = false) {
    if (!file && !example) return;
    clear();
    const session = reader = new Reader();
    busy('Ouverture du document…', 'Préparation de l’aperçu sur votre appareil.');
    try {
        if (example) {
            const response = await fetch(el('sample').dataset.url, {signal: session.signal});
            if (!response.ok) throw new ConversionError('L’exemple est indisponible. Choisissez votre propre fichier.');
            file = exampleFile(new File([await response.blob()], 'Exemple Prokejem.pdf', {type: 'application/pdf'}));
        }
        count = await session.open(file, 40);
        if (reader !== session) return;
        source = file;
        el('filename').textContent = file.name;
        el('fileinfo').textContent = count + (count > 1 ? ' pages' : ' page') + ' · ' +
            (file.size < 1048576 ? Math.ceil(file.size/1024) + ' Ko' : (file.size/1048576).toFixed(1).replace('.',',') + ' Mo');
        el('mode').value = 'auto';
        el('language').value = 'fra';
        displayPage(0);
        el('filename').focus();
    } catch (error) {
        if (reader !== session) return;
        clear();
        warn(error instanceof ConversionError ? error.message :
            error.name === 'PasswordException' ? 'Ce PDF est protégé par un mot de passe. Choisissez une copie non protégée.' :
            error instanceof TypeError ? 'Lecture indisponible. Vérifiez votre connexion et utilisez un navigateur récent.' :
            'Impossible de lire ce document. Vérifiez le fichier puis réessayez.');
    }
}

async function preview() {
    const id = ++previewId;
    el('preview').classList.remove('mark');
    el('detail').hidden = true;
    el('check-line').disabled = true;
    el('preview').textContent = 'Chargement de la page…';
    el('zoom').disabled = true;
    try {
        const canvas = await reader.preview(index);
        if (previewId !== id) return;
        el('preview').replaceChildren(canvas);
        el('zoom').disabled = false;
        el('check-line').disabled = false;
    } catch {
        if (previewId === id) el('preview').textContent = 'Aperçu indisponible pour cette page.';
    }
}

function displayPage(number) {
    show('workspace');
    index = number;
    const page = pages[index];
    el('restart').hidden = !page;
    el('options').hidden = el('rotate').hidden = !!page;
    el('review').hidden = el('result').hidden = !page;
    el('prev').disabled = index === 0;
    el('next').disabled = index === count-1;
    el('pager').hidden = count === 1;
    el('current').textContent = 'Page ' + (index + 1) + ' sur ' + count;
    if (page) {
        lineCursor = -1;
        el('transcript').lang = language === 'fra' ? 'fr' : 'en';
        el('transcript').value = page.text;
        el('transcript').scrollTop = 0;
        updateReview();
    }
    preview();
}

function updateReview() {
    const page = pages[index];
    const kind = documentKind(page.text);
    el('review-title').textContent = kind ? 'Texte modifiable · '+kind+' probable' : 'Texte modifiable';
    const rows = page.text.split('\n');
    page.check = [];
    for (const [i,line] of matchLines(page, rows).entries()) {
        if (line?.uncertain && rows[i] === line.text) page.check.push(i);
    }
    el('check-line').hidden = !page.check.length;
    el('hint').textContent = page.check.length ?
        (page.check.length === 1 ? '1 ligne à vérifier.' : page.check.length + ' lignes à vérifier.') :
        (page.native ? 'Texte extrait du PDF.' : 'Relisez le texte reconnu et corrigez-le si besoin.');
    const empty = pages.flatMap((p,i) => p.text.trim() ? [] : [i+1]);
    el('quality').textContent = empty.length ? 'Pages sans texte (' + empty.join(', ') +
        '). Vous pouvez les compléter ou les laisser vides.' :
        'Vérifiez les noms, les dates et les montants. Les écritures manuscrites peuvent être mal reconnues.';
    el('save').disabled = empty.length === count;
}

function selectLine() {
    const page = pages[index];
    const i = page.check.find(n => n > lineCursor) ?? page.check[0];
    if (i === undefined) return;
    lineCursor = i;
    const input = el('transcript');
    const rows = input.value.split('\n');
    const start = rows.slice(0,i).reduce((n,t) => n + t.length + 1, 0);
    input.focus();
    input.setSelectionRange(start, start + rows[i].length);
    // Keep the selected text and its location on the scan visible together.
    const line = matchLines(page, rows)[i];
    const view = el('preview');
    const source = view.querySelector('canvas');
    if (!source) return;
    // Show the actual printed / handwritten line at reading size on a phone.
    const detail = el('detail').querySelector('canvas');
    detail.width = source.width;
    detail.height = Math.max(48, Math.ceil(source.height * line.h * 2.4));
    const top = Math.round(source.height * (line.y + line.h/2) - detail.height/2);
    detail.getContext('2d').drawImage(source, 0, -top);
    el('detail').hidden = false;
    el('detail').scrollLeft = Math.max(0, detail.offsetWidth * line.left - 20);
    view.style.setProperty('--pos', (source.offsetHeight*line.y) + 'px');
    view.style.setProperty('--ink', (source.offsetHeight*line.h + 4) + 'px');
    view.classList.add('mark');
    input.scrollTop = input.scrollHeight * start / Math.max(1, input.value.length) - input.clientHeight/2;
}

async function convert() {
    const session = reader;
    const result = [];
    language = el('language').value;
    const force = el('mode').value === 'ocr';
    busy('Préparation de la lecture…', 'Gardez cette page ouverte. Le premier chargement peut prendre quelques instants.');
    let pageNumber = 0;
    let timer;
    try {
        for (let i=0; i<count; i++) {
            pageNumber = i + 1;
            el('stage').textContent = 'Lecture de la page ' + pageNumber + ' sur ' + count;
            el('progress').value = i * 100 / count;
            const update = value => {
                if (session === reader) el('progress').value = (i + value)*100/count;
            };
            const page = await Promise.race([
                session.read(i, language, force, update),
                new Promise((_,reject) => {
                    timer = setTimeout(() => reject(new Error('timeout')), 150000);
                    session.signal.addEventListener('abort', () => reject(new Error('cancel')), {once:true});
                }),
            ]);
            clearTimeout(timer);
            if (session !== reader) return;
            result.push(page);
        }
        pages = result;
        displayPage(0);
        el('filename').focus();
        el('workspace').scrollIntoView({block: 'start'});
    } catch {
        if (session !== reader) return;
        displayPage(pageNumber-1);
        warn('Lecture interrompue à la page ' + pageNumber + '. Vérifiez votre connexion, ou essayez un fichier plus léger.');
    } finally {
        clearTimeout(timer);
        session.stopOcr();
    }
}

async function save() {
    const session = reader;
    el('notice').hidden = true;
    el('save').disabled = true;
    el('save').textContent = 'Préparation du Word…';
    try {
        const { makeWord, wordName } = await import('./word.js');
        if (reader !== session) return;
        const blob = await makeWord(pages, language);
        if (reader !== session) return;
        if (!await allowDownload([source], count, () => reader === session)) return;
        if (downloadUrl) URL.revokeObjectURL(downloadUrl);
        downloadUrl = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = downloadUrl;
        link.download = wordName(el('filename').textContent);
        document.body.append(link);
        link.click();
        link.remove();
        el('saved').hidden = false;
    } catch {
        if (reader === session) warn('Le fichier Word n’a pas pu être créé. Votre texte est toujours disponible. Vérifiez votre connexion et réessayez.');
    } finally {
        el('save').disabled = false;
        el('save').textContent = 'Télécharger le Word (.docx)';
    }
}

el('browse').onclick = () => el('document-file').click();
el('document-file').onchange = e => openFile(e.target.files[0]);
el('sample').onclick = () => openFile(null, true);
el('browse').disabled = el('sample').disabled = false;
el('drop').ondragover = e => { e.preventDefault(); el('drop').classList.add('hover'); };
el('drop').ondragleave = () => el('drop').classList.remove('hover');
el('drop').ondrop = e => {
    e.preventDefault();
    el('drop').classList.remove('hover');
    if (e.dataTransfer.files.length !== 1) return warn('Déposez un seul document à la fois.');
    openFile(e.dataTransfer.files[0]);
};
el('prev').onclick = () => displayPage(index-1);
el('next').onclick = () => displayPage(index+1);
el('rotate').onclick = () => {
    reader.rotations[index] = (reader.rotations[index] + 90) % 360;
    preview();
};
el('zoom').onclick = () => {
    const original = el('preview').querySelector('canvas');
    const enlarged = original.cloneNode();
    enlarged.getContext('2d').drawImage(original, 0, 0);
    el('full-page').replaceChildren(enlarged);
    el('enlarge').showModal();
};
el('enlarge').onclose = () => el('full-page').replaceChildren();
el('transcript').oninput = e => {
    edited = true;
    pages[index].text = e.target.value;
    el('saved').hidden = true;
    updateReview();
};
el('restart').onclick = () => {
    if (edited && !confirm('Recommencer la lecture et effacer vos corrections ?')) return;
    pages = [];
    edited = false;
    el('saved').hidden = true;
    displayPage(index);
};
el('check-line').onclick = selectLine;
el('reset').onclick = el('cancel').onclick = reset;
el('convert').onclick = convert;
el('save').onclick = save;
window.addEventListener('pagehide', clear);
