import test from 'node:test';
import assert from 'node:assert/strict';
import { findSheet } from '../../resources/js/scanner/corners.js';
import { guidance,trackPage } from '../../resources/js/scanner/guide.js';
import { formRules,ruleRow } from '../../resources/js/scanner/form-rules.js';
import { components,projection } from '../../resources/js/scanner/geometry.js';
import { liftCreases } from '../../resources/js/scanner/creases.js';

function image(width,height,pixel) {
    const data=new Uint8ClampedArray(width*height*4);
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) data.set(pixel(x,y),4*(y*width+x));
    return {data,width,height};
}

test('scanline components preserve holes, branching and four-way connectivity on reuse',()=>{
    const w=104,h=72,mask=new Uint8Array(w*h),scan=components(w,h,.001);
    for (const shift of [0,5]) {
        let count=0;
        for (let y=3;y<=42;y++) for (let x=2;x<=79;x++) {
            if (y===3 || y===42 || x%3===0 || x===2 || x===79) {
                mask[y*w+x+shift]=1;
                count++;
            }
        }
        for (let y=43;y<53;y++) mask.fill(1,y*w+80+shift,y*w+90+shift);
        const regions=Array.from(scan(mask));
        assert.deepEqual(regions.map(r=>r.size),[count,100]);
        assert.deepEqual(regions[0].points,[[2+shift,3],[79+shift,3],[79+shift,42],[2+shift,42]]);
        assert.ok(mask.every(v=>v===0));
    }
});

test('four corners from a small colour change survive exposure and layout changes',()=>{
    for (const [w,h] of [[400,225],[225,400],[320,180]]) {
        const sample=image(w,h,(x,y)=>{
            const shade=Math.round(20*x/w);
            if (x<.32*w || x>.68*w || y<.22*h || y>.78*h) return [159+shade,153+shade,157+shade,255];
            if (y%12===5 && x>.38*w && x<.61*w && y>.3*h && y<.66*h) return [60,50,45,255];
            return [162+shade,168+shade,193+shade,255];
        });
        const frame=findSheet(sample);
        assert.ok(frame?.neural && frame.score>.84);
        const truth=[[.32,.22],[.68,.22],[.68,.78],[.32,.78]];
        for (const [i,[x,y]] of frame.corners.entries()) {
            assert.ok(Math.hypot((x-truth[i][0])*w,(y-truth[i][1])*h)<3);
        }
    }
});

test('a cropped sheet, blank background or a printed box is insufficient corner evidence',()=>{
    for (const kind of ['blank','cropped','line']) {
        const page=image(320,180,(x,y)=>{
            const d=Math.min(x-92,224-x,y-29,149-y);
            const c=kind==='cropped' && y>25 && x>100 && x<207 ? 240 :
                kind==='line' && d===0 ? 20 : 159;
            return [c,c,c,255];
        });
        assert.equal(findSheet(page),null);
        const guide=guidance(page);
        assert.ok(guide.tip);
    }
});

test('a distant or unconfirmed page can be tracked without arming capture',()=>{
    const track=trackPage();
    const paper={neural:true};
    const position=d=>[[.35+d,.2],[.65+d,.2],[.65+d,.8],[.35+d,.8]];
    for (let i=0;i<8;i++) {
        const state=track.update({points:position(.003*i),tip:'Rapprochez',distant:true},180*i);
        assert.equal(state.capture,false);
        assert.equal(state.ready,false);
        if (i) assert.ok(state.points[0][0]<position(.003*i)[0][0]);
    }
    const good={paper,points:position(0),print:[1,0]};
    assert.deepEqual([1440,1640,1840,2040].map(t=>track.update(good,t).capture),[false,false,false,true]);
    assert.equal(track.update({...good,tip:'Reflet'},2220).capture,false);
    assert.equal(track.update(good,2440).progress,0);
    track.reset();
    assert.deepEqual(track.update({...good,distant:true,tip:'Loin'},2500).points,good.points);
});

test('local bending is corrected only for repeated continuous separators',()=>{
    const width=820,height=1280;
    const matrix=projection([[0,0],[width-1,0],[width-1,height-1],[0,height-1]]);
    const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
    const make=number=>{
        const data=new Uint8ClampedArray(width*height*4).fill(246);
        for (const y of [327,771].slice(0,number)) for (let x=36;x<width-36;x++) {
            const centre=y+Math.round(11*Math.exp(-(((x-404)/98)**2)));
            for (let i=centre-1;i<=centre+1;i++) data.set([30,34,132,255],4*(i*width+x));
        }
        return formRules({data,width,height},matrix,lines);
    };
    assert.equal(make(1),null);
    const rules=make(2);
    assert.equal(rules?.length,2);
    const out=new Float32Array(width);
    for (const y of [327,771]) {
        ruleRow(rules,y/height,out);
        assert.ok(Math.abs((out[404]-out[98])*height-11)<1.7);
    }
    ruleRow(rules,0,out);
    assert.ok(out.every(v=>v===0));
});

test('broad soft crease lifts but a hard printed fill and ink stay intact',()=>{
    const scene=image(370,320,(x,y)=>{
        if (y===124) return [19,58,162,255];
        const shade=y<160 ? 250-65*Math.exp(-(((x-184)/43)**2)) : x>112 && x<254 ? 182 : 250;
        return [shade,shade,shade,255];
    });
    const pos=(x,y)=>(y*370+x)*4;
    assert.ok(liftCreases(scene,true));
    assert.ok(scene.data[pos(184,75)]>226);
    assert.deepEqual([...scene.data.slice(pos(184,124),pos(184,124)+3)],[19,58,162]);
    assert.equal(scene.data[pos(184,265)],182);
});
