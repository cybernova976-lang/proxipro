import test from 'node:test';
import assert from 'node:assert/strict';
import {guidance,trackPage} from '../../resources/js/scanner/guide.js';
import {analyse} from '../../resources/js/scanner/analyse.js';
import {stillFrame} from '../../resources/js/scanner/still-frame.js';
import {recoverRim} from '../../resources/js/scanner/edge-recovery.js';
import {edgeEvidence} from '../../resources/js/scanner/edge-evidence.js';
import {cleanPaper} from '../../resources/js/scanner/form-light.js';
import {liftCreases} from '../../resources/js/scanner/creases.js';
import {formRules,ruleRow} from '../../resources/js/scanner/form-rules.js';
import {projection} from '../../resources/js/scanner/geometry.js';
import {cropFrame} from '../../resources/js/scanner/framing.js';
import {cardRim} from '../../resources/js/scanner/card-rim.js';

function raster(width,height,pixel) {
    const data=new Uint8ClampedArray(width*height*4);
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) data.set(pixel(x,y),4*(y*width+x));
    return {width,height,data};
}

test('a sleeved card next to a tile joint keeps its pale header and needs all four edges',()=>{
    function scene(scale,light,blue,clipped=false) {
        return raster(420*scale,560*scale,(px,py)=>{
            const u=px/scale,v=py/scale;
            const x=u+.04*(v-260),y=v-.04*(u-180);
            const d=4*Math.sin(u*2+v)+(blue?13:27)*Math.cos(u/90);
            const tile=Math.abs(u-312+.09*(v-180))<4 ? 78 : 152+d;
            let rgb=[tile+6,tile,tile-8];
            if (x>=56 && x<312 && (clipped || y>=179) && y<350) rgb=blue ? [122,119,114] : [137,130,123];
            if (x>=64 && x<305 && (clipped || y>=189) && y<341) {
                const header=y<208 && x>115;
                if (blue) rgb=header ? [169,164,159] : [173,185,208];
                else rgb=header ? [156,150,143] : [160,163,167];
                if (x>137 && x<260 && y>215 && y<320 && y%14<2) rgb=[57,62,70];
            }
            return [...rgb.map(n=>n*light),255];
        });
    }
    for (const [light,blue] of [[1,false],[.6,false],[.75,true]]) {
        const {frame}=analyse(scene(1,light,blue),scene(2,light,blue),null,null,true);
        assert.ok(frame?.card);
        // Undo the slight rotation to compare with the card, not the sleeve.
        for (const [i,[x,y]] of frame.corners.entries()) {
            const u=x*420,v=y*560;
            assert.ok(Math.abs(u+.04*(v-260)-([0,3].includes(i)?64:305))<2);
            assert.ok(Math.abs(v-.04*(u-180)-(i<2?189:341))<2);
        }
        // The final crop reaches the sleeve, even where it crosses the joint.
        const outer=cropFrame({found:frame,framing:'auto'});
        for (const [i,[x,y]] of outer.corners.entries()) {
            const u=x*420,v=y*560;
            assert.ok(Math.abs(u+.04*(v-260)-([0,3].includes(i)?56:312))<4);
            assert.ok(Math.abs(v-.04*(u-180)-(i<2?179:350))<2);
        }
        assert.ok(!analyse(scene(1,light,blue,true),scene(2,light,blue,true),null,null,true).frame);
    }
});

