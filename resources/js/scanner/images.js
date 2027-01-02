import { inspect, ConversionError, Reader } from '../pdf-word/reader.js';
import { documentKind } from '../document-kind.js';
import { encodeImage } from '../image-export.js';
import { rotateFrame, fullPage } from './geometry.js';
import { cropFrame } from './framing.js';
import { pagePrediction, preparePrediction } from './segmenter.js';
import { a4, faceBox } from './sheet.js';
import { availableProfile } from './profiles.js';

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

// A worker can die after startup, when its pixel buffers have already
// been transferred. Redecode from the original File once in that case.
// Do not retain duplicate full-sized buffers on a healthy phone.
class WorkerStopped extends Error {}
async function recover(task) {
    try { return await task(); }
    catch (error) {
        if (!(error instanceof WorkerStopped)) throw error;
        return task();
    }
}

export function pageFrom(file, hint, card = false, retry = false, onPreview) {
    return recover(() => analysePhoto(file,hint,card,retry,onPreview));
}

async function analysePhoto(file, hint, card, retry, onPreview) {
    if (file.size > 20 * 1024 * 1024) throw new ConversionError('La photo dépasse la limite de 20 Mo.');
    const type = await inspect(file, true).catch(() => null);
    if (!type || type === 'pdf') throw new ConversionError('Choisissez un JPG, PNG ou WebP. Pour une photo HEIC, exportez-la en JPG avant de l’importer.');
    const predict = !(card || hint?.assisted || hint?.printed || hint?.verified);
    if (predict) preparePrediction();
    const node = await source(file, 1240, 0);
    // The automatic search also has access to the 1240 px still. Vary
    // the preview on an explicit retry to sample fine edges differently.
    const length = Math.max(node.width, node.height);
    const aspect = node.width/node.height;
    const scale = retry ? (length>720 ? Math.min(1,920/length) : Math.min(.82,420/length))
        : Math.min(1,560/length);
    const preview = canvas(Math.round(node.width*scale), Math.round(node.height*scale));
    const ctx = preview.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(node,0,0,preview.width,preview.height);
    const thumb = canvas(Math.round(preview.width / 4), Math.round(preview.height / 4));
    thumb.getContext('2d').drawImage(preview, 0, 0, thumb.width, thumb.height);
    onPreview?.(thumb);
    const detail = node.getContext('2d').getImageData(0, 0, node.width, node.height);
    const image = ctx.getImageData(0, 0, preview.width, preview.height);
    preview.width = 0;
    node.width = 0;
    const seed = predict ? await pagePrediction(image,retry) : null;
    let result = await processImage({image, detail, hint, seed, card});
    // Keep the dedicated, lightweight card path. Only pay for the model
    // if it failed, and verify all four sides again on the saved image.
    if (card && !result.frame) {
        const proposal = await pagePrediction(image,retry);
        if (proposal) result = await processImage({image, detail, hint, seed:proposal, card});
    }
    const { frame, turns, partial, contrast, lines, rules, profile } = result;
    let found = frame;
    for (let i = 0; i < turns && found; i++) found = rotateFrame(found);
    return {
        file, thumb:thumb.toDataURL('image/jpeg', .77), turns, autoTurns:turns, found, partial,
        aspect,
        corners:found?.corners || fullPage(), framing:found ? 'auto' : contrast ? 'full' : 'review',
        mode:'color', lines, rules, profile, flatten:!!(found?.curves || found?.mesh || lines),
    };
}

let worker, unavailable=false;
async function processImage(input) {
    // Wait for the module to actually load before transferring large buffers.
    // A worker blocked after construction should not cost us the photograph.
    if (!worker && !unavailable && window.Worker) {
        try {
            worker = new Worker(new URL('./worker.js', import.meta.url), { type:'module' });
            await new Promise((resolve,reject)=>{
                const timer=setTimeout(reject,6000);
                worker.onerror=event=>{ event.preventDefault(); clearTimeout(timer); reject(); };
                worker.onmessage=()=>{ clearTimeout(timer); resolve(); };
                worker.postMessage({boot:true});
            });
        } catch {
            worker?.terminate();
            worker=null;
            unavailable=true;
        }
    }
    if (!worker) {
        if (input.detail) return import('./analyse.js').then(m => m.analyse(input.image,input.detail,input.hint,input.seed,input.card));
        return import('./render.js').then(module => module.render(input));
    }
    return new Promise((resolve, reject) => {
        const timer = setTimeout(failed,input.hd ? 45000 : 20000);
        function failed(event) {
            event?.preventDefault();
            clearTimeout(timer);
            worker.terminate();
            worker = null;
            unavailable = true;
            reject(new WorkerStopped());
        }
        worker.onmessage = event => {
            clearTimeout(timer);
            worker.onmessage = worker.onmessageerror = worker.onerror = null;
            resolve(event.data);
        };
        worker.onmessageerror = worker.onerror = failed;
        const buffers = input.card && input.detail ? [] : [input.image.data.buffer];
        if (input.detail && !input.card) buffers.push(input.detail.data.buffer);
        try { worker.postMessage(input, buffers); }
        catch { failed(); }
    });
}

