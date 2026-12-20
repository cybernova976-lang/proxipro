import {test} from 'node:test';
import assert from 'node:assert/strict';
import {alignment,envelope} from '../../resources/js/pdf-editor/photo-layout.js';
import {arrange,transformSet} from '../../resources/js/pdf-editor/photo-selection.js';
import {reconstruct} from '../../resources/js/pdf-editor/photo-effects.js';

const sheet={width:800,height:450};
const box=(x,y)=>({x,y,w:70,h:40});
const layer=(x,y)=>({w:70,h:40,scale:100,matrix:[1,0,0,1,x,y]});

test('Snap to the photo centre, guide edges, respect radius and equal gaps',()=>{
    const result=alignment(box(367,202),[],sheet,4);
    assert.deepEqual([result.x,result.y],[-2,3]);
    const peers=[box(40,150),box(240,150)];
    assert.equal(alignment(box(142,150),peers,sheet,4).vertical.gap,30);
    assert.equal(alignment(box(443,150),peers,sheet,4).x,-3);
    assert.equal(alignment(box(435,150),peers,sheet,4).vertical,undefined);
    assert.equal(alignment(box(43,156),peers,sheet,4).x,-3);
});

test('A group scales around a fixed corner and preserves a mirrored orientation',()=>{
    const objects=[layer(50,30),{...layer(260,50),matrix:[-1,0,0,1,260,50]}];
    const b=envelope(objects);
    const enlarged=transformSet(objects,b.w,b.h,'se');
    assert.deepEqual(envelope(enlarged),{x:50,y:30,w:b.w*2,h:b.h*2});
    assert.equal(enlarged[1].matrix[0],-2);
    assert.equal(enlarged[0].scale,200);
    assert.equal(objects[1].matrix[4],260);
    assert.equal(transformSet(objects,9000,9000,'se')[1].scale,300);
    assert.equal(transformSet(objects,9000,9000,'nw')[0].scale,10);
});

test('Distribution respects varying widths and keeps the outermost edges',()=>{
    const objects=[layer(160,20),{...layer(15,10),w:20},layer(295,30)];
    const distributed=arrange(objects,'x','spread');
    assert.deepEqual(distributed.map(l=>l.matrix[4]),[15,130,295]);
    assert.deepEqual(arrange(objects,'y','0.5').map(l=>l.matrix[5]),[20,20,20]);
    assert.deepEqual(envelope(distributed),envelope(objects));
});

test('Tile repair tolerates lighting drift and noisy pixels without altering unpainted areas',()=>{
    const w=168,h=132,a=new Uint8ClampedArray(w*h*4),mask=new Uint8Array(w*h);
    for(let i=0;i<mask.length;i++) {
        const x=i%w,y=Math.floor(i/w),v=(x%17<5||y%13<3?35:175)+Math.floor(.12*x+.09*y)+(x*41+y*17+x*y)%7;
        a.set([v,v+5,v+17,255],4*i);
        mask[i]=Math.hypot(x-79,y-62)<26;
    }
    const original=a.slice();
    for(let i=0;i<mask.length;i++) if(mask[i]) a.set([255,0,0,255],i*4);
    assert.equal(reconstruct(a,w,h,mask),true);
    let loss=0,n=0;
    for(let i=0;i<a.length;i++) {
        if(!mask[i>>2]) assert.equal(a[i],original[i]);
        else if(i%4!==3) { loss+=Math.abs(a[i]-original[i]); n++; }
    }
    assert.ok(loss/n<5,'mean deviation '+loss/n);
});
