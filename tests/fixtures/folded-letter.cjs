// Shared by the raw pixel tests and the mobile browser's JPEG encoder.
module.exports=function foldedLetter({height=1280,heading=false,jpeg=false}) {
    const width=height*.75;
    function pixel(col,row) {
        const x=col/width, y=row/height;
        const top=y-.136-.044*x, left=x-.222+.24*y;
        const right=.827+.068*y-x, bottom=.89+.052*x-y;
        // The same dark gap can be a banner on a cropped page with text above it.
        const header=heading && y<.22 && left>0 && right>0;
        if (header && y>.103 && top<0) return [51,45,33];
        if (header || (Math.min(top,left,right,bottom)>=0 && top+left>.036 &&
            top+right>.092 && bottom+right>.11 && bottom+left*.95>.086)) {
            const ink=(y*63)%1<.21 && (x*102)%1<.62 && left>.11 && right>.12;
            const l=header ? ((x*70)%1<.27 && y>.065 && y<.093 ? 35 : 235) : ink ? 31 : 184+13*y;
            return [l,l+2,l+7];
        }
        // Loose scrap above the sheet, bright strip to its right, textured table.
        if (!heading && x>.23 && x<.755 && y<.035+.05*x+.004*Math.sin(91*x)) return [182,180,185];
        if (x>.85+.07*y && x<.91+.07*y && y<.54) return [186,172,140];
        const shade=29+20*Math.sin(391*x)+16*Math.cos(240*y);
        return x<.26-.24*y ? [99,92,87] : [shade+33,shade+9,shade];
    }
    const data=new Uint8ClampedArray(width*height*4);
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) data.set([...pixel(x,y),255],4*(y*width+x));
    if (!jpeg) return {width,height,data};
    const canvas=document.createElement('canvas');
    canvas.width=width;
    canvas.height=height;
    canvas.getContext('2d').putImageData(new ImageData(data,width,height),0,0);
    return canvas.toDataURL('image/jpeg',.92).split(',')[1];
};
