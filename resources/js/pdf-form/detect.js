import {dottedFields, grouped, printedOptions} from './leaders.js';

// Work in a small, normalized copy. No OCR, names, document IDs or fixed form coordinates.
const clamp = (n, low, high) => Math.min(high, Math.max(low, n));

function paperMask(canvas) {
    const scale = Math.min(1250 / canvas.width, 1950 / canvas.height);
    const copy = document.createElement('canvas');
    const w = copy.width = Math.max(1, Math.round(canvas.width * scale));
    const h = copy.height = Math.max(1, Math.round(canvas.height * scale));
    const ctx = copy.getContext('2d');
    ctx.drawImage(canvas, 0, 0, w, h);
    const rgba = ctx.getImageData(0, 0, w, h).data;
    const mask = new Uint8Array(w * h);
    const stride = Math.ceil(w / 40);
    const background = new Uint8Array(stride * Math.ceil(h / 40));
    // Estimate paper brightness locally for uneven phone lighting.
    for (let i = 0; i < mask.length; i++) {
        const g = mask[i] = (rgba[i*4] + 2 * rgba[i*4+1] + rgba[i*4+2]) >> 2;
        const tile = Math.floor(i / w / 40) * stride + Math.floor(i % w / 40);
        if (g > background[tile]) background[tile] = g;
    }
    for (let i = 0; i < mask.length; i++) {
        const tile = Math.floor(i / w / 40) * stride + Math.floor(i % w / 40);
        mask[i] = +(mask[i] < Math.min(211, background[tile] - 43));
    }
    return {mask, w, h};
}

// Estimate the common baseline from horizontal projections of thin strokes.
function skew(mask, w, h) {
    const samples = [];
    for (let i = w * 4; i < mask.length - w * 4; i += 2) {
        if (mask[i] && !mask[i-4*w] && !mask[i+4*w]) samples.push(i % w - w/2, Math.floor(i / w));
    }
    if (samples.length < 200 || samples.length > 420000) return 0;
    const rows = new Uint16Array(h + 140);
    let winner = 0, best = 0;
    for (let step = -50; step <= 50; step++) {
        const slope = Math.tan(step * Math.PI / 1800);
        rows.fill(0);
        for (let i = 0; i < samples.length; i += 2) rows[(samples[i+1] + 70 - samples[i] * slope) | 0]++;
        let score = 0;
        for (const n of rows) if (n > 22) score += n*n;
        if (score > best || (step === 0 && score > best * .94)) {
            best = score;
            winner = slope;
        }
    }
    return winner;
}

