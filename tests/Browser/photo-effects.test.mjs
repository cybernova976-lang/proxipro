import {test} from 'node:test';
import assert from 'node:assert/strict';
import {adjust,flatBackground,obscure,reconstruct} from '../../resources/js/pdf-editor/photo-effects.js';
import {grade,looks} from '../../resources/js/pdf-editor/photo-grading.js';
import {bucketRuns} from '../../resources/js/pdf-editor/photo-operations.js';
import {bounds,placedLayer} from '../../resources/js/pdf-editor/photo-stack.js';

function picture(width,height,rgba) {
    return {width,height,data:Uint8ClampedArray.from(Array.from({length:width*height},()=>rgba).flat())};
}

test('A uniform border alone is insufficient to identify a logo background',()=>{
    const image=picture(16,24,[254,230,190,255]);
    assert.equal(flatBackground(image),null);
    image.data.set([8,30,40,255],4*145);
    assert.deepEqual(flatBackground(image),[254,230,190]);
    image.data[3]=0;
    assert.equal(flatBackground(image),null);
    image.data.fill(0,0,96);
    assert.equal(flatBackground(image),null);
});

test('Repair excludes the original object, even on odd dimensions and along edges',()=>{
    const {data}=picture(13,9,[70,40,30,255]);
    const original=data.slice();
    const holes=new Uint8Array(13*9);
    for (let i=0;i<holes.length;i++) if (i%13<7 || i>=100) {
        holes[i]=1;
        data.set([252,88,0,255],i*4);
    }
    assert.equal(reconstruct(data,13,9,holes),true);
    assert.deepEqual(data,original);
    holes.fill(1);
    assert.equal(reconstruct(data,13,9,holes),false);
    assert.deepEqual(data,original);
});

test('Repair continues horizontal and vertical boundaries without colour bleeding',()=>{
    for (const vertical of [false,true]) {
        const {data}=picture(67,51,[0,0,0,255]);
        const holes=new Uint8Array(67*51);
        for (let y=0;y<51;y++) for (let x=0;x<67;x++) {
            const i=y*67+x;
            const t=vertical ? x : y;
            data.set(t<32 ? [243,220-t,183-t,255] : [8,126,146,255],i*4);
            holes[i]=Math.hypot(x-32,y-23)<19;
        }
        const original=data.slice();
        for (let i=0;i<holes.length;i++) if (holes[i]) data.set([255,162,20,255],4*i);
        assert.equal(reconstruct(data,67,51,holes),true);
        assert.deepEqual(data,original);
    }
});

test('Blurring a flat swatch with a radius larger than its bounds does not alter it',()=>{
    const image=picture(5,2,[42,135,194,81]);
    const original=image.data.slice();
    obscure(image,30,false);
    assert.deepEqual(image.data,original);
});

test('Repair continues slanted boundaries and repeating tiles without a soft spot',()=>{
    for (const texture of ['slant','tiles','stripe']) {
        const w=143,h=111;
        const holes=new Uint8Array(w*h), data=new Uint8ClampedArray(w*h*4);
        for(let y=0;y<h;y++) for(let x=0;x<w;x++) {
            const i=x+y*w;
            const dark=texture==='slant' ? 3*y<2*x+29 :
                texture==='tiles' ? (x%13<3 || y%11<2) : (x+y*2)%17<4;
            data.set(dark?[34,42,66,255]:[203,192,177,255],4*i);
            holes[i]=Math.hypot(x-70,y-55)<16;
        }
        const original=data.slice();
        for(let i=0;i<holes.length;i++) if(holes[i]) data.set([242,5,129,255],i*4);
        assert.ok(reconstruct(data,w,h,holes));
        let changed=0;
        for(let i=0;i<holes.length;i++) if(data[i*4]!==original[i*4]) {
            assert.ok(holes[i]);
            changed++;
        }
        assert.ok(changed<10,texture+' failed for '+changed+' pixels');
    }
});

function repairNoisySurface(tilt,offset,paint) {
    const w=148,h=136,holes=new Uint8Array(w*h),data=new Uint8ClampedArray(w*h*4);
    const centre=y=>74-offset+(y-68)*tilt;
    for(let i=0;i<holes.length;i++) {
        const x=i%w,y=Math.floor(i/w),noise=(x*y*11+x*29+y*17)%19-9;
        holes[i]=Math.hypot(x-74,y-68)<24;
        data.set(holes[i]?[255,30,205,255]:paint(x-centre(y),noise,x,y),i*4);
    }
    assert.ok(reconstruct(data,w,h,holes));
    const colour=(y,offset)=>4*(w*y+Math.round(centre(y))+offset);
    return (y,offset=0)=>{
        const i=colour(y,offset);
        return data[i]-data[i+1];
    };
}

test('A faint coloured rule continues through noisy paper without spreading onto either side',()=>{
    for(const tilt of [-.22,0,.2]) {
        const red=repairNoisySurface(tilt,0,(d,noise,x,y)=>{
            const line=Math.exp(-.6*d*d),value=198+noise*.32-(y%17===2?25:0);
            return [value-line*12,value-8-line*42,value-23-line*33,255];
        });
        let aligned=0;
        for(let y=53;y<=83;y++) if(red(y)>=21 && red(y,4)<17 && red(y,-4)<17) aligned++;
        assert.ok(aligned>=26,'line lost or too wide at slope '+tilt);
    }
});

