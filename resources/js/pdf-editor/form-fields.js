import {detect} from '../pdf-form/detect.js';
import {boxValue,pickerValue} from '../pdf-form/text.js';
import {overlaps,topAt} from './lines.js';

export function scanFields({canvas,viewport}) {
    const fields=detect(canvas,viewport.width,viewport.height);
    return fields.filter(f=>f.type==='tick' || f.dotted || (f.pattern && f.centers));
}

// OCR often groups the printed square and its caption into a single line.
// Split at the square BEFORE measuring the type, sampling paper or erasing.
export function separateFields(box,fields) {
    if (box.kind && !['print','handwriting'].includes(box.kind)) return [box];
    let parts=[box];
    for (const field of fields) {
        if (field.type!=='tick' && !field.pattern) continue;
        if (box.h>field.h*2.35 || !overlaps(box,field,.5)) continue;
        parts=parts.flatMap(part=>{
            if (!overlaps(part,field,.5)) return [part];
            const left=field.x-1.25, right=field.x+field.w+1.25;
            const result=[];
            if (left-part.x>=4) result.push({...part,w:left-part.x});
            if (part.x+part.w-right>=4) result.push({...part,x:right,y:topAt(part,right),w:part.x+part.w-right,edge:undefined});
            return result;
        });
    }
    return parts;
}

export function fieldAt(fields,{x,y}) {
    return fields?.find(f=>{
        const pad=f.pattern ? 1.5 : .7;
        const top=f.y+(x-f.x)*Math.tan((f.angle || 0)*Math.PI/180);
        return x>=f.x-pad && x<=f.x+f.w+pad && y>=top-1 && y<=top+f.h+1.5;
    });
}

export function touchesCheckbox(fields,frame,source) {
    return fields?.some(f=>f.type==='tick' && (overlaps(frame,f) || (source && overlaps(source,f))));
}

// Only add digits in the gaps. The original slashes and hour separator
// remain part of the scan, including in the exported PDF.
export function guidedLayout(edit) {
    const {x,y,w,h,slope,guide,size}=edit;
    const digits=boxValue(edit.text,guide);
    const complete=!!pickerValue(digits,guide);
    const safeSize=Math.min(h*.98,guide.pitch*w*1.48);
    return {
        size,lines:[edit.text],frame:{x,y,w,h,slope},start:x,baseline:y+h-1.6,
        digits:digits.slice(0,guide.cells),complete,tooLarge:size>safeSize+.05,
    };
}
