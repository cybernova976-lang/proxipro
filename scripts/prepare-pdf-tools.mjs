import { copyFileSync, cpSync, mkdirSync, readFileSync, readdirSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

// Keep worker dependencies on this origin. The PDF and OCR workers resolve
// related filenames themselves, so Vite must not rename those individual files.
export function preparePdfTools() {
    const root = fileURLToPath(new URL('../', import.meta.url));
    const deps = join(root, 'node_modules');
    const handwriting = join(root, 'resources/pdf-models/handwriting');
    const cutout = join(root, 'resources/pdf-models/cutout');
    const scanner = join(root, 'resources/pdf-models/scanner');
    const id = createHash('sha256')
        .update(readFileSync(join(scanner, 'gate.onnx')))
        .update(readFileSync(join(cutout, 'u2netp.onnx')))
        .update(readFileSync(join(handwriting, 'htr-small-fp32.onnx')))
        .update(readFileSync(join(handwriting, 'codec.json')))
        .update(readFileSync(join(root, 'package-lock.json')))
        .update(readFileSync(fileURLToPath(import.meta.url))).digest('hex').slice(0, 12);
    const dir = join(root, 'public/pdf-tools', id);
    mkdirSync(dir, { recursive: true });
    const copy = (from, to) => copyFileSync(join(deps, from), join(dir, to));

    for (const folder of ['cmaps', 'standard_fonts', 'wasm', 'iccs']) {
        cpSync(join(deps, 'pdfjs-dist', folder), join(dir, folder), { recursive: true });
    }
    copy('pdfjs-dist/legacy/build/pdf.min.mjs', 'pdf.js');
    copy('pdfjs-dist/legacy/build/pdf.worker.min.mjs', 'pdf.worker.js');
    cpSync(handwriting, join(dir, 'handwriting'), {recursive:true});
    cpSync(cutout, join(dir, 'cutout'), {recursive:true});
    cpSync(scanner, join(dir, 'scanner'), {recursive:true});
    for (const file of ['ort.wasm.min.mjs', 'ort-wasm-simd-threaded.mjs', 'ort-wasm-simd-threaded.wasm']) {
        copy('onnxruntime-web/dist/' + file, file.replace(/\.mjs$/, '.js'));
    }
    copy('tesseract.js/dist/worker.min.js', 'ocr.worker.js');
    copy('tesseract.js/dist/worker.min.js.LICENSE.txt', 'ocr.worker.js.LICENSE.txt');
    for (const name of readdirSync(join(deps, 'tesseract.js-core'))) {
        if (name.endsWith('-lstm.wasm.js')) copy('tesseract.js-core/' + name, name);
    }
    for (const lang of ['fra', 'eng']) {
        const name = lang + '.traineddata.gz';
        copy('@tesseract.js-data/' + lang + '/4.0.0_best_int/' + name, name);
    }
    for (const lib of ['pdfjs-dist', 'tesseract.js', 'tesseract.js-core', 'docx', 'fflate']) {
        copy(lib + (lib === 'tesseract.js' ? '/LICENSE.md' : '/LICENSE'), lib + '-LICENSE.txt');
    }
    for (const lib of ['ooxml', 'ooxml-legacy-office']) {
        copy('@silurus/' + lib + '/LICENSE', lib + '-LICENSE.txt');
        copy('@silurus/' + lib + '/THIRD_PARTY_NOTICES.md', lib + '-NOTICES.txt');
    }
    return '/pdf-tools/' + id;
}
