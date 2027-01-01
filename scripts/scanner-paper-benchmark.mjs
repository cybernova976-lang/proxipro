// Local, paired photographs and flatbed reference. Print aggregates only.
// No OCR, network, cache or image export. Requires the optional canvas
// package from the development installation of pdfjs-dist.
import {readFileSync} from 'node:fs';
import {createCanvas,loadImage} from '@napi-rs/canvas';
import {analyse} from '../resources/js/scanner/analyse.js';
import {render} from '../resources/js/scanner/render.js';

const [reference,...photos]=process.argv.slice(2);
if (!reference || !photos.length) throw new Error('Provide an upright flatbed scan and one or more photos of the same form.');
const scale=(picture,n)=>{
    const k=Math.min(1,n/Math.max(picture.width,picture.height));
    const canvas=createCanvas(Math.round(k*picture.width),Math.round(k*picture.height));
    const ctx=canvas.getContext('2d');
    ctx.imageSmoothingQuality='high';
    ctx.drawImage(picture,0,0,canvas.width,canvas.height);
    return ctx.getImageData(0,0,canvas.width,canvas.height);
};

// Use the central 91% by 92.4% of the page. Only compare bright, quiet
// areas in corresponding cells. Averages over the whole picture would
// change with the amount of print and the thickness of the margins.
function paper({data,width:w,height:h}) {
    const cells=[];
    let noise=0,count=0;
    for (let x=0;x<8;x++) for (let y=0;y<12;y++) {
        const rgb=[[],[],[]];
        const u=.045+x*.114,v=.035+y*.077;
        for (let j=Math.ceil(h*v);j<h*(v+.077);j+=2) for (let i=Math.ceil(w*u);i<w*(u+.114);i+=2) {
            const p=4*(j*w+i);
            if (Math.min(data[p],data[p+1],data[p+2])<202) continue;
            let edge=false;
            for (let c=p;c<p+3;c++) {
                if (Math.max(Math.abs(data[c]-data[c+4]),Math.abs(data[c]-data[c+4*w]))>12) edge=true;
            }
            if (edge) continue;
            for (let c=0;c<3;c++) rgb[c].push(data[p+c]);
            noise+=Math.abs(data[p]-data[p+2]-data[p+4]+data[p+6]);
            count++;
        }
        cells.push(rgb[0].length ? rgb.map(values=>values.sort((a,b)=>a-b)[values.length>>1]) : null);
    }
    if (!count) throw new Error('No comparable paper samples');
    return {cells,noise:noise/count};
}

const read=path=>loadImage(readFileSync(path));
const target=paper(scale(await read(reference),1750));
for (const [index,file] of photos.entries()) {
    const photo=await read(file);
    const {frame:f,partial,profile,lines,rules,turns}=analyse(scale(photo,560),scale(photo,1240),null,null);
    if (!f || turns || profile!=='form') throw new Error('Expected a detected upright form at position '+(index+1));
    const output=render({image:scale(photo,1750),auto:true,mode:'document',corners:f.bounds||f.corners,
        curves:f.curves,mesh:f.mesh,printed:!!f.printed,onColour:!!f.onColour,profile,lines,rules});
    const measured=paper(output);
    let diff=0,cells=0;
    for (const [i,cell] of measured.cells.entries()) {
        if (!cell || !target.cells[i]) continue;
        for (let c=0;c<3;c++) diff+=Math.abs(cell[c]-target.cells[i][c]);
        cells++;
    }
    if (!cells) throw new Error('No common paper samples');
    console.log({photo:index+1,partial,cells,rgbError:diff/(3*cells),
        redBlueVariation:measured.noise,referenceVariation:target.noise});
}
