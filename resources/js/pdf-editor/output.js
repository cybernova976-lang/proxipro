import {PDFDocument, degrees, drawImage} from 'pdf-lib';
import {cssFont} from './typography.js';

// Replace every intersecting pixel, including fractional edges. Never sample
// the previous ink to reconstruct a rule crossing the correction.
function erase(ctx, box, sx, sy) {
    const x = Math.floor(box.x * sx), y = Math.floor(box.y * sy);
    ctx.save();
    ctx.fillStyle = box.paper;
    ctx.fillRect(x, y, Math.ceil((box.x + box.w) * sx) - x, Math.ceil((box.y + box.h) * sy) - y);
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

function draw(ctx, edit, sx, sy) {
    if (edit.cover && !edit.source) erase(ctx, edit, sx, sy);
    ctx.save();
    ctx.scale(sx, sy);
    if (edit.graphic) {
        const {width, height} = edit.graphic;
        const ratio = Math.min(edit.w / width, edit.h / height);
        const w = width * ratio, h = height * ratio;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(edit.graphic, edit.x + (edit.w - w) / 2, edit.y + (edit.h - h) / 2, w, h);
    } else if (edit.text) {
        const {size, lines, baseline, start} = edit.layout;
        // Set the font at a large, stable size so preview and PDF don't round
        // small point sizes differently or apply browser minimum font sizes.
        ctx.translate(start, baseline);
        ctx.scale(size / 100, size / 100);
        ctx.font = cssFont(edit, 100);
        ctx.fillStyle = edit.color;
        if (edit.anchor?.spread) {
            ctx.strokeStyle = edit.color;
            ctx.lineWidth = edit.anchor.spread;
            ctx.lineJoin = 'round';
            lines.forEach((line, i) => ctx.strokeText(line, 0, i * 118));
        }
        lines.forEach((line, i) => ctx.fillText(line, 0, i * 118));
    }
    ctx.restore();
}

export function paint(canvas, edit) {
    const frame = edit.layout?.frame || edit;
    const scale = Math.min(6, 4096 / frame.w, 4096 / frame.h, Math.sqrt(4000000 / (frame.w * frame.h)));
    canvas.width = Math.max(1, Math.round(frame.w * scale));
    canvas.height = Math.max(1, Math.round(frame.h * scale));
    const sx = canvas.width / frame.w, sy = canvas.height / frame.h;
    const ctx = canvas.getContext('2d');
    ctx.translate(-frame.x * sx, -frame.y * sy);
    draw(ctx, edit, sx, sy);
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

// Only the final visible pixels enter this new document. Even an unmodified
// page can reference another page's scan, text layer, attachments or history.
// PDF.js already applies rotation, crop offsets and UserUnit to the viewport.
export async function editedPdf(reader, count, edits, progress = () => {}) {
    const doc = await PDFDocument.create();
    for (let i = 0; i < count; i++) {
        progress(i + 1, count);
        const {canvas, viewport} = await reader.editPage(i, true);
        try {
            const {width, height} = viewport;
            const ctx = canvas.getContext('2d');
            const sx = canvas.width / width, sy = canvas.height / height;
            for (const edit of edits) {
                if (edit.page !== i) continue;
                if (edit.source) erase(ctx, edit.source, sx, sy);
                draw(ctx, edit, sx, sy);
            }
            const image = await imageStream(doc, canvas, ctx);
            const page = doc.addPage([width, height]);
            const key = page.node.newXObject('Scan', doc.context.register(image));
            page.pushOperators(...drawImage(key, {x:0, y:0, width, height,
                rotate:degrees(0), xSkew:degrees(0), ySkew:degrees(0)}));
        } finally {
            canvas.width = canvas.height = 0;
        }
    }
    return doc.save();
}
