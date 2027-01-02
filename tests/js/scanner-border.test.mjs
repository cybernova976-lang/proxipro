import test from 'node:test';
import assert from 'node:assert/strict';
import { cropFrame, outerFrame } from '../../resources/js/scanner/framing.js';
import { fullPage, projection, rotate, rotateFrame } from '../../resources/js/scanner/geometry.js';
import { render } from '../../resources/js/scanner/render.js';

const near=(a,b)=>assert.ok(Math.abs(a-b)<1e-8, `${a} vs ${b}`);
const box=[[.12,.28],[.88,.28],[.88,.72],[.12,.72]];

test('the 3 mm border uses document units and rotates with the page',()=>{
    for (const [card,long,short] of [[true,85.6,53.98],[false,297,210]]) {
        const page={found:{corners:box,card},aspect:1,turns:0,framing:'auto'};
        const crop=cropFrame(page);
        const [[x,y],[right],[,bottom]]=crop.corners;
        near((box[0][0]-x)*long/(right-x),3);
        near((box[0][1]-y)*short/(bottom-y),3);
        near((right-box[1][0])*long/(right-x),3);
        near((bottom-box[2][1])*short/(bottom-y),3);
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
    const {corners}=outerFrame(points,1.5,true);
    const [a,b,c,d,e,f,g,h]=projection(corners);
    const x=3/85.6,y=3/53.98;
    for (const [i,[u,v]] of [[x,y],[1-x,y],[1-x,1-y],[x,1-y]].entries()) {
        near((a*u+b*v+c)/(1+g*u+h*v),points[i][0]);
        near((d*u+e*v+f)/(1+g*u+h*v),points[i][1]);
    }
    assert.ok(points[0][0]-corners[0][0]<points[3][0]-corners[3][0]);
});

test('only available pixels are added when the left edge almost touches the photo',()=>{
    const points=[[.001,.3],[.85,.3],[.85,.7],[.001,.7]];
    const {corners,margin}=outerFrame(points,1,true);
    near(corners[0][0],0);
    near(corners[3][0],0);
    near(margin[2],3/79.6);
    near(margin[1],3/47.98);
    assert.ok(corners.flat().every(v=>v>=0 && v<=1));
    assert.equal(outerFrame(fullPage(),1,true),null);
});

test('the exported image samples the real outer rim and keeps the centre fixed',()=>{
    const width=1001,height=801,data=new Uint8ClampedArray(width*height*4);
    const corners=[[.102,.2],[.898,.2],[.898,.8],[.102,.8]];
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) {
        const p=4*(y*width+x);
        const inside=x>=102 && x<=898 && y>=160 && y<=640;
        const outside=x<71 || x>929 || y<129 || y>671;
        data[p+(inside ? 1 : outside ? 0 : 2)]=255;
        data[p+3]=255;
    }
    const {margin}=outerFrame(corners,width/height,true);
    const input={image:{width,height,data},corners,card:true,auto:true,mode:'original'};
    const inner=render(input);
    const out=render({...input,margin});
    assert.equal(out.width-inner.width,60);
    assert.equal(out.height-inner.height,60);
    const channel=(x,y,k)=>out.data[4*(y*out.width+x)+k];
    for (const [x,y] of [[1,270],[855,270],[428,1],[428,539],[1,1]]) {
        assert.equal(channel(x,y,2),255);
        assert.equal(channel(x,y,0),0);
    }
    assert.equal(channel(428,270,1),255);
});

test('a ruled page expands its mesh once and keeps the original for manual edits',()=>{
    const mesh=[[box[0],box[1]],[box[3],box[2]]];
    const page={found:{mesh,corners:box},aspect:1,framing:'auto',flatten:true,turns:0};
    const frame=cropFrame(page);
    const expected=frame.corners.flat();
    [...frame.mesh[0],...frame.mesh[1].slice().reverse()].flat().forEach((v,i)=>near(v,expected[i]));
    assert.equal(cropFrame({...page,includeBorder:false}).mesh,mesh);
    assert.equal(cropFrame({...page,flatten:false}).mesh,null);
});
