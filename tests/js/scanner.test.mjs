import test from 'node:test';
import assert from 'node:assert/strict';
import { detect, fullPage, projection, rotate, rotateFrame, usable } from '../../resources/js/scanner/geometry.js';
import { analyse, outline } from '../../resources/js/scanner/analyse.js';
import { printFrame } from '../../resources/js/scanner/print-frame.js';
import { paperFrame, refinePageEnds } from '../../resources/js/scanner/paper-frame.js';
import { textLines } from '../../resources/js/scanner/text-slope.js';
import { clarifyPrint, printDetail } from '../../resources/js/scanner/fine-print.js';
import { liftCreases } from '../../resources/js/scanner/creases.js';
import { formRules } from '../../resources/js/scanner/form-rules.js';
import { cleanPaper } from '../../resources/js/scanner/form-light.js';
import { restoreSurface } from '../../resources/js/scanner/surface.js';
import { orientation } from '../../resources/js/scanner/orientation.js';
import { render } from '../../resources/js/scanner/render.js';
import { guidance } from '../../resources/js/scanner/camera.js';
import { samePage, trackPage } from '../../resources/js/scanner/guide.js';
import { burst, focusScore } from '../../resources/js/scanner/burst.js';
import { modelInput, pageSeed, width as mw, height as mh } from '../../resources/js/scanner/page-mask.js';
import { livePredictions } from '../../resources/js/scanner/segmenter.js';

function image(width, height, paint) {
    const data = new Uint8ClampedArray(width * height * 4);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) data.set([...paint(x, y), 255], (y * width + x) * 4);
    }
    return { data, width, height };
}
const gray = n => [n,n,n];

test('model input is planar RGB and only a confident, dominant page seeds four corners', () => {
    const tensor = modelInput(image(mw*2,mh*2, x=>[255,x%2 ? 255 : 0,0]));
    const n = mw*mh;
    assert.equal(tensor.length,3*n);
    assert.deepEqual([tensor[0],tensor[n],tensor[2*n]],[1,.5,0]);
    const mask = new Float32Array(n);
    for (let y=20;y<172;y++) mask.fill(.96,y*mw+18,y*mw+126);
    const seed = pageSeed(mask);
    assert.ok(usable(seed));
    assert.ok(Math.abs(seed[0][0]-.125)<.01 && Math.abs(seed[2][1]-.895)<.01);
    assert.equal(pageSeed(mask.map(p=>p*.7)),null);
    for (let y=0;y<mh;y++) mask.fill(0,y*mw+68,y*mw+76);
    assert.equal(pageSeed(mask),null);
    assert.equal(pageSeed(mask.fill(1)),null);
    assert.equal(pageSeed(mask.fill(NaN)),null);
});

test('a mask recovers faint edges but cannot give a blank scene or a clipped page permission to shoot', () => {
    const seed = [[.12,.12],[.88,.12],[.88,.88],[.12,.88]];
    const soft = image(420,560,(x,y) => {
        if (x<15 || x>=402 || y<20 || y>=543) return gray(50);
        if (x<46 || x>373 || y<60 || y>499) return gray(178);
        return gray(x>95 && x<290 && y>165 && y<380 && y%23<3 && x%14>4 ? 45 : 186);
    });
    const result = guidance(soft,seed);
    assert.ok(result.assisted && !result.tip);
    assert.ok(Math.abs(result.points[0][0]*419-48)<2);
    assert.ok(guidance(soft).points[0][0]<.06, 'without a mask the stronger backing wins');
    assert.ok(guidance(image(420,560,()=>gray(190)),seed).tip);
    assert.ok(guidance(shadedForm({close:true}),seed).partial);
    assert.equal(outline(soft,null,fullPage()).frame?.assisted,undefined);
});

test('a late mask does not follow a switched camera or survive a stale frame', async () => {
    let done, calls = 0;
    const live = livePredictions({ready:true,read:()=>new Promise(resolve=>{done=resolve;calls++;})});
    assert.equal(live.observe({},0),null);
    assert.equal(live.observe({},500),null);
    assert.equal(calls,1);
    live.reset();
    done(fullPage());
    await Promise.resolve();
    assert.equal(live.observe({},600),null);
    done(fullPage());
    await Promise.resolve();
    assert.deepEqual(live.observe({},720),fullPage());
    assert.equal(live.observe({},1501),null);
});

test('a folded corner requires repeated colour edges in addition to the model', () => {
    const corners = [[.1,.1],[.9,.1],[.9,.9],[.1,.9]];
    const mask = [[.1,.1],[.9,.1],[.875,.9],[.1,.9]];
    const sheet = curved => image(420,560,(x,y) => {
        const right = curved && y>430 ? 366 : 378;
        return x<42 || x>right || y<56 || y>504 ? [181,70,95] : gray(178);
    });
    assert.deepEqual(refinePageEnds(sheet(false),corners,mask),corners);
    assert.deepEqual(refinePageEnds(sheet(true),corners,corners),corners);
    const checked = refinePageEnds(sheet(true),corners,mask);
    assert.ok(checked[2][0]<.88 && checked[2][0]>.86);
    assert.equal(corners[2][0],.9);
});

test('a late still-image prediction can verify a frozen shot but never replace it with a different sheet', () => {
    const photo = shadedForm({});
    const shot = guidance(photo);
    assert.ok(shot.paper && !shot.assisted);
    const verified = outline(photo,shot.paper,shot.points);
    assert.equal(verified.frame.assisted,true);
    assert.deepEqual(verified.frame.corners,shot.points);
    const wrong = outline(photo,shot.paper,[[.3,.3],[.7,.3],[.7,.7],[.3,.7]]);
    assert.equal(wrong.frame.assisted,undefined);
    assert.deepEqual(wrong.frame.corners,shot.points);
});

test('the tracker predicts motion only near a fresh mask and restarts on a new page', () => {
    const tracker = trackPage();
    const sheet = dx=>[[.15+dx,.1],[.85+dx,.1],[.85+dx,.9],[.15+dx,.9]];
    const saw = (dx,t,print=[1,0])=>tracker.update({points:sheet(dx),paper:{assisted:true},print},t);
    saw(0,0);
    const stable = saw(.01,150);
    const seed = sheet(0);
    assert.equal(tracker.guide(seed,200),seed);
    assert.ok(tracker.guide(seed,300)[0][0]>stable.points[0][0]);
    assert.deepEqual(tracker.guide(seed,701),sheet(0));
    assert.deepEqual(tracker.guide(sheet(.12),300),sheet(.12));
    saw(.015,300);
    assert.equal(saw(.018,600,[0,1]).progress,0);
    assert.equal(saw(.018,750,[0,1]).capture,false);
});

