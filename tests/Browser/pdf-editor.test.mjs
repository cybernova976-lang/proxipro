import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {PDFDocument, PDFName} from 'pdf-lib';
import {placement, editedPdf, initializeFonts, prepare} from '../../resources/js/pdf-editor/output.js';
import {between, bounded, lineAt} from '../../resources/js/pdf-editor/scan.js';
import {decodeLine} from '../../resources/js/pdf-editor/handwriting.js';
import {analyzePixels, regionAt, rulesIn} from '../../resources/js/pdf-editor/regions.js';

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
    for (let d = 0; d < 30; d++) ink(120 + d,500 + d,2,1);
    ink(10,530,375,35);
    const {regions, rules} = analyzePixels(data, width, height, 1, {width, height});
    const hit = (x,y) => regionAt(regions,{x,y});
    assert.equal(hit(30,40).kind, 'logo');
    assert.equal(hit(300,85).kind, 'image');
    assert.equal(hit(50,112).kind, 'print');
    assert.equal(hit(48,185).kind, 'print');
    assert.equal(hit(150,185).kind, 'handwriting');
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
for (const [rotation, transform, expected] of [
    [0, (x,y) => [7+x/2, 400-y/2], [27,367.5,50,7.5]],
    [90,(x,y) => [7+y/2, 9+x/2], [32,29,7.5,50]],
    [180,(x,y) => [307-x/2, 9+y/2], [237,34,50,7.5]],
    [270,(x,y) => [307-y/2, 400-x/2], [274.5,330,7.5,50]],
]) {
    test('Placement with offset crop, scaled units and rotation ' + rotation, () => {
        const {unit, bounds, options} = placement({rotation,convertToPdfPoint:transform}, box);
        assert.equal(unit, .5);
        assert.equal(options.rotate.angle, rotation);
        assert.deepEqual(bounds, expected);
        assert.deepEqual([options.x, options.y], transform(40,65));
    });
}

const measure = {measureText: text => ({width:text.length * 52, actualBoundingBoxAscent:73, actualBoundingBoxDescent:20})};
const patch = {...box, text:'Réunion à 16 h', size:12, family:'sans', bold:false, color:'#111111', paper:'#ffffff', cover:true, page:0};
test('Text scales within a selected frame and unsupported glyphs use a local fallback', async () => {
    await initializeFonts();
    assert.equal(prepare(patch, measure).vector, true);
    assert.equal(prepare({...patch, text:'東京'}, measure).vector, false);
    assert.ok(prepare({...patch, text:'a'.repeat(60)}, measure).size < 4);
    const two = prepare({...patch, text:'1\n2'}, measure);
    assert.ok(two.baseline + 1.18 * two.size <= patch.h);
    const dotted = prepare({...patch, rules:[{dotted:true, pos:box.y+11}]}, measure);
    assert.ok(dotted.baseline + .20 * dotted.size < 11);
});

test('Changing the demo keeps original scan streams byte-identical and does not rewrite other pages', async () => {
    await initializeFonts();
    const original = await PDFDocument.load(await readFile(new URL('../../public/exemples/exemple-scan.pdf', import.meta.url)));
    original.addPage([210, 302]);
    const images = page => {
        const resources = page.node.Resources().lookup(PDFName.of('XObject'));
        return resources.keys().map(k => Buffer.from(resources.lookup(k).getContents()));
    };
    const source = original.getPage(0);
    const before = images(source);
    assert.ok(before.length > 0);
    const viewport = {rotation:0, convertToPdfPoint:(x,y) => [x,source.getHeight() - y]};
    const updated = await editedPdf(await original.save(), [{...patch, layout:prepare(patch, measure)}], new Map([[0,viewport]]));
    const result = await PDFDocument.load(updated);
    assert.equal(result.getPageCount(), 2);
    assert.deepEqual(result.getPage(0).getSize(), source.getSize());
    assert.deepEqual(images(result.getPage(0)), before);
    assert.deepEqual(result.getPage(1).getSize(), {width:210,height:302});
    assert.equal(result.getPage(1).node.Contents(), undefined);
});
