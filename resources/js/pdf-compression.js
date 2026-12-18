import { PDFArray, PDFDocument, PDFDict, PDFName, PDFNumber, PDFRawStream } from 'pdf-lib';
import { encodeImage } from './image-export.js';
import { ConversionError } from './pdf-word/reader.js';

const key = name => PDFName.of(name);
const hasAny = (dict, names) => names.some(name => dict.has(key(name)));

// Only handle independent, opaque 8-bit RGB images. Masks, special colour spaces,
// custom decoding and other filters must stay attached to their original pixels.
function imageSpec(dict) {
    if (dict.get(key('Subtype')) !== key('Image') || dict.get(key('ColorSpace')) !== key('DeviceRGB')
        || dict.get(key('BitsPerComponent'))?.asNumber?.() !== 8
        || hasAny(dict, ['Mask','SMask','ImageMask','Decode','DecodeParms','F','Alternates'])) return null;
    let filter = dict.get(key('Filter'));
    if (filter instanceof PDFArray && filter.size() === 1) filter = filter.get(0);
    const width = dict.get(key('Width'))?.asNumber?.();
    const height = dict.get(key('Height'))?.asNumber?.();
    if (!Number.isInteger(width) || !Number.isInteger(height) || width <= 0 || height <= 0) return null;
    if (filter === key('DCTDecode') && width * height <= 40000000) return {width, height, jpeg:true};
    if (filter === key('FlateDecode') && typeof DecompressionStream !== 'undefined' && width * height <= 10000000) {
        return {width, height, jpeg:false};
    }
    return null;
}

// Decode plain RGB scan data within a fixed pixel budget. Never inflate an
// arbitrary-length stream or accept extra data, predictors or partial rows.
async function decodeRgb(input, width, height) {
    const data = new ImageData(width, height);
    const reader = input.stream().pipeThrough(new DecompressionStream('deflate')).getReader();
    let pos = 0;
    try {
        while (true) {
            const {done, value} = await reader.read();
            if (done) break;
            for (const byte of value) {
                if (pos >= data.data.length) return null;
                data.data[pos++] = byte;
                if (pos % 4 === 3) data.data[pos++] = 255;
            }
        }
        return pos === data.data.length ? createImageBitmap(data) : null;
    } finally { await reader.cancel(); }
}

async function shrinkImage(stream, {width, height, jpeg}, settings) {
    const scale = Math.min(1, settings.edge / Math.max(width, height), Math.sqrt(10000000 / (width * height)));
    const input = new Blob([stream.contents], {type:jpeg ? 'image/jpeg' : 'application/octet-stream'});
    const bitmap = jpeg ? await createImageBitmap(input, {imageOrientation:'none'}) : await decodeRgb(input, width, height);
    if (!bitmap) return null;
    const canvas = document.createElement('canvas');
    try {
        if (bitmap.width !== width || bitmap.height !== height) return null;
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(height * scale));
        const ctx = canvas.getContext('2d', {alpha:false});
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const output = await encodeImage(canvas, 'jpg', settings.quality);
        if (output.size >= stream.contents.length) return null;
        const dict = stream.dict.clone();
        dict.set(key('Filter'), key('DCTDecode'));
        dict.set(key('Width'), PDFNumber.of(canvas.width));
        dict.set(key('Height'), PDFNumber.of(canvas.height));
        dict.delete(key('DL'));
        return PDFRawStream.of(dict, new Uint8Array(await output.arrayBuffer()));
    } finally {
        bitmap.close();
        canvas.width = canvas.height = 0;
    }
}

export async function optimizePdf(file, settings, progress) {
    const doc = await PDFDocument.load(await file.arrayBuffer(), {updateMetadata:false, throwOnInvalidObject:true});
    const objects = doc.context.enumerateIndirectObjects();
    const signed = objects.some(([,obj]) => obj instanceof PDFDict &&
        (obj.has(key('ByteRange')) || obj.get(key('Type')) === key('Sig') || obj.get(key('Type')) === key('DocTimeStamp')));
    if (signed) throw new ConversionError('Signature numérique détectée. Gardez l’original signé. Pour une copie de lecture, choisissez « Légère » puis « Créer une copie en images » dans les options PDF.');

    // Replacing a stream at its existing reference keeps the text layer, links,
    // fields, graphics and positions, even when several pages share an image.
    let changed = 0;
    const images = [];
    for (const [ref, stream] of objects) {
        if (!(stream instanceof PDFRawStream) || stream.contents.length <= 4096) continue;
        const spec = imageSpec(stream.dict);
        if (spec) images.push({ref,stream,spec});
    }
    if (!settings.original) {
        for (const [i, {ref,stream,spec}] of images.entries()) {
            progress(i + 1, images.length);
            const replacement = await shrinkImage(stream, spec, settings).catch(() => null);
            if (replacement) {
                doc.context.assign(ref, replacement);
                changed++;
            }
        }
    }
    const bytes = await doc.save({useObjectStreams:true, updateFieldAppearances:false, addDefaultPage:false});
    return {blob:new Blob([bytes], {type:'application/pdf'}), changed, eligibleImages:images.length};
}