function cardBack(degrees,scale=1,{cx=164,cy=288,empty=false}={}) {
    const angle=degrees*Math.PI/180,c=Math.cos(angle),s=Math.sin(angle);
    const image=raster(420*scale,560*scale,(px,py)=>{
        const u=(px+.5)/scale, v=(py+.5)/scale;
        const x=(u-cx)*c+(v-cy)*s, y=(v-cy)*c-(u-cx)*s;
        const light=159-.146*v+.038*u;
        const joint=Math.abs(u-284+.14*(v-284))<4;
        const tile=(joint ? 53 : light)+10*Math.cos(u*1.1+v)*Math.sin(v*.2);
        let rgb=[tile+7,tile,tile-6];
        const radius=Math.hypot(Math.max(0,Math.abs(x)-115),Math.max(0,Math.abs(y)-70));
        if (!empty && radius<14) rgb=[tile*.72+22,tile*.72+18,tile*.72+15];
        if (!empty && radius<6) {
            const chip=Math.abs(x+86)<20 && Math.abs(y+2)<16;
            const bars=y>27 && y<69 && (y-27)%14<9 && Math.abs(x)<116 && (x+117)%9<4;
            const words=x>-115 && x<60 && y<-23 && (y+80)%11<4 && (x+117)%5<3;
            const ink=bars || words || (x>-119 && x<-111 && Math.abs(y)<49 && (y+50)%9<6);
            const paper=164+12*Math.sin(x*.15)+y*.13;
            rgb=ink ? [30,29,34] : chip ? [130,94,58] : [paper-2,paper,paper+5];
        }
        return [...rgb,255];
    });
    const corners=(w,h)=>[[-w,-h],[w,-h],[w,h],[-w,h]].map(([x,y])=>[cx+c*x-s*y,cy+s*x+c*y]);
    return {image,face:corners(121,76),rim:corners(129,84)};
}
function residual(points,expected) {
    return Math.max(...points.map(([x,y])=>Math.min(...expected.map(([u,v])=>Math.hypot(x*420-u,y*560-v)))));
}

test('a tilted back with ink near the edge stays on the card across a tile joint',()=>{
    for (const degrees of [-5,20,45,-45,60,90]) {
        const {image,face,rim}=cardBack(degrees);
        const detail=cardBack(degrees,2).image;
        const live=guidance(image,null,true,{width:960,height:1280,recover:true});
        assert.ok(live.points && !live.tip,'live view at '+degrees);
        assert.ok(residual(live.points,face)<3);
        const {frame,partial}=analyse(image,detail,null,null,true);
        assert.ok(!partial && frame?.card,'still at '+degrees);
        assert.ok(residual(frame.corners,face)<2);
        const crop=cropFrame({found:frame,framing:'auto'});
        assert.ok(residual(crop.corners,rim)<2,'rim at '+degrees);
    }
});

test('the tile joint alone or a clipped back never provides a missing side',()=>{
    for (const options of [{empty:true},{cx:85},{cy:38}]) {
        const {image}=cardBack(-5,1,options);
        const live=guidance(image,null,true,{width:960,height:1280,recover:true});
        assert.ok(!live.points && live.tip);
        const detail=cardBack(-5,2,options).image;
        assert.equal(analyse(image,detail,null,null,true).frame,null);
    }
});

test('a faint inner card edge on graph paper survives a stronger sleeve and crossing lines',()=>{
    function notebook({empty=false,cut=false,scale=1,light=.74}={}) {
        return raster(288*scale,384*scale,(px,py)=>{
            const u=Math.floor(px/scale),v=Math.floor(py/scale);
            const x=u-140-.08*(v-189),y=v-189+.08*(u-140);
            const stroke=(u+.25*v)%18<1 || (v-.2*u+85)%6<1;
            let gray=stroke ? 166 : 204;
            if (!empty && Math.abs(x)<102 && (cut || y>=-65) && y<66) {
                gray=y<-60 ? 170 : 109;
                if (Math.abs(x)<96 && (cut || y>=-60) && y<60) {
                    gray=176+6*Math.cos(.21*u);
                    if (y<-43 && y>-47 && Math.abs(x)<67 && u%12<6) gray=92;
                    if (Math.abs(y)<37 && (y+90)%9<2 && Math.abs(x)<61) gray=60;
                }
            }
            const value=light*(gray+3*Math.sin(.28*u+v));
            return [value,value,value+2,255];
        });
    }
    for (const [scale,light] of [[1,.6],[1,.95],[3,.74]]) {
        const frame=stillFrame(notebook({scale,light}),true);
        assert.ok(frame?.card);
        for (const [i,[x,y]] of frame.corners.entries()) {
            const u=288*x-140,v=384*y-189;
            assert.ok(Math.abs(u-.08*v-([0,3].includes(i)?-96:96))<2);
            assert.ok(Math.abs(v+.08*u-(i<2?-60:60))<2);
        }
    }
    assert.equal(stillFrame(notebook({empty:true}),true),null);
    assert.equal(stillFrame(notebook({cut:true}),true),null);
});