function lines(data, w, h) {
    const hits = [];
    const step = w > 800 ? 1 : w / 900;
    const min = Math.max(34, 60 * step);
    const gap = Math.max(6, Math.round(10 * step));
    const ht = Math.max(12, Math.round(22 * step));
    for (let y = ht; y < h - 5; y++) {
        const row = y * w;
        let start = -1, last = -1, ink = 0, interruptions = 0;
        for (let x = 1; x <= w + gap; x++) {
            const i = row + x;
            const on = x < w-1 && (data[i] || data[i-w]) && !data[i-4*w] && !data[i+4*w];
            if (on) {
                if (start < 0) start = x;
                else if (x > last + 1) interruptions++;
                ink++;
                last = x;
            }
            if (start < 0 || x - last <= gap) continue;
            let span = last - start + 1;
            let left = start;
            const density = ink / span;
            const dotted = density < .76 && interruptions >= Math.max(8, span / (gap + 1));
            start = -1;
            ink = interruptions = 0;
            if (span < min || density < .12 || (!dotted && density < .91)) continue;
            if (left < 6 || last > w - 6 || span > w*.91 || (!dotted && span > w*.59)) continue;
            if (dotted) {
                // In small print, the tops of letters can look like a dotted
                // line. A genuine leader has clear space immediately below.
                let below=0;
                for (let dx=left;dx<=last;dx++) {
                    if (data[row+dx+3*w] || data[row+dx+4*w] || data[row+dx+5*w]) below++;
                }
                if (below>span*.16) continue;
                // A partly completed line often leaves an empty tail. Check for
                // handwriting at its edge and for a dotted line that started earlier.
                let adjacent = 0, leaders = 0, before = 0, gapBefore = 0;
                for (let dx=-36; dx<5; dx++) {
                    if (left+dx<0) continue;
                    const p=row+left+dx;
                    let above = 0;
                    for (let j=4;j<=ht;j++) above+=data[p-j*w];
                    if (dx<0) {
                        if (above) before++;
                        gapBefore = above ? 0 : gapBefore+1;
                    }
                    if (dx>=-7 && above) adjacent++;
                    if (dx<0 && !above && (data[p] || data[p-w] || data[p+w])) leaders++;
                }
                if (adjacent>=7 || leaders>=9 || (before>25 && gapBefore<3) || (gapBefore>15 && gapBefore<34 && span<min*2)) continue;
                // The lower dot of a colon can be mistaken for the first leader.
                for (let dx=0;dx<5;dx++) {
                    const p = row+left+dx;
                    if (data[p-7*w] || data[p-8*w] || data[p-9*w]) {
                        left += dx+4;
                        span = last-left+1;
                        break;
                    }
                }
            }
            // Keep the entire writing area clear, including the first characters.
            let occupied = 0, top = 0;
            for (let yy = y-4; yy >= y-ht; yy--) {
                let pixels = 0;
                for (let xx = left+2; xx < last-2; xx++) pixels += data[yy*w+xx];
                if (pixels > span*.62) { top = yy; break; }
                occupied += pixels;
            }
            if (occupied > Math.max(3, span*.045) || top > y-14) continue;
            // Rule out borders and text underlines. Solid rules need a label to the left.
            if (!dotted) {
                let strokes = 0, extension = 0;
                for (let xx = Math.max(0,left-58); xx < left-3; xx++) {
                    let above = 0;
                    for (let yy = y-ht; yy < y-3; yy++) above += data[yy*w+xx];
                    if (above>4) strokes++;
                    if (data[row+xx] || data[row-w+xx]) extension++;
                }
                if (strokes<5 || extension>41 || data[row-6*w+left] || data[row-6*w+last]) continue;
            }
            const height = top ? y-top-1 : ht;
            const hit = {x:left, y:y-height, w:span, h:height, dotted, type:'text'};
            const other = hits.findIndex(a => Math.abs(a.y+a.h-y) < 6 && a.x < last && a.x+a.w > left);
            if (other < 0) hits.push(hit);
            else if (hits[other].w <= span) hits[other] = hit;
            if (hits.length >= 180) return hits;
        }
    }
    return hits;
}

// A portrait box can survive a scan even when no readable "Photo" label remains.
// Require four long edges and a nearly empty interior, excluding tables and photos.
function portraitBox(data,w,left,top,bw,bh) {
    if (bw<w*.075 || bw>w*.26 || bw/bh<.53 || bw/bh>.95 || bh<80) return;
    let sides=0, caps=0, pixels=0;
    for (let y=0;y<bh;y++) {
        const a=(top+y)*w+left, b=a+bw-1;
        if ((data[a]||data[a+1]||data[a+2]||data[a+3]) && (data[b]||data[b-1]||data[b-2]||data[b-3])) sides++;
        if (y<5 || y>=bh-5) continue;
        for (let x=5;x<bw-5;x++) pixels+=data[a+x];
    }
    if (sides<bh*.83 || pixels>(bw-10)*(bh-10)*.065) return;
    for (let x=0;x<bw;x++) {
        const a=top*w+left+x, b=a+(bh-1)*w;
        if ((data[a]||data[a+w]||data[a+2*w]||data[a+3*w]) && (data[b]||data[b-w]||data[b-2*w]||data[b-3*w])) caps++;
    }
    if (caps>=bw*.83) return {type:'photo',x:left+3,y:top+3,w:bw-6,h:bh-6,label:'Photo'};
}

