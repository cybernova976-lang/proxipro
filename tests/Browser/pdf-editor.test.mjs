import test from 'node:test';
import assert from 'node:assert/strict';
import {inflateSync} from 'node:zlib';
import {PDFDocument, PDFName} from 'pdf-lib';
import {editedPdf} from '../../resources/js/pdf-editor/output.js';
import {prepare, fits, fieldStyle, inkBounds, detectItalic, alignedError, readingText} from '../../resources/js/pdf-editor/typography.js';
import {between, bounded, lineAt, printedReadings} from '../../resources/js/pdf-editor/scan.js';
import {decodeLine} from '../../resources/js/pdf-editor/handwriting.js';
import {analyzePixels, regionAt, rulesIn, embeddedLines} from '../../resources/js/pdf-editor/regions.js';
import {scanProfile, textureMask, paperGradient} from '../../resources/js/pdf-editor/texture.js';
import {printMetrics, tunePrint} from '../../resources/js/pdf-editor/calibration.js';
import {localTilt} from '../../resources/js/pdf-editor/photo.js';
import {scanSlope, straighten, separateLines, penKind, overlaps, reviewArea, topAt} from '../../resources/js/pdf-editor/lines.js';
import {fieldAt, guidedLayout, separateFields, touchesCheckbox} from '../../resources/js/pdf-editor/form-fields.js';

test('Printed boxes stay outside the caption, including on sloping lines and after a move', () => {
    const box={type:'tick',x:92,y:390,w:8,h:8};
    const line={kind:'print',x:91,y:389,w:210,h:12,slope:.01};
    const [caption]=separateFields(line,[box]);
    assert.ok(caption.x>100);
    assert.equal(caption.y,topAt(line,caption.x));
    assert.equal(caption.x+caption.w,line.x+line.w);
    assert.equal(touchesCheckbox([box],caption),false);
    assert.equal(touchesCheckbox([box],{...caption,x:96}),true);
    assert.equal(touchesCheckbox([box],caption,line),true);
    assert.equal(fieldAt([box],{x:96,y:394}),box);
    assert.deepEqual(separateFields({...line,y:405},[box]),[{...line,y:405}]);
    assert.deepEqual(separateFields({...line,w:10},[box]),[]);
});

test('Printed dates and times use only the digits and keep their original bounds', () => {
    const date={type:'text',x:113,y:498,w:68,h:11,pattern:'date',cells:8,pitch:.1};
    const time={...date,x:198,w:40,pattern:'time',cells:4,pitch:.18};
    const layout=(guide,text,size=10)=>guidedLayout({...guide,guide,text,size});
    assert.equal(fieldAt([date,time],{x:142,y:506}),date);
    assert.equal(fieldAt([date,time],{x:215,y:506}),time);
    assert.equal(layout(date,'02/04/2027').digits,'02042027');
    assert.equal(layout(date,'31/02/2027').complete,false);
    assert.equal(layout(time,'14h15').digits,'1415');
    assert.equal(layout(time,'14h15').frame.w,40);
    assert.equal(layout(time,'24:10').complete,false);
    assert.equal(layout(time,'14:15',29).tooLarge,true);
});

test('Skew measurement follows the words across the page, in either direction', () => {
    const width = 660, height = 480;
    for (const slope of [-.045,-.012,0,.011,.036]) {
        const mask = new Uint8Array(width*height);
        for (let x=40; x<600; x+=9) for (let y=56; y<430; y+=20) {
            const last = y+Math.round(slope*(x-width/2));
            for(let k=last-11; k<=last; k++) mask.fill(1,k*width+x,k*width+x+5);
        }
        const measured = scanSlope(mask,width,height);
        assert.ok(Math.abs(measured-slope)<.0015, measured+' vs '+slope);
        const aligned = straighten(mask,width,height,measured);
        assert.ok(aligned[51*width+40] && aligned[51*width+580]);
    }
    assert.equal(scanSlope(new Uint8Array(width*height),width,height),0);
});

