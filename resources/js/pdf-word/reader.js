import { readLayout, tsvWords } from './layout.js';
import { findTables } from './tables.js';

const maxPixels = 5_500_000;
const maxBytes = 20 * 1024 * 1024;

export class ConversionError extends Error {}

export async function inspect(file, allowWebp = false) {
    if (!file?.size) throw new ConversionError('Le fichier est vide. Choisissez un document lisible.');
    if (file.size > maxBytes) throw new ConversionError('Ce fichier dépasse 20 Mo. Choisissez un document plus léger.');
    const bytes = new Uint8Array(await file.slice(0, 1024).arrayBuffer());
    if (allowWebp && String.fromCharCode(...bytes.slice(0, 4)) === 'RIFF'
        && String.fromCharCode(...bytes.slice(8, 12)) === 'WEBP') return 'webp';
    if (new TextDecoder().decode(bytes).includes('%PDF-')) return 'pdf';
    if (bytes[0] === 255 && bytes[1] === 216 && bytes[2] === 255) return 'jpg';
    if (bytes[0] === 137 && bytes[1] === 80 && bytes[2] === 78 && bytes[3] === 71) return 'png';
    throw new ConversionError('Choisissez un PDF ou une photo JPG ou PNG.');
}

function nativeLines(content, viewport) {
    const words = [];
    for (const item of content.items) {
        if (!item.str?.trim() || !item.width || !item.height) continue;
        const [x,bottom] = viewport.convertToViewportPoint(item.transform[4], item.transform[5]);
        const h = item.height * viewport.scale;
        words.push({ x, y: bottom - h, w: item.width * viewport.scale, h, text: item.str.trim(), confidence: 100 });
    }
    return readLayout(words, viewport.width, viewport.height);
}

