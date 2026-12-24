import {PDFDocument, degrees, drawImage} from 'pdf-lib';
import {encodeImage} from '../image-export.js';
import {cssFont} from './typography.js';
import {printLetters} from './photo-letters.js';
import {paperTexture, textureMask} from './texture.js';

// Replace every intersecting pixel, including fractional edges. Never sample
// the previous ink to reconstruct a rule crossing the correction.
function erase(ctx, box, sx, sy) {
    const x = Math.floor(box.x * sx), y = Math.floor(box.y * sy);
    ctx.save();
    ctx.fillStyle = box.paper;
    const w = Math.ceil((box.x + box.w) * sx) - x, h = Math.ceil((box.y + box.h) * sy) - y;
    if (box.edge) {
        ctx.beginPath();
        ctx.moveTo(box.edge[0]*sx, y);
        ctx.lineTo(x+w, y);
        ctx.lineTo(x+w, y+h);
        ctx.lineTo(box.edge[1]*sx, y+h);
        ctx.clip();
    }
    ctx.fillRect(x, y, w, h);
    paperTexture(ctx, box, x, y, w, h);
    ctx.scale(sx, sy);
    ctx.beginPath();
    ctx.rect(box.x, box.y, box.w, box.h);
    ctx.clip();
    for (const rule of box.rules || []) {
        ctx.beginPath();
        ctx.setLineDash(rule.dotted ? [.8, Math.max(.6, rule.spacing - .8)] : []);
        ctx.lineWidth = rule.dotted ? .65 : .7;
        ctx.strokeStyle = '#565b62';
        if (rule.vertical) {
            ctx.moveTo(rule.pos, rule.start);
            ctx.lineTo(rule.pos, rule.end);
        } else {
            ctx.moveTo(rule.start, rule.pos);
            ctx.lineTo(rule.end, rule.pos);
        }
        ctx.stroke();
    }
    ctx.restore();
}

function lettering(ctx, edit) {
    const {size, baseline, start, continuation} = edit.layout;
    ctx.font = cssFont(edit, 100);
    ctx.fillStyle = edit.color;
    if (edit.guide) {
        ctx.font=cssFont(edit,size);
        ctx.textAlign='center';
        for (const [i,digit] of [...edit.layout.digits].entries()) {
            ctx.fillText(digit,edit.x+edit.guide.centers[i]*edit.w,baseline,edit.guide.pitch*edit.w);
        }
        return;
    }
    if (edit.layout.letters) return printLetters(ctx,edit);
    if(edit.tracking && 'letterSpacing' in ctx) ctx.letterSpacing=edit.tracking+'px';
    const lines = continuation ? [continuation.tail] : edit.layout.lines;
    ctx.translate(start, baseline);
    ctx.scale(size * (edit.widthFactor || 1) / 100, size * (edit.layout.capScale || 1) / 100);
    if (continuation) ctx.translate(continuation.offset, 0);
    if (edit.anchor?.spread) {
        ctx.strokeStyle = edit.color;
        // Compensate for small losses of fine strokes without changing the
        // saved style, even if a correction is opened repeatedly.
        const extra = edit.profile && edit.anchor.spread < .9
            ? Math.min(1,edit.texture/100)*Math.min(.22,edit.profile.x) : 0;
        ctx.lineWidth = edit.anchor.spread + extra;
        ctx.lineJoin = 'round';
        lines.forEach((line, i) => ctx.strokeText(line, 0, i * 118));
    }
    lines.forEach((line, i) => ctx.fillText(line, 0, i * 118));
}

function raster(frame, sx, sy) {
    const x = Math.floor(frame.x*sx), y = Math.floor(frame.y*sy);
    return {x, y, w:Math.ceil((frame.x+frame.w)*sx)-x, h:Math.ceil((frame.y+frame.h)*sy)-y};
}

