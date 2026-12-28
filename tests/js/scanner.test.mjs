import test from 'node:test';
import assert from 'node:assert/strict';
import { detect, fullPage, projection, rotate, rotateFrame, usable } from '../../resources/js/scanner/geometry.js';
import { outline } from '../../resources/js/scanner/analyse.js';
import { orientation } from '../../resources/js/scanner/orientation.js';
import { render } from '../../resources/js/scanner/render.js';

function image(width, height, paint) {
    const data = new Uint8ClampedArray(width * height * 4);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) data.set([...paint(x, y), 255], (y * width + x) * 4);
    }
    return { data, width, height };
}
const gray = n => [n,n,n];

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
