// A photographed sheet can have a different line angle at the top and
// bottom. Fit two paper edges only when the background is clearly darker.
// Return nothing for a cropped, curved or ambiguous edge.
function paperEdge(data, width, height, bottom) {
    const points = [];
    const direction = bottom ? -1 : 1;
    const stride = Math.max(1,Math.floor(width/110));
    for (let x = Math.floor(width*.15); x < width*.85; x+=stride) {
        const start = bottom ? height-1 : 0;
        const light = y => data[(y*width+x)*4+1];
        const background = light(start);
        if (background > 155) continue;
        for (let d=2; d<height*.22; d++) {
            const y = start+d*direction, tone = light(y);
            if (tone < 170 || tone-background < 54 || light(y+3*direction) < 169) continue;
            points.push([x-width/2,y]);
            break;
        }
    }
    const fit = samples => {
        if (samples.length < width/stride*.37) return null;
        let x=0, y=0, xx=0, xy=0;
        for (const [a,b] of samples) {
            x+=a; y+=b; xx+=a*a; xy+=a*b;
        }
        const slope = (xy-x*y/samples.length)/(xx-x*x/samples.length);
        return {slope, y:(y-slope*x)/samples.length};
    };
    const rough = fit(points);
    if (!rough) return null;
    const near = (edge, limit) => points.filter(([x,y])=>Math.abs(y-edge.y-edge.slope*x)<limit);
    const edge = fit(near(rough,height*.009));
    if (!edge || Math.abs(edge.slope) > .26) return null;
    return fit(near(edge,Math.max(1.6,height*.0018)));
}

export function perspective(data,width,height) {
    if (Math.min(width,height) < 150) return null;
    const top = paperEdge(data,width,height,false);
    if (!top) return null;
    const bottom = paperEdge(data,width,height,true);
    if (!bottom || bottom.y-top.y < height*.6) return null;
    const change = (bottom.slope-top.slope)/(bottom.y-top.y);
    if (Math.abs(change)*width > .55 || Math.abs(bottom.slope-top.slope) < .012) return null;
    return {slope:top.slope-change*top.y, change};
}

// Only resample the small analysis mask. Parallel lines on paper converge
// at the same vanishing point, so their slopes vary linearly with height.
// Keep x in source coordinates for selection, collision checks and export.
export function flatten(mask,width,height,model) {
    const result = new Uint8Array(mask.length);
    for (let y=0; y<height; y++) {
        const angle = model.slope+model.change*y;
        for (let x=0; x<width; x++) {
            const row = y+Math.round(angle*(x-width/2));
            if (row >= 0 && row < height) result[y*width+x] = mask[row*width+x];
        }
    }
    return result;
}

// A bent page can have a different angle in each column. Refine a single
// line around its centre only when the bottoms of many letters agree.
export function localTilt({w,h,light}, reversed) {
    if (w < 80 || w < h*3 || h > 90) return 0;
    const xs = [], ys = [];
    for (let x=1; x<w-1; x+=Math.ceil(w/350)) {
        for (let y=h-1; y>h*.38; y--) {
            const i = y*w+x;
            if (reversed ? light(i)<142 || light(i-w)<142 : light(i)>130 || light(i-w)>130) continue;
            xs.push(x-w/2);
            ys.push(y);
            break;
        }
    }
    if (xs.length<32 || xs.at(-1)-xs[0] < w*.72) return 0;
    const bins = new Float32Array(h*2+2);
    function score(slope) {
        bins.fill(0);
        for (let i=0; i<ys.length; i++) {
            const projected = ys[i]+h/2-slope*xs[i], row = Math.floor(projected);
            bins[row] += row+1-projected;
            bins[row+1] += projected-row;
        }
        let best=0;
        for (let i=1;i<bins.length-1;i++) best=Math.max(best,bins[i]+.5*(bins[i-1]+bins[i+1]));
        return best;
    }
    const flat = score(0), step = Math.min(.06,h*.65/w)/20;
    let best=flat, slope=0;
    for (let i=-20; i<=20; i++) {
        const n = score(i*step);
        if (n>best) { best=n; slope=i*step; }
    }
    return best>flat*1.15 && best>xs.length*.28 && Math.abs(slope)*w>1.5 ? slope : 0;
}