test('A photographed sheet has different slopes at the top and bottom, without rotating the original', () => {
    const width=520, height=680;
    const data=new Uint8ClampedArray(width*height*4).fill(85);
    const slope=y=>.127-y*.00024;
    const project=(x,y)=>Math.round(y+slope(y)*(x-width/2));
    for (let x=35;x<480;x++) {
        for (let y=project(x,44); y<project(x,624); y++) data.fill(222,4*(width*y+x),4*(width*y+x+1));
        if (x<85 || x>=400 || x%10>5) continue;
        for (const baseline of [150,520]) {
            for (let y=project(x,baseline)-12;y<project(x,baseline);y++) data.fill(20,4*(width*y+x),4*(width*y+x+1));
        }
    }
    const source=data.slice();
    const page=analyzePixels(data,width,height,2,{width:width/2,height:height/2});
    assert.ok(page.perspective);
    for (const baseline of [150,520]) {
        const hit=x=>regionAt(page.regions,{x:x/2,y:(project(x,baseline)-6)/2});
        assert.equal(hit(93)?.kind,'print');
        assert.equal(hit(93),hit(393));
        assert.ok(Math.abs(hit(93).slope-slope(baseline))<.004);
    }
    assert.deepEqual(data,source);
    data.fill(240);
    assert.equal(analyzePixels(data,width,height,2,{width:width/2,height:height/2}).perspective,false);
});

test('Local angles follow opposite columns and leave weak or flat evidence alone', () => {
    const w=260,h=44;
    for (const slope of [-.04,0,.033]) {
        const light=i=>{
            const x=i%w,y=Math.floor(i/w),end=31+Math.round((x-w/2)*slope);
            return x%13<7 && y<=end && y>end-17 ? 38 : 200;
        };
        assert.ok(Math.abs(localTilt({w,h,light},false)-slope)<.004);
        assert.ok(Math.abs(localTilt({w,h,light:i=>255-light(i)},true)-slope)<.004);
    }
    assert.equal(localTilt({w,h,light:()=>205},false),0);
});

test('A paper gradient follows the light and ignores letter shapes and abrupt changes of background', () => {
    const w=256,h=32,data=new Uint8ClampedArray(w*h*4);
    const measure=()=>paperGradient({data,w,h,light:i=>data[i*4+1]},false);
    for (let i=0;i<w*h;i++) {
        const x=i%w, tone=x%16<5 ? 7 : 224+Math.floor(x/8);
        data.set([tone,tone,tone-4,255],4*i);
    }
    const {start,delta}=measure();
    assert.ok(Math.abs(start[1]-224)<2 && Math.abs(delta[1]-32)<2);
    assert.ok(Math.abs(start[1]-start[2]-4)<.001);
    for (let i=0;i<w*h;i++) {
        const x=(i%w)/w;
        data.fill(Math.round(247+28*x*(1-x)),4*i,4*i+3);
    }
    const fit=measure();
    assert.ok(Math.abs(fit.start[1]-247)<1);
    assert.ok(Math.abs(fit.start[1]+fit.delta[1]/2-fit.curve[1]/4-254)<1);
    for (let i=0;i<w*h;i++) if (i%w>165) data.fill(118,i*4,i*4+3);
    assert.equal(measure(),null);
});

test('A faint two-pixel stop joins its word, while dust above and a distant mark stay outside', () => {
    const width=400,height=180,scale=2.4;
    const data=new Uint8ClampedArray(width*height*4).fill(255);
    for (let x=40;x<139;x+=10) for (let y=61;y<78;y++) {
        data.fill(18,(y*width+x)*4,(y*width+x+6)*4);
    }
    for (const [x,y] of [[140,76],[141,58],[154,76]]) data.fill(65,(y*width+x)*4,(y*width+x+2)*4);
    const page=analyzePixels(data,width,height,scale,{width:width/scale,height:height/scale});
    const row=regionAt(page.regions,{x:52/scale,y:70/scale});
    assert.ok((row.x+row.w)*scale>=142);
    assert.ok((row.x+row.w)*scale<154);
    assert.equal(page.regions.length,1);
});

