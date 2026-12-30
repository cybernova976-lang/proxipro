import {
    StandardFonts, TextRenderingMode, beginText, endText, pushGraphicsState, popGraphicsState,
    setFontAndSize, setTextMatrix, setTextRenderingMode, showText,
} from 'pdf-lib';
import { documentKind } from '../document-kind.js';
import { Reader, ConversionError } from '../pdf-word/reader.js';

// Keep the exact scan as the visible layer. Position each recognised word
// over the corrected image, including the margins added by the A4 layout.
export async function searchLayer(pdf) {
    const reader = new Reader();
    const font = await pdf.embedFont(StandardFonts.Helvetica);
    const characters = new Set(font.getCharacterSet());
    async function add(page, canvas, box, progress, source) {
        let words;
        try {
            words = await reader.scanWords(canvas,box,progress,{sparse:source.framing==='auto' && !!source.found?.printed});
        } catch {
            throw new ConversionError('Reconnaissance du texte indisponible. Réessayez ou décochez « Texte sélectionnable » pour télécharger le PDF.');
        }
        // A successful reading of the heading on a higher contrast copy
        // still applies when the softer full-page scan yields no type.
        source.kind = source.framing==='auto' && source.found?.mesh
            ? 'Page lignée' : documentKind(words.map(word=>word.text).join(' ')) ?? source.kind ?? null;
        const key = page.node.newFontDictionary(font.name,font.ref);
        page.pushOperators(pushGraphicsState(),beginText(),
            setTextRenderingMode(TextRenderingMode.Invisible),setFontAndSize(key,1));
        let count = 0;
        for (const word of words) {
            const text = [...word.text].filter(c => characters.has(c.codePointAt(0))).join('').trim();
            if (!text) continue;
            const scale = word.w / font.widthOfTextAtSize(text,1);
            if (!Number.isFinite(scale)) continue;
            page.pushOperators(setTextMatrix(scale,0,0,word.h,box.x+word.x,box.y+box.height-word.y),
                showText(font.encodeText(text)));
            count++;
        }
        page.pushOperators(endText(),popGraphicsState());
        return count;
    }
    return { add, close:() => reader.close() };
}
