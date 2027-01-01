// Compare the same labelled cases. A gain in one scene cannot mask a
// newly truncated page or a lost capture elsewhere.
import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const paths=process.argv.slice(2);
assert.equal(paths.length,2,'Provide baseline and candidate JSON files');
const [before,after]=paths.map(path=>JSON.parse(readFileSync(path,'utf8')));
const good=row=>Number.isFinite(row.error) && row.error<=.03 && !row.partial;
const wrong=row=>!row.partial && row.error!==null && !good(row);
const failures=[];
function pairs(a,b,key) {
    const index=rows=>new Map(rows.map(row=>[key(row),row]));
    const left=index(a),right=index(b);
    assert.ok(left.size>0 && left.size===a.length && right.size===b.length,'Missing or duplicate cases');
    assert.deepEqual(new Set(left.keys()),new Set(right.keys()),'Different input cases');
    return Array.from(left,([k,v])=>[v,right.get(k)]);
}

if (Array.isArray(before)) {
    let gained=0;
    for (const [a,b] of pairs(before,after,r=>r.source || r.file)) {
        assert.ok(Object.hasOwn(a,'partial') && Object.hasOwn(b,'partial'),'Use --still for both runs');
        if (good(a) && !good(b)) failures.push('Lost crop '+b.file);
        if (!wrong(a) && wrong(b)) failures.push('New wrong crop '+b.file);
        if (!good(a) && good(b)) gained++;
    }
    console.log({images:after.length,gained,correct:after.filter(good).length,
        incorrect:after.filter(wrong).length,flagged:after.filter(r=>r.checkEdges).length});
} else {
    for (const [a,b] of pairs(before.results,after.results,r=>r.clip+'@'+r.time)) {
        if (b.eligible && !good(b) && (!a.eligible || good(a))) failures.push('New unsafe frame '+b.clip+'@'+b.time);
    }
    const shots=new Map(after.shots.map(r=>[r.clip,r]));
    for (const a of before.shots) {
        if (good(a) && !shots.has(a.clip)) failures.push('Lost capture '+a.clip);
    }
    for (const shot of after.shots) if (!good(shot)) failures.push('Unsafe capture '+shot.clip);
    console.log({frames:after.results.length,previous:before.shots.length,captures:after.shots.length});
}
assert.deepEqual(failures,[]);