test('Even word spacing reconnects a monospaced line but respects table rules', () => {
    const width=420,height=240;
    const data=new Uint8ClampedArray(width*height*4).fill(255);
    function block(x,y,w,h) {
        for (let j=y;j<y+h;j++) data.fill(0,(j*width+x)*4,(j*width+x+w)*4);
    }
    for (const y of [45,150]) for (const start of [50,110,170]) {
        for (let x=start;x<start+48;x+=12) block(x,y,9,12);
    }
    block(102,110,1,100);
    block(162,110,1,100);
    const {regions}=analyzePixels(data,width,height,2,{width:width/2,height:height/2});
    const hit=(x,y)=>regionAt(regions,{x:x/2,y:y/2});
    assert.equal(hit(55,51).kind,'print');
    assert.equal(hit(55,51),hit(210,51));
    assert.notEqual(hit(55,156),hit(115,156));
    assert.notEqual(hit(115,156),hit(210,156));
});

test('A low confidence retry keeps the original proposal and never guesses missing punctuation', async t => {
    const prior=globalThis.document;
    t.after(()=>{if(prior) globalThis.document=prior; else delete globalThis.document;});
    globalThis.document={createElement:()=>({getContext:()=>({drawImage(){}})})};
    const first={text:'Dossier 67',confidence:64};
    const next={text:'Dossier 87',confidence:86};
    const input={width:400,height:70}, box={w:72,h:12};
    const run=(second,active=true)=>printedReadings({suggest:async c=>c===input?first:second()},input,box,()=>active);
    assert.deepEqual(await run(()=>next),{readings:[next.text,first.text],uncertain:true});
    assert.deepEqual((await run(()=>({...next,text:'87'}))).readings,[first.text,'87']);
    assert.deepEqual((await run(()=>{throw Error('offline');})).readings,[first.text]);
    let retried=false;
    await run(()=>{retried=true;return next;},false);
    assert.equal(retried,false);
});

test('Tilted hit targets, frame expansion and protection use the same local coordinates', () => {
    const line = {x:10,y:15,w:170,h:8,slope:.07,kind:'print'};
    const next = {...line,y:24};
    assert.equal(regionAt([line,next],{x:170,y:32}),line);
    assert.equal(topAt(line,110),22);
    assert.equal(overlaps(line,next),false);
    assert.equal(overlaps(line,{...next,slope:-.02}),true);
    const page = {viewport:{width:200,height:30}};
    assert.equal(fits(page,line,line,[]),false);
    const beside = {...next,y:22};
    separateLines([line,beside]);
    assert.ok(!overlaps(line,beside));
    assert.ok(topAt(line,142)+line.h < topAt(beside,142));
    assert.equal(reviewArea([line,beside],line,null,'print'),'');
    assert.equal(reviewArea([line,beside],{...line,h:23},null,'print'),'multiple');
    assert.equal(reviewArea([{...beside,kind:'signature'}],line,beside,'image'),'pen');
});

test('Several columns below a heading cannot consume its padding more than once', () => {
    const heading = {x:8,y:20,w:250,h:14,kind:'print'};
    const cells = [10,70,130,190].map(x => ({x,y:31.6,w:50,h:12,kind:'print'}));
    separateLines([heading,...cells]);
    assert.ok(heading.h >= 12.95);
    assert.equal(new Set(cells.map(c=>c.y)).size,1);
    assert.equal(reviewArea([],heading,null,'signature'),'pen');
});

test('Printed blue letters keep their category while irregular pen marks are flagged', () => {
    const w=120,h=32;
    const classify=(wavy,wide=false) => {
        const data = new Uint8ClampedArray(w*h*4).fill(255);
        for (let x=2;x<w-2;x++) {
            if (x%5===0) continue;
            const bottom = wavy ? 17+Math.round(11*Math.sin(x/6)) : 18;
            for(let y=bottom-4;y<=bottom;y++) data.set([30,70,168,255],4*(y*w+x));
        }
        return penKind({data,w,h},{y:70,w:wide ? 220 : 40,h:15},{height:100});
    };
    assert.equal(classify(false),'print');
    assert.equal(classify(true),'signature');
    assert.equal(classify(true,true),'handwriting');
});