test('a burst keeps the sharpest real exposure and its own perspective, releasing the others', () => {
    const sharp = focusScore(image(120,120,x=>gray(x<60?185:30)));
    const soft = focusScore(image(120,120,x=>gray(185-Math.min(155,Math.max(0,x-54)*13))));
    assert.ok(sharp>soft);
    const choices = burst(), frame = ()=>({width:2000,height:2600});
    const shot = {points:fullPage(),print:[.1,.9]};
    const a=frame(), b=frame(), c=frame();
    const sharpShot = {...shot,points:[[.01,0],...shot.points.slice(1)]};
    assert.equal(choices.offer(a,shot,soft,0,false),null);
    assert.equal(choices.offer(b,sharpShot,sharp,150,false),null);
    const win = choices.offer(c,shot,soft,300,true);
    assert.equal(win.photo,b);
    assert.equal(win.shot,sharpShot);
    choices.clear();
    assert.deepEqual([a.width,b.width,c.width],[0,2000,0]);
    const first=frame(), second=frame(), third=frame();
    choices.offer(first,shot,sharp,0,false);
    assert.equal(choices.offer(second,{...shot,print:[1,0]},soft,200,true),null);
    assert.equal(first.width,0);
    assert.equal(choices.offer(third,shot,sharp,1800,true),null);
    assert.equal(second.width,0);
    choices.clear();
    assert.equal(third.width,0);
});

// A pale sheet on a saturated folder. The backing has a stronger outside
// edge than the sheet, a label at the left, and a metal ring on the right.
function folder(colour,dx=0,cast=0) {
    return image(420,560,(x,y) => {
        const v = (y-78)/378, left = 96-59*v+dx, right = 320+50*v+dx;
        if (x<left-21 || x>right+16 || y<70 || y>481) return gray((x+y)%23+17);
        if (x<left || x>right || v<0 || v>1) {
            if (Math.hypot(x-right-9,y-342)<5) return gray(215);
            if (x<left-6 && y>180 && y<265) return gray(176);
            return colour;
        }
        if (y>98 && y<112 && x>138+dx && x<164+dx) return x>150+dx ? [136,22,32] : [22,30,118];
        if (x>118+dx && x<302+dx && y%16<3 && y>150 && y<410 && x%11>3) return gray(38);
        const level = 195-y*.17;
        return [level+cast,level,level-cast+9*Math.sin(y/90)];
    });
}

test('a sheet on a coloured backing keeps its margins under mixed light, independent of the folder hue', () => {
    for (const [support,cast] of [[[181,78,101],10],[[52,91,174],-12],[[52,161,85],0]]) {
        const photo = folder(support,0,cast);
        const {frame,partial} = analyse(photo,photo);
        assert.ok(frame?.onColour);
        assert.equal(partial,false);
        const expected = [[96,78],[320,78],[370,456],[37,456]];
        frame.corners.forEach(([x,y],i) => {
            assert.ok(Math.hypot(x*419-expected[i][0],y*559-expected[i][1])<6);
        });
        const shot = guidance(photo);
        assert.equal(shot.tip,undefined);
        assert.deepEqual(outline(photo,shot.paper).frame,frame);
        const {width:w,height:h,data} = render({image:photo,...frame,auto:true,mode:'document'});
        const inks = [0,0,0];
        for (let y=0;y<h;y++) for (let x=0;x<w;x++) {
            const p = (y*w+x)*4;
            if (x<4 || y<4 || x>=w-4 || y>=h-4) {
                assert.ok(Math.min(data[p],data[p+1],data[p+2])>230,
                    'only paper at the edge '+[cast,x,y,w,h,...data.slice(p,p+3)]);
            }
            if (data[p]-data[p+2]>65) inks[0]++;
            if (data[p+2]-data[p]>65) inks[1]++;
            if (data[p+1]<90) inks[2]++;
        }
        assert.ok(inks[0]>50 && inks[1]>50 && inks[2]>500);
    }
});

// A two-tone form on a folder. A shadow and a black hairline run along
// the bottom. The upper backing is very narrow or hidden by the page.
function shadedForm({dx=0, top=2, close=false}={}) {
    return image(420,560,(x,y) => {
        const left = 60-y*.054+dx, right = 338+y*(close ? .19 : .072)+dx;
        const head = 55+x*.028, foot = 514-x*.024;
        if (x<left-18 || x>right+16 || y<head-top || y>foot+21) return gray(69);
        if (x<left || x>right || y<head || y>foot+1) return [145,40,86];
        if (y>foot) return gray(18);
        if (x>left+13 && x<right-13) {
            if ([166,240,338].some(start=>y>=start && y<start+5)) return [42,79,165];
            if (y>480 && y<490 && x<145) return gray(20);
            if (y>98 && y<410 && y%24<4 && x%14>4) return gray(28);
        }
        return gray(192-Math.max(0,y-220+x*.21)*.29);
    });
}

test('a shadow, a thin backing and blue rules do not truncate the footer on import', () => {
    for (const top of [0,2]) {
        const photo = shadedForm({top});
        const {frame,partial} = analyse(photo,photo);
        assert.ok(frame?.onColour);
        assert.equal(partial,false);
        assert.ok(frame.corners[0][1]>.09 && frame.corners[1][1]<.135);
        assert.ok(frame.corners[2][1]>.89 && frame.corners[3][1]>.9);
        const {width:w,height:h,data} = render({image:photo,...frame,auto:true,mode:'document'});
        let ink = 0;
        for (let i=Math.floor(h*.91)*w;i<h*w;i++) if (data[i*4+1]<65) ink++;
        assert.ok(ink>200);
    }
});

test('complementary colour and brightness transitions confirm the same edge', () => {
    const photo = image(420,560,(x,y) => {
        if (x<60 || x>360 || y>500) return [158,45,95];
        if (y<62) return x<185 ? [94,175,124] : gray(74);
        return gray(175);
    });
    const paper = paperFrame(photo);
    assert.ok(paper && paper.corners.slice(0,2).every(p=>Math.abs(p[1]*559-62)<5));
    assert.ok(!guidance(photo).tip);
});

test('an off-screen corner preserves the perspective but cannot authorize capture', () => {
    const photo = shadedForm({close:true});
    const {frame,partial} = outline(photo);
    assert.ok(partial && frame?.bounds?.[2][0]>1);
    assert.equal(frame.corners[2][0],1);
    const r = guidance(photo);
    assert.ok(r.partial && r.tip && !r.print);
    const tracker = trackPage();
    for (let i=0;i<9;i++) assert.equal(tracker.update(r,i*200).capture,false);
});

