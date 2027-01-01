import { distance, samePage } from './guide.js';

// Compare fine detail at the actual capture resolution. Sample patches
// across the interior so a desk texture or a folder cannot win the burst.
export function focusScore({data,width:w,height:h}, tile = Math.max(w,h)) {
    let fine = 0, contrast = 0;
    for (let y=2;y<h-2;y+=2) for (let x=2;x<w-2;x+=2) {
        if (x%tile<2 || y%tile<2 || x%tile>=tile-2 || y%tile>=tile-2) continue;
        const p = 4*(y*w+x)+1;
        const across = Math.abs(data[p-8]-data[p+8]);
        const down = Math.abs(data[p-8*w]-data[p+8*w]);
        const far = Math.max(across,down);
        if (far<26) continue;
        const step = across>down ? 4 : 4*w;
        let peak = 0;
        for (let j=-2;j<2;j++) peak = Math.max(peak,Math.abs(data[p+j*step]-data[p+(j+1)*step]));
        fine += Math.min(peak,far);
        contrast += far;
    }
    return contrast ? fine/contrast : 0;
}

export function detailSampler() {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d',{willReadFrequently:true});
    const size = 72;
    canvas.width = 4*size;
    canvas.height = 5*size;
    return (photo,[a,b,c,d]) => {
        ctx.clearRect(0,0,canvas.width,canvas.height);
        for (let y=0;y<5;y++) for (let x=0;x<4;x++) {
            const u = (x+1)/5, v = (y+1)/6;
            const at = i => (a[i]*(1-u)+b[i]*u)*(1-v)+(d[i]*(1-u)+c[i]*u)*v;
            ctx.drawImage(photo, Math.round(at(0)*photo.width-size/2),Math.round(at(1)*photo.height-size/2),
                size,size,x*size,y*size,size,size);
        }
        // Exclude seams between unrelated patches.
        const pixels = ctx.getImageData(0,0,canvas.width,canvas.height);
        const score = focusScore(pixels,size);
        ctx.clearRect(0,0,canvas.width,canvas.height);
        return score;
    };
}

// Own at most one saved canvas in addition to the exposure being scored.
// Its exact corners and ink signature must travel with the chosen pixels.
export function burst() {
    let best, first, count = 0;
    function clear() {
        if (best) best.photo.width = 0;
        best = null;
        count = 0;
    }
    function offer(photo,shot,score,now,capture,preferLatest=false) {
        if (!shot.print || shot.tip || shot.partial) {
            clear();
            photo.width = 0;
            return null;
        }
        if (best && (now-first>1100 || best.photo.width!==photo.width || best.photo.height!==photo.height ||
            distance(best.shot.points,shot.points)>.04 || !samePage(best.shot.print,shot.print))) clear();
        if (!best) first = now;
        // Prefer a clear exposure over a specular highlight with a sharp rim.
        if (shot.paper?.card && shot.glare) score -= .25 + 4*shot.glare.fraction;
        if (!best || preferLatest || best.rechecked || score>=best.score) {
            if (best) best.photo.width = 0;
            best = {photo,shot,score,rechecked:preferLatest};
        } else photo.width = 0;
        count++;
        if (!capture || count<2) return null;
        const winner = best;
        best = null;
        count = 0;
        return winner;
    }
    return {offer,clear};
}
