import {test} from 'node:test';
import assert from 'node:assert/strict';
import {photoCaption,captionStyle,captionAt} from '../../resources/js/pdf-editor/photo-caption.js';
import {reviewArea} from '../../resources/js/pdf-editor/lines.js';
import {readLetters,setLetters} from '../../resources/js/pdf-editor/photo-letters.js';
import {pixels} from '../../resources/js/pdf-editor/scan.js';

const box={x:0,y:0,w:240,h:96};

function poster({inverse=false,twoLines=false,columns=false}={}) {
    const paper=inverse ? [255,255,255] : [0,32,115];
    const ink=inverse ? [0,32,115] : [255,255,255];
    const data=new Uint8ClampedArray(box.w*box.h*4);
    function fill(x,y,w,h,color) {
        for(let top=y;top<y+h;top++) for(let left=x;left<x+w;left++)
            data.set([...color,255],(top*box.w+left)*4);
    }
    fill(0,0,box.w,box.h,paper);
    for(const y of twoLines ? [6,46] : [20]) {
        for(let x=14;x<220;x+=26) {
            if (columns && x===118) continue;
            fill(x,y,21,32,ink);
            fill(x+5,y+5,11,22,paper);
        }
    }
    fill(70,81,143,6,[255,213,0]);
    return {viewport:{width:box.w,height:box.h},canvas:{width:box.w,height:box.h,
        getContext:()=>({getImageData:(x,y,w,h)=>{
            const crop=new Uint8ClampedArray(w*h*4);
            for(let row=0;row<h;row++) {
                const index=4*((row+y)*box.w+x);
                crop.set(data.subarray(index,index+4*w),row*4*w);
            }
            return {data:crop};
        }})}};
}

test('a tap inside light lettering finds the whole line and excludes nearby decorations',()=>{
    const page=poster();
    const point={x:24,y:35};
    assert.equal(captionAt(page,point,{kind:'print'}).caption.glyphs.w,203);
    assert.equal(captionAt(page,{x:85,y:84}),null);
    assert.equal(captionAt(page,point,{kind:'signature'}),null);
    assert.equal(captionAt(page,point,{kind:'handwriting'}),null);
    assert.equal(captionAt(page,point,{kind:'print',slope:.06}),null);
});

test('caption measurement excludes padding and decoration on either background',()=>{
    for(const inverse of [false,true]) {
        const c=photoCaption(poster({inverse}),box);
        assert.equal(c.style.reversed,!inverse);
        assert.equal(c.glyphs.h,32);
        assert.equal(c.glyphs.w,203);
        assert.ok(c.box.y+c.box.h<81);
        const metrics={actualBoundingBoxAscent:70,actualBoundingBoxDescent:0,
            actualBoundingBoxLeft:0,actualBoundingBoxRight:420};
        const style=captionStyle(c,null,'EXEMPLE',{measureText:()=>metrics});
        assert.ok(Math.abs(style.size*style.anchor.capScale*.7-32)<.1);
        assert.equal(style.anchor.baseline,c.glyphs.y+32);
    }
});

test('the single-line shortcut declines multiple rows, separate columns and sloping text',()=>{
    assert.equal(photoCaption(poster({twoLines:true}),box),null);
    assert.equal(photoCaption(poster({columns:true}),box),null);
    assert.equal(photoCaption(poster(),{...box,slope:.03}),null);
});

test('only fragments within the measured caption can share a row',()=>{
    const line=photoCaption(poster(),box).box;
    const holes=[19,45,71].map(x=>({kind:'print',x,y:25,w:11,h:22}));
    assert.equal(reviewArea(holes,box,null,'print'),'multiple');
    assert.equal(reviewArea(holes,box,null,'print',line),'');
    const neighbor={x:13,y:65,w:120,h:18,kind:'print'};
    assert.equal(reviewArea([...holes,neighbor],box,null,'print',line),'multiple');
    assert.equal(reviewArea([...holes,{...holes[0],kind:'handwriting'}],box,null,'print',line),'pen');
    assert.equal(reviewArea(holes,box,null,'signature',line),'pen');
});

test('Photo letters retain only coverage, can be reordered, and skip unsuitable readings',()=>{
    for (const inverse of [false,true]) {
        const page=poster({inverse});
        const caption=photoCaption(page,box),source=pixels(page,caption.box);
        const letters=readLetters(source,caption,'ABCDEFGH');
        assert.equal(letters.runs.length,8);
        assert.equal(letters.alpha.length,source.w*source.h);
        assert.equal(letters.alpha[0],0);
        assert.equal(letters.data,undefined);
        assert.equal(readLetters(source,caption,'ABC'),null);
        assert.equal(readLetters(source,caption,'ABC\nDEFGH'),null);
        const edit={...caption.box,size:44,kind:'print',text:'FACES',anchor:{...caption.style.anchor,letters}};
        const ctx={measureText:()=>({actualBoundingBoxAscent:72,actualBoundingBoxDescent:1,
            actualBoundingBoxLeft:0,actualBoundingBoxRight:60})};
        const layout=setLetters(edit,ctx);
        assert.equal(layout.letters.matched,4);
        assert.equal(layout.letters.parts.map(p=>p.run?.ch || p.ch).join(''),'FACES');
        assert.equal(setLetters({...edit,useLetters:false},ctx),null);
        assert.equal(setLetters({...edit,kind:'handwriting'},ctx),null);
        assert.equal(setLetters({...edit,text:'XYZZ'},ctx),null);
        assert.equal(setLetters({...edit,text:'ABC\nDEFG'},ctx),null);
        assert.ok(setLetters({...edit,text:'ABCDEFGHGH'},ctx).frame.w>caption.box.w);
    }
});