test('a steady sheet needs four good observations, and blur restarts the countdown', () => {
    const tracker = trackPage();
    const shots = [0,2,-1,1].map(dx=>guidance(shadedForm({dx})));
    assert.ok(shots.every(s=>s.paper && !s.tip));
    const states = shots.map((s,i)=>tracker.update(s,i*200));
    assert.ok(states[1].progress>0 && states[2].progress<1);
    assert.deepEqual(states.map(s=>s.capture),[false,false,false,true]);
    assert.equal(tracker.update({...shots[0],tip:'Image floue'},800).capture,false);
    assert.equal(tracker.update(shots[1],1000).progress,0);
    assert.equal(tracker.update(shots[2],1600).capture,false);
});

test('a coloured form border is not a sheet and a cut corner never permits hands-free capture', () => {
    const form = image(420,560,(x,y) => {
        const d = Math.min(x-63,357-x,y-99,460-y);
        return d>=0 && d<=7 ? [142,32,89] : gray(y%29<2 && y>490 ? 26 : 188);
    });
    assert.equal(paperFrame(form),null);
    const near = guidance(folder([165,68,95],48));
    assert.equal(near.partial,true);
    assert.match(near.tip,/bas à droite/);
    assert.ok(!near.print);
});

test('one bad camera observation keeps the overlay stable but requires fresh confirmation', () => {
    const tracker = trackPage();
    const good = guidance(folder([170,65,112]));
    for (const t of [0,180,360,540,720]) tracker.update(good,t);
    const wrong = {points:fullPage(),partial:true,tip:'Reculez'};
    const held = tracker.update(wrong,850);
    assert.ok(held.holding && !held.capture && !held.ready);
    assert.ok(held.points[0][0]>.2);
    assert.equal(tracker.update(good,986).capture,false);
    assert.equal(tracker.update(good,1130).capture,true);
    tracker.update(wrong,1260);
    assert.equal(tracker.update(wrong,1400).capture,false);
    assert.equal(tracker.update(good,1550).ready,false);
});

test('only repeated, consistently sloped rows of ink justify a residual correction', () => {
    const lines = (rise,single=false) => image(480,640,(x,y) => {
        const row = y-Math.round((x/479-.5)*rise);
        return gray((single ? row===200 : row%18<4) && x%11>2 && x>55 && x<425 ? 38 : 193);
    });
    const matrix = projection([[0,0],[479,0],[479,639],[0,639]]);
    for (const rise of [-18,-8,0,7,17]) {
        const bands = textLines(lines(rise),matrix);
        assert.ok(bands && bands.every(b=>Math.abs(b.rise*640-rise)<=1 && b.bow===0));
    }
    assert.equal(textLines(lines(7,true),matrix),null);
});

test('print interpolation stays within adjacent samples and skips coloured and low-contrast detail', () => {
    const edge = (left,right) => image(4,4,x=>x<2 ? left : right);
    const delta = ({data},x) => printDetail(data,20,16,x,.5);
    const ink = edge(gray(38),gray(220));
    assert.ok(delta(ink,.25)<0 && delta(ink,.75)>0);
    for (let t=0;t<=1;t+=.05) {
        const v = 38+182*t+delta(ink,t);
        assert.ok(v>=38 && v<=220);
    }
    assert.equal(delta(edge(gray(193),gray(205)),.25),0);
    for (const colour of [[160,30,30],[20,140,20],[30,40,170]]) {
        assert.equal(delta(edge(colour,gray(220)),.25),0);
    }
});

test('fine print keeps an accent, the gap between letters and a coloured mark on clean paper', () => {
    const page = image(40,40,(x,y) => {
        if (x===18 && y===20) return [28,48,180];
        if (x===15 && y===13) return gray(133);
        if (y>=16 && y<=25 && (x===15 || x===17)) return gray(116);
        return gray(y===20 && x===16 ? 217 : 245);
    });
    clarifyPrint(page);
    const pixel = (x,y) => Array.from(page.data.slice(4*(y*40+x),4*(y*40+x)+3));
    assert.ok(pixel(15,13)[0]<=133 && pixel(15,14)[0]>=245);
    assert.ok(pixel(15,20)[0]<116 && pixel(17,20)[0]<116 && pixel(16,20)[0]>217);
    assert.deepEqual(pixel(18,20),[28,48,180]);
    assert.deepEqual(pixel(29,20),gray(245));
});

test('denser resampling only applies to automatic document pages with detected print', () => {
    const photo = image(160,220,(x,y) => gray(y%14===0 && x%8<3 ? 68 : 210));
    const lines = [{v:0,rise:0,bow:0},{v:1,rise:0,bow:0}];
    const draw = options => render({image:photo,corners:fullPage(),mode:'document',auto:true,lines,...options});
    assert.equal(draw({}).height,330);
    assert.equal(draw({hd:true}).height,440);
    const tall = height => image(256,height,(x,y) => gray(y%18<2 && x%8<3 ? 68 : 210));
    assert.equal(draw({hd:true,image:tall(1280)}).height,2200);
    assert.equal(draw({hd:true,image:tall(2400)}).height,2400);
    for (const options of [{lines:null},{auto:false},{mode:'color'},{mode:'original'},{mode:'mono'}]) {
        const unchanged = draw(options);
        assert.equal(unchanged.height,220);
        assert.deepEqual(unchanged.data,draw({...options,sharpen:false}).data);
    }
    assert.equal(draw({sharpen:false}).height,220);
});

test('repeated bowed lines straighten in one pass without cutting either margin', () => {
    const matrix = projection([[0,0],[719,0],[719,959],[0,959]]);
    for (const sign of [-1,1]) {
        const photo = image(720,960,(x,y) => {
            const u = x/719-.5;
            const row = y-Math.round(4*u+sign*(8-y/240)*(4*u*u-.25));
            const print = x>60 && x<660 && x%14>4 && row%26<4;
            return gray(print || y===0 || y===959 ? 32 : 198);
        });
        const lines = textLines(photo,matrix);
        assert.ok(lines && lines.every(b=>b.bow*sign>0), JSON.stringify(lines));
        const draw = (straighten,mode='document',auto=true) => render({
            image:photo,corners:fullPage(),mode,auto,lines,straighten,reduceFold:false,sharpen:false,
        });
        const on = draw(true), off = draw(false);
        function spread(page,y) {
            const centers = [];
            for (let x=63;x<660;x+=14) {
                let mass = 0, sum = 0;
                for (let j=y-8;j<=y+8;j++) {
                    const dark = 255-page.data[4*(j*page.width+x)];
                    sum += dark*j;
                    mass += dark;
                }
                centers.push(sum/mass);
            }
            return Math.max(...centers)-Math.min(...centers);
        }
        for (const y of [210,470,730]) assert.ok(spread(on,y)<spread(off,y)*.55);
        for (const y of [0,on.height-1]) assert.ok(on.data[4*(y*on.width+50)]<90);
        for (const mode of ['original','color','mono']) {
            assert.deepEqual(draw(true,mode).data,draw(false,mode).data);
        }
        assert.deepEqual(draw(true,'document',false).data,draw(false,'document',false).data);
    }
});