test('Only distinct inter-word gaps and duplicated mixed apostrophes change the OCR proposal', () => {
    const ink = {gaps:[9,17,10,4].map((width,pos)=>({width,pos}))};
    assert.equal(readingText('UN TITRE EN MAJUSCULES',ink),'UN TITRE  EN MAJUSCULES');
    assert.equal(readingText('UN TITRE EN MAJUSCULES',{gaps:ink.gaps.slice(1)}),'UN TITRE EN MAJUSCULES');
    assert.equal(readingText("l’'exemple",ink),'l’exemple');
    assert.equal(readingText("5'' ou 6''",ink),"5'' ou 6''");
});

test('Unconfirmed edits cannot be exported even without a draft flag', async () => {
    await assert.rejects(editedPdf({},1,[{unconfirmed:true}],()=>{}),/Brouillon/);
});

test('Edge statistics distinguish a clean line from a scan and scale in page units', () => {
    function edges(soft,scale) {
        return scanProfile({w:180,h:80,sx:scale,sy:scale,light:i=>{
            const x = i%20, y = Math.floor(i/180)%20;
            if (y < 3 || y > 16) return 250;
            if (!soft) return x>=6 && x<=13 ? 40 : 250;
            return Math.max(40,Math.min(250,40+(Math.abs(x-9.5)-2.5)*55));
        }});
    }
    const sharp = edges(false,4), soft = edges(true,4);
    assert.equal(sharp.x,0);
    assert.ok(soft.x > .2 && soft.x > soft.y);
    assert.equal(edges(true,8).x,soft.x/2);
    assert.equal(edges(true,1).x,.44);
    assert.equal(scanProfile({w:125,h:36,sx:3,sy:3,light:()=>240}),null);
});

test('Thick printed strokes use their typical ink rather than the darkest scan specks', () => {
    const scan = density => scanProfile({w:200,h:100,sx:4,sy:4,light:i=>{
        const x=i%20, y=Math.floor(i/200)%20;
        if (x >= density || y>15) return 250;
        return y===5 ? 46 : 67;
    }});
    assert.ok(scan(9).inkShift > 0);
    assert.equal(scan(3).inkShift,0);
});

test('Scan softening acts locally and repeats exactly at the same coordinates', () => {
    const profile = {x:.26,y:.17,inkNoise:5,paperNoise:2,sampledColor:'#333333'};
    const edit = {profile,texture:100,color:'#333333',paper:'#ffffff'};
    const render = () => {
        const image = {width:50,height:40,data:new Uint8ClampedArray(50*40*4)};
        for (let y=8; y<32; y++) for (let x=22; x<28; x++) image.data[4*(y*50+x)+3] = 255;
        textureMask(image,edit,4,4,174,90);
        return image.data;
    };
    const result = render();
    assert.deepEqual(result,render());
    const alpha = x => result[4*(20*50+x)+3];
    assert.equal(alpha(2),0);
    assert.ok(alpha(21)>0 && alpha(21)<alpha(22) && alpha(22)<255);
    assert.ok(alpha(25)>240);
    edit.texture = 175;
    assert.notDeepEqual(render(),result);
});

test('Trial print measures stroke weight, ink and edge contrast independently', () => {
    const strokes = (width,color) => printMetrics({w:180,h:48,light:i =>
        i%15 < width && Math.floor(i/180)%24 > 5 ? color : 250},150);
    const original = strokes(5,58);
    assert.equal(original.tone,58);
    assert.equal(original.contrast,192);
    assert.equal(strokes(0,58),null);
    assert.equal(tunePrint(original,strokes(1,60),42,0),null);
    assert.equal(tunePrint(original,original,10,0),null);
    assert.deepEqual(tunePrint(original,original,42,.35),{tone:0,weight:.35,softness:1});
    const correction = tunePrint(original,strokes(4,74),42,.3);
    assert.equal(correction.tone,-16);
    assert.ok(correction.weight>.3 && correction.weight<=1.3);
    assert.ok(correction.softness>=.88 && correction.softness<=1.15);
});

test('Manual ink is not recoloured by the automatic optical correction', () => {
    const image={width:3,height:3,data:new Uint8ClampedArray(36).fill(255)};
    const patch={profile:{sampledColor:'#222222',x:0,y:0,inkNoise:0,inkShift:5},
        anchor:{calibration:{tone:-12,softness:1}},texture:100,color:'#222222',paper:'#ffffff'};
    textureMask(image,patch,4,4,0,0);
    assert.equal(image.data[0],27);
    textureMask(image,{...patch,color:'#ac192a'},4,4,0,0);
    assert.deepEqual([...image.data.slice(0,3)],[172,25,42]);
});

