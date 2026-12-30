import test from 'node:test';
import assert from 'node:assert/strict';
import { tuneCamera } from '../../resources/js/scanner/camera.js';
import { edgeIssue, cornerMarks } from '../../resources/js/scanner/framing.js';
import { fullPage, rotateFrame } from '../../resources/js/scanner/geometry.js';
import { glareSpot } from '../../resources/js/scanner/lighting.js';
import { visibleRim } from '../../resources/js/scanner/paper-frame.js';
import { printProfile, availableProfile } from '../../resources/js/scanner/profiles.js';
import { render } from '../../resources/js/scanner/render.js';

function picture(width,height,colour) {
    const data=new Uint8ClampedArray(width*height*4);
    for(let y=0;y<height;y++) {
        for(let x=0;x<width;x++) {
            const i=4*(y*width+x);
            data.set(colour(x,y),i);
            data[i+3]=255;
        }
    }
    return {width,height,data};
}

test('guide highlights a single clipped corner, also after rotation',()=>{
    const page={corners:[[.08,.014],[.93,.06],[1,.93],[.07,.91]]};
    assert.deepEqual(edgeIssue(page).corners,[2]);
    assert.match(edgeIssue(page).tip,/bas à droite/);
    const rotated=rotateFrame(page);
    assert.match(edgeIssue(rotated).detail,/bas à gauche/);
    const path=cornerMarks(rotated.corners,edgeIssue(rotated).corners);
    assert.match(path,/^M[^L]+L[^L]+L[^L]+$/);
    assert.equal(cornerMarks(page.corners,undefined),'');
    assert.equal(cornerMarks(null,[0]),'');
});

test('missing sides and a single remaining edge give different advice',()=>{
    assert.match(edgeIssue({corners:[[.1,.1],[1,.1],[1,.88],[.1,.9]]}).tip,/bord droit/);
    const bottom=edgeIssue({corners:[[0,0],[1,0],[1,.72],[0,.74]]});
    assert.match(bottom.detail,/Seul le bord inférieur/);
    assert.match(bottom.tip,/vers le haut/);
    assert.match(edgeIssue({corners:fullPage()}).tip,/quatre coins/);
});

test('a narrow coloured rim needs support on both sides at sufficient resolution',()=>{
    const frame={corners:[[.2,.06],[.86,.06],[.995,.93],[.2,.93]],clearance:.001};
    const shot=clip=>picture(640,800,(x,y)=> y>743 || (!clip && x>548+y*.117)
        ? [155,50,82] : [180,176,171]);
    const good=shot(false);
    assert.equal(visibleRim(good,frame),true);
    assert.equal(visibleRim(shot(true),frame),false);
    assert.equal(visibleRim(good,{...frame,clearance:-.04}),false);
    assert.equal(visibleRim({...good,width:500},frame),false);
});

test('glare is located on the page, uniform white stays eligible',()=>{
    const bright=[255,255,255];
    const scene=picture(240,320,(x,y)=>x>154 && y>230 ? bright : [182,180,181]);
    assert.equal(glareSpot(scene,fullPage()),'en bas à droite');
    assert.equal(glareSpot(scene,[[0,0],[.5,0],[.5,1],[0,1]]),null);
    assert.equal(glareSpot(picture(80,90,()=>bright),fullPage()),null);
});

test('continuous focus and exposure are optional, unsupported devices keep defaults',async()=>{
    const actions=[];
    const track={
        getCapabilities:()=>({focusMode:['auto','continuous'],exposureMode:['continuous']}),
        getSettings:()=>({exposureMode:'continuous'}),
        applyConstraints:async data=>{actions.push(data);throw new Error('Rejected');},
    };
    await tuneCamera(track);
    await tuneCamera({});
    await tuneCamera({...track,getCapabilities:()=>({})});
    assert.deepEqual(actions,[{advanced:[{focusMode:'continuous'}]}]);
});

test('structural presets require evidence and ignore cards and manual crops',()=>{
    const frame={corners:fullPage()};
    const paper=picture(280,320,()=>[190,185,173]);
    const letter=picture(280,320,(x,y)=> y%21<2 && x%35<18 ? [45,42,38] : [175,155,140]);
    assert.equal(printProfile(paper,frame),null);
    assert.equal(printProfile(letter,frame),'text');
    assert.equal(printProfile(letter,{...frame,card:true}),null);
    assert.equal(printProfile(paper,{...frame,mesh:[[]]}),'notes');
    assert.equal(printProfile(paper,{...frame,printed:true}),'poster');
    assert.equal(printProfile(paper,{...frame,curves:[null,[-.06],null,[.06]]}),'book');
    assert.equal(printProfile(paper,frame,[{}],[{}]),'form');
    const page={profile:'form',framing:'auto',mode:'document',turns:0,autoTurns:0};
    assert.equal(availableProfile(page),'form');
    assert.equal(availableProfile({...page,turns:1}),null);
    assert.equal(availableProfile({...page,framing:'manual'}),null);
    assert.equal(availableProfile({...page,mode:'color'}),null);
});

test('artwork keeps more midtones, the pen stands out, the original and manual filters stay identical',()=>{
    const image=picture(180,240,(x,y)=>x>70 && x<100 && y>80 && y<112 ? [45,75,135] : [187,187,187]);
    const paint=(profile,extra={})=>render({image,mode:'document',auto:true,corners:fullPage(),profile,...extra});
    const sample=out=>out.data[4*(96*out.width+85)+1];
    const standard=paint(null);
    assert.ok(sample(paint('poster'))>sample(standard));
    assert.ok(sample(paint('book'))>sample(paint('poster')));
    const notebook={mesh:[[[0,0],[1,0]],[[0,1],[1,1]]],
        image:picture(180,240,(_,y)=> y===96 ? [45,75,135] : [187,187,187])};
    assert.ok(sample(paint('notes',notebook))<sample(paint(null,notebook)));
    for(const mode of ['color','mono','original']) {
        assert.deepEqual(paint('book',{mode}).data,paint(null,{mode}).data);
    }
    assert.deepEqual(paint('poster',{restorePaper:false}).data,standard.data);
    assert.deepEqual(paint('book',{auto:false}).data,paint(null,{auto:false}).data);
});