test('opposite bends in separate paragraphs are measured independently of the flat header', () => {
    const matrix = projection([[0,0],[719,0],[719,959],[0,959]]);
    const photo = image(720,960,(x,y) => {
        const u = x/719-.5;
        const bow = y<258 ? 0 : y<490 ? -6 : 6;
        const row = y-Math.round(bow*(4*u*u-.25));
        return gray(x>60 && x<660 && x%14>4 && row%22<4 ? 32 : 198);
    });
    const lines = textLines(photo,matrix);
    assert.ok(lines && lines.some(b=>b.v<=.2 && !b.bow));
    assert.ok(lines.some(b=>b.v<.5 && b.bow<0));
    assert.ok(lines.some(b=>b.v>.5 && b.bow>0));
});

test('crease correction lifts a soft diagonal shadow, keeping rules, ink, seals and solid grey intact', () => {
    const page = image(840,640,(x,y) => {
        if (x>100 && x<200 && y>100 && y<240) return gray(215);
        if (x===300 || y===85) return gray(190);
        if (y===310) return gray(40);
        if (y>405 && y<430) return [155,180,215];
        return gray(255-76*Math.max(0,1-Math.abs(x-490-y*.46)/17));
    });
    const before = page.data.slice();
    assert.equal(liftCreases(page,false),true);
    assert.deepEqual(page.data,before);
    assert.equal(liftCreases(page,true),true);
    for (const [x,y] of [[582,200],[720,500],[766,600]]) {
        assert.ok(page.data[(y*840+x)*4]>240);
    }
    for (const [x,y] of [[101,138],[199,200],[300,180],[401,85],[633,310],[681,415]]) {
        const p = (y*840+x)*4;
        assert.deepEqual(page.data.slice(p,p+4),before.slice(p,p+4));
    }
    const form = image(500,640,(x,y)=>gray(x%61===0 || y%41===0 ? 172 : 255));
    assert.equal(liftCreases(form,true),false);
});

test('creases on tinted stock lift in both directions without touching a crossing rule or ink', () => {
    const w=540, h=400;
    const page=image(w,h,(x,y) => {
        if (y===180 || y===181) return [59,87,159];
        if (y>222 && y<236 && x%11<5) return gray(46);
        if (x>115 && x<165 && y>95 && y<112) return [149,183,224];
        // Two asymmetric ridges, on paper that never reaches pure white.
        const d=Math.min(x-142,397-x);
        const shade=78*Math.max(0,1-Math.abs(d)/(d<0 ? 4 : 15));
        return [243-shade,236-shade,232-shade];
    });
    const before=page.data.slice();
    assert.equal(liftCreases(page,true),true);
    for (const x of [142,397]) {
        const p=4*(w*153+x);
        assert.ok(page.data[p+1]-before[p+1]>52);
    }
    for (let p=0;p<before.length;p+=4) {
        if (before[p]<155) assert.deepEqual(page.data.slice(p,p+4),before.slice(p,p+4));
    }
});

test('downsampling hard edges in a large form does not create false fold shadows', () => {
    const form=image(1447,1493,(x,y) => {
        if (x>127 && x<562 && y>185 && y<737) return gray(188);
        if (x>710 && y<790 && y%44<14 && x%15<7) return gray(150);
        if (y>892 && (x%73<2 || y%41<2)) return gray(191);
        return gray(255);
    });
    const before=form.data.slice();
    assert.equal(liftCreases(form,true),false);
    assert.deepEqual(form.data,before);
});

test('long printed separators correct local ripples without moving the page margins', () => {
    const w=820, h=1280, y0=377, y1=813;
    const matrix=projection([[0,0],[w-1,0],[w-1,h-1],[0,h-1]]);
    const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
    const make=number=>image(w,h,(x,y)=>{
        const wave=3*Math.sin(x/90)+1.2*Math.sin(x/40);
        if (x>14 && x<w-14 && (Math.abs(y-y0-wave)<1.5 ||
            (number===2 && Math.abs(y-y1+wave)<1.5))) return [34,48,100];
        if (!y || y===h-1) return gray(36);
        return gray(185);
    });
    assert.equal(formRules(make(1),matrix,lines),null);
    const photo=make(2), rules=formRules(photo,matrix,lines);
    assert.equal(rules?.length,2);
    const draw=straighten=>render({image:photo,corners:fullPage(),mode:'document',auto:true,
        lines,rules,sharpen:false,reduceFold:false,straighten});
    const flat=draw(true), raw=draw(false);
    for (const y of [y0,y1]) {
        const spread=page=>{
            const centers=[];
            for (let x=60;x<w-60;x+=15) {
                let ink=0,total=0;
                for(let j=y-6;j<=y+6;j++) {
                    const dark=Math.max(0,200-page.data[4*(j*w+x)+1]);
                    total+=j*dark;
                    ink+=dark;
                }
                assert.ok(ink>0);
                centers.push(total/ink);
            }
            return Math.max(...centers)-Math.min(...centers);
        };
        assert.ok(spread(flat)<spread(raw)*.37);
    }
    for (const j of [0,(h-1)*w*4]) {
        assert.deepEqual(flat.data.slice(j,j+4*w),raw.data.slice(j,j+4*w));
    }
});

test('coloured forms retain ink hue, pale fills and neutral print across uneven lighting', () => {
    const w=560, h=800;
    const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
    const rules=[.3,.7].map(v=>({v,offsets:Array(31).fill(0)}));
    const photo=image(w,h,(x,y)=>{
        const scale=.54+.32*y/h;
        const ink=x>90 && x<120 ? [61,72,123] : x>145 && x<175 ? [141,59,64] :
            x>211 && x<230 ? gray(40) : y%120<13 ? [218,225,230] : gray(242);
        return ink.map(v=>v*scale);
    });
    const draw=opts=>render({image:photo,corners:fullPage(),mode:'document',auto:true,lines,rules,
        straighten:false,sharpen:false,...opts});
    const page=draw({}), old=draw({restorePaper:false});
    const rgb=(x,y,target=page)=>Array.from(target.data.slice(4*(y*w+x),4*(y*w+x)+3));
    for (const y of [64,425,728]) {
        const [r,g,b]=rgb(104,y);
        assert.ok(b>g+42 && g>r && b>rgb(104,y,old)[2]+24);
        assert.ok(rgb(155,y)[0]>rgb(155,y)[2]+50);
        assert.ok(Math.max(...rgb(222,y))<75);
    }
    for (const y of [120,360,600]) {
        const bg=rgb(318,y+40), band=rgb(318,y+6);
        assert.ok(Math.min(...bg)>237 && Math.max(...bg)-Math.min(...bg)<5);
        assert.ok(band[0]<bg[0]-6 && band[2]>band[0]+4);
    }
    for (const opts of [{mode:'original'},{mode:'color'},{mode:'mono'},{auto:false},{lines:null},{rules:null}]) {
        assert.deepEqual(draw(opts).data,draw({...opts,restorePaper:false}).data);
    }
});

