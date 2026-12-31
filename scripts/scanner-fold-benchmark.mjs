// Validate the full detector and its inverse map on paired synthetic forms.
// Flat reference sheets and synthetic curves are distinct from training profiles.
import { formRules,ruleRow } from '../resources/js/scanner/form-rules.js';
import { projection } from '../resources/js/scanner/geometry.js';

const width=820,height=1280;
const matrix=projection([[0,0],[width-1,0],[width-1,height-1],[0,height-1]]);
const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
const row=new Float32Array(width);
const data=new Uint8ClampedArray(width*height*4);
let detected=0,before=0,after=0,counts=0,flat=0,forms=0;
for (const amplitude of [0,3,6,9,12]) for (const shape of [0,1,2]) for (const centre of [240,350,460,570]) {
    const rulesAt=[240,515,788,1064];
    const bend=(x,i)=>{
        const d=(x-centre-i*9)/width;
        return (i%2 ? -1 : 1)*amplitude*(shape===0 ? Math.exp(-65*d*d) :
            shape===1 ? Math.max(0,1-5*Math.abs(d)) : .65*Math.sin(10*d)+.23*Math.sin(23*d));
    };
    data.fill(239);
    for (const [i,y] of rulesAt.entries()) {
        for (let x=24;x<width-24;x++) {
            const v=Math.round(y+bend(x,i));
            for (let j=-1;j<=1;j++) data.set([42,60,106,255],4*((v+j)*width+x));
        }
    }
    const rules=formRules({width,height,data},matrix,lines);
    if (amplitude) {
        forms++;
        if (rules?.length===rulesAt.length) detected++;
    }
    for (const [i,y] of rulesAt.entries()) {
        row.fill(0);
        if (rules) ruleRow(rules,y/(height-1),row);
        // Straightness is invariant to translation. Compare each line with
        // its own mean height on the same interval before and after mapping.
        let average=0,shift=0;
        for (let x=60;x<width-60;x++) { average+=bend(x,i); shift+=row[x]; }
        average/=width-120;
        shift/=width-120;
        for (let x=60;x<width-60;x++) {
            const dy=bend(x,i)-average;
            const residual=dy-(row[x]-shift)*(height-1);
            if (!amplitude) flat=Math.max(flat,Math.abs(row[x]*(height-1)));
            else {
                before+=Math.abs(dy);
                after+=Math.abs(residual);
                counts++;
            }
        }
    }
}
console.log({forms,detected,flat,raw:before/counts,corrected:after/counts});
