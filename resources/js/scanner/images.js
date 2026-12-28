import { inspect, ConversionError } from '../pdf-word/reader.js';
import { encodeImage } from '../image-export.js';
import { detect, fullPage } from './geometry.js';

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

export async function pageFrom(file) {
    if (file.size > 20 * 1024 * 1024) throw new ConversionError('La photo dépasse la limite de 20 Mo.');
    const type = await inspect(file, true).catch(() => null);
    if (!type || type === 'pdf') throw new ConversionError('Choisissez un JPG, PNG ou WebP. Pour une photo HEIC, exportez-la en JPG avant de l’importer.');
    const node = await source(file, 520, 0);
    const found = detect(node.getContext('2d').getImageData(0, 0, node.width, node.height));
    const thumb = canvas(Math.round(node.width / 4), Math.round(node.height / 4));
    thumb.getContext('2d').drawImage(node, 0, 0, thumb.width, thumb.height);
    node.width = 0;
    return {
        file, thumb:thumb.toDataURL('image/jpeg', .77), turns:0, found,
        corners:found || fullPage(), framing:found ? 'auto' : 'review', mode:'document',
    };
}

let worker;
function processImage(input) {
    // When workers are unavailable (e.g. restricted webviews), process one page on the main thread.
    if (!worker && window.Worker) {
        try { worker = new Worker(new URL('./worker.js', import.meta.url), { type:'module' }); }
        catch { worker = null; }
    }
    if (!worker) return import('./render.js').then(module => module.render(input));
    return new Promise((resolve, reject) => {
        worker.onmessage = event => resolve(event.data);
        worker.onerror = () => {
            worker.terminate();
            worker = null;
            reject(new Error('Traitement interrompu.'));
        };
        worker.postMessage(input, [input.image.data.buffer]);
    });
}

export async function paint(page, target, correct, limit = 1100) {
    const node = await source(page.file, limit, page.turns);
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
    const { data, width, height } = await processImage({ image, corners:page.corners, mode:page.mode });
    target.width = width;
    target.height = height;
    ctx.putImageData(new ImageData(data, width, height), 0, 0);
}

export async function exportPages(pages, pdf, hd, progress) {
    const document = pdf ? await (await import('pdf-lib')).PDFDocument.create() : null;
    const node = canvas(1, 1);
    for (const [i, page] of pages.entries()) {
        progress(i + 1);
        await paint(page, node, true, hd ? 3400 : 2100);
        const jpg = await encodeImage(node, 'jpg', hd ? .95 : .90);
        node.width = 0;
        if (!pdf) return jpg;
        const picture = await document.embedJpg(await jpg.arrayBuffer());
        const [width, height] = picture.width > picture.height ? [841.89,595.28] : [595.28,841.89];
        const size = picture.scaleToFit(width, height);
        document.addPage([width, height]).drawImage(picture, {
            x:(width - size.width) / 2, y:(height - size.height) / 2, ...size,
        });
    }
    return new Blob([await document.save()], { type:'application/pdf' });
}