test('paper grain is reduced without smearing a faint rule or a coloured stroke', () => {
    const sheet=image(88,100,(x,y)=>x===25 ? gray(213) : x===53 ? [207,244,251] : gray(243+(x+y)%2*7));
    const before=sheet.data.slice();
    cleanPaper(sheet);
    const a=4*(45*88+12);
    assert.ok(Math.abs(sheet.data[a]-sheet.data[a+4])<Math.abs(before[a]-before[a+4]));
    for (const x of [25,53]) {
        const k=4*(45*88+x);
        assert.deepEqual(sheet.data.slice(k,k+4),before.slice(k,k+4));
    }
});

test('a narrow asymmetric fold is lifted but a pencil line, box, and ink crossing it survive', () => {
    const w=900, h=1050;
    const page=image(w,h,(x,y)=>{
        if (x===500 || (y===190 && x>510 && x<630)) return gray(162);
        if (y===446) return [52,79,159];
        if (y>674 && y<688 && x%14<6) return gray(36);
        const d=x-305;
        return gray(d<0 || d>18 ? 247 : d<3 ? 153+10*d : 183+4*(d-3));
    });
    const before=page.data.slice();
    assert.ok(liftCreases(page,true,true));
    assert.ok(page.data[(340*w+305)*4]>184);
    for(const [x,y] of [[500,240],[568,190],[305,446],[308,680]]) {
        const i=(y*w+x)*4;
        assert.deepEqual(page.data.slice(i,i+4),before.slice(i,i+4));
    }
});

test('surface model reduces uneven shadows in two dimensions without changing crossing strokes', () => {
    const w=387,h=431;
    const distance=(x,y)=>x-145-y*.26-10*Math.sin(y/38);
    const page=image(w,h,(x,y)=>{
        if (x%37<4 && y>260 && y<273) return gray(38);
        if (y===173) return [75,102,201];
        if (x===196) return gray(207);
        if (y===58) return [216,235,244];
        const shade=33*Math.exp(-((distance(x,y)/7)**2)) + 15*Math.exp(-(((y-316)/4)**2));
        return gray(247-shade+1.5*Math.sin(.28*x+.43*y));
    });
    const raw=page.data.slice();
    restoreSurface(page);
    let loss=0, baseline=0;
    for (let y=12;y<h-12;y++) for (let x=12;x<w-12;x++) {
        const i=4*(y*w+x);
        if (x===196 || y===173 || y===58 || raw[i]===38) {
            assert.deepEqual(page.data.slice(i,i+4),raw.slice(i,i+4));
        } else if (Math.abs(distance(x,y))<6 || Math.abs(y-316)<3) {
            baseline+=Math.abs(raw[i]-247);
            loss+=Math.abs(page.data[i]-247);
        }
    }
    assert.ok(loss<baseline*.8,JSON.stringify({loss,baseline}));
});

test('surface model preserves uniform stocks, greyscale, hard panels and tiny images', () => {
    for (const page of [image(321,211,(x,y)=>gray(x>=86 && x<226 && y>=70 && y<104 ? 218 : 247)),
        image(240,320,()=>[229,237,239]), image(128,96,()=>gray(255)),
        image(51,63,(x,y)=>gray(222+((x+y)%23)))]) {
        const raw=page.data.slice();
        restoreSurface(page);
        assert.ok(Buffer.from(page.data).equals(Buffer.from(raw)));
    }
    const page=image(154,203,(x,y)=>gray(242+9*Math.sin(x/12+y/8)));
    restoreSurface(page);
    for (let k=0;k<page.data.length;k+=4) {
        assert.equal(page.data[k],page.data[k+2]);
        assert.equal(page.data[k],page.data[k+1]);
        assert.equal(page.data[k+3],255);
    }
});

test('recover a broad fill only when both margins agree on the colour lost to white balance', () => {
    const draw=sides=>{
        const cols=26,rows=33;
        const tint=[0,1,2].map(()=>new Float32Array(rows*cols).fill(1));
        for (let i=0;i<rows*cols;i++) {
            if (i%cols===0 || (sides===2 && i%cols===cols-1)) {
                tint[0][i]=.96;
                tint[2][i]=1.04;
            }
        }
        const page=image(262,336,()=>gray(246));
        restoreSurface(page,{cols,rows,tint});
        return page.data.slice(4*(168*262+132),4*(168*262+132)+3);
    };
    assert.deepEqual(Array.from(draw(1)),gray(246));
    const [r,g,b]=draw(2);
    assert.ok(b>r+3 && b>g && g>r && r>229);
});

test('surface restoration is optional and limited to automatic printed documents', () => {
    const photo=image(374,448,(x,y)=>gray(201-31*Math.exp(-(((x-y*.37-110)/6)**2))));
    const lines=[{v:.2,rise:0,bow:0},{v:.8,rise:0,bow:0}];
    const draw=opts=>Buffer.from(render({image:photo,corners:fullPage(),mode:'document',auto:true,
        lines,sharpen:false,reduceFold:false,...opts}).data);
    assert.ok(!draw({}).equals(draw({surface:false})));
    for (const opts of [{mode:'color'},{mode:'mono'},{mode:'original'},{auto:false},{lines:null},
        {restorePaper:false,rules:[{v:.4,offsets:Array(31).fill(0)}]}]) {
        assert.ok(draw(opts).equals(draw({...opts,surface:false})));
    }
});

function notebook(ruled=true) {
    return image(450,780,(x,y) => {
        if (y<92) return gray(38);
        if (x<18-y*.038) return [15,64,43];
        if ((x>413 && x<445 && y>170 && y<192) || (x>15 && x<38 && y>731 && y<748)) {
            return [18,37,115];
        }
        const paper = 221-y*.074;
        const line = Math.round(y+.074*x)%8 === 0;
        return gray(ruled && line ? paper-66 : paper);
    });
}