function scannedText(ctx, edit, sx, sy) {
    const {x,y,w,h} = raster(edit.layout.frame, sx, sy);
    const layer = document.createElement('canvas');
    // Work in strips on large selections. Overlap covers the widest filter
    // radius so the strip boundaries never appear in the export.
    const step = Math.max(1, Math.floor(800000 / w));
    for (let row = 0; row < h; row += step) {
        const from = Math.max(0, row-15), count = Math.min(step, h-row);
        layer.width = w;
        layer.height = Math.min(h, row+count+15)-from;
        const ink = layer.getContext('2d', {willReadFrequently:true});
        ink.translate(-x, -y-from);
        ink.scale(sx,sy);
        lettering(ink,edit);
        const image = ink.getImageData(0,0,w,layer.height);
        textureMask(image,edit,sx,sy,x,y+from);
        ink.putImageData(image,0,0);
        ctx.drawImage(layer,0,row-from,w,count,x,y+row,w,count);
    }
    layer.width = layer.height = 0;
}

function draw(ctx, edit, sx, sy) {
    if (edit.cover && !edit.source && !edit.layout?.continuation) erase(ctx, edit, sx, sy);
    // Sampled contours already contain the original edge softness.
    if (edit.text && edit.profile && edit.texture && !(edit.layout.letters && edit.texture===100)) {
        scannedText(ctx,edit,sx,sy);
        return;
    }
    ctx.save();
    ctx.scale(sx, sy);
    if (edit.graphic) {
        const {width, height} = edit.graphic;
        const ratio = Math.min(edit.w / width, edit.h / height);
        const w = width * ratio, h = height * ratio;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(edit.graphic, edit.x + (edit.w - w) / 2, edit.y + (edit.h - h) / 2, w, h);
    } else if (edit.text) lettering(ctx,edit);
    ctx.restore();
}

export function paint(canvas, edit) {
    const frame = edit.layout?.frame || edit;
    if (edit.text && edit.profile) {
        const {sx,sy} = edit.profile;
        const {x,y,w,h} = raster(frame,sx,sy);
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.translate(-x,-y);
        draw(ctx,edit,sx,sy);
        return;
    }
    const scale = Math.min(6, 4096 / frame.w, 4096 / frame.h, Math.sqrt(4000000 / (frame.w * frame.h)));
    canvas.width = Math.max(1, Math.round(frame.w * scale));
    canvas.height = Math.max(1, Math.round(frame.h * scale));
    const sx = canvas.width / frame.w, sy = canvas.height / frame.h;
    const ctx = canvas.getContext('2d');
    ctx.translate(-frame.x * sx, -frame.y * sy);
    draw(ctx, edit, sx, sy);
}

// Only the original box is erased. In an extension of a photographed
// line the background remains visible through the gaps between glyphs.
// Use the very same softened ink and coordinates as the preview/export.
export function extensionInk(edit, layout, strip, sample) {
    const {sx,sy,left,top,w,h} = sample;
    const frame = layout.frame;
    const bounds = raster(frame,sx,sy);
    if (bounds.w*bounds.h > 800000 || bounds.w>5400 || bounds.h>5400) return null;
    const canvas = document.createElement('canvas');
    paint(canvas,{...edit,layout,cover:false});
    const shift = (frame.slope || 0)*(strip.x-frame.x)*sy;
    const data = canvas.getContext('2d').getImageData(left-bounds.x,Math.round(top-shift)-bounds.y,w,h).data;
    canvas.width = canvas.height = 0;
    return data;
}

// The UI positions its canvases with the same shear in CSS. Apply the
// transform only to the correction, independently for a moved source.
function onPage(ctx, box, sx, sy, render) {
    ctx.save();
    if (box.slope) ctx.transform(1,box.slope*sy/sx,0,1,0,-box.slope*box.x*sy);
    render(ctx,box,sx,sy);
    ctx.restore();
}

