// Controlled illumination benchmark. No private photographs or generated text.
import assert from 'node:assert/strict';
import { liftCreases } from '../resources/js/scanner/creases.js';

const width=320, height=340;
let inputError=0, outputError=0, affected=0, protectedPixels=0, sheets=0;
for (const spread of [9,14,20,29,37,48]) {
    for (const slope of [0,.28,-.85]) for (const form of [true,false]) {
        sheets++;
        const data=new Uint8ClampedArray(4*width*height);
        const truth=form ? 240 : 250;
        for (let y=0;y<height;y++) for (let x=0;x<width;x++) {
            const d=x-160-slope*(y-170);
            const level=truth-69*Math.exp(-((d/spread)**2))+Math.round(1.1*Math.sin(y*.16+x*.22));
            const colour=y===82 ? [35,78,180,255] : y<211 && y>193 && x%12<6
                ? [44,44,44,255] : [level,level,level,255];
            data.set(colour,4*(x+y*width));
        }
        const original=data.slice();
        liftCreases({width,height,data},true,form);
        for (let i=0;i<data.length;i+=4) {
            if (original[i]<100) {
                for (let c=0;c<3;c++) assert.equal(data[i+c],original[i+c]);
                protectedPixels++;
            } else if (original[i]<truth-6) {
                inputError+=Math.abs(original[i]-truth);
                outputError+=Math.abs(data[i]-truth);
                affected++;
            }
        }
    }
}
console.log({sheets,protectedPixels,affected,raw:inputError/affected,corrected:outputError/affected});