test('repeated ruling straightens a partial close-up while retaining both marginal ink samples', () => {
    const photo = notebook();
    const { frame, partial } = analyse(photo,photo);
    assert.equal(partial,true);
    assert.ok(frame?.mesh);
    assert.ok(guidance(photo).partial, 'the camera should still request missing edges');
    const page = render({image:photo,...frame,auto:true,mode:'document'});
    const {data,width,height} = page;
    const marks = [0,0];
    for (let i=0;i<width*height;i++) {
        if (data[i*4+2]>data[i*4]+60) marks[Number(i>width*height/2)]++;
    }
    assert.ok(marks.every(n => n>200));
    // At least three quarters of each ruled line should be level.
    let rows = 0;
    for (let y=80;y<height-80;y++) {
        let n = 0;
        for (let x=0;x<width;x++) if (data[(y*width+x)*4]<215) n++;
        if (n>width*.75) rows++;
    }
    assert.ok(rows>30);
    let rotated = frame;
    for (let i=0;i<4;i++) rotated = rotateFrame(rotated);
    assert.equal(rotated.mesh.length,frame.mesh.length);
    const source = frame.mesh.flat(2);
    assert.ok(rotated.mesh.flat(2).every((v,i) => Math.abs(v-source[i])<1e-10));
});

test('a shadow and isolated marks cannot trigger notebook straightening', () => {
    const plain = notebook(false);
    assert.ok(!analyse(plain,plain).frame?.mesh);
});

// A poster resting on an open ruled notebook. The notebook runs out of
// the picture on two sides, but the four printed corners are visible.
function poster({caption=false, shift=0}={}) {
    return image(420,560,(x,y) => {
        const v = (y-104)/358;
        const left = Math.round(88-76*v)+shift, right = Math.round(318+72*v)+shift;
        if (x<left-7 || y<96) return gray(38);
        if (caption && y>=469 && y<=477 && x>91 && x<200 && x%8<5) return gray(29);
        if (x>right+6 || y>480) return gray(x%12===0 || y%12===0 ? 148 : 224);
        if (x>=left && x<=right && v>=0 && v<=1) {
            if (y<164 || y>=398) return gray(27);
            if (y>275 && y<300) return [158,28,16];
            if (y%18<4 && x%13<3) return gray(55);
        }
        return gray(226);
    });
}

test('dense print on a notebook is framed in perspective for both import and hands-free capture', () => {
    const photo = poster();
    const { frame, partial } = outline(photo);
    assert.equal(frame?.printed,true);
    assert.equal(partial,false);
    const expected = [[88,104],[318,104],[390,462],[12,462]];
    frame.corners.forEach(([x,y],i) => {
        assert.ok(Math.abs(x*419-expected[i][0])<6 && Math.abs(y*559-expected[i][1])<6);
    });
    const shot = guidance(photo);
    assert.equal(shot.tip,undefined);
    assert.deepEqual(shot.printed,frame);
    assert.deepEqual(outline(photo,shot.printed).frame,frame);
    const scan = render({ image:photo, auto:true, mode:'original', ...frame });
    assert.ok(scan.height>scan.width);
    for (const y of [.05,.95]) {
        for (const x of [.05,.95]) {
            assert.ok(scan.data[4*(Math.floor(scan.height*y)*scan.width+Math.floor(scan.width*x))]<60);
        }
    }
});

test('a complete backing is distinguished from a page with regular white margins', () => {
    const sheet = (x0,y0) => image(420,560,(x,y) => {
        if (x<37 || x>382 || y<40 || y>520) return gray(38);
        const banner = x>=x0 && x<=x0+273 && (y>=y0 && y<y0+61 || y>y0+322 && y<=y0+396);
        return gray(banner ? 28 : 230);
    });
    const centred = sheet(73,82);
    assert.ok(printFrame(centred));
    const paper = outline(centred).frame;
    assert.ok(!paper.printed && paper.corners[0][0]<.10 && paper.corners[2][1]>.90);
    const offset = outline(sheet(46,55)).frame;
    assert.ok(offset.printed && offset.corners[2][0]<.80 && offset.corners[2][1]<.84);
});

test('a caption outside the graphic prevents cropping and print at the edge blocks automatic capture', () => {
    assert.equal(printFrame(poster({caption:true})),null);
    assert.equal(guidance(poster({shift:-11})).partial,true);
    // Only the optional padding is cut, not the printed portion.
    assert.equal(guidance(poster({shift:-8})).tip,undefined);
    assert.equal(printFrame(image(320,400,(x,y) =>
        gray(x>40 && x<280 && y>45 && y<350 ? 36 : 215))),null);
});

test('sparse sharp print can trigger a shot while severely defocused text cannot', () => {
    const sparse = image(420,560,(x,y) => {
        if (x<48 || x>372 || y<56 || y>504) return gray(51);
        return gray(x>71 && x<333 && y>262 && y<354 ? 54 : 243);
    });
    assert.equal(guidance(sparse).tip,undefined);
    const blurred = image(360,500,(x,y) => {
        if (x<34 || x>326 || y<40 || y>460) return gray(55);
        // Apply a Gaussian blur to a row of alternating dark and light strokes.
        const dx = Math.min(1,Math.max(0,Math.min(x-64,296-x)/20));
        const dy = Math.min(1,Math.max(0,Math.min(y-90,410-y)/20));
        let ink = 0, sum = 0;
        for (let j=-12;j<=12;j++) {
            const weight = Math.exp(-j*j/32);
            sum += weight;
            if ((y+j)%19 < 7) ink += weight;
        }
        return gray(226 - dx*dy*188*ink/sum);
    });
    assert.match(guidance(blurred).tip,/floue/);
});

test('a shadow at the edge is lifted while the ink in it remains dark', () => {
    const photo = image(400,540,(x,y) => gray(
        y>=515 && y<=518 && x>80 && x<320 ? 26 : 223-Math.max(0,y-355)*.68
    ));
    const result = render({image:photo,corners:fullPage(),mode:'document'});
    const tone = (x,y) => result.data[4*(y*result.width+x)];
    assert.ok(tone(150,534)>226);
    assert.ok(tone(150,516)<90);
});

test('a steady frame tolerates hand tremor but a moving or missing page never triggers', () => {
    const tracker = trackPage();
    const update = (t,dx) => tracker.update({points:[[.1+dx,.1],[.9+dx,.1],[.9+dx,.9],[.1+dx,.9]]},t);
    for (let i=0;i<6;i++) assert.equal(update(i*150,i%2 ? .014 : -.014).capture,false);
    assert.equal(update(900,-.014).capture,true);
    assert.equal(tracker.update({tip:'blur'},1000).capture,false);
    assert.equal(update(1110,.085).capture,false);
    tracker.reset();
    for (let i=0;i<10;i++) assert.equal(update(i*150,.018*i-.09).capture,false);
    assert.equal(update(3500,0).ready,false);
});

