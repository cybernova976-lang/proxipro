// Coarse projection of printed horizontal and vertical rules. Only trust
// boxes with a separator as well as both outer edges; ignore text and logos.
function bands(length, matches) {
    const result = [];
    for (let i=0; i<length; i++) {
        if (!matches(i)) continue;
        const last = result.at(-1);
        if (last && last.end + 2 >= i) last.end = i;
        else result.push({start: i, end: i});
    }
    return result;
}

export function tableRows(data, width, height) {
    const dark = (x, y) => data[(y * width + x) * 4 + 1] < 210;
    const horizontal = bands(height, y => {
        let run = 0;
        for (let x=0; x<width; x++) {
            run = dark(x,y) ? run+1 : 0;
            if (run > width * 0.38) return true;
        }
        return false;
    });
    const grids = [];
    for (let i=1; i<horizontal.length; i++) {
        const top = horizontal[i-1].end, bottom = horizontal[i].start;
        if (bottom - top < height * .013) continue;
        const edges = bands(width, x => {
            if (x === 0 || x === width-1) return false;
            let ink = 0;
            for (let y=top; y<bottom; y++) {
                if (dark(x,y) || dark(x-1,y) || dark(x+1,y)) ink++;
            }
            return ink > (bottom - top) * 0.76;
        }).filter(edge => edge.end - edge.start < width * .015)
            .map(edge => (edge.start + edge.end) / (2 * width));
        if (edges.length < 3 || edges.length > 9 || edges.at(-1) - edges[0] < .38 ||
            edges.some((x,j) => j && x - edges[j-1] < .036)) continue;
        grids.push({top: top/height, bottom: bottom/height, edges});
    }
    return grids;
}

export function findTables(canvas) {
    const sample = document.createElement('canvas');
    const scale = Math.min(1, 1400/Math.max(canvas.width,canvas.height));
    sample.width = Math.max(1, Math.round(canvas.width * scale));
    sample.height = Math.max(1, Math.round(canvas.height * scale));
    const ctx = sample.getContext('2d');
    ctx.drawImage(canvas, 0, 0, sample.width, sample.height);
    return tableRows(ctx.getImageData(0,0,sample.width,sample.height).data, sample.width, sample.height);
}