export class Reader {
    #assets = new URL(__PDF_ASSETS__, location.origin).href;
    #task;
    #pdf;
    #photo;
    #worker;
    #progress;
    #abort = new AbortController();
    rotations = [];
    get signal() { return this.#abort.signal; }

    async open(file, maxPages = 20) {
        const type = await inspect(file);
        this.signal.throwIfAborted();
        if (type !== 'pdf') {
            const image = new Image();
            const url = URL.createObjectURL(file);
            try {
                image.src = url;
                await image.decode();
                this.signal.throwIfAborted();
                if (image.naturalWidth * image.naturalHeight > 40_000_000) {
                    throw new ConversionError('Cette image est trop grande. Réduisez sa résolution sous 40 mégapixels.');
                }
                this.#photo = image;
            } finally { URL.revokeObjectURL(url); }
        } else {
            const assets = this.#assets;
            const pdfjs = await import(/* @vite-ignore */ assets + '/pdf.js');
            pdfjs.GlobalWorkerOptions.workerSrc = assets + '/pdf.worker.js';
            const data = await file.arrayBuffer();
            this.signal.throwIfAborted();
            this.#task = pdfjs.getDocument({
                data, isEvalSupported: false, enableXfa: false, maxImageSize: 40_000_000,
                wasmUrl: assets + '/wasm/', standardFontDataUrl: assets + '/standard_fonts/',
                cMapUrl: assets + '/cmaps/', cMapPacked: true, iccUrl: assets + '/iccs/',
            });
            this.#pdf = await this.#task.promise;
        }
        const count = this.#pdf?.numPages ?? 1;
        if (count > maxPages) throw new ConversionError('Ce PDF dépasse ' + maxPages + ' pages. Divisez-le en plusieurs fichiers.');
        this.rotations = Array(count).fill(0);
        return count;
    }

    async #draw(i, canvas, preview, editing = false, dpi = 300, highDefinition = false) {
        const page = await this.#pdf?.getPage(i + 1);
        this.signal.throwIfAborted();
        const rotation = (this.rotations[i] + (page?.rotate || 0)) % 360;
        let width, height;
        if (page) {
            ({width, height} = page.getViewport({scale: 1, rotation}));
        } else {
            ({ naturalWidth: width, naturalHeight: height } = this.#photo);
            if (rotation % 180) [width,height] = [height,width];
        }
        if (!(width > 0 && height > 0)) throw new ConversionError('Cette page a des dimensions invalides.');
        // Measure scan edges at export resolution to avoid adding a second
        // resize blur to the preview and to the estimated letter profile.
        // A photo has pixels, but no reliable physical page size. Preserve
        // its proportions, cap its long edge at A4 and never upscale it.
        const pageScale = page || !editing ? 1 : Math.min(1, 842 / Math.max(width,height));
        const hd=highDefinition && !page;
        const scale = editing
            ? Math.min(page ? dpi / 72 : 1, (hd?8192:5400) / Math.max(width,height), Math.sqrt((hd?16_000_000:10_000_000) / (width * height)))
            : Math.min(preview ? 1500/Math.max(width,height) : 3600/Math.max(width,height),
                Math.sqrt(maxPixels / (width * height)), page ? 4 : 2);
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        // Only the photo editor keeps the alpha channel. Document scans and
        // OCR previews continue to use white paper.
        const ctx = canvas.getContext('2d', {alpha: editing && !page, willReadFrequently: editing});
        if (page) {
            await page.render({
                canvasContext: ctx, viewport: page.getViewport({ scale, rotation }),
                transform: editing ? [canvas.width/(width*scale),0,0,canvas.height/(height*scale),0,0] : null,
                annotationMode: editing ? 1 : 0, background: '#fff',
            }).promise;
            page.cleanup();
        } else {
            if (!editing) {
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
            }
            ctx.save();
            ctx.translate(canvas.width/2, canvas.height/2);
            ctx.rotate(rotation * Math.PI / 180);
            const w = rotation % 180 ? canvas.height : canvas.width;
            const h = rotation % 180 ? canvas.width : canvas.height;
            ctx.drawImage(this.#photo, -w/2, -h/2, w, h);
            ctx.restore();
        }
        this.signal.throwIfAborted();
        return page?.getViewport({scale: 1, rotation}) ?? {width:width*pageScale, height:height*pageScale};
    }

    // The single-image editor owns the rendered bitmap from here on.
    // OCR only needs cropped canvases. PDF and conversion readers keep their source.
    async editPhoto(highDefinition) {
        const image=this.#photo;
        const canvas=document.createElement('canvas');
        const viewport=await this.#draw(0,canvas,false,true,300,highDefinition);
        canvas.setAttribute('aria-label','Photo');
        const originalSize=[image.naturalWidth,image.naturalHeight];
        this.#photo=null;
        return {canvas,viewport,originalSize};
    }

    async editPage(i, exporting = false, dpi = 300) {
        const canvas = document.createElement('canvas');
        const viewport = await this.#draw(i, canvas, false, true, dpi);
        if (!exporting) canvas.setAttribute('aria-label', this.#photo ? 'Photo' : 'Page ' + (i + 1) + ' du PDF');
        return {canvas, viewport};
    }

    // Reserve the correct space for mixed sizes and rotations without rasterizing pages.
    async pageView(i) {
        const page=await this.#pdf.getPage(i+1);
        this.signal.throwIfAborted();
        const view=page.getViewport({scale:1,rotation:(this.rotations[i]+page.rotate)%360});
        if (!(view.width>0 && view.height>0)) throw new ConversionError('Cette page a des dimensions invalides.');
        return view;
    }

    async thumbnail(i) {
        if (this.#photo) {
            const {naturalWidth:w,naturalHeight:h}=this.#photo;
            const scale=Math.min(1,260/Math.max(w,h));
            const canvas=document.createElement('canvas');
            canvas.width=Math.max(1,Math.round(w*scale));
            canvas.height=Math.max(1,Math.round(h*scale));
            const ctx=canvas.getContext('2d');
            ctx.fillStyle='#fff';
            ctx.fillRect(0,0,canvas.width,canvas.height);
            ctx.drawImage(this.#photo,0,0,canvas.width,canvas.height);
            return {canvas,view:{width:w,height:h}};
        }
        const page=await this.#pdf.getPage(i+1);
        this.signal.throwIfAborted();
        const view=page.getViewport({scale:1});
        const viewport=page.getViewport({scale:260/Math.max(view.width,view.height)});
        const canvas=document.createElement('canvas');
        canvas.width=Math.min(260,Math.ceil(viewport.width));
        canvas.height=Math.min(260,Math.ceil(viewport.height));
        await page.render({canvasContext:canvas.getContext('2d'),viewport,annotationMode:1}).promise;
        page.cleanup();
        return {canvas,view};
    }

    // On a reopened form, restore the printed background underneath existing
    // comb values. Keep other widgets (including read-only ones) on the canvas.
    async clearFieldPixels(i,canvas,viewport,boxes) {
        const page=await this.#pdf.getPage(i+1);
        const sx=canvas.width/viewport.width, sy=canvas.height/viewport.height;
        const paper=document.createElement('canvas');
        paper.width=canvas.width;
        paper.height=canvas.height;
        await page.render({canvasContext:paper.getContext('2d'),viewport,
            transform:[sx,0,0,sy,0,0],annotationMode:2,background:'#fff'}).promise;
        const ctx=canvas.getContext('2d');
        for (const {x,y,w,h} of boxes) {
            const rect=[Math.floor(x*sx),Math.floor(y*sy),Math.ceil(w*sx)+1,Math.ceil(h*sy)+1];
            ctx.drawImage(paper,...rect,...rect);
        }
        paper.width=paper.height=0;
        page.cleanup();
    }

    // Keep the original runs for field detection and selectable text in the form filler.
    async formLabels(index, viewport) {
        if (!this.#pdf) return [];
        const page = await this.#pdf.getPage(index + 1);
        const {items,styles} = await page.getTextContent();
        this.signal.throwIfAborted();
        return items.filter(item => item.str?.trim() && item.width && item.height).map(item => {
            const [x,y] = viewport.convertToViewportPoint(item.transform[4], item.transform[5]);
            const angle=viewport.rotation - Math.atan2(item.transform[1],item.transform[0])*180/Math.PI;
            return {x,y,w:item.width*viewport.scale,h:item.height*viewport.scale,text:item.str,
                angle,ascent:styles[item.fontName]?.ascent,serif:styles[item.fontName]?.fontFamily==='serif'};
        });
    }

    // Only run OCR at the user's request. Recognize the original page, without answers.
    async formWords(canvas, viewport, progress) {
        try { return await this.scanWords(canvas, viewport, progress); }
        finally { this.stopOcr(); }
    }

    // The scanner reuses one local worker across all pages in a PDF.
    async scanWords(canvas, viewport, progress, { sourceHeight = canvas.height, sparse = false } = {}) {
        this.#progress=progress;
        const image=document.createElement('canvas');
        const ratio=Math.min(1,2400/Math.max(canvas.width,canvas.height));
        image.width=Math.max(1,Math.round(canvas.width*ratio));
        image.height=Math.max(1,Math.round(sourceHeight*ratio));
        image.getContext('2d').drawImage(canvas,0,0,canvas.width,sourceHeight,0,0,image.width,image.height);
        try {
            const worker=await this.#ocr('fra');
            // PSM 11 reads isolated labels in posters and illustrated sheets.
            const options = sparse ? {tessedit_pageseg_mode:'11'} : {};
            const result=await worker.recognize(image,options, {tsv:true});
            const dx=viewport.width/image.width, dy=viewport.height*sourceHeight/canvas.height/image.height;
            return tsvWords(result.data.tsv).filter(t=>t.confidence>=25).map(t=>({
                text:t.text,x:t.x*dx,y:(t.y+t.h)*dy,w:t.w*dx,h:t.h*dy,ascent:1,angle:0,
            }));
        } finally {
            image.width=image.height=0;
        }
    }

    // Only read a selected crop when suggesting text in the scan editor.
    async suggest(crop, multiline, singleCharacter = false) {
        this.#progress = () => {};
        const worker = await this.#ocr('fra');
        this.signal.throwIfAborted();
        const mode = singleCharacter && !multiline ? '10' : multiline ? '6' : '7';
        const result = await worker.recognize(crop, {tessedit_pageseg_mode: mode}, {text: true});
        this.signal.throwIfAborted();
        return {text:result.data.text.trim(), confidence:result.data.confidence};
    }

    async preview(i) {
        const canvas = document.createElement('canvas');
        await this.#draw(i, canvas, true);
        canvas.setAttribute('aria-label', 'Document original, page ' + (i + 1));
        return canvas;
    }

    async #ocr(language) {
        if (this.#worker) return this.#worker;
        const { createWorker, OEM, PSM } = await import('tesseract.js');
        this.signal.throwIfAborted();
        const assets = this.#assets;
        // Some Tesseract versions report a failed language download only
        // through errorHandler. Never leave the UI waiting for initialization.
        let fail;
        const failed = new Promise((_,reject)=>{ fail=reject; });
        const initializing = createWorker(language, OEM.LSTM_ONLY, {
            workerPath: assets + '/ocr.worker.js', corePath: assets, langPath: assets,
            workerBlobURL: false, cacheMethod: 'none',
            logger: ({status, progress}) => {
                if (!this.signal.aborted && status === 'recognizing text') this.#progress(progress);
            },
            errorHandler: () => fail(new ConversionError('Impossible de charger la lecture de texte.')),
        });
        const worker = await Promise.race([initializing,failed]);
        if (this.signal.aborted) {
            await worker.terminate();
            this.signal.throwIfAborted();
        }
        this.#worker = worker;
        await worker.setParameters({tessedit_pageseg_mode: PSM.AUTO, user_defined_dpi: '260'});
        return worker;
    }

    async read(i, language, forceOcr, progress) {
        this.#progress = progress;
        const page = await this.#pdf?.getPage(i+1);
        this.signal.throwIfAborted();
        if (page && !forceOcr && !this.rotations[i]) {
            const viewport = page.getViewport({scale: 1});
            const content = await page.getTextContent();
            const lines = nativeLines(content, viewport);
            const text = lines.map(l => l.text).join('\n');
            if (text.trim().length >= 40 && !text.includes('\uFFFD')) {
                page.cleanup();
                return {text, lines, native: true, landscape: viewport.width > viewport.height};
            }
        }
        const canvas = document.createElement('canvas');
        try {
            await this.#draw(i, canvas, false);
            const worker = await this.#ocr(language);
            const result = await worker.recognize(canvas, {rotateAuto: true}, {tsv: true, text: true});
            this.signal.throwIfAborted();
            const rules = Math.abs(result.data.rotateRadians) > .01 ? [] : findTables(canvas);
            const lines = readLayout(tsvWords(result.data.tsv), canvas.width, canvas.height, rules);
            const text = lines.map(l => l.text).join('\n') || result.data.text.trim();
            return {text, lines, native: false, landscape: canvas.width > canvas.height};
        } finally {
            canvas.width = canvas.height = 0;
        }
    }

    stopOcr() {
        this.#worker?.terminate();
        this.#worker = null;
    }

    close() {
        this.#abort.abort();
        this.stopOcr();
        this.#task?.destroy().catch(() => {});
        this.#pdf = this.#photo = null;
    }
}
