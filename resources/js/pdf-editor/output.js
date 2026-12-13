import {
    PDFDocument, StandardFonts, degrees, rgb, pushGraphicsState, popGraphicsState, clip, rectangle, endPath,
} from 'pdf-lib';

const faces = {
    sans: [StandardFonts.Helvetica, StandardFonts.HelveticaBold, 'Arial, sans-serif'],
    serif: [StandardFonts.TimesRoman, StandardFonts.TimesRomanBold, '"Times New Roman", serif'],
    mono: [StandardFonts.Courier, StandardFonts.CourierBold, '"Courier New", monospace'],
};
const metrics = new Map();

function fontFor(edit) {
    return faces[edit.family][Number(edit.bold)];
}

function cssFont(edit, size) {
    return (edit.bold ? 'bold ' : '') + size + 'px ' + faces[edit.family][2];
}

export function prepare(edit, ctx) {
    const lines = edit.text.replace(/\t/g, '    ').split(/\r?\n/);
    const name = fontFor(edit);
    const font = metrics.get(name);
    let width = 0, up = 0, down = 0, vector = true;
    ctx.font = cssFont(edit, 100);
    for (const line of lines) {
        const measured = ctx.measureText(line);
        up = Math.max(up, measured.actualBoundingBoxAscent);
        down = Math.max(down, measured.actualBoundingBoxDescent);
        width = Math.max(width, measured.width);
        try {
            // drawText writes glyphs without pair kerning.
            let advance = 0;
            for (const letter of line) advance += font.widthOfTextAtSize(letter, 100);
            width = Math.max(width, advance);
        } catch {
            // Characters outside WinAnsi are drawn in a transparent local bitmap.
            vector = false;
        }
    }
    const pad = Math.min(1.25, edit.w * .04, edit.h * .07);
    const height = up + down + (lines.length - 1) * 118;
    const size = Math.min(edit.size, 100 * (edit.w - 2 * pad) / Math.max(1, width),
        100 * (edit.h - 2 * pad) / Math.max(1, height));
    const baseline = (edit.h - height * size / 100) / 2 + up * size / 100;
    return {size, lines, vector, baseline, pad};
}

export async function initializeFonts() {
    if (metrics.size) return;
    const doc = await PDFDocument.create();
    for (const [normal, bold] of Object.values(faces)) {
        for (const name of [normal, bold]) metrics.set(name, doc.embedStandardFont(name));
    }
}

// Paint only the selection. Leaving the underlying image intact avoids an image
// resample or JPEG generation loss. This is deliberately not a redaction tool.
export function paint(canvas, edit, layout) {
    const scale = Math.min(6, 4096 / edit.w, 4096 / edit.h, Math.sqrt(4000000 / (edit.w * edit.h)));
    canvas.width = Math.max(1, Math.round(edit.w * scale));
    canvas.height = Math.max(1, Math.round(edit.h * scale));
    const ctx = canvas.getContext('2d');
    ctx.scale(canvas.width / edit.w, canvas.height / edit.h);
    if (edit.cover) {
        ctx.fillStyle = edit.paper;
        ctx.fillRect(0, 0, edit.w, edit.h);
    }
    ctx.font = cssFont(edit, layout.size);
    ctx.fillStyle = edit.color;
    layout.lines.forEach((line, i) => {
        ctx.fillText(line, layout.pad, layout.baseline + i * layout.size * 1.18, edit.w - 2 * layout.pad);
    });
}

function pdfColor(hex) {
    const [r, g, b] = hex.slice(1).match(/../g).map(s => parseInt(s, 16) / 255);
    return rgb(r, g, b);
}

// PDF.js includes CropBox offsets, rotation and UserUnit in the inverse transform.
export function placement(viewport, box) {
    const [x, y] = viewport.convertToPdfPoint(box.x, box.y + box.h);
    const [endX, endY] = viewport.convertToPdfPoint(box.x + box.w, box.y);
    const [ux, uy] = viewport.convertToPdfPoint(box.x + 1, box.y + box.h);
    const unit = Math.hypot(ux - x, uy - y);
    const bounds = [Math.min(x, endX), Math.min(y, endY), Math.abs(endX - x), Math.abs(endY - y)];
    const options = {x, y, width: box.w * unit, height: box.h * unit, rotate: degrees(viewport.rotation)};
    return {options, bounds, unit};
}

export async function editedPdf(original, edits, viewports) {
    const doc = await PDFDocument.load(original, {updateMetadata: false});
    const fonts = new Map();
    for (const edit of edits) {
        const page = doc.getPage(edit.page);
        const viewport = viewports.get(edit.page);
        const {options, bounds, unit} = placement(viewport, edit);
        const {vector, size, lines, baseline, pad} = edit.layout;
        page.pushOperators(pushGraphicsState(), rectangle(...bounds), clip(), endPath());
        if (!vector) {
            const canvas = document.createElement('canvas');
            paint(canvas, edit, edit.layout);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
            page.drawImage(await doc.embedPng(await blob.arrayBuffer()), options);
            canvas.width = canvas.height = 0;
        } else {
            if (edit.cover) page.drawRectangle({...options, color: pdfColor(edit.paper), borderWidth: 0});
            const name = fontFor(edit);
            if (!fonts.has(name)) fonts.set(name, doc.embedStandardFont(name));
            lines.forEach((line, index) => {
                if (!line) return;
                const [x, y] = viewport.convertToPdfPoint(edit.x + pad, edit.y + baseline + index * 1.18 * size);
                page.drawText(line, {x, y, size: size * unit, font: fonts.get(name),
                    color: pdfColor(edit.color), rotate: options.rotate});
            });
        }
        page.pushOperators(popGraphicsState());
    }
    return doc.save({updateFieldAppearances: false, useObjectStreams: false});
}
