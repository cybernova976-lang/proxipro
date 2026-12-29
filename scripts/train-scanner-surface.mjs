// Run from the project root with node scripts/train-scanner-surface.mjs.
// Train only on procedural two-dimensional patches. No imports from the
// test photo collection and no document content in the weights.
import { writeFileSync } from 'node:fs';

const taps = [[0,0]];
for (const d of [1,5]) {
    for (let y=-d;y<=d;y+=d) for (let x=-d;x<=d;x+=d) if (x || y) taps.push([x,y]);
}
const size=taps.length*3, hidden=20, stride=size+4;
const input=new Float64Array(size), units=new Float64Array(hidden);
const expected=new Float64Array(3), output=new Float64Array(3);
const weights=new Float64Array(3+hidden*stride);
const grad=weights.slice(), first=weights.slice(), second=weights.slice();
let seed=704359;
function random() {
    seed=(Math.imul(seed,1664525)+1013904223)>>>0;
    return seed/4294967296;
}

const noise=()=>random()+random()-1;
const clamp=(v,lo,hi)=>Math.max(lo,Math.min(v,hi));
function example() {
    // Paper, a flat printed field, and sometimes its horizontal/vertical
    // boundary. Generate all colours, including warm and cool stocks.
    const form=random()<.48;
    const paper=form ? 249+noise()*3 : 246+noise()*7;
    const fill=form ? 7+random()*11 : random()<.65 ? 3+random()**2*37 : 0;
    const chroma=fill ? Math.min(1,(fill+1)/7) : 0;
    const hue=(random()<.5 ? -1 : 1)*(1+random()*5);
    const red=form ? hue : noise()*15*chroma, blue=form ? -hue+noise()*3 : noise()*15*chroma;
    const contrast=form ? .52+random()*.48 : 1;
    const angle=random()<.8 ? (random()<.5 ? 0 : Math.PI/2) : random()*Math.PI;
    const ca=Math.cos(angle), sa=Math.sin(angle);
    const start=form ? -random()*8 : random()<.6 ? -9 : noise()*6;
    const end=start+(form ? 2+random()*9 : 1+random()*26);
    // Uneven exposure, a narrow ridge with a bright lip, or a broad
    // irregular shadow. The ridge can meet the printed field at any angle.
    const t=random()*2*Math.PI, cx=Math.cos(t), cy=Math.sin(t);
    const width=.55+random()**2*5, centre=noise()*width*1.7;
    const height=random()<.57 ? 3+random()**2*44 : 0;
    const lip=random()*.48, bend=noise()*.09;
    const exposure=noise()*3.5, grain=.3+random()*4.6, missing=random()*.26;
    const warm=noise()*3.2, green=noise()*2.2;
    const cast=noise()*.18;
    for (let j=0;j<taps.length;j++) {
        const [x,y]=taps[j];
        const at=x*ca+y*sa, inside=at>=start && at<=end;
        const u=(inside ? red : 0), v=(inside ? blue : 0);
        const luminance=paper-(inside ? fill : 0);
        if (!j) {
            expected[0]=(248-luminance)/16;
            expected[1]=u/10;
            expected[2]=v/10;
        } else if (random()<missing) {
            for (let c=0;c<3;c++) input[j*3+c]=input[c];
            continue;
        }
        const distance=(x*cx+y*cy+ bend*(y*cx-x*cy)**2-centre)/width;
        const shadow=height*(Math.exp(-1.5*distance*distance)-lip*Math.exp(-4*(distance+1.1)**2));
        // A camera's exposure curve can compress lightly printed areas.
        const observed=paper+(luminance-paper)*contrast;
        const l=clamp(observed-shadow+exposure+grain*noise(),184,253);
        const tint=warm+cast*shadow;
        input[3*j]=(248-l)/16;
        input[3*j+1]=(u*contrast+tint+green+noise()*2)/10;
        input[3*j+2]=(v*contrast-tint+green+noise()*2)/10;
    }
}

function predict() {
    output.set(weights.subarray(0,3));
    for (let j=0,k=3;j<hidden;j++,k+=stride) {
        let v=weights[k];
        for (let i=0;i<size;i++) v+=input[i]*weights[k+1+i];
        units[j]=Math.max(0,v);
        if (v>0) for (let c=0;c<3;c++) output[c]+=v*weights[k+size+1+c];
    }
}
for (let i=3;i<weights.length;i++) weights[i]=(random()-.5)*.32;
const steps=14000, batch=40;
for (let step=1;step<=steps;step++) {
    grad.fill(0);
    for (let b=0;b<batch;b++) {
        example();
        predict();
        for (let c=0;c<3;c++) {
            output[c]-=expected[c];
            grad[c]+=output[c];
        }
        for (let j=0,k=3;j<hidden;j++,k+=stride) {
            if (!units[j]) continue;
            let error=0;
            for (let c=0;c<3;c++) {
                error+=output[c]*weights[k+size+1+c];
                grad[k+size+1+c]+=output[c]*units[j];
            }
            grad[k]+=error;
            for (let i=0;i<size;i++) grad[k+1+i]+=input[i]*error;
        }
    }
    const rate=.003*(1-.98*step/steps)*Math.sqrt(1-.999**step)/(1-.9**step);
    for (let j=0;j<weights.length;j++) {
        const g=grad[j]/batch;
        first[j]=.9*first[j]+.1*g;
        second[j]=.999*second[j]+.001*g*g;
        weights[j]-=rate*first[j]/(Math.sqrt(second[j])+1e-8);
    }
}

// Quantize and test on an independent stream before replacing the module.
for (let i=0;i<weights.length;i++) weights[i]=+weights[i].toFixed(6);
seed=309531;
const before=[0,0,0], after=[0,0,0], count=20000;
for (let i=0;i<count;i++) {
    example();
    predict();
    for (let c=0;c<3;c++) {
        const factor=(c ? 10 : 16)/count;
        before[c]+=Math.abs(input[c]-expected[c])*factor;
        after[c]+=Math.abs(output[c]-expected[c])*factor;
    }
}
console.log('Synthetic holdout, mean absolute error [luminance, R-G, B-G]', {before,after});
if (!after.every((v,c)=>v<before[c])) throw new Error('Surface model failed validation');
const rows=[];
for (let i=3;i<weights.length;i+=stride) rows.push('    ['+weights.slice(i,i+stride).join(',')+'],');
writeFileSync('resources/js/scanner/surface-model.js',[
    '// Generated by node scripts/train-scanner-surface.mjs on synthetic paper patches.',
    '// Each hidden unit has one bias, three weights per tap and three output weights.',
    'export const taps = '+JSON.stringify(taps)+';',
    'export const bias = ['+weights.slice(0,3).join(',')+'];',
    'export const neurons = [',...rows,'];','',
].join('\n'));
