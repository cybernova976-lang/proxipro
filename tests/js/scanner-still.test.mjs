import test from 'node:test';
import assert from 'node:assert/strict';
import { analyse } from '../../resources/js/scanner/analyse.js';
import { render } from '../../resources/js/scanner/render.js';
import { stillFrame } from '../../resources/js/scanner/still-frame.js';

function scene({scale=1,angle=.09,cx=.53,cy=.46,width=150,height=206,bg=170,fg=45,busy=1,printedMargin=false}={}) {
    const w=400*scale,h=300*scale;
    const data=new Uint8ClampedArray(w*h*4);
    const c=Math.cos(angle),s=Math.sin(angle);
    const corners=[[-1,-1],[1,-1],[1,1],[-1,1]].map(([u,v])=>[cx+(c*u*width-s*v*height)/(2*400),cy+(s*u*width+c*v*height)/(2*300)]);
    for (let y=0;y<h;y++) for (let x=0;x<w;x++) {
        const u=((x-w*cx)*c+(y-h*cy)*s)/scale;
        const v=((y-h*cy)*c-(x-w*cx)*s)/scale;
        let l=bg+busy*(Math.floor(x/(25*scale))%2*16+Math.floor(y/(15*scale))%2*12);
        if (printedMargin && Math.abs(u)<68 && Math.abs(v+122)<6 && Math.floor(u/5)%2===0) l=15;
        if(Math.abs(u)<width/2 && Math.abs(v)<height/2) {
            l=fg;
            if(Math.abs(u)<width*.38 && Math.abs(v)<height*.36 && Math.round(Math.abs(v))%15<3) l=235-fg*.8;
        }
        data.set([l,l+4,l+9,255],4*(y*w+x));
    }
    return {image:{data,width:w,height:h},corners};
}

function assertCrop(result,{image,corners},limit=3) {
    assert.equal(result.partial,false);
    for (const [i,[x,y]] of result.frame.corners.entries()) {
        const [u,v]=corners[i];
        assert.ok(Math.hypot((x-u)*image.width,(y-v)*image.height)<limit,'misplaced corner '+i);
    }
}

test('the saved image overrides a stale guide and ignores lines crossing the desk',()=>{
    const hint={verified:true,corners:[[.05,.05],[.91,.05],[.91,.84],[.05,.84]],clearance:.05};
    for (const options of [{},{fg:110,angle:.32}]) {
        const shot=scene(options);
        for (const guide of [null,hint]) assertCrop(analyse(shot.image,shot.image,guide,null),shot);
    }
});

test('a grid aligned on the 560 pixel preview must not override a dark cover at 1240 pixels',()=>{
    const preview=scene({scale:1.4});
    const detail=scene({scale:3.1});
    assertCrop(analyse(preview.image,detail.image,null,null),detail,5);
});

test('a small tilted card on a similar background can be framed without a live hint or model',()=>{
    const shot=scene({width:151,height:95.13,cy:.4,cx:.564,bg:181,fg:207,busy:0,angle:.189});
    const result=analyse(shot.image,shot.image,null,null,true);
    assertCrop(result,shot);
    assert.ok(result.frame.card);
    assert.equal(result.turns,0);
});

test('the line search also covers diagonal cards between the two edge directions',()=>{
    for (const degrees of [-47,-45,-43,41,45,49]) {
        const {image,corners}=scene({scale:2,angle:degrees*Math.PI/180,width:151,height:95.13,
            cy:.5,cx:.5,bg:110,fg:203,busy:0});
        const frame=stillFrame(image,true);
        assert.ok(frame,'missing diagonal at '+degrees);
        for (const [x,y] of corners) {
            assert.ok(frame.corners.some(([u,v])=>Math.hypot((u-x)*image.width,(v-y)*image.height)<4));
        }
    }
});

test('a dark cover stays even after removing a bright background',()=>{
    const {image}=scene();
    const {frame}=analyse(image,image,null,null);
    const input={image,corners:frame.corners,auto:true};
    const scan=render({...input,mode:'document'});
    const original=render({...input,mode:'original'});
    assert.ok(scan.data.every((value,i)=>value===original.data[i]));
    for (let y=0;y<scan.height;y++) {
        for (const x of [0,scan.width-1]) assert.ok(scan.data[4*(y*scan.width+x)]<75);
    }
});

test('missing sides, printed surrounds and empty frames cannot validate a crop',()=>{
    assert.equal(stillFrame(scene({cx:.21,cy:.35,angle:-.13}).image),null);
    assert.equal(stillFrame(scene({bg:249,busy:0,printedMargin:true}).image),null);
    const image={width:400,height:300,data:new Uint8ClampedArray(400*300*4).fill(255)};
    const hint={verified:true,corners:scene().corners,clearance:.06};
    assert.equal(analyse(image,image,hint,null).frame,null);
    assert.equal(analyse(image,image,hint,null,true).frame,null);
});