// Measure the white opening on the centre row and column. The two sides
// of the printed border often differ by a pixel after scanning or scaling.
function fitSquare(data, stride, box) {
    function axis(first, step, length) {
        let start = Math.floor(length/2), end = start;
        while (start && !data[first+(start-1)*step]) start--;
        while (end<length && !data[first+end*step]) end++;
        if (!start || end===length || end-start<length*.5) return [0,length];
        // The inset symbol occupies 15/24 of its frame, including stroke.
        // Cap it at 85% of the opening even for thick outlines.
        const extent=Math.min(length,(end-start)*.85*24/15);
        return [(start+end-extent)/2,extent];
    }
    const origin=box.y*stride+box.x;
    const [dx,w]=axis(origin+Math.floor(box.h/2)*stride,1,box.w);
    const [dy,h]=axis(origin+Math.floor(box.w/2),stride,box.h);
    return {...box,x:box.x+dx,y:box.y+dy,w,h};
}

function squares(data, w, h, deskewed) {
    const seen = new Uint8Array(data.length);
    const queue = new Int32Array(data.length);
    const boxes = [], frames = [], dots = [];
    // A one-pixel photo border can continue diagonally after deskewing.
    const neighbors=[-1,1,-w,w,-w-1,-w+1,w-1,w+1];
    for (let i = w; i < data.length-w; i++) {
        if (!data[i] || seen[i]) continue;
        let left = w, top = h, right = 0, bottom = 0, count = 1;
        queue[0] = i;
        seen[i] = 1;
        for (let k = 0; k < count; k++) {
            const at = queue[k], x = at%w, y = Math.floor(at/w);
            left = Math.min(left,x);
            top = Math.min(top,y);
            right = Math.max(right,x);
            bottom = Math.max(bottom,y);
            for (const offset of neighbors) {
                const next=at+offset;
                if (data[next] && !seen[next]) {
                    seen[next] = 1;
                    queue[count++] = next;
                }
            }
        }
        const bw = right-left+1, bh = bottom-top+1;
        if (bw<=6 && bh<=6 && count>=2 && count>=bw*bh*.45 && dots.length<16000)
            dots.push([left,bottom+1,bw]);
        if (bw>46 && bh>46) {
            const frame=portraitBox(data,w,left,top,bw,bh);
            if (frame) frames.push(frame);
            continue;
        }
        if (Math.min(bw,bh) < 10 || bw > 46 || bh > 46 || bw/bh < .73 || bw/bh > 1.28) continue;
        // A thick or oblique outline extends further into a large checkbox.
        // Test its centre for existing ink independently of the border thickness.
        // Rotation can move a thick border one pixel into the opening.
        // Preserve the smaller tolerance on tiny boxes and upright pages.
        const side=Math.min(bw,bh);
        const inset = Math.max(3,Math.round(side*.18))+(deskewed && side>=16 ? 1 : 0);
        let inner = 0, horizontal = 0, vertical = 0;
        for (let x = left; x <= right; x++) {
            if ((data[top*w+x] || data[(top+1)*w+x]) && (data[bottom*w+x] || data[(bottom-1)*w+x])) horizontal++;
            for (let y = top+inset; y <= bottom-inset; y++) {
                if (x >= left+inset && x <= right-inset) inner += data[y*w+x];
            }
        }
        for (let y = top; y <= bottom; y++) {
            if ((data[y*w+left] || data[y*w+left+1]) && (data[y*w+right] || data[y*w+right-1])) vertical++;
        }
        // On tiny boxes require straighter edges so a small printed "o" is not a target.
        const coverage = Math.min(bw,bh)<13 ? .85 : .73;
        if (horizontal < bw*coverage || vertical < bh*coverage || inner > (bw-2*inset)*(bh-2*inset)*.035) continue;
        boxes.push({x:left, y:top, w:bw, h:bh, type:'tick'});
        if (boxes.length >= 180) break;
    }
    // A row of equally spaced squares typically holds one character per cell.
    const groups = [];
    for (const a of boxes.sort((a,b)=>a.x-b.x)) {
        const group = groups.find(g=>{
            const b = g[g.length-1], dx = a.x-b.x;
            return Math.abs(a.y-b.y) < 4 && Math.abs(a.w-b.w) < 4 && dx > 0 && dx < b.w*1.65;
        });
        if (group) group.push(a);
        else groups.push([a]);
    }
    return dottedFields(dots,data,w).concat(frames,groups.flatMap(g=>g.length < 3
        ? g.map(box=>fitSquare(data,w,box))
        : [{...g[0], type:'text', cells:g.length, w:g.at(-1).x+g.at(-1).w-g[0].x}]));
}