// Stream rows into the lossless RGB image. Keeping a full PNG, an uncompressed
// RGBA copy and pdf-lib's PNG decoder alive together exhausts mobile memory.
async function imageStream(doc, canvas, ctx) {
    const {width, height} = canvas;
    const rows = new ReadableStream({
        row: 0,
        pull(controller) {
            const count = Math.min(96, height - this.row);
            const {data} = ctx.getImageData(0, this.row, width, count);
            const rgb = new Uint8Array(width * count * 3);
            for (let i = 0, j = 0; i < data.length; i += 4) {
                rgb[j++] = data[i];
                rgb[j++] = data[i+1];
                rgb[j++] = data[i+2];
            }
            controller.enqueue(rgb);
            this.row += count;
            if (this.row === height) controller.close();
        },
    });
    const dictionary = {Type:'XObject', Subtype:'Image', Width:width, Height:height,
        BitsPerComponent:8, ColorSpace:'DeviceRGB'};
    const native = typeof CompressionStream !== 'undefined';
    const stream = native ? rows.pipeThrough(new CompressionStream('deflate')) : rows;
    const bytes = new Uint8Array(await new Response(stream).arrayBuffer());
    return native ? doc.context.stream(bytes, {...dictionary, Filter:'FlateDecode'})
        : doc.context.flateStream(bytes, dictionary);
}

export function renderEdits(canvas, viewport, edits, index) {
    const ctx = canvas.getContext('2d');
    const sx = canvas.width / viewport.width, sy = canvas.height / viewport.height;
    for (const edit of edits) {
        if (edit.page !== index) continue;
        if (edit.source) onPage(ctx,edit.source,sx,sy,erase);
        onPage(ctx,edit,sx,sy,draw);
    }
    return ctx;
}

// Build the visible photo once at working resolution, independently of zoom.
// The optional transparent layer always sits above text and logo corrections.
export function photoPixels(page, edits, layer) {
    if (edits.some(edit => edit.unfinished || edit.unconfirmed)) throw new Error('Brouillon à compléter.');
    const canvas = document.createElement('canvas');
    canvas.width = page.canvas.width;
    canvas.height = page.canvas.height;
    const ctx = canvas.getContext('2d', {alpha:true});
    ctx.drawImage(page.canvas, 0, 0);
    renderEdits(canvas, page.viewport, edits, 0);
    if (layer?.width) ctx.drawImage(layer, 0, 0);
    return canvas;
}

async function addPage(doc, canvas, {width, height}) {
    const image = await imageStream(doc, canvas, canvas.getContext('2d'));
    const page = doc.addPage([width, height]);
    const key = page.node.newXObject('Scan', doc.context.register(image));
    page.pushOperators(...drawImage(key, {x:0, y:0, width, height,
        rotate:degrees(0), xSkew:degrees(0), ySkew:degrees(0)}));
}

export async function editedPhoto(page, edits, layer, format) {
    const canvas = photoPixels(page, edits, layer);
    try {
        if (format === 'jpg' || format === 'pdf') {
            const ctx=canvas.getContext('2d');
            ctx.globalCompositeOperation='destination-over';
            ctx.fillStyle='#fff';
            ctx.fillRect(0,0,canvas.width,canvas.height);
        }
        if (format !== 'pdf') return await encodeImage(canvas, format);
        const doc = await PDFDocument.create();
        await addPage(doc, canvas, page.viewport);
        return new Blob([await doc.save()], {type:'application/pdf'});
    } finally {
        canvas.width = canvas.height = 0;
    }
}

// Only the final visible pixels enter this new document. Even an unmodified
// page can reference another page's scan, text layer, attachments or history.
// PDF.js already applies rotation, crop offsets and UserUnit to the viewport.
export async function editedPdf(reader, count, edits, progress = () => {}) {
    if (edits.some(edit => edit.unfinished || edit.unconfirmed)) throw new Error('Brouillon à compléter.');
    const doc = await PDFDocument.create();
    for (let i = 0; i < count; i++) {
        progress(i + 1, count);
        const {canvas, viewport} = await reader.editPage(i, true);
        try {
            renderEdits(canvas, viewport, edits, i);
            await addPage(doc, canvas, viewport);
        } finally {
            canvas.width = canvas.height = 0;
        }
    }
    return doc.save();
}