export function paint(page, target, correct, limit = 1100, original = false) {
    return recover(() => renderPhoto(page,target,correct,limit,original));
}

async function renderPhoto(page, target, correct, limit, original) {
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
    const crop = cropFrame(page);
    const { data, width, height, fold, crease, glare } = await processImage({
        image, corners:auto?.bounds || page.corners, margin:crop.margin, mode:page.mode, auto:!!auto, printed:!!auto?.printed,
        onColour:!!auto?.onColour, card:!!auto?.card, separate:!!auto?.separate,
        profile:page.restorePaper!==false ? availableProfile(page) : null,
        curves:page.flatten ? auto?.curves : null, mesh:page.flatten ? crop.mesh : null,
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

export async function identify(page, progress) {
    // Ruling is measured from the page itself, even if the handwriting
    // cannot be transcribed. No need to load OCR for this hint.
    if (page.framing==='auto' && page.found?.mesh) return 'Page lignée';
    const node = canvas(1,1);
    const reader = new Reader();
    let timer;
    try {
        // The soft portrait tone curve can hide small headings from OCR.
        // Use the print contrast for identification only. Keep preview
        // flags and the document prepared for export untouched.
        await paint({...page,profile:null,mode:page.found?.card ? 'original' : 'document'},node,true,1800);
        const tall = node.height>node.width*1.18;
        const sparse = page.framing==='auto' && !!page.found?.printed;
        const timeout = new Promise((_,reject)=>{
            timer=setTimeout(()=>reject(new ConversionError('La lecture prend trop de temps. Vérifiez la connexion puis réessayez.')),60000);
        });
        const read = async (second=false)=>{
            const words = await Promise.race([timeout,reader.scanWords(node,node,n=>progress(n,second),{
                sourceHeight:tall && !second ? Math.ceil(node.height*.52) : node.height,
                sparse:second ? !sparse : sparse,
            })]);
            return words.map(word=>word.text).join(' ');
        };
        const first=await read();
        const kind=documentKind(first);
        if (kind && kind!=='Formulaire Cerfa') return kind;
        progress(0,true);
        const full=await read(true);
        return documentKind(full) || (tall && documentKind(first+' '+full)) || kind;
    } catch (error) {
        if (error instanceof ConversionError) throw error;
        throw new ConversionError('Lecture indisponible. Vérifiez votre connexion et réessayez. Le téléchargement reste possible.');
    } finally { clearTimeout(timer); node.width=0; reader.close(); }
}

// The inline preview uses the corrected thumbnails. Only a download needs
// full-size originals, processed one at a time to keep mobile memory bounded.
async function drawSheet(pages, target, cardSize, dpi, progress) {
    const node = progress ? canvas(1,1) : new Image();
    const [w,h] = a4;
    target.width = Math.round(w*dpi/72);
    target.height = Math.round(h*dpi/72);
    const ctx = target.getContext('2d');
    ctx.scale(target.width/w,target.height/h);
    ctx.fillStyle = 'white';
    ctx.fillRect(0,0,w,h);
    ctx.imageSmoothingQuality = 'high';
    for (const [i,page] of pages.entries()) {
        if (progress) {
            progress(i+1);
            await paint(page,node,true,dpi === 300 ? hdLimit : 2100);
        } else {
            node.src = page.preview;
            await node.decode();
        }
        const box = faceBox(node.width,node.height,i,cardSize);
        ctx.drawImage(node,box.x,h-box.y-box.height,box.width,box.height);
        if (progress) node.width = 0;
    }
}

export async function previewSheet(pages, target, cardSize) {
    // Keep the previous preview intact if a replacement fails to decode.
    const sheet = canvas(1,1);
    await drawSheet(pages,sheet,cardSize,110);
    target.width = sheet.width;
    target.height = sheet.height;
    target.getContext('2d').drawImage(sheet,0,0);
    sheet.width = 0;
}

export async function exportPages(pages, pdf, hd, progress, searchable = false, cardSize = 0) {
    if (cardSize && pages.length!==2) throw new ConversionError('Ajoutez le recto et le verso pour créer la feuille A4.');
    if (cardSize && !pdf) {
        const sheet = canvas(1,1);
        try {
            await drawSheet(pages,sheet,cardSize,hd ? 300 : 150,progress);
            return { blob:await encodeImage(sheet,'jpg',.95), unreadable:[] };
        } finally { sheet.width = 0; }
    }
    const document = pdf ? await (await import('pdf-lib')).PDFDocument.create() : null;
    const sheet = cardSize ? document.addPage(a4) : null;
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
            const [width, height] = picture.width > picture.height ? [a4[1],a4[0]] : a4;
            const size = picture.scaleToFit(width, height);
            const box = sheet ? faceBox(picture.width,picture.height,i,cardSize) :
                { x:(width - size.width) / 2, y:(height - size.height) / 2, ...size };
            const target = sheet || document.addPage([width, height]);
            target.drawImage(picture,box);
            if (ocr) {
                progress(i + 1,0);
                const words = await ocr.add(target,node,box,value => progress(i + 1,value),page);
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
