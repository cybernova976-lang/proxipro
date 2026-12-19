import {test} from 'node:test';
import assert from 'node:assert/strict';
import {fitBox, cropBox, bucketRuns} from '../../resources/js/pdf-editor/photo-operations.js';

test('Ratio presets are centred inside the photo in either orientation', () => {
    assert.deepEqual(fitBox({width:1200,height:800},1),{x:200,y:0,w:800,h:800});
    assert.deepEqual(fitBox({width:900,height:1600},9/16),{x:0,y:0,w:900,h:1600});
    assert.deepEqual(fitBox({width:1000,height:600},0),{x:0,y:0,w:1000,h:600});
});

test('Dragging every corner holds the ratio, including at a picture edge', () => {
    const photo = {width:1200,height:800};
    for (const x of [0,650,1200]) for (const y of [0,300,800]) {
        const start = {x:480,y:420};
        const box = cropBox(photo,start,{x,y},4/3);
        assert.ok(box.x>=0 && box.y>=0 && box.x+box.w<=1200 && box.y+box.h<=800);
        assert.ok(Math.abs(box.w-box.h*4/3)<1);
        assert.equal(x<start.x ? box.x+box.w : box.x,start.x);
        assert.equal(y<start.y ? box.y+box.h : box.y,start.y);
    }
});

function colors(rows) {
    return {width:rows[0].length,height:rows.length,
        data:Uint8ClampedArray.from(rows.flat().flatMap(v => [v,0,0,255]))};
}
test('Bucket stays within connected runs, never wraps rows or crosses diagonals', () => {
    const image = colors([[5,5,0,5],[0,0,5,0],[5,5,0,0]]);
    assert.deepEqual([...bucketRuns(image,{x:0,y:0},0)],[0,1]);
    const edge = colors([[0,0,2],[2,0,0]]);
    assert.deepEqual([...bucketRuns(edge,{x:3,y:0},0)],[2,2]);
});
test('Bucket tolerance is measured from the seed, never from a previous neighbour', () => {
    const image = colors([[47,50,53,56],[47,0,0,47],[47,51,48,50]]);
    assert.deepEqual([...bucketRuns(image,{x:1,y:0},3)],[0,2,4,4,8,11,7,7]);
});
