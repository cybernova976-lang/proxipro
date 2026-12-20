import {framePhoto,removeBand} from './photo-canvas.js';
import {photoPixels} from './output.js';
import {applyEffect,paintStroke} from './photo-effects.js';
import {layerStack} from './photo-stack.js';

export const clamp = (n, low, high) => Math.max(low, Math.min(n, high));
export const closedShapes = ['rect','ellipse','triangle'];
export const freehand = ['pen','brush','marker','eraser'];

export function fitBox({width, height}, ratio) {
    const w = ratio ? Math.min(width, height * ratio) : width;
    const h = ratio ? w / ratio : height;
    return {x:Math.floor((width-w)/2), y:Math.floor((height-h)/2),
        w:Math.max(1,Math.round(w)), h:Math.max(1,Math.round(h))};
}

// Limit both axes together when the user draws back towards the top left
// or reaches a page edge with a locked aspect ratio.
export function cropBox({width, height}, start, end, ratio) {
    const dx = end.x < start.x ? -1 : 1, dy = end.y < start.y ? -1 : 1;
    const maxW = dx === 1 ? width-start.x : start.x, maxH = dy === 1 ? height-start.y : start.y;
    let w = Math.abs(end.x-start.x), h = Math.abs(end.y-start.y);
    if (ratio) {
        w = Math.min(maxW, maxH*ratio, Math.max(w, h*ratio));
        h = w/ratio;
    }
    w = Math.max(1,Math.round(w));
    h = Math.max(1,Math.round(h));
    return {x:clamp(Math.round(start.x) - (dx < 0 ? w : 0),0,width-w),
        y:clamp(Math.round(start.y) - (dy < 0 ? h : 0),0,height-h),w,h};
}

// Grow horizontal runs only through connected neighbours. Keep the visited
// flag separate so transparent pixels can also be selected.
// The mask is frozen at click time, including if underlying text changes later.
export function bucketRuns({data,width,height}, {x,y}, tolerance) {
    const seed = Math.min(height-1,Math.floor(y))*width + Math.min(width-1,Math.floor(x));
    const r = data[4*seed], g = data[4*seed+1], b = data[4*seed+2];
    const runs = [], seen = new Uint8Array(width*height);
    function matches(i) {
        const k = 4*i;
        return !seen[i] && Math.abs(data[k+3]-data[4*seed+3])<=tolerance && Math.abs(data[k]-r) <= tolerance &&
            Math.abs(data[k+1]-g) <= tolerance && Math.abs(data[k+2]-b) <= tolerance;
    }
    function expand(i) {
        const start = i-i%width;
        let left = i, right = i;
        while (left > start && matches(left-1)) left--;
        while (right+1 < start+width && matches(right+1)) right++;
        seen.fill(1,left,right+1);
        runs.push(left,right);
        return right;
    }
    expand(seed);
    for (let n=0;n<runs.length;n+=2) {
        // Bound memory and replay cost on very noisy photographs.
        if (runs.length > 300000) return null;
        for (const shift of [-width,width]) {
            const end = runs[n+1]+shift;
            if (end < 0 || end >= width*height) continue;
            for (let i=runs[n]+shift;i<=end;i++) if (matches(i)) i = expand(i);
        }
    }
    return Uint32Array.from(runs);
}

export function paintMark(ctx, {tool, points, size, color, opacity, fill, runs}) {
    if (tool === 'clear') {
        ctx.clearRect(0,0,ctx.canvas.width,ctx.canvas.height);
        return;
    }
    ctx.save();
    ctx.strokeStyle = ctx.fillStyle = color;
    ctx.lineWidth = size;
    ctx.lineJoin = ctx.lineCap = 'round';
    ctx.globalAlpha = opacity;
    if (tool === 'eraser') ctx.globalCompositeOperation = 'destination-out';
    if (tool === 'bucket') {
        const w = ctx.canvas.width;
        for (let i=0;i<runs.length;i+=2) {
            const start = runs[i];
            ctx.fillRect(start%w, Math.floor(start/w), runs[i+1]-start+1, 1);
        }
        ctx.restore();
        return;
    }
    if (freehand.includes(tool)) {
        paintStroke(ctx,points,size,tool==='brush');
        ctx.restore();
        return;
    }
    const {x,y} = points[0], end = points.at(-1);
    const dx = end.x-x, dy = end.y-y;
    ctx.beginPath();
    if (tool === 'line' || tool === 'arrow') {
        ctx.moveTo(x,y);
        ctx.lineTo(end.x,end.y);
        if (tool === 'arrow') {
            const angle = Math.atan2(dy,dx);
            const length = Math.min(Math.hypot(dx,dy)*.48, Math.max(12,size*4.5));
            for (const a of [angle-.55,angle+.55]) {
                ctx.moveTo(end.x,end.y);
                ctx.lineTo(end.x-length*Math.cos(a),end.y-length*Math.sin(a));
            }
        }
        ctx.stroke();
    } else {
        if (tool === 'rect') ctx.rect(x,y,dx,dy);
        if (tool === 'ellipse') ctx.ellipse(x+dx/2,y+dy/2,Math.abs(dx/2),Math.abs(dy/2),0,0,Math.PI*2);
        if (tool === 'triangle') {
            ctx.moveTo(x+dx/2,Math.min(y,end.y));
            ctx.lineTo(end.x,Math.max(y,end.y));
            ctx.lineTo(x,Math.max(y,end.y));
            ctx.closePath();
        }
        if (fill) ctx.fill();
        else ctx.stroke();
    }
    ctx.restore();
}

