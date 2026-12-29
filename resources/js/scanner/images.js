import { inspect, ConversionError } from '../pdf-word/reader.js';
import { encodeImage } from '../image-export.js';
import { rotateFrame, fullPage } from './geometry.js';
import { pagePrediction } from './segmenter.js';

const hdLimit = 3400;

function canvas(w, h) {
    const node = document.createElement('canvas');
    node.width = w;
    node.height = h;
    return node;
}

async function source(file, limit, turns) {
    const url = URL.createObjectURL(file);
    const photo = new Image();
    try {
        photo.src = url;
        await photo.decode();
        const w = photo.naturalWidth, h = photo.naturalHeight;
        if (w * h > 40_000_000) throw new ConversionError('La photo dépasse 40 mégapixels. Réduisez sa résolution.');
        if (Math.min(w, h) < 32 || Math.max(w, h) > 10 * Math.min(w, h)) {
            throw new ConversionError('Photo trop étroite ou trop petite. Cadrez la feuille entière.');
        }
        const scale = Math.min(1, limit / Math.max(w, h), Math.sqrt(8_000_000 / (w * h)));
        const a = Math.round(w * scale), b = Math.round(h * scale);
        const node = canvas(turns % 2 ? b : a, turns % 2 ? a : b);
        const ctx = node.getContext('2d', { willReadFrequently:true });
        ctx.fillStyle = 'white';
        ctx.fillRect(0, 0, node.width, node.height);
        ctx.translate(node.width / 2, node.height / 2);
        ctx.rotate(turns * Math.PI / 2);
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(photo, -a / 2, -b / 2, a, b);
        return node;
    } finally {
        photo.removeAttribute('src');
        URL.revokeObjectURL(url);
    }
}

export async function pageFrom(file, hint) {
    if (file.size > 20 * 1024 * 1024) throw new ConversionError('La photo dépasse la limite de 20 Mo.');
    const type = await inspect(file, true).catch(() => null);
    if (!type || type === 'pdf') throw new ConversionError('Choisissez un JPG, PNG ou WebP. Pour une photo HEIC, exportez-la en JPG avant de l’importer.');
    const node = await source(file, 1240, 0);
    const scale = Math.min(1, 560 / Math.max(node.width, node.height));
    const preview = canvas(Math.round(node.width*scale), Math.round(node.height*scale));
    const ctx = preview.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(node,0,0,preview.width,preview.height);
    const thumb = canvas(Math.round(preview.width / 4), Math.round(preview.height / 4));
    thumb.getContext('2d').drawImage(preview, 0, 0, thumb.width, thumb.height);
    const detail = node.getContext('2d').getImageData(0, 0, node.width, node.height);
    const image = ctx.getImageData(0, 0, preview.width, preview.height);
    preview.width = 0;
    node.width = 0;
    const seed = hint?.assisted || hint?.printed ? null : await pagePrediction(image);
    const { frame, turns, partial, contrast, lines, rules } = await processImage({image, detail, hint, seed});
    let found = frame;
    for (let i = 0; i < turns && found; i++) found = rotateFrame(found);
    return {
        file, thumb:thumb.toDataURL('image/jpeg', .77), turns, autoTurns:turns, found, partial,
        corners:found?.corners || fullPage(), framing:found ? 'auto' : contrast ? 'full' : 'review',
        mode:'document', lines, rules, flatten:!!(found?.curves || found?.mesh || lines),
    };
}

let worker;
function processImage(input) {
    // When workers are unavailable (e.g. restricted webviews), process one page on the main thread.
    if (!worker && window.Worker) {
        try { worker = new Worker(new URL('./worker.js', import.meta.url), { type:'module' }); }
        catch { worker = null; }
    }
    if (!worker) {
        if (input.detail) return import('./analyse.js').then(m => m.analyse(input.image,input.detail,input.hint,input.seed));
        return import('./render.js').then(module => module.render(input));
    }
    return new Promise((resolve, reject) => {
        worker.onmessage = event => resolve(event.data);
        worker.onerror = () => {
            worker.terminate();
            worker = null;
            reject(new Error('Traitement interrompu.'));
        };
        const buffers = [input.image.data.buffer];
        if (input.detail) buffers.push(input.detail.data.buffer);
        worker.postMessage(input, buffers);
    });
}

export async function paint(page, target, correct, limit = 1100, original = false) {
    const node = await source(page.file, limit, original ? 0 : page.turns);
    const ctx = target.getContext('2d');
    if (!correct) {
        target.width = node.width;
        target.height = node.height;
        ctx.drawImage(node, 0, 0);
        node.width = 0;
        return;
    }
    const image = node.getContext('2d').getImageData(0, 0, node.width, node.height);
    node.width = 0;
    const auto = page.framing === 'auto' ? page.found : null;
    const { data, width, height, fold, crease, glare } = await processImage({
        image, corners:auto?.bounds || page.corners, mode:page.mode, auto:!!auto, printed:!!auto?.printed,
        onColour:!!auto?.onColour,
        curves:page.flatten ? auto?.curves : null, mesh:page.flatten ? auto?.mesh : null,
        lines:page.turns === page.autoTurns ? page.lines : null, rules:page.rules,
        straighten:page.flatten, restorePaper:page.restorePaper !== false, surface:page.surface !== false,
        reduceFold:page.reduceFold !== false, sharpen:page.sharpen !== false, hd:limit === hdLimit,
    });
    page.fold = fold;
    page.crease = crease;
    page.glare = glare;
    target.width = width;
    target.height = height;
    ctx.putImageData(new ImageData(data, width, height), 0, 0);
}

export async function exportPages(pages, pdf, hd, progress, searchable = false) {
    const document = pdf ? await (await import('pdf-lib')).PDFDocument.create() : null;
    const node = canvas(1, 1);
    const ocr = searchable && pdf ? await (await import('./searchable.js')).searchLayer(document) : null;
    const unreadable = [];
    try {
        for (const [i, page] of pages.entries()) {
            progress(i + 1);
            await paint(page, node, true, hd ? hdLimit : 2100);
            const jpg = await encodeImage(node, 'jpg', hd ? .95 : .90);
            if (!pdf) return { blob:jpg, unreadable };
            const picture = await document.embedJpg(await jpg.arrayBuffer());
            const [width, height] = picture.width > picture.height ? [841.89,595.28] : [595.28,841.89];
            const size = picture.scaleToFit(width, height);
            const box = { x:(width - size.width) / 2, y:(height - size.height) / 2, ...size };
            const target = document.addPage([width, height]);
            target.drawImage(picture,box);
            if (ocr) {
                progress(i + 1,0);
                const words = await ocr.add(target,node,box,value => progress(i + 1,value));
                if (!words) unreadable.push(i + 1);
            }
            node.width = 0;
        }
    } finally {
        node.width = 0;
        ocr?.close();
    }
    return { blob:new Blob([await document.save()], { type:'application/pdf' }), unreadable };
}