// Word can split a label at every change of font, or carry the dotted
// line after a label ending in a colon onto the next line.
function precedingLabel(labels,row) {
    const line=labels.filter(t=>t.x+t.w<=row.x+1 && Math.abs(t.y-row.y)<3).sort((a,b)=>b.x-a.x);
    const near=line[0];
    if (near && row.x-near.x-near.w<45) {
        let label=near.text;
        for (let i=1;i<line.length && i<=4;i++) {
            const t=line[i];
            if (line[i-1].x-t.x-t.w>6 || /[:…_☐]|\.\./u.test(t.text)) break;
            label=t.text+' '+label;
        }
        if (/\/$|\ben cas$/i.test(label)) {
            let prev=near;
            for (const t of labels.filter(t=>Math.abs(t.x-near.x)<2 && t.y>near.y).sort((a,b)=>a.y-b.y)) {
                if (t.y-prev.y>prev.h*1.6 || /^(?:\(|\[)|[:…_]/u.test(t.text) || label.length>32) break;
                label+=' '+t.text;
                prev=t;
            }
        }
        return label;
    }
    return labels.find(t=>t.y<row.y && row.y-t.y<row.h*1.6 && t.x>row.x &&
        /[:：]\s*$/.test(t.text) && !labels.some(u=>u.x>t.x && Math.abs(u.y-t.y)<3))?.text || '';
}

const leader=/[.·…_‥]{2,}/gu;
const patterns=/[.·…_‥]{2,}\s*(?:\/\s*[.·…_‥]{2,}\s*\/\s*[.·…_‥]{4,}|[hH:]\s*[.·…_‥]{2,})/gu;
const cleanLabel=text=>text.trim().replace(/\s*[:：]\s*$/,'').replace(/^\(ou\s+/i,'');

// Use text when it exists. A single PDF text run may contain several labels
// and leaders. Estimating each run separately also works with mixed typefaces.
function labelledFields(labels, width, mask, w, h) {
    const metrics = document.createElement('canvas').getContext('2d');
    metrics.font = '100px Arial, sans-serif';
    const fields = [];
    for (const row of labels) {
        const {x,y,text} = row;
        if (text.includes(' / ')) fields.push(...printedOptions(row,mask,w,w/width,precedingLabel(labels,row)));
        const height = clamp(row.h*1.16,9,23);
        const compound = [...text.matchAll(patterns)];
        const factor = /[.·…_‥]/u.test(text) ? row.w / Math.max(1,metrics.measureText(text).width) : 1;
        const startAt = i=>x+metrics.measureText(text.slice(0,i)).width*factor;
        let from=0, prefix='';
        for (const match of compound) {
            const parts=[...match[0].matchAll(leader)].map(part=>({
                x:startAt(match.index+part.index),w:metrics.measureText(part[0]).width*factor,
            }));
            const pattern=parts.length===3 ? 'date' : 'time';
            const field=grouped(pattern,parts,y+.15,height);
            if (field.w*field.pitch<3) continue;
            const label=cleanLabel(text.slice(from,match.index).split(leader).at(-1).trim() || precedingLabel(labels,row));
            if (pattern==='date') prefix=label.toLowerCase();
            const suffix=prefix==='du' ? ' de début' : prefix==='au' ? ' de fin' : '';
            field.label=pattern==='time' ? 'Heure'+suffix : suffix ? 'Date'+suffix : label || 'Date';
            fields.push(field);
            from=match.index+match[0].length;
        }
        let last = 0;
        for (const match of text.matchAll(/(?:[.·…_‥][\s\u00a0]*){3,}/gu)) {
            const within=compound.find(m=>match.index>=m.index && match.index<m.index+m[0].length);
            if (within) { last=within.index+within[0].length; continue; }
            const left = startAt(match.index);
            const span = metrics.measureText(match[0].trim()).width * factor;
            let label = cleanLabel(text.slice(last,match.index).trim() || precedingLabel(labels,row));
            if (/\s\/\sAutre$/i.test(label)) label='Autre';
            if (label==='à' && prefix==='fait le') label='Lieu';
            last = match.index+match[0].length;
            if (span < 22 || /\d+\s*$/.test(text.slice(last)) && /\d+$/.test(text)) continue;
            // Bring the baseline just under one point closer to the dotted leader.
            fields.push({type:'text',x:left+1.5,y:y-height+.15,w:span-3,h:height,label});
        }
        if (/^[□☐◻▢❏¨]$/u.test(text.trim())) {
            const across = labels.filter(t=>t.x>x && t.x-x<50 && Math.abs(y-t.y)<4).sort((a,b)=>a.x-b.x)[0];
            const side = Math.min(row.w,row.h);
            fields.push({type:'tick',x,y:y-side,w:side,h:side,label:across?.text});
        } else if (/^(?:signature|sign here|signer)\s*:?$/i.test(text.trim())) {
            const next = labels.filter(t=>t.x>x+row.w && Math.abs(y-t.y)<8).sort((a,b)=>a.x-b.x)[0];
            const start = x+row.w+4, space = (next?.x || width-12)-start;
            if (space>65) fields.push({type:'sign',x:start,y:y-26,w:Math.min(space-4,115),h:28,label:'Signature'});
        } else if (/^(?:photo(?:graphie)?|portrait|picture)\b/i.test(text.trim())) {
            const frame = photoFrame(row,mask,w,h,width);
            if (frame) {
                const caption = labels.find(t=>t!==row && t.y>row.y && t.y<frame.y+frame.h &&
                    t.x>=frame.x && t.x+t.w<=frame.x+frame.w && t.text.trim().length<28);
                fields.push({...frame, type:'photo',label:caption?'Photo '+caption.text.trim().toLowerCase():'Photo'});
            }
        }
    }
    return fields;
}

// Follow long edges around a photo label. Refuse an open or ambiguous frame.
function photoFrame(row,mask,w,h,width) {
    const scale = w/width;
    const cx = Math.round((row.x+row.w/2)*scale), cy = Math.round((row.y-row.h*.35)*scale);
    function edge(dir,vertical) {
        const center = vertical ? cy : cx;
        const limit = vertical ? h : w;
        for (let d=12; d<170*scale; d++) {
            const coord = center+dir*d;
            if (coord<=0 || coord>=limit-1) break;
            let density = 0;
            for (let a=-32; a<=32; a++) density += mask[vertical ? coord*w+cx+a : (cy+a)*w+coord] || 0;
            if (density>50) return coord;
        }
    }
    const l=edge(-1,false), r=edge(1,false), t=edge(-1,true), b=edge(1,true);
    if (!(r-l>40 && b-t>45 && (r-l)/(b-t)>.45 && (r-l)/(b-t)<1.5)) return;
    return {x:(l+2)/scale,y:(t+2)/scale,w:(r-l-4)/scale,h:(b-t-4)/scale};
}

export function overlaps(a,b) {
    const area = Math.max(0,Math.min(a.x+a.w,b.x+b.w)-Math.max(a.x,b.x)) *
        Math.max(0,Math.min(a.y+a.h,b.y+b.h)-Math.max(a.y,b.y));
    return area > Math.min(a.w*a.h,b.w*b.h)*.32;
}

// Hit testing is separate from the visible guides. Work in the box's own axes
// so a click near a rotated corner still targets the nearest square.
export function checkboxAt(hints, x, y, tolerance) {
    let nearest, best = Infinity;
    for (const box of hints) {
        if (box.type!=='tick') continue;
        const angle=box.angle*Math.PI/180, cos=Math.cos(angle), sin=Math.sin(angle);
        const dx=(x-box.x)*cos+(y-box.y)*sin-box.w/2;
        const dy=(y-box.y)*cos-(x-box.x)*sin-box.h/2;
        const margin=Math.min(tolerance, Math.min(box.w,box.h)*.6);
        if (Math.abs(dx)>box.w/2+margin || Math.abs(dy)>box.h/2+margin) continue;
        const distance=dx*dx+dy*dy;
        if (distance<best) { best=distance; nearest=box; }
    }
    return nearest;
}

export function detect(canvas, width, height, labels = [], native = []) {
    const {mask,w,h} = paperMask(canvas);
    const digital = labelledFields(labels,width,mask,w,h);
    const reserved = labels.find(row=>/réservé[es]* (?:à|au)|office use only|administration only/i.test(row.text));
    const slope = digital.length ? 0 : skew(mask,w,h);
    const data = slope ? new Uint8Array(mask.length) : mask;
    // Rotate the mask on both axes to keep the sides of tall frames vertical.
    // The original scan stays untouched. Map every result back to its original position.
    const cos=1/Math.sqrt(1+slope*slope), sin=slope*cos;
    if (slope) for (let y=0;y<h;y++) {
        let u=w/2-w/2*cos-(y-h/2)*sin, v=h/2-w/2*sin+(y-h/2)*cos;
        for (let x=0;x<w;x++,u+=cos,v+=sin) {
            const col=Math.round(u), row=Math.round(v);
            if (col>=0 && col<w && row>=0 && row<h) data[y*w+x]=mask[row*w+col];
        }
    }
    const candidates = [...squares(data,w,h,!!slope), ...lines(data,w,h)];
    const angle = Math.atan(slope) * 180/Math.PI;
    const visual = candidates.map(hit=>{
        const x=w/2+(hit.x-w/2)*cos-(hit.y-h/2)*sin;
        const y=h/2+(hit.x-w/2)*sin+(hit.y-h/2)*cos;
        return {...hit, x:x*width/w, y:clamp(y,0,h-hit.h)*height/h+(hit.dotted ? .65 : 0), w:hit.w*width/w,
            h:hit.h*height/h, angle};
    });
    const merged = digital.map(hit=>({...hit,angle:0}));
    for (const v of visual) {
        const match = merged.find(f=>overlaps(f,v));
        if (match) {
            // Wingdings and other symbol fonts include blank space in their
            // character metrics. Keep the label but fit to the printed edges.
            if (v.type==='tick' && match.type==='tick' && !match.optionGroup) Object.assign(match,v);
            if (v.type==='text' && match.type==='text' && !match.cells && v.measured) {
                match.x=v.x;
                match.w=v.w;
            }
            if (v.pattern && match.type==='text' && (v.pattern===match.pattern || !match.cells)) {
                const label=match.pattern && match.label;
                Object.assign(match,v,{label:label || (v.pattern==='time' ? 'Heure' : 'Date')});
            }
            continue;
        }
        if (v.type==='photo' && native.some(n=>overlaps(n,v))) continue;
        if (!v.pattern && labels.some(row=>!(v.type==='tick' && /^[\uFFFD\uE000-\uF8FF]$/u.test(row.text.trim())) &&
            overlaps(v,{x:row.x,y:row.y-row.h,w:row.w,h:row.h}))) continue;
        const label = labels.filter(t=>Math.abs(t.y-v.y-v.h)<6 && (v.type==='tick' ?
            t.x>v.x+v.w-1 && t.x-v.x-v.w<32 : t.x+t.w<=v.x+1 && v.x-t.x-t.w<110))
            .sort((a,b)=>v.type==='tick'?a.x-b.x:b.x-a.x)[0];
        if (v.type==='text' && !v.dotted && !v.cells && digital.length && !label) continue;
        if (v.pattern) v.label=v.pattern==='time' ? 'Heure' : 'Date';
        else if (label && v.type!=='photo') v.label=cleanLabel(label.text);
        merged.push(v);
    }
    for (const field of merged) {
        if (field.type!=='text' || field.cells || field.w<50 || !/^signature(?:\s+(?:du|de|des)\b.*)?$/i.test(field.label)) continue;
        // A signature needs more height than typed text. Keep its bottom on
        // the dots without covering an earlier answer or a printed label.
        const bottom=field.y+field.h;
        let room=Math.min(bottom,28);
        for (const row of labels) {
            if (row.x<field.x+field.w && row.x+row.w>field.x && row.y<field.y)
                room=Math.min(room,bottom-row.y-4);
        }
        if (room>=17) Object.assign(field,{type:'sign',y:bottom-room,h:room});
    }
    return merged.filter(f=>f.x>=0 && f.y>=0 && f.x+f.w<=width+1 && f.y+f.h<=height+1 &&
        !native.some(n=>overlaps(n,f))).map(f=>({...f,reserved:!!reserved && f.y>reserved.y}))
        .sort((a,b)=>Math.abs(a.y-b.y)<5 ? a.x-b.x : a.y-b.y);
}
