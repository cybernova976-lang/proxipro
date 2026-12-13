// Word boxes use the same coordinate system as the rasterized page. Group by
// physical baselines, even when OCR returned each column as a separate block.
export function clean(text) {
    return text.normalize('NFC').replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f\ufffe\uffff]/g, '');
}

export function tsvWords(tsv) {
    const words = [];
    for (const row of tsv.split(/\r?\n/)) {
        const c = row.split('\t');
        if (c[0] !== '5' || !c[11]?.trim()) continue;
        const [x, y, w, h, confidence] = c.slice(6, 11).map(Number);
        if (w > 0 && h > 0) words.push({ x, y, w, h, confidence, text: clean(c[11].trim()) });
    }
    return words;
}

function middle(list) {
    return list.sort((a,b) => a-b)[Math.floor(list.length / 2)] || 1;
}

export function readLayout(words, width, height, rules = []) {
    const rows = [];
    const boxHeight = middle(words.map(word => word.h));
    for (const word of words.sort((a,b) => a.y + a.h / 2 - b.y - b.h / 2)) {
        const center = word.y + word.h / 2;
        const previous = rows.at(-1);
        if (previous && center - previous.center < Math.max(word.h, previous.h, boxHeight) * 0.53) {
            previous.words.push(word);
        } else {
            rows.push({ center, h: word.h, words: [word] });
        }
    }

    return rows.map(({words: items, center}) => {
        items.sort((a,b) => a.x - b.x);
        const first = items[0];
        let text = first.text;
        const columns = [first.x / width];
        for (let i=1; i<items.length; i++) {
            const item = items[i];
            const prev = items[i-1];
            const gap = item.x - prev.x - prev.w;
            const tab = gap > Math.max(boxHeight * 1.8, width * 0.026);
            if (tab) columns.push(item.x / width);
            text += (tab ? '\t' : gap > boxHeight * 0.13 ? ' ' : '') + item.text;
        }
        const right = (items.at(-1).x + items.at(-1).w) / width;
        const left = first.x / width;
        const h = middle(items.map(w => w.h));
        const grid = rules.find(r => center / height >= r.top && center / height <= r.bottom &&
            left >= r.edges[0] - .015 && right <= r.edges.at(-1) + .015);
        if (grid) {
            const cells = Array.from({length: grid.edges.length - 1}, () => []);
            for (const word of items) {
                const x = (word.x + word.w / 2) / width;
                const column = grid.edges.slice(1,-1).filter(boundary => x > boundary).length;
                cells[column].push(word.text);
            }
            text = cells.map(cell => cell.join(' ')).join('\t');
        }
        const uncertain = items.some(w => w.confidence < 58);
        return {
            text, columns: grid ? grid.edges.slice(0,-1) : columns, gridRow: grid?.top,
            left, right, y: middle(items.map(w => w.y)) / height, h: h / height,
            centered: left > 0.16 && Math.abs(1 - right - left) < 0.085 && columns.length === 1,
            heading: !uncertain && (h > boxHeight * 1.21 || (text.length < 85 && /^\p{Lu}[^a-zà-ÿ]{5,}$/u.test(text))),
            uncertain,
        };
    });
}

// One editor line corresponds to one physical row. Tabs between aligned
// columns produce editable cells. A single isolated gap is not a table.
export function matchLines(page, texts) {
    if (texts.length === page.lines.length) return page.lines;
    // Keep formatting of unchanged rows after the user inserts or deletes a line.
    const positions = new Map();
    for (const line of page.lines) {
        if (!positions.has(line.text)) positions.set(line.text, []);
        positions.get(line.text).push(line);
    }
    return texts.map(text => positions.get(text)?.shift());
}

export function structure(page) {
    const texts = clean(page.text).replace(/\r/g, '').split('\n');
    const matched = matchLines(page, texts);
    const blocks = [];
    for (let i = 0; i < texts.length; i++) {
        const line = matched[i];
        const cells = texts[i].split('\t');
        const aligned = other => other && other.columns.length === cells.length &&
            other.columns.every((x,j) => Math.abs(x - line.columns[j]) < 0.07);
        if (cells.length >= 2 && cells.length <= 8 && line?.columns.length === cells.length &&
            (line.gridRow != null || aligned(matched[i-1]) || aligned(matched[i+1]))) {
            const last = blocks.at(-1);
            if (last?.table && aligned(matched[i-1])) {
                if (line.gridRow != null && line.gridRow === matched[i-1].gridRow) {
                    cells.forEach((value,k) => {
                        if (value) last.table.at(-1)[k] += (last.table.at(-1)[k] ? '\n' : '') + value;
                    });
                } else last.table.push(cells);
            } else blocks.push({ table: [cells], columns: line.columns });
        } else {
            blocks.push({ text: texts[i], line });
        }
    }
    return blocks;
}
