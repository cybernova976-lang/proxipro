// Measure printed runs of dots on the deskewed mask, in the same pass that
// finds checkbox outlines. A separator must have its own ink between two runs.
export function dottedFields(dots, mask, width) {
    const rows = new Map(), fields = [];
    for (const [x, y, w] of dots) {
        const baseline = [y,y-1,y+1,y-2,y+2].find(k=>rows.has(k)) ?? y;
        if (!rows.has(baseline)) rows.set(baseline,[]);
        rows.get(baseline).push([x,x+w]);
    }
    for (const [y, dots] of rows) {
        if (dots.length < 5 || y < 28) continue;
        const runs = [];
        let run;
        for (const [x, right] of dots.sort((a,b)=>a[0]-b[0])) {
            // Exclude the bottom of colons and dots belonging to letters.
            let ink = 0;
            for (let yy=y-18; yy<=y-6; yy++)
                for (let xx=x; xx<right; xx++) ink+=mask[yy*width+xx];
            if (ink>1) continue;
            const pitch = x-(run?.last ?? 0);
            if (!run || pitch>10 || pitch<2 || (run.pitch && Math.abs(run.pitch-pitch)>2.5)) {
                run={x,count:1};
                runs.push(run);
            } else {
                run.pitch=(x-run.x)/run.count;
                run.count++;
            }
            Object.assign(run,{last:x,right,w:right-run.x});
        }
        const spans = runs.filter(r=>r.count>=4 && r.w>=17);
        for (let i=0;i<spans.length;i++) {
            const a=spans[i], b=spans[i+1], c=spans[i+2];
            const similar=b && a.w<80 && Math.abs(a.w-b.w)<=a.w*.32;
            const mark=similar && separator(a,b,y,mask,width);
            if (mark==='/' && c && c.w>=a.w*1.45 && c.w<=a.w*2.7 && separator(b,c,y,mask,width)==='/') {
                fields.push(grouped('date',[a,b,c],y,22));
                i+=2;
            } else if (mark==='h') {
                fields.push(grouped('time',[a,b],y,22));
                i++;
            } else if (a.w>=55 && a.w<width*.91) {
                fields.push({type:'text',x:a.x+1,y:y-22,w:a.w-2,h:22,dotted:true,measured:true});
            }
        }
    }
    return fields;
}

function separator(a,b,y,mask,w) {
    const gap=b.x-a.right;
    if (gap<5 || gap>31) return;
    let first, last, rows=0, leftStem=0, legs=0;
    for (let yy=y-23;yy<=y;yy++) {
        let l, r, count=0;
        for (let x=a.right;x<b.x;x++) if (mask[yy*w+x]) {
            l ??= x;
            r=x;
            count++;
        }
        if (!count) continue;
        const mid=(l+r)/2;
        first ??= mid;
        last=mid;
        rows++;
        if (l<=first+1) leftStem++;
        if (yy>=y-7 && r-l>=5 && count<r-l) legs++;
    }
    if (rows<9) return;
    if (first-last>=rows*.18 && legs<2) return '/';
    if (leftStem>=rows*.85 && legs>=3) return 'h';
}

// For printed alternatives, find the actual slashes between words. Estimating
// the font width can put the mark under a neighbour, especially before dots.
export function printedOptions(row, mask, width, scale, previous) {
    const match=row.text.trim().match(/(?:^|:\s*)([\p{L}’'-]+(?:\s+\/\s+[\p{L}’'-]+){1,6})(\s*:\s*[.…_‥]{2,})?$/u);
    if (!match || row.angle || row.h<7 || row.h>18) return [];
    const inline=match[0].startsWith(':');
    const options=match[1].split(/\s+\/\s+/);
    if (!inline && !/[:：]\s*$/.test(previous) && !/^oui\s*\/\s*non$/i.test(match[1])) return [];
    const left=Math.round(row.x*scale), right=Math.round((row.x+row.w)*scale);
    const y=Math.round(row.y*scale), h=row.h*scale;
    if (left<0 || right>width || y<24) return [];
    const gaps=[], slashes=[];
    let start;
    for (let x=left;x<right;x++) {
        let ink=false;
        for (let yy=y-Math.round(h*.78); yy<=y+Math.round(h*.13); yy++) {
            if (mask[yy*width+x]) { ink=true; break; }
        }
        if (!ink) start ??= x;
        else if (start!==undefined) {
            if (x-start>=h*.18) {
                const prev=gaps.at(-1);
                if (prev && start-prev.end<h*.55 &&
                    separator({right:prev.start},{x},y,mask,width)==='/') {
                    slashes.push({left:prev.start,right:x,before:gaps.at(-2)?.end});
                }
                gaps.push({start,end:x});
            }
            start=undefined;
        }
    }
    if (slashes.length!==options.length-1 || (inline && !slashes[0].before)) return [];
    const optionGroup=row.x.toFixed(1)+'-'+row.y.toFixed(1);
    if (match[2]) options.pop(); // "Autre : …" retains its own writing area.
    return options.map((label,i)=>{
        const x=i ? slashes[i-1].right : inline ? slashes[0].before : left;
        return {type:'tick',label,optionGroup,x:x/scale,y:row.y-row.h*.82,
            w:((slashes[i]?.left ?? right)-x)/scale,h:row.h*1.12};
    });
}

// Keep fractional digit centres so the same positions work at any zoom, after
// moving/resizing the answer, and when rendering thumbnails or the final PDF.
export function grouped(pattern, parts, baseline, h) {
    const x=parts[0].x, w=parts.at(-1).x+parts.at(-1).w-x;
    const centers=[];
    let pitch=Infinity;
    for (const [i,part] of parts.entries()) {
        const count=i===2 ? 4 : 2;
        const step=part.w/count;
        pitch=Math.min(pitch,step);
        for (let j=0;j<count;j++) centers.push((part.x-x+(j+.5)*step)/w);
    }
    return {type:'text',pattern,x,y:baseline-h,w,h,cells:centers.length,centers,pitch:pitch/w};
}