test('Unfinished text is never included in an exported document', async () => {
    await assert.rejects(editedPdf(null,1,[{unfinished:true}]),/Brouillon/);
});

test('Manuscript decoding preserves accents and repeated letters separated by CTC blanks', () => {
    const sequence = [0,1,1,2,2,0,2,3,3,4,0];
    const data = new Float32Array(sequence.length * 5);
    sequence.forEach((value,i) => data[value * sequence.length + i] = 1);
    assert.equal(decodeLine({data,dims:[1,5,sequence.length]}, ['', 'É', 'l', 'è', '7']), 'Éllè7');
});

test('Dotted fields, a logo, a photo and a signature touching a banner remain individually selectable', () => {
    const width = 400, height = 600;
    const data = new Uint8ClampedArray(width * height * 4).fill(255);
    function ink(x, y, w, h) {
        for (let row = y; row < y + h; row++) data.fill(0, (row * width + x) * 4, (row * width + x + w) * 4);
    }
    ink(20,25,40,41);
    ink(265,45,65,87);
    // Regularly spaced feet on printed characters are not a dotted form field.
    for (let x = 25; x < 76; x += 3) {
        ink(x,115,2,1);
        if (x % 6 === 1) ink(x,108,1,7);
    }
    for (let x = 26; x < 90; x += 6) ink(x,180,4,10);
    for (let x = 100; x < 350; x += 3) ink(x,191,1,1);
    for (let x = 130; x < 175; x += 6) ink(x,177,3,12);
    // A filled field almost touching the label must not swallow the label.
    for (let x = 24; x < 94; x += 6) ink(x,235,5,9);
    for (let x = 96; x < 330; x += 3) ink(x,246,1,1);
    for (let x = 96; x < 244; x += 6) ink(x,231,3,13);
    for (let d = 0; d < 30; d++) ink(120 + d,500 + d,2,1);
    ink(10,530,375,35);
    const {regions, rules} = analyzePixels(data, width, height, 1, {width, height});
    const hit = (x,y) => regionAt(regions,{x,y});
    assert.equal(hit(30,40).kind, 'logo');
    assert.equal(hit(300,85).kind, 'image');
    assert.equal(hit(50,112).kind, 'print');
    assert.equal(hit(48,185).kind, 'print');
    assert.equal(hit(150,185).kind, 'handwriting');
    assert.equal(hit(64,239).kind, 'print');
    assert.equal(hit(116,239).kind, 'handwriting');
    assert.equal(hit(137,516).kind, 'signature');
    assert.ok(hit(137,516).h < 35);
    assert.equal(hit(180,405), undefined);
    assert.ok(rulesIn({x:110,y:173,w:65,h:22},rules).some(rule => rule.dotted));
});

test('Spacing drift is cheaper than substituting a face with different stroke endings', () => {
    const w=168, h=24;
    const target=new Float32Array(w*h);
    const candidate=(offset,serifs)=>{
        const rgba=new Uint8ClampedArray(w*h*4);
        for(let i=0;i<8;i++){
            const shift=i>=2 && i<=5 ? offset : 0;
            for(let y=2;y<h-2;y++){
                const foot=serifs && (y<5 || y>=h-5) ? 5 : 0;
                for(let x=8-foot;x<=11+foot;x++) rgba[(y*w+i*21+x+shift)*4+3]=255;
            }
        }
        return rgba;
    };
    const exact=candidate(0,false);
    for(let i=0;i<w*h;i++)target[i]=exact[i*4+3]/255;
    assert.equal(alignedError(target,exact,w,h),0);
    const shifted=alignedError(target,candidate(4,false),w,h);
    assert.ok(shifted > 0 && shifted < alignedError(target,candidate(0,true),w,h));
    assert.ok(alignedError(target,new Uint8ClampedArray(w*h*4),w,h) > .1);
});

