import { copyFileSync, cpSync, mkdirSync, readFileSync, readdirSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';

// Keep worker dependencies on this origin. The PDF and OCR workers resolve
// related filenames themselves, so Vite must not rename those individual files.
export function preparePdfTools() {
    const root = fileURLToPath(new URL('../', import.meta.url));
    const deps = join(root, 'node_modules');
    const id = createHash('sha256')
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
    copy('tesseract.js/dist/worker.min.js', 'ocr.worker.js');
    copy('tesseract.js/dist/worker.min.js.LICENSE.txt', 'ocr.worker.js.LICENSE.txt');
    for (const name of readdirSync(join(deps, 'tesseract.js-core'))) {
        if (name.endsWith('-lstm.wasm.js')) copy('tesseract.js-core/' + name, name);
    }
    for (const lang of ['fra', 'eng']) {
        const name = lang + '.traineddata.gz';
        copy('@tesseract.js-data/' + lang + '/4.0.0_best_int/' + name, name);
    }
    for (const lib of ['pdfjs-dist', 'tesseract.js', 'tesseract.js-core', 'docx']) {
        copy(lib + (lib === 'tesseract.js' ? '/LICENSE.md' : '/LICENSE'), lib + '-LICENSE.txt');
    }
    return '/pdf-tools/' + id;
}
