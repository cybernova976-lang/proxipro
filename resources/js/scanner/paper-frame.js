import { fullPage, usable } from './geometry.js';

// The brightest or largest rectangle may be a folder under the sheet.
// Learn the paper tint from the middle of the preview so warm light or
// shade need not be mistaken for a coloured support.
const median = values => values.sort((a,b) => a-b)[Math.floor(values.length/2)];
const rays = 64;

function paperTint({data,width,height}) {
    const red = [], blue = [], levels = [];
    for (let i=0;i<17;i++) for (let j=0;j<17;j++) {
        const x = Math.floor(width*(.30+i*.025)), y = Math.floor(height*(.30+j*.025));
        const p = 4*(y*width+x), g = data[p+1];
        if (g<75) continue;
        red.push(data[p]/g);
        blue.push(data[p+2]/g);
        levels.push(g);
    }
    if (levels.length<145) return null;
    const r = median(red), b = median(blue);
    if (Math.max(Math.abs(r-1),Math.abs(b-1))>.32) return null;
    return {r,b,light:median(levels)};
}

// Walk from the page towards the desk. A persistent change of chroma
// after a plain margin matters more than a second, brighter edge outside.
// Keep one observation per ray. Logos and clips are rejected by consensus.
function transitions({data,width:w,height:h}, tint, side) {
    const vertical = side%2, span = vertical ? h : w, depth = vertical ? w : h;
    const sign = side===0 || side===3 ? -1 : 1;
    const step = vertical ? 4 : 4*w, along = vertical ? 4*w : 4;
    const marks = [];
    for (let i=0;i<rays;i++) {
        const pos = Math.floor((i+.5)*span/rays);
        let paper = 0, outside = 0, strong = 0;
        for (let k=Math.floor(depth/2); k>=0 && k<depth; k+=sign) {
            const p = pos*along+k*step, g = data[p+1];
            const delta = (data[p]-g*tint.r)**2 + (data[p+2]-g*tint.b)**2;
            if (delta < Math.max(13,g*.10)**2) {
                paper = g>=tint.light*.48 ? (outside ? 1 : paper+1) : 0;
                outside = strong = 0;
            } else if (paper>=4) {
                if (delta>30**2) strong++;
                if (++outside===4) {
                    // A thick coloured rule on a form can also outline a
                    // rectangle. Check for more paper just beyond the rule.
                    const far = k+sign*Math.round(depth*.022);
                    let returns = false;
                    if (far>=0 && far<depth) {
                        const q = pos*along+far*step, green = data[q+1];
                        returns = green>tint.light*.65 &&
                            (data[q]-green*tint.r)**2+(data[q+2]-green*tint.b)**2<14**2;
                    }
                    marks.push({t:pos/(span-1), offset:k-sign*3.5, strong:strong>=2, returns});
                    break;
                }
            } else paper = 0;
        }
    }
    return marks;
}

// Fit each side independently. Refit on all inliers to avoid amplifying
// one pixel of jitter into a large change at the corners of a trapezoid.
function fit(marks, depth) {
    if (marks.length<16) return null;
    const tolerance = Math.max(2,depth*.007);
    let best = 0, slope, start;
    for (let i=0;i<marks.length;i+=2) {
        const a = marks[i];
        for (let j=marks.length-1;j>i;j-=2) {
            const b = marks[j];
            if (b.t-a.t<.18) break;
            const m = (b.offset-a.offset)/(b.t-a.t);
            if (Math.abs(m)>depth*.7) continue;
            const c = a.offset-a.t*m;
            let score = 0;
            for (const p of marks) {
                const d = Math.abs(p.offset-c-p.t*m);
                if (d<tolerance) score += 1-.5*d/tolerance;
            }
            if (score>best) { best=score; slope=m; start=c; }
        }
    }
    if (best<13) return null;
    const hits = marks.filter(p => Math.abs(p.offset-start-p.t*slope)<tolerance);
    let x = 0, y = 0, xx = 0, xy = 0;
    for (const p of hits) {
        x+=p.t; y+=p.offset; xx+=p.t*p.t; xy+=p.t*p.offset;
    }
    const n = hits.length, m = (n*xy-x*y)/(n*xx-x*x);
    return { at:t => (m*(t-x/n)+y/n)/(depth-1), hits };
}

export function paperFrame(image) {
    const {width:w,height:h} = image;
    if (Math.min(w,h)<120) return null;
    const tint = paperTint(image);
    if (!tint) return null;
    const edges = [];
    for (let i=0;i<4;i++) {
        const edge = fit(transitions(image,tint,i),i%2 ? w : h);
        if (!edge) return null;
        edges.push(edge);
    }
    const corners = fullPage().map(([x,y]) => {
        const vertical = edges[x ? 1 : 3], horizontal = edges[y ? 2 : 0];
        for (let i=0;i<6;i++) {
            x = vertical.at(y);
            y = horizontal.at(x);
        }
        return [x,y];
    });
    if (!usable(corners) || corners.flat().some(p => p<-.01 || p>1.01)) return null;
    let colour = 0, samePaper = 0;
    for (const [side,[a,b]] of [[0,1],[1,2],[3,2],[0,3]].entries()) {
        const lo = corners[a][side%2], hi = corners[b][side%2];
        const support = edges[side].hits.filter(p => p.t>=lo && p.t<=hi);
        if (hi-lo<.31 || support.length<(hi-lo)*rays*.58 ||
            support[0].t>lo+.28*(hi-lo) || support.at(-1).t<hi-.28*(hi-lo)) return null;
        colour += support.filter(p => p.strong).length/support.length;
        samePaper += support.filter(p => p.returns).length/support.length;
    }
    if (colour<2.6 || samePaper>1.8) return null;
    // Keep mixed edge pixels off the scan, but measure clearance before
    // this small inset. A corner outside the shot must still block capture.
    const clearance = Math.min(...corners.flat().map(n => Math.min(n,1-n)));
    const inset = corners.map(([x,y],i) => [
        Math.min(1,Math.max(0,x+(i===0 || i===3 ? 1 : -1)*Math.min(3,w*.006)/(w-1))),
        Math.min(1,Math.max(0,y+(i<2 ? 1 : -1)*Math.min(3,h*.006)/(h-1))),
    ]);
    return { corners:inset, onColour:true, clearance };
}