test('Slant is independent of OCR spelling, ink intensity and stem spacing', () => {
    function stems(slope, contrast) {
        return detectItalic(245,42,(x,y) => {
            const d = (x+y*slope)%21;
            return Math.max(0, Math.min(1,4-Math.abs(10-d))) * contrast;
        });
    }
    assert.equal(stems(0,180),false);
    assert.equal(stems(.02,126),false);
    assert.equal(stems(.21,112),true);
    assert.equal(stems(.28,197),true);
    assert.equal(stems(.2,0),null);
});

test('A wider white caption ignores light spots but still flags a second line or a signature', () => {
    const width=540, height=245, scale=2.4;
    const data=new Uint8ClampedArray(width*height*4).fill(210);
    const fill=(x,y,w,h,tone=245)=>{
        for(let i=y; i<y+h; i++) data.fill(tone,4*(i*width+x),4*(i*width+x+w));
    };
    fill(55,40,420,150,30);
    for(let i=0;i<10;i++) fill(90+12*i,74,5,21);
    // Two small out-of-focus reflections, then a short line of light type.
    fill(238,73,23,8);
    fill(266,75,5,4);
    for(let i=0;i<6;i++) fill(236+i*6,117,3,9);
    const {regions}=analyzePixels(data,width,height,scale,{width:width/scale,height:height/scale});
    const hit=(x,y)=>regionAt(regions,{x:x/scale,y:y/scale});
    const caption=hit(112,85);
    assert.ok(caption.embedded);
    assert.ok(!hit(248,76)?.embedded);
    assert.ok(hit(245,122)?.embedded);
    const wide={...caption,w:87};
    assert.equal(reviewArea(regions,wide,caption,'print'),'');
    assert.equal(reviewArea(regions,{...wide,h:28},caption,'print'),'multiple');
    assert.equal(reviewArea([...regions,{...wide,kind:'signature'}],wide,caption,'print'),'pen');
});

test('Light print, separate columns, bullets and the underlying image can be selected independently', () => {
    const w=380, h=90;
    const bitmap = new Uint8Array(w*h).fill(125);
    const region = {kind:'image',x:0,y:0,w,h};
    function rect(x,y,width,height) {
        for (let k=y; k<y+height; k++) bitmap.fill(249,k*w+x,k*w+x+width);
    }
    for (const y of [15,53]) {
        for (let i=0; i<10; i++) rect(24+10*i,y,4,17);
    }
    rect(130,22,3,3);
    for (let i=0; i<9; i++) rect(146+10*i,15,4,17);
    for (let i=0; i<3; i++) rect(320+10*i,15,4,17);
    const source = {w,h,sx:1,sy:1,top:0,left:0,light:i=>bitmap[i]};
    const lines = embeddedLines(source,{width:w,height:h});
    const regions = [region,...lines];
    assert.equal(lines.length,4);
    assert.ok(lines.every(r => r.embedded && r.kind === 'print'));
    assert.ok(regionAt(regions,{x:46,y:26}).w < 110);
    assert.equal(regionAt(regions,{x:46,y:26},true),region);
    assert.equal(regionAt(regions,{x:131,y:23}),region);
    assert.ok(regionAt(regions,{x:330,y:21}).w < 40);
    assert.ok(regionAt(regions,{x:76,y:56}).y > 40);
    bitmap.fill(108);
    assert.deepEqual(embeddedLines(source,{width:w,height:h}),[]);
});

test('Reverse dragging and resizing keep the correction inside the page', () => {
    const rect = between({x:100, y:90}, {x:20, y:30});
    assert.deepEqual(rect, {x:20,y:30,w:80,h:60});
    assert.deepEqual(bounded(rect, {width:86,height:50}), {x:6,y:0,w:80,h:50});
});

test('Ink detection includes tall letters, ignores the next line and stops at column gaps', () => {
    const width = 300, height = 96;
    const data = new Uint8ClampedArray(width * height * 4).fill(255);
    const page = {viewport:{width,height}, canvas:{width,height,getContext:() => ({getImageData:() => ({data})})}};
    assert.equal(lineAt(page, {x:48,y:22}), null);
    function ink(x, y, w, h) {
        for (let row = y; row < y + h; row++) data.fill(0, (row * width + x) * 4, (row * width + x + w) * 4);
    }
    ink(10, 10, 15, 20);
    ink(30, 15, 45, 12);
    ink(10, 36, 90, 12);
    ink(115, 13, 30, 12);
    const box = lineAt(page, {x:50,y:22});
    assert.ok(box.x < 10 && box.x + box.w >= 75 && box.x + box.w < 115);
    assert.ok(box.y < 10 && box.y + box.h >= 30 && box.y + box.h < 36);
});

