import test from 'node:test';
import assert from 'node:assert/strict';
import { detect, fullPage, projection, rotate, usable } from '../../resources/js/scanner/geometry.js';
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