test('same sheet detection uses the layout of the ink, not just the page corners', () => {
    const sheet = (shift,low) => image(260,340,(x,y) => {
        if (x<28+shift || x>232+shift || y<40 || y>300) return gray(38);
        return gray((low ? y>206 : y<140) && x>60+shift && x<185+shift && y%14<5 ? 41 : 238);
    });
    const first = guidance(sheet(0,false)), again = guidance(sheet(5,false)), other = guidance(sheet(1,true));
    assert.ok(first.print && again.print && other.print);
    assert.ok(samePage(first.print,again.print));
    assert.equal(samePage(first.print,other.print),false);
    assert.equal(samePage(first.print,null),false);
});

// Known corners, varying paper/background brightness, shadows, sensor noise
// and perspective. Keep real documents out of the repository and CI.
function syntheticSheet(i) {
    const width=320, height=420, type=i%10, trial=Math.floor(i/10);
    const [bg,fg] = [[55,225],[220,236],[242,200],[230,237],[142,210],
        [188,234],[115,190],[236,190],[120,170],[180,192]][type];
    const dx=(trial%5-2)*.018, dy=(Math.floor(trial/2)%3-1)*.025;
    const angle=(trial%3-1)*.064;
    const corners=[[.16+angle+dx,.1+dy],[.87+dx,.11+angle+dy],[.88+dx-angle,.90+dy],[.12+dx,.86-angle+dy]];
    const data=new Uint8ClampedArray(width*height*4);
    for (let y=0;y<height;y++) for (let x=0;x<width;x++) {
        const u=x/width, v=y/height;
        let inside=true;
        for (let k=0;k<4;k++) {
            const a=corners[k], b=corners[(k+1)%4];
            if ((b[0]-a[0])*(v-a[1])<(b[1]-a[1])*(u-a[0])) { inside=false; break; }
        }
        const shade=type>=4 ? .58+.42*(u*.65+v*.35) : 1;
        const noise=(((x*1289+y*432+i*213+x*y*613)%129)/129-.5)*(type>=5?12:3);
        const ink=inside && u>.245 && u<.72 && v>.25 && v<.78 && y%19<4 && x%9>1;
        const p=4*(y*width+x);
        data[p]=data[p+1]=data[p+2]=(ink?35:inside?fg:bg)*shade+noise;
        data[p+3]=255;
    }
    return {image:{data,width,height},corners};
}

test('the live and import detector follow the outer edge on 100 synthetic sheets', () => {
    for (let i=0;i<100;i++) {
        const {image,corners} = syntheticSheet(i);
        const {points,tip} = guidance(image);
        assert.equal(tip,undefined,'scene '+i+' '+tip);
        for (const [j,[x,y]] of points.entries()) {
            const delta = Math.hypot((corners[j][0]-x)*image.width,(corners[j][1]-y)*image.height);
            assert.ok(delta < image.height*.035,'scene '+i+', corner '+j);
        }
    }
});

test('a folded spread evens out in both directions while coloured ink remains distinct', () => {
    for (const vertical of [false,true]) {
        const page = image(400,400,(x,y) => {
            const d = (vertical ? x : y) - 200;
            if ((vertical ? y : x) === 90) return [20,45,138];
            return gray(206 - 64*Math.max(0,1-Math.abs(d)/25));
        });
        const draw = reduceFold => render({image:page,corners:fullPage(),mode:'document',reduceFold});
        const on = draw(true), off = draw(false);
        assert.ok(on.fold && off.fold);
        const center = 4*(200*400+200);
        assert.ok(on.data[center] > off.data[center]+24 && on.data[center]>235);
        assert.deepEqual(on.data.slice(0,100),off.data.slice(0,100));
        const ink = 4*(vertical ? 90*400+200 : 200*400+90);
        assert.ok(on.data[ink+2]-on.data[ink]>70);
        assert.deepEqual(render({image:page,corners:fullPage(),mode:'original'}).data,page.data);
    }
});

test('printed rules, flat banners and plain white pages do not trigger binding or glare correction', () => {
    for (const size of [0,2,14,30]) {
        const page = image(320,400,(x,y) => gray(Math.abs(y-200)<size ? 110 : 255));
        const result = render({image:page,corners:fullPage(),mode:'document'});
        assert.equal(result.fold,false);
        assert.equal(result.glare,false);
    }
});

test('keeps the top sheet on a ruled pad but retains the full border on a plain page', () => {
    for (const lines of [true,false]) {
        const page = image(380,490,(x,y) => {
            if (x<42 || x>338 || y<35 || y>455) return gray(33);
            if (y<55 || y>435) return gray(lines && x%13 === 4 ? 160 : 211);
            if (x>60 && x<320 && (y<74 || y>415)) return gray(209);
            if (x>68 && x<280 && y%20<2) return gray(43);
            return gray(210);
        });
        const {frame} = outline(page);
        assert.equal(!!frame?.stacked,lines);
        assert.equal(!!rotateFrame(frame).stacked,lines);
        assert.ok(Math.abs(frame.corners[0][1]*489-(lines ? 55 : 35))<6);
        assert.ok(Math.abs(frame.corners[2][1]*489-(lines ? 435 : 455))<6);
    }
});

test('live view warns on darkness, glare, distance and perspective before confirming the frame', () => {
    const sheet = (margin,glare=false,slope=0) => image(240,320,(x,y) => {
        if (x<margin+y*slope || x>240-margin || y<margin || y>320-margin) return gray(44);
        if (glare && Math.hypot(x-104,y-115)<28) return gray(255);
        return gray(184);
    });
    assert.match(guidance(image(100,140,()=>gray(52))).tip,/lumière/);
    assert.match(guidance(sheet(67)).tip,/Rapprochez/);
    assert.match(guidance(sheet(3)).tip,/Reculez/);
    assert.match(guidance(sheet(32,false,.2)).tip,/parallèle/);
    assert.match(guidance(sheet(24,true)).tip,/Reflet/);
    assert.equal(render({image:sheet(24,true),corners:fullPage(),mode:'document'}).glare,true);
    assert.equal(guidance(sheet(24)).tip,undefined);
    assert.equal(guidance(sheet(24)).points.length,4);
});

test('finds the outside of a trapezoid with text, a shadow and noisy surroundings', () => {
    const paper = image(400, 500, (x, y) => {
        const d = (y - 36) / 415;
        if (d < 0 || d > 1 || x < 82 - d * 49 || x > 301 + d * 55) return gray(50 + (x * y) % 70);
        if (x > 110 && x < 266 && y % 19 < 4) return gray(20);
        return gray(178 + y / 7);
    });
    const corners = detect(paper);
    assert.ok(corners && usable(corners));
    [[82,36],[301,36],[356,451],[33,451]].forEach(([x,y], i) => {
        assert.ok(Math.abs(corners[i][0] * 399 - x) <= 3);
        assert.ok(Math.abs(corners[i][1] * 499 - y) <= 3);
    });
    const corrected = render({ image:paper, corners, mode:'document' });
    assert.ok(Math.abs(corrected.width - 324) < 6);
    assert.ok(Math.abs(corrected.height - 420) < 6);
    for (let y = 0; y < corrected.height; y++) {
        const right = ((y + 1) * corrected.width - 1) * 4;
        assert.ok(corrected.data[right] > 170, 'The desk must remain outside the page');
    }
});

