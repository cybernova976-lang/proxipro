import {lineAt,pixels} from './scan.js';
import {cssFont} from './typography.js';

// A tap may land in a hole of a large light letter, or miss the dark-ink
// detector completely. Only replace its suggestion for a verified caption.
export function captionAt(page,point,detected) {
    if (detected && (detected.slope || ['handwriting','signature'].includes(detected.kind))) return null;
    const proposal=lineAt(page,point,true);
    if (!proposal || proposal.h<7 || proposal.w<1.35*proposal.h) return null;
    const caption=photoCaption(page,proposal);
    if (!caption?.style.reversed) return null;
    const {box}=caption;
    if (point.x<box.x || point.x>box.x+box.w || point.y<box.y || point.y>box.y+box.h) return null;
    return {...box,caption,kind:'print'};
}

// A poster title can be surrounded by padding, an underline or another colour.
// Only tighten a selection when a flat border and ONE run of glyphs provide
// independent evidence. Keep the usual review for columns and separate lines.
export function photoCaption(page, box) {
    if (box.slope || box.edge || box.w<box.h*1.35 || box.h<7) return null;
    const sx=page.canvas.width/page.viewport.width;
    if (box.w*box.h*sx*sx>2400000) return null;
    const p=pixels(page,box);
    const {w,h,data}=p;
    if (w<18 || h<10) return null;
    const border=[];
    for (let x=0;x<w;x+=2) border.push(x,(h-1)*w+x);
    for (let y=1;y<h-1;y+=2) border.push(y*w,(y+1)*w-1);
    const background=[0,1,2].map(c=>border.map(i=>data[4*i+c]).sort((a,b)=>a-b)[border.length>>1]);
    const [r,g,b]=background;
    const bg=.3*r+.6*g+.1*b;
    const reversed=bg<125;
    const onPaper=i=>Math.max(Math.abs(data[i*4]-r),Math.abs(data[i*4+1]-g),Math.abs(data[i*4+2]-b))<36;
    if (border.filter(onPaper).length<border.length*.72) return null;

    // Estimate the ink independently of the size of the rectangle. A line
    // of another colour must not inflate the cap height or shift the baseline.
    const histogram=new Uint32Array(256);
    for (let i=0;i<w*h;i++) histogram[Math.round(p.light(i))]++;
    let rank=Math.max(2,w*h*.018);
    let extreme=reversed ? 255 : 0;
    while ((rank-=histogram[extreme])>0) extreme+=reversed ? -1 : 1;
    const contrast=extreme-bg;
    if (Math.abs(contrast)<100) return null;
    let n=0;
    const fg=[0,0,0];
    for (let i=0;i<w*h;i++) {
        if ((p.light(i)-bg)/contrast<.95) continue;
        n++;
        for (let c=0;c<3;c++) fg[c]+=data[4*i+c];
    }
    const ink=fg.map(v=>Math.round(v/n));
    const vector=ink.map((v,c)=>v-background[c]);
    const length=vector.reduce((s,v)=>s+v*v,0);
    const rows=new Uint32Array(h), cols=new Uint32Array(w);
    const decoration=new Uint32Array(h);
    for (let i=0;i<w*h;i++) {
        const dr=data[4*i]-r,dg=data[4*i+1]-g,db=data[4*i+2]-b;
        const alpha=(dr*vector[0]+dg*vector[1]+db*vector[2])/length;
        const y=Math.floor(i/w);
        if (dr*dr+dg*dg+db*db-alpha*alpha*length>65*65) {
            decoration[y]++;
        } else if (alpha>.42) {
            rows[y]++;
            cols[i%w]++;
        }
    }
    const peak=rows.reduce((a,b)=>Math.max(a,b),0);
    const first=rows.findIndex(v=>v>=peak*.04), last=rows.findLastIndex(v=>v>=peak*.04);
    const height=last-first+1;
    if (height<10 || height<.23*h || peak<height*.9 || first<1 || last>=h-1) return null;
    const left=cols.findIndex(v=>v>=height*.06),right=cols.findLastIndex(v=>v>=height*.06);
    const width=right-left+1;
    if (width<height*1.8 || width<w*.38 || left<1 || right>=w-1) return null;
    let count=0,gap=0;
    for (let y=first;y<=last;y++) {
        if (rows[y]<peak*.015 || decoration[y]>width*.035) return null;
        count+=rows[y];
    }
    for (let x=left;x<=right;x++) {
        gap=cols[x] ? 0 : gap+1;
        if (gap>height*.55) return null;
    }
    const density=count/(width*height);
    if (density<.12 || density>.79) return null;

    // Keep an antialias margin without touching a neighbouring decoration.
    const pad=Math.max(2,Math.round(height*.09));
    let top=first,bottom=last;
    while (top>0 && first-top<pad && !decoration[top-1]) top--;
    while (bottom<h-1 && bottom-last<pad && !decoration[bottom+1]) bottom++;
    const start=Math.max(0,left-pad), end=Math.min(w,right+pad+1);
    const rect={x:(p.left+start)/p.sx,y:(p.top+top)/p.sy,w:(end-start)/p.sx,h:(bottom-top+1)/p.sy};
    const hex=rgb=>'#'+rgb.map(v=>v.toString(16).padStart(2,'0')).join('');
    const glyphs={x:(left-start)/p.sx,y:(first-top)/p.sy,w:width/p.sx,h:height/p.sy};
    const style={paper:hex(background),color:hex(ink),reversed,bold:density>.33,
        size:Math.min(144,Math.round(glyphs.h/.72*10)/10),
        anchor:{left:glyphs.x,baseline:glyphs.y+glyphs.h,spread:0}};
    return {box:rect,glyphs,style};
}

// A display font may not be installed. Match width and height independently
// to the original letters, never to the user's replacement or the marquee.
export function captionStyle(caption,match,text,ctx) {
    if (!text || /[\r\n]/.test(text)) return match;
    const {glyphs}=caption;
    const style=match || {...caption.style,family:'sans',italic:false,confident:false};
    if('letterSpacing' in ctx) ctx.letterSpacing='0px';
    ctx.font=cssFont(style,100);
    const m=ctx.measureText(text);
    const height=m.actualBoundingBoxAscent+m.actualBoundingBoxDescent;
    const width=m.actualBoundingBoxLeft+m.actualBoundingBoxRight;
    const size=Math.round(1000*glyphs.w/width)/10;
    const capScale=100*glyphs.h/(size*height);
    if (!(size>=3 && size<=144 && capScale>=.72 && capScale<=1.38)) return match;
    return {...style,size,anchor:{...style.anchor,left:glyphs.x,capScale,
        baseline:glyphs.y+glyphs.h*m.actualBoundingBoxAscent/height}};
}