function graphPaper({scale=1,angle=-.05,ratio=1.6,narrow=false,empty=false,cut=false}={}) {
    const cos=Math.cos(angle),sin=Math.sin(angle),w=140,h=w/ratio;
    const image=raster(480*scale,640*scale,(px,py)=>{
        const u=(px+.5)/scale,v=(py+.5)/scale;
        const x=(u-224)*cos+(v-317)*sin,y=(v-317)*cos-(u-224)*sin;
        const grid=(u-.05*v+60)%26<1 || (v+.07*u)%6<.7;
        let l=(grid ? 146 : 201)-u*.025;
        if (!empty && Math.abs(x)<150 && y<h+8 && (cut || y>-h-7)) {
            const rim=y<-h;
            l=rim ? (narrow ? (y<-h-5.5 ? 146 : 177) : 150) : 110;
            if (Math.abs(x)<w && y<h && (cut || !rim)) {
                l=174+4*Math.cos(x*.17);
                if (y<-h+21 && y>-h+6 && Math.abs(x)<120 && (x+140)%7<4) l=82;
                if (Math.abs(y)<59 && (y+80)%11<3 && Math.abs(x)<110) l=68;
            }
        }
        return [l,l,l+3,255];
    });
    const corners=(x,a,b)=>[[-x,-a],[x,-a],[x,b],[-x,b]].map(([u,v])=>[224+u*cos-v*sin,317+u*sin+v*cos]);
    return {image,face:corners(w,h,h),rim:corners(w+10,h+7,h+8)};
}

test('a foreshortened card and a nearly transparent rim on graph paper keep the exterior corners',()=>{
    for (const options of [{angle:.23,ratio:1.75},{narrow:true},{angle:.49,ratio:1.75,narrow:true}]) {
        const {image,face,rim}=graphPaper(options);
        const detail=graphPaper({...options,scale:2}).image;
        const live=guidance(image,null,true,{width:960,height:1280,recover:true});
        assert.ok(live.points && !live.tip);
        const {frame,partial}=analyse(image,detail,null,null,true);
        assert.ok(frame?.card && !partial && frame.rimOffsets);
        const crop=cropFrame({found:frame,framing:'auto'});
        for (const [points,expected] of [[live.points,face],[frame.corners,face],[crop.corners,rim]]) {
            for (const [i,[x,y]] of points.entries()) {
                const [u,v]=expected[i];
                assert.ok(Math.hypot(x*480-u,y*640-v)<4,'corner '+i+' on graph paper');
            }
        }
    }
});

test('a bare grid and a card cut above its printed header supply no complete outline',()=>{
    for (const options of [{empty:true},{cut:true}]) {
        const {image}=graphPaper(options);
        const detail=graphPaper({...options,scale:2}).image;
        assert.equal(guidance(image,null,true,{width:960,height:1280,recover:true}).points,undefined);
        assert.equal(analyse(image,detail,null,null,true).frame,null);
    }
});