const box = {x:40, y:50, w:100, h:15};
const measure = {measureText:text => ({
    width:text.length * 52, actualBoundingBoxLeft:0, actualBoundingBoxRight:text.length * 52,
    actualBoundingBoxAscent:73, actualBoundingBoxDescent:20,
})};
const patch = {...box, text:'Réunion à 16 h', size:12, family:'sans', bold:false, color:'#111111', paper:'#ffffff', cover:true, page:0};

test('Printed strokes anchor the baseline independently of descenders and ruling dots', () => {
    const data = new Uint8ClampedArray(100*15*4).fill(255);
    for (let x=2; x<95; x+=5) {
        for (let y=2; y<=9; y++) data.fill(0,4*(100*y+x),4*(100*y+x+2));
    }
    for (let y=10; y<=11; y++) data.fill(0,4*(100*y+2),4*(100*y+4));
    data.fill(0,4*1300,4*1400);
    const page = {viewport:{width:160,height:90},
        canvas:{width:160,height:90,getContext:()=>({getImageData:()=>({data})})},
        regions:[{kind:'print',x:7,y:51,w:29,h:12.6}]};
    const rules = [{dotted:true, pos:63}];
    const ink = inkBounds(page,box,rules,'#ffffff');
    assert.equal(ink.baseline,60);
    assert.equal(ink.y + ink.h,62);
    assert.equal(fieldStyle(page,box,rules).size,10.5);
});

test('The original size and baseline survive length changes, accents and descenders', () => {
    const anchor = {left:1.75, baseline:10};
    const layout = prepare({...patch, anchor, text:'G'.repeat(30)},measure);
    assert.equal(layout.size,12);
    assert.equal(layout.start,41.75);
    assert.equal(layout.baseline,60);
    assert.ok(layout.frame.w > box.w * 1.8);
    const two = prepare({...patch, text:'1\n2'}, measure);
    assert.equal(two.size,12);
    assert.ok(two.frame.h > box.h);
    assert.equal(prepare({...patch, text:'東京'}, measure).size,12);
});

test('Only an exact extension with a clear gap can retain the original printed line', () => {
    const ctx = {measureText:text=>({...measure.measureText(text), actualBoundingBoxLeft:text.startsWith(' ') ? -42 : 0})};
    const title = {...patch,prefix:'Titre',text:'Titre et suite',w:33};
    assert.deepEqual(prepare(title,ctx).continuation,{offset:260,tail:' et suite'});
    for (const change of [{text:'Titres'}, {text:'Autre titre'}, {text:'Titre et\nsuite'},
        {source:box}, {w:90}, {prefix:null}]) {
        assert.equal(prepare({...title,...change},ctx).continuation,undefined);
    }
});

test('A 13 pt telephone number grows upwards from the dots instead of shrinking to 6.3 pt', () => {
    const edit = {...patch, size:13, h:8, text:'0123456789', rules:[{dotted:true, pos:box.y+6}]};
    const {size,baseline,frame} = prepare(edit, measure);
    assert.equal(size,13);
    assert.ok(frame.y < box.y);
    assert.ok(baseline + .20 * size < 56);
    assert.equal(frame.y+frame.h,box.y+8);
});

test('Light lettering can extend into a grey strip but cannot cover adjacent white text', () => {
    const data = new Uint8ClampedArray(200 * 4).fill(128);
    const page = {viewport:{width:230,height:90},
        canvas:{width:230,height:90,getContext:() => ({getImageData:() => ({data})})}};
    const line = {...box,reversed:true,paper:'#808080'};
    const frame = {...box,w:110};
    assert.ok(fits(page,line,frame,[]));
    data.fill(239,20,60);
    assert.ok(!fits(page,line,frame,[]));
});

