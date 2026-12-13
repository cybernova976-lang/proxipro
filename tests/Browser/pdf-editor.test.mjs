import test from 'node:test';
import assert from 'node:assert/strict';
import {inflateSync} from 'node:zlib';
import {PDFDocument, PDFName} from 'pdf-lib';
import {editedPdf} from '../../resources/js/pdf-editor/output.js';
import {prepare, fits, fieldStyle, inkBounds} from '../../resources/js/pdf-editor/typography.js';
import {between, bounded, lineAt} from '../../resources/js/pdf-editor/scan.js';
import {decodeLine} from '../../resources/js/pdf-editor/handwriting.js';
import {analyzePixels, regionAt, rulesIn} from '../../resources/js/pdf-editor/regions.js';
import {scanProfile, textureMask} from '../../resources/js/pdf-editor/texture.js';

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

test('A 13 pt telephone number grows upwards from the dots instead of shrinking to 6.3 pt', () => {
    const edit = {...patch, size:13, h:8, text:'0123456789', rules:[{dotted:true, pos:box.y+6}]};
    const {size,baseline,frame} = prepare(edit, measure);
    assert.equal(size,13);
    assert.ok(frame.y < box.y);
    assert.ok(baseline + .20 * size < 56);
    assert.equal(frame.y+frame.h,box.y+8);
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