test('A colour boundary stays aligned even when both textures vary in brightness',()=>{
    for(const tilt of [-.32,0,.21,.33,.79]) {
        const red=repairNoisySurface(tilt,11,(d,noise,x,y)=>{
            const c=noise*1.6+Math.sin(y*.19+x*.08)*14;
            return d<0?[70+c,142+c,78+c,255]:[74+c,58+c,70+c,255];
        });
        let aligned=0;
        for(let y=53;y<=83;y++) if(red(y,-2)<-48 && red(y,2)>-8) aligned++;
        assert.ok(aligned>=28,'colour bled across the boundary at slope '+tilt);
    }
});

test('Irregular masked detail is independent of the hidden object, even on an image edge',()=>{
    const w=123,h=101,holes=new Uint8Array(w*h);
    const a=picture(w,h,[0,0,0,255]).data;
    for (let i=0;i<holes.length;i++) {
        const x=i%w,y=Math.floor(i/w),v=(x*31+y*73+x*y*3)%79;
        holes[i]=Math.hypot(x-3,y-65)<22 || Math.hypot(x-85,y-37)<21;
        a.set([v+20,v+45,v+60,255],4*i);
    }
    const b=a.slice();
    for(let i=0;i<holes.length;i++) if(holes[i]) {
        a.set([255,0,255,255],i*4);
        b.fill(0,i*4,i*4+4);
    }
    const raw=b.slice();
    assert.ok(reconstruct(a,w,h,holes));
    assert.ok(reconstruct(b,w,h,holes));
    assert.deepEqual(a,b);
    let detail=0,count=0;
    for(let i=0;i<holes.length;i++) {
        if(!holes[i]) {
            for(let j=4*i;j<4*i+4;j++) assert.equal(b[j],raw[j]);
        } else if(holes[i+1]) {
            detail+=Math.abs(a[4*i]-a[4*i+4]);
            count++;
        }
    }
    assert.ok(detail/count>9,'texture lost');
});

test('Pixelation also averages partial blocks at the right and bottom edges',()=>{
    const image=picture(5,3,[80,80,40,255]);
    image.data.set([40,40,0,255],0);
    image.data.set([255,0,0,255],56);
    obscure(image,2,true);
    assert.deepEqual([...image.data.slice(0,4)],[70,70,30,255]);
    assert.deepEqual([...image.data.slice(56)],[255,0,0,255]);
});

test('Tonal controls preserve alpha and support independent grayscale, brightness and contrast',()=>{
    const data=Uint8ClampedArray.from([32,100,170,231,80,60,90,0]);
    const original=data.slice();
    adjust(data,{light:0,contrast:0,saturation:0});
    assert.deepEqual(data,original);
    adjust(data,{light:0,contrast:0,saturation:-100});
    assert.equal(data[0],data[1]);
    assert.equal(data[0],data[2]);
    assert.equal(data[3],231);
    adjust(data,{light:100,contrast:-100,saturation:100});
    assert.deepEqual([...data],[255,255,255,231,255,255,255,0]);
});

test('Transparent areas can be flood filled without crossing opaque black',()=>{
    const image=picture(4,1,[0,0,0,0]);
    image.data[11]=255;
    assert.deepEqual([...bucketRuns(image,{x:0,y:0},16)],[0,1]);
    assert.equal(image.data[3],0);
});

test('Layer bounds follow a quarter turn and a mirror',()=>{
    const layer=placedLayer('label',100,50,300,75);
    assert.deepEqual(bounds(layer),{x:100,y:50,w:300,h:75});
    layer.matrix=[0,1,-1,0,640,0];
    assert.deepEqual(bounds(layer),{x:565,y:0,w:75,h:300});
    layer.matrix=[-2,0,0,1,640,0];
    assert.deepEqual(bounds(layer),{x:40,y:0,w:600,h:75});
});

function gradeFixture(source,settings) {
    const {width,height}=source;
    const dest=source.data.slice(),stride=width*4;
    grade({
        canvas:{width,height},
        getImageData(x,y,w,h) {
            assert.ok(h<=129);
            return {data:dest.slice(y*stride,(y+h)*stride)};
        },
        putImageData(block,x,y,dx,dy,w,h) {
            dest.set(block.data.subarray(0,h*stride),y*stride);
        },
    },{light:0,contrast:0,saturation:0,...settings},adjust);
    return dest;
}

test('Sharpening has no seams across the 128-row tile boundaries and preserves alpha',()=>{
    const photo=picture(5,266,[110,90,120,255]);
    for(const y of [6,128,256]) {
        photo.data.set([165,123,98,127],(y*5+2)*4);
        photo.data.set([0,0,0,0],(y*5+3)*4);
    }
    const result=gradeFixture(photo,{sharp:80});
    const rows=y=>result.slice((y-1)*20,(y+2)*20);
    assert.deepEqual(rows(128),rows(6));
    assert.deepEqual(rows(256),rows(6));
    assert.equal(result[(128*5+2)*4+3],127);
    assert.equal(result[(128*5+3)*4+3],0);
    assert.equal(result[(128*5+4)*4],110);
    assert.ok(result[(128*5+2)*4]>165);
});

test('All photo presets have distinct output and keep transparency',()=>{
    const photo=picture(8,9,[123,89,61,195]);
    photo.data[3]=0;
    const results=Object.values(looks).map(style=>gradeFixture(photo,style));
    assert.equal(new Set(results.map(r=>r.join(','))).size,6);
    for(const result of results) {
        assert.equal(result[3],0);
        assert.equal(result[7],195);
    }
});
