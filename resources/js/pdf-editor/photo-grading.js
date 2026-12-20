// The same pipeline is used for thumbnail, preview, export and history replay.
export const looks={
    clear:{contrast:12,saturation:9,shadows:18,highlights:-12,sharp:28},
    sun:{warmth:40,light:5,contrast:8,saturation:14,vignette:25},
    ocean:{warmth:-32,shadows:12,contrast:12,saturation:24},
    print:{saturation:-100,contrast:26,highlights:-10,sharp:44},
    film:{saturation:-36,contrast:-12,shadows:19,warmth:30,vignette:46},
    night:{shadows:52,highlights:-24,contrast:8,light:6,sharp:18},
};

// Keep only adjacent rows of the source for sharpening, even for large prints.
// Never mix RGB from a transparent neighbour into an opaque edge.
export function grade(ctx,edit,adjust) {
    const {width:w,height:h}=ctx.canvas;
    const {warmth=0,vignette=0,shadows=0,highlights=0,sharp=0}=edit;
    const stride=w*4;
    let previous;
    for(let y=0;y<h;y+=128) {
        const count=Math.min(128,h-y);
        const block=ctx.getImageData(0,y,w,Math.min(h-y,count+(sharp?1:0)));
        const pixels=block.data;
        const raw=sharp?pixels.slice():null;
        if(warmth||vignette||shadows||highlights||sharp) {
            for(let j=0;j<count;j++) {
                const v=((y+j+.5)/h-.5)*2;
                for(let x=0,i=j*stride;x<w;x++,i+=4) {
                    if(!pixels[i+3]) continue;
                    const l=(pixels[i]*.2126+pixels[i+1]*.7152+pixels[i+2]*.0722)/255;
                    const delta=(shadows*(1-l)**2+highlights*l*l)*.72;
                    const u=((x+.5)/w-.5)*2;
                    const d=Math.min(1,(v*v+u*u)*.5);
                    const gain=1-vignette/100*d*d*(3-2*d)*.87;
                    const a=(!j&&previous)?previous:raw,above=j?i-stride:i;
                    const below=y+j<h-1?i+stride:i, left=x?i-4:i, right=x+1<w?i+4:i;
                    for(let k=0;k<3;k++) {
                        const value=pixels[i+k];
                        let detail=0;
                        if(sharp) {
                            const diff=(a[above+3]?value-a[above+k]:0)+(raw[below+3]?value-raw[below+k]:0)
                                +(raw[left+3]?value-raw[left+k]:0)+(raw[right+3]?value-raw[right+k]:0);
                            detail=Math.max(-36,Math.min(36,diff*sharp/340));
                        }
                        pixels[i+k]=(value+delta+detail+warmth*(k===0 ? .45:k===2?-.48:.045))*gain;
                    }
                }
            }
        }
        if(raw) previous=raw.slice((count-1)*stride,count*stride);
        adjust(pixels.subarray(0,count*stride),edit);
        ctx.putImageData(block,0,y,0,0,w,count);
    }
}