test('a darker line beyond the sleeve is rejected only if a closer rim is actually measured',()=>{
    const corners=[[80,80],[400,80],[400,280],[80,280]].map(([x,y])=>[x/479,y/359]);
    for (const stripe of [true,false]) {
        const bottom=stripe ? 8 : 15;
        const image=raster(480,360,(x,y)=>{
            let v=190;
            if (x>=70 && x<=410 && y>=73 && y<280+bottom) v=169;
            if (x>=80 && x<=400 && y>=80 && y<=280) v=185;
            if (stripe && y>=292 && y<=294) v=92;
            return [v,v,v,255];
        });
        const offsets=cardRim(image,corners,true);
        assert.ok(offsets && Math.abs(offsets[3]*200-bottom)<=1.1);
    }
});

test('a compact page needs enough saved pixels, four steady readings and unchanged content',()=>{
    const preview=raster(400,225,(x,y)=>{
        const d=Math.round(20*x/400);
        if (x<156 || x>=244 || y<54 || y>=170) return [159+d,153+d,157+d,255];
        return y%13===0 && x>169 && x<220 ? [61,54,49,255] : [162+d,168+d,193+d,255];
    });
    assert.match(guidance(preview,null,false,{width:1920,height:1080}).tip,/Rapprochez/);
    const hd=guidance(preview,null,false,{width:2560,height:1440});
    assert.ok(hd.paper && hd.print && !hd.tip);
    for (const last of [hd,{...hd,points:hd.points.map(([x,y])=>[x+.06,y])},
        {...hd,print:new Float32Array(hd.print.length).fill(0)}, {tip:'Image floue.'}]) {
        const track=trackPage();
        for (const t of [0,150,300]) assert.equal(track.update(hd,t).capture,false);
        assert.equal(track.update(last,450).capture,last===hd);
    }
});

test('a short side with too few saved pixels still requires a closer view',()=>{
    const preview=raster(400,225,(x,y)=>{
        const d=Math.round(20*x/400);
        if (x<156 || x>=244 || y<50 || y>=175) return [159+d,153+d,157+d,255];
        return y%13===0 && x>169 && x<220 ? [61,54,49,255] : [162+d,168+d,193+d,255];
    });
    for (const sensor of [null,{width:1920,height:1080}]) {
        assert.match(guidance(preview,null,false,sensor).tip,/Rapprochez/);
    }
    const hd=guidance(preview,null,false,{width:2560,height:1440});
    assert.ok(hd.paper?.neural && !hd.tip && hd.print);
});

test('subtle paper colour against a pale desk requires four edges and independent detail',()=>{
    function scene(scale=1,clipped=false) {
        return raster(400*scale,225*scale,(px,py)=>{
            const x=px/scale,y=py/scale;
            if (x<156 || x>=244 || y<50 || (!clipped && y>=175)) return [230,222,215,255];
            return y%13<1 && x>169 && x<220 ? [61,54,49,255] : [218,222,232,255];
        });
    }
    const frame=recoverRim(scene(),scene(2));
    assert.ok(frame?.rim && frame.verified);
    for (const [i,[x,y]] of frame.corners.entries()) {
        assert.ok(Math.abs(x*400-([0,3].includes(i)?156:244))<2);
        assert.ok(Math.abs(y*225-(i<2?50:175))<2);
    }
    assert.equal(recoverRim(scene(1,true)),null);
    assert.equal(recoverRim(scene(),scene(2,true)),null);
    assert.equal(recoverRim(raster(400,225,()=>[220,224,234,255])),null);
});

test('curve confidence follows the actual lower and left edges, not their chords',()=>{
    const border=u=>.06*Math.sin(Math.PI*u)*(.4+u);
    const im=raster(401,401,(x,y)=>{
        const inside=x<320 && y>80 && x>80+400*border((y-80)/240) && y<320+400*border((x-80)/240);
        return inside ? [233,231,236,255] : [65,67,71,255];
    });
    const corners=[[.2,.2],[.8,.2],[.8,.8],[.2,.8]];
    const offsets=Array.from({length:49},(_,i)=>border(i/48));
    assert.ok(edgeEvidence(im,corners)[0]<.35);
    assert.ok(edgeEvidence(im,corners,[null,null,offsets,offsets])[0]>.95);
});