test('Only transparent margins of white text can extend over detail in a photograph', () => {
    const data = new Uint8ClampedArray(200 * 4).fill(35);
    const page = {photo:true,viewport:{width:230,height:90},
        canvas:{width:230,height:90,getContext:() => ({getImageData:() => ({data})})}};
    const line = {...box,reversed:true,paper:'#232323',profile:{}};
    const frame = {...box,w:110};
    data.fill(200,20,60);
    const mask = new Uint8ClampedArray(data.length);
    assert.equal(fits(page,line,frame,[],()=>mask),true);
    assert.equal(fits(page,line,frame,[],()=>null),false);
    assert.equal(fits(page,line,frame,[{...box,x:143}],()=>mask),false);
    assert.equal(fits({...page,photo:false},line,frame,[],()=>mask),false);
    mask.fill(255,20,60);
    assert.equal(fits(page,line,frame,[],()=>mask),false);
});

test('A longer line uses blank space but stops at a neighbour, another correction or a page edge', () => {
    const data = new Uint8ClampedArray(200 * 4).fill(255);
    const page = {viewport:{width:230,height:90},
        canvas:{width:230,height:90,getContext:() => ({getImageData:() => ({data})})}};
    const frame = {...box,w:110};
    assert.ok(fits(page,box,frame,[]));
    assert.ok(!fits(page,box,frame,[{...box,x:143}]));
    assert.ok(!fits(page,box,{...frame,w:210},[]));
    data.fill(0,20,60);
    assert.ok(!fits(page,box,frame,[]));
});

function testReader() {
    return {async editPage(index, exporting) {
        assert.equal(exporting,true);
        const width = index ? 260 : 200, height = 128;
        const data = new Uint8ClampedArray(width * height * 4).fill(255);
        const rect = (x,y,w,h,shade) => {
            for(let i=y; i<y+h; i++) data.fill(shade, (i*width+x)*4,(i*width+x+w)*4);
        };
        rect(40,50,100,15,37);
        const ctx = {
            getImageData:(x,y,w,h) => ({data:data.subarray(y*width*4,(y+h)*width*4)}),
            fillRect:(x,y,w,h) => rect(x,y,w,h,255),
            fillText:() => rect(68,55,3,7,12),
            save(){},restore(){},translate(){},scale(){},beginPath(){},rect(){},clip(){},
        };
        return {viewport:{width,height},canvas:{width,height,getContext:()=>ctx}};
    }};
}

async function exportedImage(edit) {
    const updated = await editedPdf(testReader(),2,[edit]);
    const result = await PDFDocument.load(updated);
    assert.equal(result.getPageCount(),2);
    assert.deepEqual(result.getPage(1).getSize(),{width:260,height:128});
    const images = result.context.enumerateIndirectObjects()
        .filter(([,obj]) => obj.dict?.get(PDFName.of('Subtype')) === PDFName.of('Image'));
    assert.equal(images.length,2);
    return result.getPages().map(page => {
        const resources = page.node.Resources().lookup(PDFName.of('XObject'));
        assert.equal(resources.keys().length,1);
        assert.equal(page.node.Annots()?.size() ?? 0,0);
        const bytes = inflateSync(resources.lookup(resources.keys()[0]).getContents());
        return (x,y) => bytes[3*(x+y*page.getWidth())];
    });
}

test('Replacement is baked into the only image on the page, with no underlying old pixels', async () => {
    const [image,other] = await exportedImage({...patch,layout:prepare(patch,measure)});
    assert.equal(image(69,56),12);
    assert.equal(image(45,52),255);
    assert.equal(image(139,64),255);
    assert.equal(other(45,52),37);
});

test('Erase clears fractional edges and moved elements leave a blank source area', async () => {
    for (const edit of [{...patch,x:40.1,w:99.1,text:''},
        {...patch,source:{...box,paper:'#ffffff'},x:150,text:''}]) {
        const [image] = await exportedImage(edit);
        assert.equal(image(40,50),255);
        assert.equal(image(139,64),255);
    }
});

test('Add keeps the background intact', async () => {
    const [image] = await exportedImage({...patch,cover:false,layout:prepare(patch,measure)});
    assert.equal(image(45,52),37);
    assert.equal(image(69,56),12);
});
