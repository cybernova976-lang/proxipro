import {
    AlignmentType, BorderStyle, Document, LineRuleType, Packer, PageOrientation, Paragraph,
    Table, TableCell, TableRow, Tab, TextRun, WidthType,
} from 'docx';
import { structure } from './layout.js';

const margin = 820;
const rule = { style: BorderStyle.SINGLE, size: 5, color: 'BAC4CF' };

function paragraph(text, size, lang, {centered, heading, before = 0, after = 0} = {}) {
    const children = [];
    for (const part of text.split('\t')) {
        if (children.length) children.push(new TextRun({children: [new Tab()]}));
        children.push(new TextRun({text: part, font: 'Calibri', size, bold: !!heading, language: {value: lang}}));
    }
    return new Paragraph({
        children, alignment: centered ? AlignmentType.CENTER : AlignmentType.LEFT,
        spacing: {before, after, line: 250, lineRule: LineRuleType.AUTO},
        keepNext: false, widowControl: false,
    });
}

function grid(block, size, lang, width, spacious) {
    const stops = [0, ...block.columns.slice(1).map(x => (x - block.columns[0]) / (1 - block.columns[0])), 1];
    const columnWidths = block.columns.map((_,i) => Math.round(width * (stops[i+1] - stops[i])));
    return new Table({
        width: { size: width, type: WidthType.DXA }, columnWidths,
        margins: {top: spacious ? 108 : 30, bottom: spacious ? 108 : 30, left: 65, right: 65},
        borders: {top: rule, bottom: rule, left: rule, right: rule, insideHorizontal: rule, insideVertical: rule},
        rows: block.table.map(row => new TableRow({
            children: row.map((text,i) => new TableCell({
                width: { size: columnWidths[i], type: WidthType.DXA },
                children: text.split('\n').map(s => paragraph(s, size, lang)),
            })),
        })),
    });
}

function section(page, lang) {
    const w = page.landscape ? 16838 : 11906;
    const h = page.landscape ? 11906 : 16838;
    const width = w - margin * 2;
    const blocks = structure(page);
    const lineCount = page.text.split('\n').length;
    const compact = lineCount > 34;
    const spacious = lineCount < 24 && !page.landscape;
    const cap = Math.max(16, Math.min(24, Math.floor((h - 2*margin) / (Math.max(1,lineCount) * 18))));
    const children = [];
    let previous;
    for (const [i,block] of blocks.entries()) {
        const {line} = block;
        if (block.table) {
            children.push(grid(block, Math.min(spacious ? 22 : 20, cap), lang, width, spacious));
            previous = null;
            continue;
        }
        // OCR boxes give the ink height, not the font size. Clamp outliers
        // (e.g. handwritten text) and keep the result legible on A4.
        const estimate = line ? Math.round(line.h * h / 7.3) : 22;
        const size = line?.heading ? Math.min(spacious ? 44 : cap+5, Math.max(22, estimate)) :
            Math.min(cap, Math.max(compact ? 17 : spacious ? 22 : 19, estimate));
        const gap = previous && line ? (line.y - previous.y - previous.h) * h : 0;
        const before = !previous ? (spacious && blocks[i-1]?.table ? 500 : 0) :
            Math.max(0, Math.min(compact ? 75 : spacious ? 1800 : 460, Math.round(gap - 85)));
        const after = spacious && blocks[i+1]?.table ? 500 : 0;
        children.push(paragraph(block.text, size, lang, {...line, before, after}));
        previous = line;
    }
    if (!children.length || children.at(-1) instanceof Table) children.push(new Paragraph({}));
    return {
        properties: {page: {
            size: { width: 11906, height: 16838, orientation: page.landscape ? PageOrientation.LANDSCAPE : PageOrientation.PORTRAIT },
            margin: {top: margin, right: margin, bottom: margin, left: margin, header: 360, footer: 360},
        }},
        children,
    };
}

export async function makeWord(pages, language) {
    const doc = new Document({
        creator: 'Prokejem Outils',
        sections: pages.map(page => section(page, language === 'eng' ? 'en-US' : 'fr-FR')),
    });
    return Packer.toBlob(doc);
}

export function wordName(name) {
    const stem = name.replace(/\.[^.]+$/, '').replace(/[\u0000-\u001f<>:"/\\|?*]/g, '_').trim().slice(0, 120);
    return (stem || 'Document') + '.docx';
}