test('uniform pale blue panels retain their colour without alternating red and blue noise',()=>{
    const im=raster(44,40,(x,y)=>{
        if (x===32) return [49,61,153,255];
        const d=(x+y)%2 ? 4 : -4;
        return [224+d,232,244-d,255];
    });
    cleanPaper(im);
    for (let y=1;y<39;y++) for (const x of [7,10,19,32]) {
        const i=4*(y*44+x);
        assert.deepEqual([...im.data.slice(i,i+4)],x===32?[49,61,153,255]:[224,232,244,255]);
    }
});

test('cached paper filtering matches a direct 3 by 3 convolution including tint rounding',()=>{
    const w=43,h=29;
    const im=raster(w,h,(x,y)=>{
        const n=(x*13+y*7+x*y)%17;
        if ((x+2*y)%29===0) return [39,78,155,255];
        return [224+n,233+n%7,242-n%12,255];
    });
    const expected=im.data.slice();
    for (let y=1;y<h-1;y++) for (let x=1;x<w-1;x++) {
        const i=4*(y*w+x);
        const rgb=[],weights=[1,2,1,2,4,2,1,2,1];
        let spread=0;
        for (let c=0;c<3;c++) {
            const samples=[];
            for (let dy=-1;dy<=1;dy++) for (let dx=-1;dx<=1;dx++) {
                samples.push(im.data[i+c+4*(dy*w+dx)]);
            }
            spread=Math.max(spread,Math.max(...samples)-Math.min(...samples));
            rgb[c]=samples.reduce((sum,v,j)=>sum+weights[j]*v,0)/16;
        }
        if (spread>=18 || Math.min(...expected.subarray(i,i+3))<=201) continue;
        const mix=Math.min(1,(18-spread)/8);
        const colour=rgb.map((v,c)=>im.data[i+c]*(1-mix)+v*mix);
        expected[i+1]=colour[1];
        for (const c of [0,2]) expected[i+c]=expected[i+1]+(colour[c]-colour[1]);
    }
    cleanPaper(im);
    assert.deepEqual(im.data,expected);
});

test('both flanks of a broad crease are lightened while a crossing blue line stays intact',()=>{
    const im=raster(320,340,(x,y)=>{
        const v=250-69*Math.exp(-(((x-160)/48)**2));
        return y===82 ? [35,78,180,255] : [v,v,v,255];
    });
    const original=im.data.slice();
    liftCreases(im,false);
    assert.deepEqual(im.data,original);
    assert.ok(liftCreases(im,true));
    for (const x of [116,160,204]) {
        const i=4*(160*320+x);
        assert.ok(im.data[i]>=original[i]+15);
        const j=4*(82*320+x);
        assert.deepEqual(im.data.slice(j,j+4),original.slice(j,j+4));
    }
});

test('a smooth sloping bend in a ruled form is corrected without shifting the margins',()=>{
    const w=820,h=1280;
    const matrix=projection([[0,0],[w-1,0],[w-1,h-1],[0,h-1]]);
    const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
    const data=new Uint8ClampedArray(w*h*4).fill(240);
    const bend=x=>8*Math.sin(10*(x-372)/w)+2.7*Math.sin(23*(x-372)/w);
    for (let x=24;x<w-24;x++) for (const y of [267,548,830]) {
        const centre=y+Math.round(bend(x));
        for (let j=-1;j<=1;j++) data.set([42,60,106,255],4*((centre+j)*w+x));
    }
    const rules=formRules({data,width:w,height:h},matrix,lines);
    assert.equal(rules?.length,3);
    const row=new Float32Array(w);
    ruleRow(rules,548/(h-1),row);
    const residual=row.slice(60,-60).map((dy,x)=>bend(x+60)-dy*(h-1));
    assert.ok(Math.max(...residual)-Math.min(...residual)<2.5);
    ruleRow(rules,0,row);
    assert.ok(row.every(n=>n===0));
});