function transformCanvas(source, change, alpha) {
    const {type, box, width, height}=change;
    const target = document.createElement('canvas');
    const turn = type === 'left' || type === 'right';
    target.width = width ?? box?.w ?? (turn ? source.height : source.width);
    target.height = height ?? box?.h ?? (turn ? source.width : source.height);
    const ctx = target.getContext('2d',{alpha, willReadFrequently:!alpha});
    ctx.imageSmoothingQuality = 'high';
    if(type==='frame') framePhoto(ctx,source,change);
    else if(type==='band') removeBand(ctx,source,change);
    else if (box) ctx.drawImage(source,box.x,box.y,box.w,box.h,0,0,box.w,box.h);
    else {
        ctx.save();
        ctx.translate(target.width/2,target.height/2);
        if (turn) ctx.rotate((type === 'left' ? -1 : 1)*Math.PI/2);
        ctx.scale(type === 'flipX' ? -1 : 1,type === 'flipY' ? -1 : 1);
        const w = width ?? source.width, h = height ?? source.height;
        ctx.drawImage(source,-w/2,-h/2,w,h);
        ctx.restore();
    }
    return target;
}

// History stores immutable commands and points, never a bitmap per brush stroke.
// Text corrections remain editable until a coordinate change incorporates them
// into the next base image. Undoing that change reopens those corrections.
export function photoState(original, ink, proxy) {
    let page = original, steps = [], corrections = [];
    const stack = layerStack(ink,paintMark,()=>corrections.length ? photoPixels(page,corrections) : page.canvas,proxy);
    function reset() {
        if (page !== original) page.canvas.width = page.canvas.height = 0;
        page = original;
        stack.reset(page.canvas);
        steps = [];
        corrections = [];
    }
    function applyBaseEdit({formatChange,effect}) {
        let canvas;
        if (effect) {
            canvas = photoPixels(page,corrections);
            try { applyEffect(canvas,effect); }
            catch (e) {
                canvas.width=canvas.height=0;
                throw e;
            }
        } else {
            const source = corrections.length ? photoPixels(page,corrections) : page.canvas;
            stack.transform(formatChange,source);
            canvas = transformCanvas(source,formatChange,true);
            if (source !== page.canvas) source.width = source.height = 0;
        }
        if (page !== original) page.canvas.width = page.canvas.height = 0;
        const scale = Math.min(1,842/Math.max(canvas.width,canvas.height));
        page = {canvas, viewport:{width:canvas.width*scale,height:canvas.height*scale}};
        corrections = [];
    }
    function sync(log) {
        // Appending is the common path. Only replay on rollback or replacement.
        const append = steps.length <= log.length && steps.every((step,i) => step === log[i]);
        if (!append) reset();
        let draw = !append;
        for (let i=steps.length; i<log.length; i++) {
            const edit = log[i];
            if (edit.formatChange || edit.effect) applyBaseEdit(edit);
            else if (edit.layerChange) stack.change(edit.layerChange);
            else if (edit.mark) stack.applyMark(edit.mark,page.canvas);
            else {
                corrections.push(edit);
                draw ||= stack.items.some(layer=>layer.art?.tool==='lens');
                continue;
            }
            draw = true;
        }
        if (draw) stack.compose(page.canvas);
        steps = log;
        return {page,corrections};
    }
    return {
        sync, reset, stack,
        get page() { return page; },
        get ink() { return ink; },
        get corrections() { return corrections; },
        dispose() {
            reset();
            original.canvas.width = original.canvas.height = 0;
        },
    };
}