test('no automatic crop on a blank or low contrast image, or a full page of text', () => {
    assert.equal(detect(image(360, 250, x => gray(x % 9 + 216))), null);
    assert.equal(detect(image(270, 320, (x, y) => gray(y % 19 < 3 && x > 34 && x < 224 ? 25 : 250))), null);
    assert.equal(usable([[0,0],[1,1],[1,0],[0,1]]), false);
});

test('perspective maps each corner exactly, and four rotations preserve the selection', () => {
    const p = [[.2,.03],[.91,.12],[.99,.91],[.06,.99]];
    const [a,b,c,d,e,f,g,h] = projection(p);
    fullPage().forEach(([u,v], i) => {
        const scale = 1 + g * u + h * v;
        assert.ok(Math.abs((a*u + b*v + c) / scale - p[i][0]) < 1e-8);
        assert.ok(Math.abs((d*u + e*v + f) / scale - p[i][1]) < 1e-8);
    });
    const roundTrip = rotate(rotate(rotate(rotate(p))));
    roundTrip.flat().forEach((value,i) => assert.ok(Math.abs(value - p.flat()[i]) < 1e-8));
});

test('brightens uneven light, keeps blue ink, preserves original pixels on demand', () => {
    const source = image(320,400, (x, y) => y === 200 ? [30, 55, 168] : gray(140 + x / 3));
    const result = mode => render({image:source, mode, corners:fullPage()}).data;
    assert.deepEqual(result('original'), source.data);
    const doc = result('document'), blue = 320 * 200 * 4;
    assert.ok(doc[0] > 245 && doc[319 * 4] > 245);
    assert.ok(doc[blue] < 60 && doc[blue + 2] > 160);
    const mono = result('mono');
    assert.equal(mono[blue], mono[blue + 2]);
    assert.ok(mono[blue] < 15);
});

test('levels a page that runs off three sides without losing its upper margin', () => {
    const paper = image(300,460,(x,y) => y < 360 - .06*x ? [171,142,128] : gray(40));
    const { frame, partial } = outline(paper);
    assert.equal(partial,true);
    assert.ok(frame && frame.bounds);
    assert.equal(frame.corners[0][0],0);
    assert.equal(frame.corners[1][0],1);
    assert.ok(frame.corners[3][1] > .75 && frame.corners[3][1] < .8);
    assert.ok(frame.bounds[1][1] < 0);
    const out = render({image:paper,corners:frame.bounds,mode:'document',auto:true});
    assert.ok(out.height < 370);
    assert.ok(out.data.every((v,i) => i%4 !== 3 || v === 255));
    assert.ok(out.data[(25*out.width+270)*4+2] > 232, 'no shadow from white padding');
});

test('a banner across the paper is not a reason to discard a strip of text', () => {
    const page = image(320,400,(x,y) => gray((y>80 && y<103) || (y%21<3 && x>50 && x<240) ? 27 : 230));
    assert.equal(outline(page).frame,null);
    assert.equal(outline(image(340,310,()=>gray(211))).frame,null);
});

test('flattens the curved bottom edge of a cropped sheet and keeps full width', () => {
    const page = image(360,500,(x,y) => {
        const d = (x-180)/180;
        return gray(y < 55 || y > 445 + 31*d*d ? 33 : 214);
    });
    const {frame,partial} = outline(page);
    assert.equal(partial,true);
    assert.ok(frame?.curves?.[2]);
    assert.ok(Math.min(...frame.curves[2]) < -.032);
    const out = render({image:page, ...frame, mode:'original'});
    assert.equal(out.width,360);
    let dark = 0;
    for (let x=0; x<out.width; x++) {
        for (let y=out.height-28; y<out.height; y++) if (out.data[4*(y*out.width+x)] < 80) dark++;
    }
    assert.ok(dark < out.width*3);
});

test('turning a curved page four times retains the measurements', () => {
    const frame = {
        corners:fullPage(), bounds:[[0,-.05],[1,0],[1,1],[0,1]],
        curves:[[0,.01,0],[0,-.055,0],[0,.002,0],[0,.05,0]],
    };
    let copy = frame;
    for (let i=0;i<4;i++) copy = rotateFrame(copy);
    assert.deepEqual(copy.curves,frame.curves);
    assert.deepEqual(copy.corners,frame.corners);
    assert.ok(Math.abs(copy.bounds[0][1]+.05)<1e-8);
});

test('neutralises a blue or amber cast across a shadow and preserves coloured ink', () => {
    for (const paper of [[157,184,243],[210,164,136]]) {
        const page = image(360,450,(x,y) => {
            if (y === 190) return [20,36,110];
            if (y === 213) return [155,35,48];
            return paper.map(v=>v*(.65+.35*x/359));
        });
        const {data} = render({image:page, corners:fullPage(),mode:'document'});
        for (const x of [65,210,310]) {
            const p = (300*360+x)*4;
            assert.ok(Math.min(...data.slice(p,p+3)) > 240);
        }
        const blue = 190*360*4, red = 213*360*4;
        assert.ok(data[blue+2]-data[blue]>65 && data[red]-data[red+1]>85);
    }
});

test('orientation uses repeated aligned strokes and leaves sparse marks alone', () => {
    const w=280, h=220, upright = new Uint8Array(w*h).fill(230);
    for(let row=0;row<8;row++) {
        for(let col=0;col<24;col++) {
            const left = col*10+12, base = 25+row*24, tall = col%3 === 0;
            for(let y=0;y<(tall ? 12 : 8);y++) {
                for(let x=0;x<6;x++) {
                    if (x<2 || (x===5 && y<8) || y===0 || y===7) upright[(base-y)*w+left+x] = 15;
                }
            }
        }
    }
    const sideways = new Uint8Array(w*h);
    for (let i=0;i<w*h;i++) sideways[(i%w)*h+h-1-Math.floor(i/w)] = upright[i];
    assert.equal(orientation(upright,w,h),0);
    assert.equal(orientation(upright.reverse(),w,h),2);
    assert.equal(orientation(sideways,h,w),3);
    assert.equal(orientation(sideways.reverse(),h,w),1);
    assert.equal(orientation(upright.fill(219),w,h),0);
});
