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
    const mass=new Float32Array(ink.length), votes=new Uint8Array(rows);
    for (let j=0;j<strips;j++) {
        for (let y=16;y<rows-16;y++) {
            const p=j*rows+y;
            const score=Math.min(ink[p-4],ink[p+4])-ink[p];
            if (score>13) mass[p]=score;
            // Six of seven samples have to darken together, so a row of
            // closely spaced letters is not mistaken for a printed rule.
            if (Math.min(ink[p-4],ink[p+4])-edge[p]>15 && ink[p]<=ink[p-1] && ink[p]<ink[p+1]) {
                for (let r=y-3;r<=y+3;r++) votes[r]++;
            }
        }
    }
    const candidates=[];
    for (let y=16;y<rows-16;y++) if (votes[y]>=strips*.65) candidates.push(y);
    const rules=[];
    for (const y of candidates.sort((a,b)=>votes[b]-votes[a])) {
        if (rules.some(r=>Math.abs(r.v*rows-y)<30)) continue;
        const path=[];
        for (let j=0;j<strips;j++) {
            const p=j*rows+y;
            let peak=p;
            for (let q=p-8;q<=p+8;q++) if (mass[q]>mass[peak]) peak=q;
            const weight=mass[peak-1]+mass[peak]+mass[peak+1];
            path.push(mass[peak]<16 ? null : peak-p+(mass[peak+1]-mass[peak-1])/weight);
        }
        // Reject unrelated fragments and isolated lines. Fill small gaps
        // from the two neighbours before smoothing subpixel jitter.
        const good=path.filter((v,j)=>v!==null && (j===0 || path[j-1]===null || Math.abs(v-path[j-1])<2.2));
        if (good.length<strips*.82) continue;
        const center=good.sort((a,b)=>a-b)[good.length>>1];
        const safe=path.map((v,j)=>{
            const left=path[j-1]??v, right=path[j+1]??v;
            if (v===null || (Math.abs(v-left)>1.7 && Math.abs(v-right)>1.7)) {
                return ((left??center)+(right??center))/2;
            }
            return v;
        });
        const offsets=safe.map((v,j)=>((2*v+(safe[j-1]??v)+(safe[j+1]??v))/4-center)/rows);
        // Discard large corrections and sudden jumps between strips.
        if (offsets.some((v,i)=>Math.abs(v)>.007 || (i && Math.abs(v-offsets[i-1])>.003))) continue;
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
export function ruleRow(rules,v,row) {
    row.fill(0);
    for (let j=0;j<rules.length;j++) {
        const r=rules[j], other=rules[j+(v<r.v ? -1 : 1)];
        const range=Math.min(.09,v<r.v ? r.v : 1-r.v,other ? Math.abs(other.v-r.v) : 1);
        const t=Math.abs(r.v-v)/range;
        if (t>=1) continue;
        const weight=1-t*t*(3-2*t);
        for (let x=0;x<row.length;x++) {
            const u=Math.max(0,Math.min(1,(x/(row.length-1)-margin)/(1-2*margin)))*(strips-1);
            const i=Math.min(strips-2,Math.floor(u));
            row[x]+=weight*(r.offsets[i]+(r.offsets[i+1]-r.offsets[i])*(u-i));
        }
    }
}
