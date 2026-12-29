// Catmull–Rom interpolation of the green channel (a proxy for luminance).
// Apply only the difference to RGB to keep colour balance unchanged.
function cubic(a,b,c,d,t) {
    return b+.5*t*(c-a+t*(2*a-5*b+4*c-d+t*(3*(b-c)+d-a)));
}

function row(data,p,t) {
    return cubic(data[p-4],data[p],data[p+4],data[p+8],t);
}

function coloured(data,p) {
    const r=data[p-1], g=data[p], b=data[p+1];
    return Math.max(r,g,b)-Math.min(r,g,b)>48;
}

export function printDetail(data,top,stride,tx,ty) {
    const p = top+1, q = p+stride;
    const a=data[p], b=data[p+4], c=data[q], d=data[q+4];
    const low = Math.min(a,b,c,d), high = Math.max(a,b,c,d);
    if (high-low<15 || high<75) return 0;
    // Ignore saturated logos, stamps and other coloured edges.
    if (coloured(data,p) || coloured(data,p+4) || coloured(data,q) || coloured(data,q+4)) return 0;
    const smooth = (a+(b-a)*tx)*(1-ty)+(c+(d-c)*tx)*ty;
    const sharp = cubic(row(data,p-stride,tx),row(data,p,tx),row(data,q,tx),row(data,q+stride,tx),ty);
    // Suppress ringing. The surrounding four pixels set the bounds.
    return Math.max(low,Math.min(high,sharp))-smooth;
}

// Boost narrow neutral strokes on light paper, without thresholding.
// Local white gaps between strokes must remain open.
export function clarifyPrint({data,width:w,height:h}, form=false) {
    const radius = Math.max(2,Math.min(6,Math.round(Math.min(w,h)/350)));
    const step = Math.max(1,Math.floor(radius/2));
    // Read from a single immutable plane. Otherwise darkening one stroke
    // changes the contrast measured for its neighbour.
    const gray = new Uint8Array(w*h);
    // Most form pixels belong to pale fields. Skip runs whose padded
    // neighbourhood has no ink, using exactly the same dark threshold.
    const pitch=Math.ceil(w/16), tiles=new Uint8Array(pitch*Math.ceil(h/16));
    for (let i=0,p=0;i<gray.length;i++,p+=4) {
        gray[i]=(data[p]+2*data[p+1]+data[p+2])>>2;
        if (gray[i]>184) continue;
        const x=i%w, y=(i-x)/w;
        const a=Math.max(0,x-radius)>>4, b=Math.min(w-1,x+radius)>>4;
        const first=(Math.max(0,y-radius)>>4)*pitch, last=(Math.min(h-1,y+radius)>>4)*pitch;
        tiles[first+a]=tiles[first+b]=tiles[last+a]=tiles[last+b]=1;
    }
    const limit=form ? 17 : 32;
    for (let y=radius;y<h-radius;y++) {
        for (let x=radius;x<w-radius;x++) {
            if (!tiles[(y>>4)*pitch+(x>>4)]) {
                x|=15;
                continue;
            }
            const i=y*w+x, p=i*4, value=gray[i];
            if (value<26 || value>249) continue;
            const chroma = Math.max(data[p],data[p+1],data[p+2])-Math.min(data[p],data[p+1],data[p+2]);
            if (chroma>limit) continue;
            let white = value, dark = value;
            for (let j=i-radius*w;j<=i+radius*w;j+=w*step) {
                for (let k=j-radius;k<=j+radius;k+=step) {
                    white = Math.max(white,gray[k]);
                    dark = Math.min(dark,gray[k]);
                }
            }
            if (white<216 || dark>184) continue;
            const strength = Math.min(1,(white-216)/26,(184-dark)/52,(limit-chroma)/14);
            // S-curve in local ink coverage, with a floor on the dynamic
            // range to avoid turning the paper grain into tiny black dots.
            const ink = Math.max(130,255-dark);
            const z = (255-value)/ink;
            const clean = z + .93*z*(1-z)*(2*z-1);
            const mean = (gray[i-1]+gray[i+1]+gray[i-w]+gray[i+w])/4;
            const target = 255-clean*(ink*.36+170*.64)*(1-.14*(1-z))+(value-mean)*.18;
            // Light on both sides of a dark ridge suggests a fine stroke
            // (including accents). Limit brightening at its centre.
            const ridge = Math.max(Math.min(gray[i-2],gray[i+2]),Math.min(gray[i-2*w],gray[i+2*w]))-value;
            const retain = Math.max(0,Math.min(1,(ridge-5)/40));
            const lift = target-value;
            const correction = lift > 0 ? lift*(1-retain*.78) : lift;
            const change = Math.max(-35,Math.min(52,correction))*strength;
            for (let ch=0;ch<3;ch++) data[p+ch]+=change+(value-data[p+ch])*.7*strength;
        }
    }
}
