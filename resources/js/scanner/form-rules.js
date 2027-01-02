import { model } from './fold-model.js';
import { profileInput } from './fold-profile.js';

// Antisymmetric response: a flat rule stays exactly flat, and flipping
// the direction of the fold flips the correction without changing its size.
function smooth(path,i) {
    const features=profileInput(path,i);
    let residual=0;
    for (const row of model.rows) {
        let d=0;
        for (let j=0;j<features.length;j++) d+=row[j+1]*features[j];
        residual+=(Math.tanh(row[0]+d)-Math.tanh(row[0]-d))*row[features.length+1]*2;
    }
    return path[i]+Math.max(-1,Math.min(1,residual));
}

// Share the existing text correction with the rule detector. Coordinates
// are fractions of the rectified page, independent of export resolution.
export function textOffset(lines,v) {
    let i=0;
    while (i<lines.length-2 && v>lines[i+1].v) i++;
    const a=lines[i], b=lines[i+1];
    const t=Math.min(1,Math.max(0,(v-a.v)/(b.v-a.v)));
    const fade=Math.min(1,10*v,10*(1-v));
    return {
        shift:(a.rise+(b.rise-a.rise)*t)*fade,
        bow:(a.bow+(b.bow-a.bow)*t)*fade,
    };
}

const strips=31, rows=1280, margin=.05;

// Locate thin, continuous printed separators on the upright still after
// subtracting the estimated paragraph tilt. Median strips ignore glyphs.
export function formRules({data,width,height},[a,b,c,d,e,f,g,k],lines) {
    const ink=new Float32Array(strips*rows), edge=new Uint8Array(ink.length);
    const samples=new Uint8Array(7);
    for (let y=0;y<rows;y++) {
        const v=y/rows, {shift,bow}=textOffset(lines,v);
        for (let j=0;j<strips;j++) {
            for (let n=0;n<7;n++) {
                const u=margin+(1-2*margin)*(j+(n-3)/7)/(strips-1);
                const z=v+shift*(u-.5)+bow*(4*(u-.5)**2-.25);
                const scale=1/(1+g*u+k*z);
                const x=(a*u+b*z+c)*scale, py=(d*u+e*z+f)*scale;
                const p=4*(Math.floor(py)*width+Math.round(x))+1;
                samples[n]=x<0 || x>width-1 || py<0 || py>=height-1 ? 255 :
                    data[p]+(data[p+4*width]-data[p])*(py%1);
            }
            samples.sort();
            ink[j*rows+y]=samples[3];
            edge[j*rows+y]=samples[5];
        }
    }
    const mass=new Float32Array(ink.length), votes=new Uint16Array(rows);
    const strong=new Uint8Array(ink.length);
    for (let j=0;j<strips;j++) {
        for (let y=16;y<rows-16;y++) {
            const p=j*rows+y;
            const score=Math.min(ink[p-4],ink[p+4])-ink[p];
            if (score>13) mass[p]=score;
            // Six of seven samples have to darken together, so a row of
            // closely spaced letters is not mistaken for a printed rule.
            if (Math.min(ink[p-4],ink[p+4])-edge[p]>15 && ink[p]<=ink[p-1] && ink[p]<ink[p+1]) {
                strong[p]=1;
                for (let r=y-3;r<=y+3;r++) votes[r]++;
            }
        }
    }
    const candidates=[];
    for (let y=20;y<rows-20;y++) {
        if (votes[y]>=strips*.38 && votes[y]>votes[y-1] && votes[y]>=votes[y+1]) candidates.push(y);
    }
    const rules=[];
    for (const y of candidates.sort((a,b)=>votes[b]-votes[a])) {
        if (rules.some(r=>Math.abs(r.v*rows-y)<30)) continue;
        const path=[];
        let continuous=0;
        for (let j=0;j<strips;j++) {
            const p=j*rows+y;
            let peak=p, best=0;
            for (let q=p-17;q<=p+17;q++) {
                const score=mass[q]*(strong[q] ? 1 : .45)/(1+.025*Math.abs(p-q));
                if (score>best) { best=score; peak=q; }
            }
            continuous+=strong[peak];
            // A broad flat top can put the peak on the last pixel of a
            // rule. Centre the continuous stroke, ignoring separated ink.
            const left=mass[peak-1] ? mass[peak-2] : 0;
            const right=mass[peak+1] ? mass[peak+2] : 0;
            const weight=mass[peak-1]+mass[peak]+mass[peak+1]+left+right;
            path.push(mass[peak]<16 ? null : peak-p+(mass[peak+1]-mass[peak-1]+2*(right-left))/weight);
        }
        // Reject unrelated fragments and isolated lines. Fill small gaps
        // from the two neighbours before smoothing subpixel jitter.
        if (continuous<strips*.7) continue;
        const good=path.filter((v,j)=>v!==null && (j===0 || path[j-1]===null || Math.abs(v-path[j-1])<4));
        if (good.length<strips*.82) continue;
        const center=good.sort((a,b)=>a-b)[good.length>>1];
        const safe=path.map((v,j)=>{
            const left=path[j-1]??v, right=path[j+1]??v;
            if (v===null || (Math.abs(v-left)>1.7 && Math.abs(v-right)>1.7 && (v-left)*(v-right)>0)) {
                return ((left??center)+(right??center))/2;
            }
            return v;
        });
        const offsets=safe.map((_,j)=>(smooth(safe,j)-center)/rows);
        // A smooth fold can rise by four pixels between strips. Allow
        // that slope only if the neighbouring slopes agree.
        const steep=offsets.some((v,i)=>i && Math.abs(v-offsets[i-1])>.003);
        if (offsets.some((v,i)=>Math.abs(v)>.012 || (i && Math.abs(v-offsets[i-1])>.00365) ||
            (steep && i>1 && Math.abs(v-2*offsets[i-1]+offsets[i-2])>.0028))) continue;
        rules.push({v:(y+center)/rows,offsets});
    }
    if (rules.length<2) return null;
    rules.sort((a,b)=>a.v-b.v);
    // Keep the mapping monotone even between two closely spaced rules.
    for (let j=0;j<rules.length;j++) {
        const rule=rules[j];
        const gap=Math.min(rule.v-(rules[j-1]?.v??0),(rules[j+1]?.v??1)-rule.v);
        const limit=.2*gap;
        rule.offsets=rule.offsets.map(v=>Math.max(-limit,Math.min(limit,v)));
    }
    return rules;
}

// Decay the local displacement in empty areas. It is zero at the page
// margins and is applied in the original perspective resampling pass.
export function ruleRow(rules,v,row,left=0,span=1) {
    row.fill(0);
    for (let j=0;j<rules.length;j++) {
        const r=rules[j], other=rules[j+(v<r.v ? -1 : 1)];
        const range=Math.min(.09,v<r.v ? r.v : 1-r.v,other ? Math.abs(other.v-r.v) : 1);
        const t=Math.abs(r.v-v)/range;
        if (t>=1) continue;
        const weight=1-t*t*(3-2*t);
        for (let x=0;x<row.length;x++) {
            const u=Math.max(0,Math.min(1,(x/(row.length-1)*span-left-margin)/(1-2*margin)))*(strips-1);
            const i=Math.min(strips-2,Math.floor(u));
            row[x]+=weight*(r.offsets[i]+(r.offsets[i+1]-r.offsets[i])*(u-i));
        }
    }
}
