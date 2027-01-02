import test from 'node:test';
import assert from 'node:assert/strict';
import { cropFrame, outerFrame } from '../../resources/js/scanner/framing.js';
import { cardRim } from '../../resources/js/scanner/card-rim.js';
import { fullPage, projection, rotate, rotateFrame } from '../../resources/js/scanner/geometry.js';
import { render } from '../../resources/js/scanner/render.js';

const near=(a,b)=>assert.ok(Math.abs(a-b)<1e-8, `${a} vs ${b}`);
const box=[[.12,.28],[.88,.28],[.88,.72],[.12,.72]];

test('only a measured rim is included automatically and rotates with its face',()=>{
    for (const card of [true,false]) {
        const found={corners:box,card};
        const page={found,aspect:1,turns:0,framing:'auto'};
        assert.equal(cropFrame(page),found);
        assert.ok(cropFrame({...page,includeBorder:true}).margin);
        found.rimOffsets=[.021,.045,.032,.054];
        const crop=cropFrame(page);
        assert.deepEqual(crop.margin,found.rimOffsets);
        const turned=cropFrame({...page,turns:1,found:rotateFrame(page.found)});
        const expected=rotate(crop.corners).flat();
        turned.corners.flat().forEach((value,i)=>near(value,expected[i]));
        assert.deepEqual(cropFrame(page),crop);
        assert.equal(cropFrame({...page,includeBorder:false}).corners,box);
        for (const framing of ['manual','full','review']) {
            const corners=framing==='manual' ? crop.corners : fullPage();
            assert.deepEqual(cropFrame({...page,framing,corners}),{corners});
        }
    }
});

test('perspective projects the same physical offset on the near and far edge',()=>{
    const points=[[.26,.22],[.74,.22],[.86,.68],[.14,.68]];
    const {corners}=outerFrame(points,[.02,.04,.02,.04]);
    const [a,b,c,d,e,f,g,h]=projection(corners);
    const x=.02/1.04,y=.04/1.08;
    for (const [i,[u,v]] of [[x,y],[1-x,y],[1-x,1-y],[x,1-y]].entries()) {
        near((a*u+b*v+c)/(1+g*u+h*v),points[i][0]);
        near((d*u+e*v+f)/(1+g*u+h*v),points[i][1]);
    }
    assert.ok(points[0][0]-corners[0][0]<points[3][0]-corners[3][0]);
});

test('only available pixels are added when the left edge almost touches the photo',()=>{
    const points=[[.001,.3],[.85,.3],[.85,.7],[.001,.7]];
    const offsets=[.02,.04,.03,.05];
    const {corners,margin}=outerFrame(points,offsets);
    near(corners[0][0],0);
    near(corners[3][0],0);
    near(margin[2],.03);
    near(margin[1],.04);
    near(offsets[0],.02);
    assert.ok(corners.flat().every(v=>v>=0 && v<=1));
    assert.equal(outerFrame(fullPage(),offsets),null);
});

function cardSample([left,top,right,bottom],inverse=false) {
    const width=1001,height=801,data=new Uint8ClampedArray(width*height*4);
    const corners=[[.102,.2],[.898,.2],[.898,.8],[.102,.8]];
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) {
        const p=4*(y*width+x);
        const inside=x>=102 && x<=898 && y>=160 && y<=640;
        const outside=x<102-left || x>898+right || y<160-top || y>640+bottom;
        data[p+(inside ? 1 : outside ? 0 : 2)]=outside===inverse ? 128 : 255;
        data[p+3]=255;
    }
    return {image:{width,height,data},corners};
}

test('measure different widths and either contrast, ignore bare cards and isolated stripes',()=>{
    for (const widths of [[12,14,16,15],[24,18,26,22]]) for (const inverse of [false,true]) {
        const {image,corners}=cardSample(widths,inverse);
        const offsets=cardRim(image,corners);
        assert.ok(offsets);
        offsets.forEach((v,i)=>assert.ok(Math.abs(v*(i%2 ? 480 : 796)-widths[i])<2));
    }
    for (const widths of [[0,0,0,0],[0,0,19,0],[0,0,18,18],[22,20,0,19],[12,14,34,11]]) {
        const {image,corners}=cardSample(widths);
        assert.equal(cardRim(image,corners),null);
        assert.equal(cardRim(image,corners,true),null);
    }
});

test('the exported image samples the real outer rim and keeps the centre fixed',()=>{
    const {image,corners}=cardSample([22,22,22,22]);
    const {margin}=outerFrame(corners,cardRim(image,corners));
    const input={image,corners,card:true,auto:true,mode:'original'};
    const inner=render(input);
    const out=render({...input,margin});
    assert.ok(Math.abs(out.width-inner.width-44)<=3);
    assert.ok(Math.abs(out.height-inner.height-44)<=3);
    const channel=(x,y,k)=>out.data[4*(y*out.width+x)+k];
    for (const [x,y] of [[2,270],[out.width-3,270],[420,2],[420,out.height-3],[2,2]]) {
        assert.equal(channel(x,y,2),128);
        assert.equal(channel(x,y,0),0);
    }
    assert.equal(channel(420,270,1),128);
});

test('a ruled page expands its mesh once and keeps the original for manual edits',()=>{
    const mesh=[[box[0],box[1]],[box[3],box[2]]];
    const page={found:{mesh,corners:box},aspect:1,framing:'auto',flatten:true,turns:0,includeBorder:true};
    const frame=cropFrame(page);
    const expected=frame.corners.flat();
    [...frame.mesh[0],...frame.mesh[1].slice().reverse()].flat().forEach((v,i)=>near(v,expected[i]));
    assert.equal(cropFrame({...page,includeBorder:false}).mesh,mesh);
    assert.equal(cropFrame({...page,flatten:false}).mesh,null);
});
