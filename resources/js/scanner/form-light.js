// The light falling on the paper changes more slowly than the boxes on a
// form. Prefer brighter neighbours without letting a highlight or a dark
// illustration determine the exposure of the surrounding page.
export function formLight({light,tint,cols,rows}) {
    const source=light.slice(), channels=tint.map(t=>t.slice());
    for (let y=0;y<rows;y++) {
        for (let x=0;x<cols;x++) {
            const i=y*cols+x;
            // A broad ink stroke can occupy a whole tile. If the paper
            // on both sides agrees, use it for the white point instead.
            const across=x>=2 && x<cols-2 ? Math.min(source[i-2],source[i+2]) : 0;
            const along=y>=2 && y<rows-2 ? Math.min(source[i-2*cols],source[i+2*cols]) : 0;
            const outside=Math.max(across,along);
            const base=source[i]<.7*outside ? outside : source[i];
            let weight=0, sum=0, r=0, g=0, b=0;
            for (let a=Math.max(0,y-2);a<=Math.min(rows-1,y+2);a++) {
                for (let c=Math.max(0,x-2);c<=Math.min(cols-1,x+2);c++) {
                    const j=a*cols+c, delta=source[j]/base-1;
                    if (Math.abs(delta)>.16) continue;
                    const w=(3-Math.abs(a-y))*(3-Math.abs(c-x))*(1+Math.max(-.8,delta*9));
                    sum+=w*source[j];
                    r+=w*channels[0][j];
                    g+=w*channels[1][j];
                    b+=w*channels[2][j];
                    weight+=w;
                }
            }
            light[i]=base*.42+.58*sum/weight;
            tint[0][i]=r/weight;
            tint[1][i]=g/weight;
            tint[2][i]=b/weight;
        }
    }
}

// Separate brightness from chroma. The steep black-text response clips
// coloured type and also drives faint fills and paper to the same white.
export function formPixel(data,i,r,g,b,edge) {
    const y=(r+g*2+b)*.25;
    const spread=Math.max(r,g,b)-Math.min(r,g,b);
    const ink=Math.max(0,Math.min(1,(spread-7)/16,(200-y)/54));
    const paper=Math.max(0,Math.min(1,(y-165)/54));
    const neutral=Math.max(y*.65,y*1.12-22-edge*.35);
    const colour=y+.32*(245-y);
    const base=neutral+(colour-neutral)*ink;
    const luma=base+(Math.min(252,245+(y-249)*.67)-base)*paper;
    const saturation=1+ink*(.25+.42*Math.max(0,1-spread/53))-paper*.22;
    data[i]=luma+(r-y)*saturation;
    data[i+1]=luma+(g-y)*saturation;
    data[i+2]=luma+(b-y)*saturation;
}

// Smooth only low-contrast paper. Keep one unmodified row so neither a
// letter nor a colour edge can bleed into neighbouring background pixels.
export function cleanPaper({width:w,height:h,data}) {
    const stride=w*4, previous=data.slice(0,stride);
    for (let y=1;y<h-1;y++) {
        const start=y*stride;
        previous.set(data.subarray(start,start+3));
        for (let k=4;k<stride-4;k+=4) {
            const i=start+k;
            const r=data[i], g=data[i+1], b=data[i+2];
            if (Math.min(r,g,b)>201) {
                const north=previous[k+1], west=previous[k-3], east=data[i+5], south=data[i+stride+1];
                const delta=Math.max(
                    Math.max(north,west,east,south,g)-Math.min(north,west,east,south,g),
                    Math.abs(previous[k]-r),Math.abs(previous[k-4]-r),Math.abs(data[i+4]-r),Math.abs(data[i+stride]-r),
                    Math.abs(previous[k+2]-b),Math.abs(previous[k-2]-b),Math.abs(data[i+6]-b),Math.abs(data[i+stride+2]-b)
                );
                if (delta<18) {
                    const amount=Math.min(1,(18-delta)*.125)*.2;
                    data[i]+=amount*(previous[k]+previous[k-4]+data[i+4]+data[i+stride]-4*r);
                    data[i+1]+=amount*(north+west+east+south-4*g);
                    data[i+2]+=amount*(previous[k+2]+previous[k-2]+data[i+6]+data[i+stride+2]-4*b);
                }
            }
            previous[k]=r;
            previous[k+1]=g;
            previous[k+2]=b;
        }
    }
}
