// Local paper shadows left after white balance. A crease has a broad
// neutral core and a gradual transition back to white paper. Fine rules,
// letters, coloured marks and the edges of solid fills must stay intact.
export function liftCreases({data,width:w,height:h}, enabled) {
    const radius = Math.max(1,Math.round(Math.min(w,h)/420));
    const shade = new Uint8Array(w*h);
    for (let i=0,p=0;i<shade.length;i++,p+=4) {
        const r=data[p], g=data[p+1], b=data[p+2];
        const gray = (r+2*g+b)>>2;
        if (gray>=253 || gray<150 || Math.max(r,g,b)-Math.min(r,g,b)>18) continue;
        shade[i] = 255-gray;
    }
    // Sample overlapping windows on large exports to bound work on mobile.
    const step = Math.max(1,Math.floor(radius/2));
    const minimum = Math.max(20,w*h*.00008)/(step*step);
    const paper = enabled && new Uint8Array(shade.length);
    let count = 0;
    for (let y=radius;y<h-radius;y+=step) {
        for (let x=radius;x<w-radius;x+=step) {
            const i = y*w+x;
            if (shade[i]<5) continue;
            // Keep only darkness shared across a neighbourhood wider
            // than a pen stroke. A nearby stroke cannot set the paper tone.
            let shared = shade[i];
            for (let j=i-radius*w;j<=i+radius*w && shared;j+=w) {
                for (let k=j-radius;k<=j+radius;k++) shared = Math.min(shared,shade[k]);
            }
            if (!shared) continue;
            // Look for both white paper and a gradient. A uniform grey
            // rectangle next to white has no intermediate paper tones.
            let peak = shared, pale = shared, white = false;
            for (let d=radius;d<=16*radius;d*=2) {
                for (const q of [x>=d ? i-d : i,x+d<w ? i+d : i,y>=d ? i-w*d : i,y+d<h ? i+w*d : i]) {
                    const value = shade[q];
                    if (value) {
                        peak = Math.max(peak,value);
                        pale = Math.min(pale,value);
                    } else if (Math.min(data[q*4],data[q*4+1],data[q*4+2])>249) white = true;
                }
            }
            if (!white || peak-pale<5 || pale>peak*.86) continue;
            count++;
            if (!enabled) {
                if (count>=minimum) return true;
                continue;
            }
            for (let j=i-radius*w;j<=i+radius*w;j+=w) {
                for (let k=j-radius;k<=j+radius;k++) paper[k] = Math.max(paper[k],shared);
            }
        }
    }
    if (count<minimum) return false;
    for (let i=0;i<paper.length;i++) {
        if (!paper[i]) continue;
        const lift = Math.min(shade[i]*.94,paper[i]*1.18);
        const p = i*4;
        data[p]+=lift;
        data[p+1]+=lift;
        data[p+2]+=lift;
    }
    return true;
}
