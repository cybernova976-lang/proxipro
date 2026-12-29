// A slightly curled sheet can leave the text sloped after perspective
// correction. Measure the residual on the original pixels, before rendering.
// Require multiple lines agreeing in two separate parts of the page.
export function textSlope({data,width,height}, [a,b,c,d,e,f,g,k]) {
    const rows = 640, limit = 14;
    if (Math.min(width,height)<320) return 0;
    const dy = 4*width*Math.max(1,Math.round(height/rows));
    const dx = 4*Math.max(1,Math.round(width/rows));
    const slopes = [];
    for (let band=0;band<3;band++) {
        const pos = [], ink = [];
        const start = 50+band*180;
        for (let i=0;i<140;i++) {
            const u = .08+i*.84/139;
            for (let j=0;j<180;j++) {
                const v = (start+j)/rows, scale = 1/(1+g*u+k*v);
                const x = Math.round((a*u+b*v+c)*scale), y = Math.round((d*u+e*v+f)*scale);
                const p = 4*(y*width+x)+1;
                if (Math.max(data[p-dx],data[p+dx],data[p-dy],data[p+dy])-data[p]<34) continue;
                ink.push(j+limit);
                pos.push(u-.5);
            }
        }
        // Exclude sparse marks, photographs and dense areas of colour.
        if (ink.length<550 || ink.length>6200) continue;
        const bins = new Float32Array(180+2*limit);
        let best = 0, flat = 0, slope = 0, lines = 0;
        for (let rise=-limit;rise<=limit;rise++) {
            bins.fill(0);
            for (let i=0;i<ink.length;i++) {
                const row = ink[i]-rise*pos[i], n = Math.floor(row);
                bins[n] += 1-(row-n);
                bins[n+1] += row-n;
            }
            // Projecting the ink along the text produces distinct peaks.
            let energy = 0, peaks = 0, last = -6;
            for (let i=1;i<bins.length-1;i++) {
                const v = bins[i];
                energy += Math.min(v,106)**2;
                if (v>11 && v>=bins[i-1] && v>bins[i+1] && i-last>4) {
                    peaks++;
                    last = i;
                }
            }
            if (!rise) flat = energy;
            if (energy>best) { best=energy; slope=rise; lines=peaks; }
        }
        if (lines>=6 && best>flat*1.065 && Math.abs(slope)<limit) slopes.push(slope);
    }
    if (slopes.length<2 || Math.max(...slopes)-Math.min(...slopes)>5) return 0;
    return slopes.reduce((sum,n) => sum+n,0)/(slopes.length*rows);
}
