import { outline } from './analyse.js';
import { reflection } from './lighting.js';
import { cardFrame } from './card.js';
import { cardRim } from './card-rim.js';
import { stillFrame } from './still-frame.js';
import { edgeIssue } from './framing.js';
import { edgeEvidence } from './edge-evidence.js';
import { gains } from './motion-model.js';

// Measure detail and the layout of the ink inside the sheet. Use an
// exposure-independent thumbnail to recognise the same page in a stack.
function pageQuality({data,width:w,height:h}, [a,b,c,d], compact=false) {
    const print = new Float32Array(12*16);
    let sharp = 0, edges = 0, ink = 0;
    for (let y=0;y<128;y++) {
        const v = .04+.92*y/127;
        for (let x=0;x<96;x++) {
            const u = .04+.92*x/95;
            const col = ((a[0]*(1-u)+b[0]*u)*(1-v)+(d[0]*(1-u)+c[0]*u)*v)*(w-1);
            const row = ((a[1]*(1-u)+b[1]*u)*(1-v)+(d[1]*(1-u)+c[1]*u)*v)*(h-1);
            if (col<4 || col>=w-4 || row<4 || row>=h-4) continue;
            const p = 4*(Math.round(row)*w+Math.round(col))+1;
            const near = Math.max(Math.abs(data[p-4]-data[p+4]),Math.abs(data[p-4*w]-data[p+4*w]));
            const across = Math.abs(data[p-12]-data[p+12]);
            const down = Math.abs(data[p-12*w]-data[p+12*w]);
            const far = Math.max(across,down);
            if (far>32) {
                edges++;
                // A sharp edge may fall between sampling positions. Look
                // along the dominant gradient, not just at the centre.
                const step = across>down ? 4 : 4*w;
                let peak = 0;
                for (let k=-3;k<=1;k++) {
                    peak = Math.max(peak,Math.abs(data[p+k*step]-data[p+(k+2)*step]));
                }
                if (peak>far*.6) sharp++;
            }
            const tone = Math.max(0,Math.max(near,far)-12);
            print[(y>>3)*12+(x>>3)] += tone;
            ink += tone;
        }
    }
    if (ink && compact) {
        // A small page can move a stroke into an adjacent cell between
        // exposures. Share a little of its weight with direct neighbours.
        // Only the tracking signature changes, never the saved photograph.
        const raw=print.slice();
        for (let i=0;i<raw.length;i++) {
            const left=i%12 ? i-1 : i,right=i%12===11 ? i : i+1;
            const above=i>=12 ? i-12 : i,below=i+12<raw.length ? i+12 : i;
            print[i]=(12*raw[i]+raw[left]+raw[right]+raw[above]+raw[below])/16;
        }
    }
    if (ink) for (let i=0;i<print.length;i++) print[i] /= ink;
    return { print, blurred:edges>60 && sharp<edges*.22 };
}

export function samePage(a,b) {
    if (!a || !b) return false;
    let delta = 0;
    for (let i=0;i<a.length;i++) delta += Math.abs(a[i]-b[i]);
    return delta < .46;
}

// In half a second a handheld preview can slip a few pixels. Estimate one
// small translation on the green plane, never rescale or warp the document.
// Use a sparse interior grid for alignment and independent samples for the
// final RGB, ink, focus and glare checks. The saved shot is never shifted.
function alignView({width:w,height:h,data},current,points) {
    const [a,b,c,d]=points, sample=[];
    const radius=Math.min(10,Math.floor(Math.min(w,h)*.034));
    for (let y=1;y<=10;y++) for (let x=1;x<=14;x++) {
        const u=x/15,v=y/11;
        const col=Math.round(((a[0]*(1-u)+b[0]*u)*(1-v)+(d[0]*(1-u)+c[0]*u)*v)*(w-1));
        const row=Math.round(((a[1]*(1-u)+b[1]*u)*(1-v)+(d[1]*(1-u)+c[1]*u)*v)*(h-1));
        if (col>=radius && col<w-radius && row>=radius && row<h-radius) sample.push(4*(row*w+col)+1);
    }
    let best=Infinity,dx=0,dy=0;
    for (let j=-radius;j<=radius;j++) for (let i=-radius;i<=radius;i++) {
        const offset=4*(i+j*w);
        let score=(i*i+j*j)*2;
        for (let k=0;k<sample.length && score<best;k++) {
            const p=sample[k];
            score+=Math.abs(data[p]-current.data[p+offset]);
        }
        if (score<best) { best=score; dx=i; dy=j; }
    }
    return [dx,dy];
}

export function stillPresent(original,current,{points,print,paper,glare,previewAspect}) {
    if (!points || !print || original.width!==current.width || original.height!==current.height) return false;
    const {width:w,height:h,data}=original;
    const [dx,dy]=alignView(original,current,points);
    const shifted=points.map(([x,y])=>[x+dx/(w-1),y+dy/(h-1)]);
    if (shifted.some(([x,y])=>x<=0 || x>=1 || y<=0 || y>=1)) return false;
    const now=pageQuality(current,shifted,!!previewAspect);
    if (now.blurred || !samePage(print,now.print)) return false;
    const [a,b,c,d]=points;
    const cols=32,rows=24;
    let changes=0, total=0;
    for (let y=0;y<rows;y++) {
        const v=y/(rows-1);
        for (let x=0;x<cols;x++) {
            const u=x/(cols-1);
            const col=((a[0]*(1-u)+b[0]*u)*(1-v)+(d[0]*(1-u)+c[0]*u)*v)*(w-1);
            const row=((a[1]*(1-u)+b[1]*u)*(1-v)+(d[1]*(1-u)+c[1]*u)*v)*(h-1);
            const p=4*(Math.round(row)*w+Math.round(col));
            const q=p+4*(dy*w+dx);
            const delta=Math.abs(data[p]-current.data[q])+Math.abs(data[p+1]-current.data[q+1])+
                Math.abs(data[p+2]-current.data[q+2]);
            total+=delta;
            if (delta>96) changes++;
        }
    }
    if (changes>=.12*cols*rows || total>=3*15*cols*rows) return false;
    const spot=reflection(current,shifted,!!paper?.card);
    return !spot || !!glare && spot.fraction<=.12;
}

// A portrait stripe can pull just one corner inward. Compare the opposite
// edge vectors in pixels. Perspective alone is not a reason to reject a
// card, but a large mismatch warrants an independent measurement.
function skewed({width:w,height:h},{corners:[a,b,c,d]}) {
    const gap=Math.hypot((a[0]+c[0]-b[0]-d[0])*w,(a[1]+c[1]-b[1]-d[1])*h);
    const side=p=>Math.hypot((a[0]-p[0])*w,(a[1]-p[1])*h);
    return gap>.24*Math.min(side(b),side(d));
}

function liveCard(image,seed,source) {
    // The last card is only a search origin. cardFrame re-fits all four
    // sides on this exposure. On a textured desk, a line search can still
    // find four supported edges when the colour masks merge with the desk.
    const frame=cardFrame(image,source?.hint,null,seed);
    if (!source?.recover || (frame && !skewed(image,frame))) return {frame};
    const alternative=stillFrame(image,true);
    const replace=alternative && (!frame || (!skewed(image,alternative) && distance(frame.corners,alternative.corners)<.13));
    return {frame:replace ? alternative : frame, searched:true};
}

export function guidance(image,seed,card = false,source=null) {
    const found = card ? liveCard(image,seed,source) : outline(image,null,seed);
    const result = assess(image,found,seed,card,source);
    if (result.points && (card || found.frame?.cardFormat)) {
        result.rimOffsets=found.frame.rimOffsets ?? cardRim(image,result.points,found.frame.sleeve);
    }
    if (found.searched) result.searched=true;
    return result;
}

function assess(image,{frame, partial, detected},seed,card,source) {
    const points = frame?.corners;
    let lit = 0;
    for (let i=1;i<image.data.length;i+=16) if (image.data[i]>108) lit++;
    if (lit<image.data.length/16*.08 && !(card && points)) return { points, tip:'Ajoutez de la lumière sans utiliser le flash.' };
    if (!points) {
        if (card) return { missingCard:true, tip:'Centrez la carte sur un fond uni et contrasté. Laissez les quatre coins visibles.' };
        const close = detected || lit>image.data.length/16*.9;
        return { tip:close ? 'Reculez pour voir les quatre bords de la feuille.' : 'Cadrez la feuille sur un fond contrasté.' };
    }
    const tooClose = frame.onColour ? frame.clearance<.012 : points.flat().some(p => p<.016 || p>.984);
    if (partial || (!frame.printed && tooClose)) {
        const {tip,corners} = edgeIssue(frame);
        return { points, partial:true, tip, warning:corners, assisted:!!frame.assisted };
    }
    const [a,b,c,d] = points;
    const length = (p,q) => Math.hypot((p[0]-q[0])*image.width,(p[1]-q[1])*image.height);
    const ratio = (x,y) => Math.max(x/y,y/x);
    // Four independently supported edges let us correct moderate tilt.
    const maxRatio = card ? 1.4 : (frame.printed || frame.onColour || frame.assisted ? 1.65 : 1.3);
    if (ratio(length(a,b),length(c,d))>maxRatio || ratio(length(a,d),length(b,c))>maxRatio) {
        return { points, tip:'Placez le téléphone à plat, parallèle au document.' };
    }
    const area = Math.abs((a[0]-c[0])*(b[1]-d[1])-(a[1]-c[1])*(b[0]-d[0]))/2;
    // A horizontal card fills less than 28% of a tall phone preview even
    // when it is nearly touching the edges. Judge its long side as well.
    const horizontal=length(a,b)+length(c,d), vertical=length(a,d)+length(b,c);
    const aspect=ratio(horizontal,vertical);
    const wideCard=frame.onColour && aspect>=1.42 && aspect<=1.8 && area>=.17 &&
        Math.max(horizontal,vertical)>=1.34*Math.min(image.width,image.height);
    // A portrait sheet on a widescreen preview can fill most of the
    // available height and still cover less than a fifth of the frame.
    const short=Math.min(image.width,image.height);
    const widePreview=Math.max(image.width,image.height)>=1.5*short;
    const wellFramed=widePreview && (frame.verified || frame.assisted) && area>=.13 &&
        Math.max(horizontal,vertical)>=1.2*short && Math.min(horizontal,vertical)>=.76*short;
    // Measure both projected edges at the resolution we will actually save.
    // A card at 55% of a 1080px preview has more detail than one at 80% of 480px.
    const span=Math.max(horizontal,vertical)/2;
    const nativeScale=source ? Math.min(source.width/image.width,source.height/image.height) : 0;
    const usableCard=card && span>=.50*short && area>=.085 && aspect>=1.30 && aspect<=1.94 &&
        Math.min(length(a,b),length(c,d))*nativeScale>=(horizontal>vertical ? 380 : 230) &&
        Math.min(length(a,d),length(b,c))*nativeScale>=(horizontal>vertical ? 230 : 380);
    // On a wide camera feed the page can supply enough real pixels despite
    // filling little of the preview. Require four strong borders first.
    const across=Math.min(length(a,b),length(c,d))*nativeScale;
    const down=Math.min(length(a,d),length(b,c))*nativeScale;
    const longSide=Math.max(across,down),shortSide=Math.min(across,down);
    const strong=frame.neural && frame.score>=.94 && frame.support>=.85;
    // On a tilted sheet the two shortest sides underestimate the usable
    // area. Count pixels inside the quadrilateral, not its bounding box.
    // A long edge cannot compensate for a badly foreshortened short edge.
    const pixels=area*image.width*image.height*nativeScale*nativeScale;
    const enough=pixels>=520*760 && shortSide>=.9*520 && longSide>=.9*760;
    let detailed=false;
    if (!card && widePreview && area>=.092 && area<.28 && aspect<=1.85) {
        detailed=strong && (enough || (longSide>=760 && shortSide>=520));
        if (!detailed && enough && (frame.verified || frame.assisted)) {
            const sides=edgeEvidence(image,points);
            detailed=!!sides && sides[0]>=.625 && sides[1]>=.8 && sides[7]>=.74;
        }
    }
    const tooSmall = card ? !usableCard && (area<.12 || Math.max(length(a,b),length(a,d))<.61*short)
        : area<.28 && !wideCard && !wellFramed && !detailed;
    if (tooSmall) return { points, distant:!!frame.neural, tip:'Rapprochez-vous en gardant les quatre coins visibles.' };
    if (frame.neural && (frame.score<.90 || frame.support<.75)) {
        return {points,tip:'Dégagez les bords de la feuille ou prenez la photo manuellement.'};
    }
    // A competing background or a printed panel can look like a page.
    // Require a persistent transition on every side of an unconfirmed
    // rectangle. Partial framing advice must never disable manual capture.
    if (!card && !frame.printed && !frame.onColour && !frame.assisted && !frame.verified) {
        const evidence=edgeEvidence(image,points);
        const minimum=seed && distance(points,seed)>.085 ? .5 : .25;
        if (evidence && evidence[0]<minimum && evidence[2]<minimum) {
            return { points, tip:'Plusieurs contours possibles. Isolez la feuille sur un fond uni.' };
        }
    }
    const glare = reflection(image,points,card);
    if (glare && (!card || glare.fraction>.12)) {
        return { points, tip:'Reflet '+glare.spot+'. '+(card ? 'Inclinez légèrement la carte.' : 'Décalez la lumière ou le document.') };
    }
    const { print, blurred } = pageQuality(image,points,detailed);
    if (blurred) return { points, tip:'Image floue. Attendez la mise au point.' };
    return { points, print, glare, previewAspect:detailed && print.some(n=>n>0) ? image.width/image.height : null,
        assisted:!!frame.assisted, printed:frame.printed ? frame : null,
        paper:(card || frame.onColour || frame.assisted || frame.verified) ? frame : null };
}

export const distance = (a,b) => Math.max(...a.map(([x,y],i) => Math.hypot(b[i][0]-x,b[i][1]-y)));

// Convert normalised deltas to fractions of the sensor diagonal. On a
// widescreen feed a vertical pixel must count as much as a horizontal pixel.
function drift(a,b,aspect) {
    const diagonal=Math.hypot(aspect,1);
    return Math.max(...a.map(([x,y],i)=>Math.hypot((b[i][0]-x)*aspect,b[i][1]-y)))/diagonal;
}

// Reduce corner jitter at rest and respond quickly during a pan. Use the
// measured frame for export. The overlay never authorises capture by itself.
function follow(points,previous) {
    return points.map((point,i)=>point.map((v,j)=>{
        const x=previous[i][j], delta=Math.abs(v-x);
        const gain=gains[delta<.006 ? 0 : delta<.018 ? 1 : 2];
        return x+(v-x)*gain;
    }));
}

export const cardMemoryMs = 600;

// Predict each corner at the next exposure using bounded velocity. Only
// measured coordinates count for stability and for the final perspective.
export function trackPage() {
    let origin, filtered, since, count, last, held, steadyPaper, velocity, layout, assisted, lastSeed,preview,seen;
    let card, cardSeen, lastSearch, resolved;
    function clear() { origin = filtered = velocity = layout = lastSeed = preview = card = null; count = 0; held = false; }
    function reset() {
        clear();
        lastSearch = -Infinity;
    }
    reset();
    function cardSource(width,height,now) {
        // Never refresh the timestamp on a miss. Bound the more expensive
        // search even when an empty scene repeatedly resets the countdown.
        return {width,height,hint:card && now-cardSeen<cardMemoryMs ? card : null,recover:now-lastSearch>=350};
    }
    function predict(now) {
        const dt = Math.min(220,Math.max(0,now-last));
        return filtered.map((p,i)=>p.map((x,j)=>Math.max(0,Math.min(1,x+dt*velocity[i][j]))));
    }
    function guide(seed,now) {
        // Always reacquire from the newest mask. Predict only between
        // model observations so small errors cannot accumulate forever.
        if (seed!==lastSeed) { lastSeed=seed; return seed; }
        if (!seed || !filtered || !assisted || held || now-last>350) return seed;
        const next = predict(now);
        return distance(next,seed)<.065 ? next : seed;
    }
    function update({points,tip,partial,paper,print,distant,glare,searched,previewAspect}, now, rechecked=false,checkedAt=now) {
        if (searched) lastSearch=now;
        if (distant && tip && points && !partial) {
            const previous=preview;
            clear();
            preview=previous && now-seen<350 && distance(points,previous)<.08 ? follow(points,previous) : points;
            seen=now;
            return {points:preview,ready:false,capture:false};
        }
        preview=null;
        // A single bad outline must neither flash a frame around the desk
        // nor release the shutter. Require confirmation on recovery.
        if (filtered && !held && now-last<(card ? cardMemoryMs : 350) && (partial || !points || distance(points,filtered)>.08)) {
            held = true;
            steadyPaper = false;
            return { points:filtered, holding:true, ready:false, capture:false };
        }
        if (tip || partial || !points) {
            clear();
            return { points, ready:false, capture:false };
        }
        if (!origin || now-last>(rechecked ? 1050 : 650) || distance(points,filtered)>.047 || distance(points,origin)>.065 ||
            (layout && print && !samePage(layout,print))) {
            origin = filtered = points;
            layout = print;
            velocity = points.map(()=>[0,0]);
            since = now;
            last = now;
            count = 0;
            steadyPaper = !!paper;
            resolved = previewAspect;
        }
        // A short countdown is reserved for consecutive measurements of
        // the sheet itself. Keep the longer delay when the framing drifts.
        if (held || resolved!==previewAspect) resolved=null;
        steadyPaper = steadyPaper && !!paper && (resolved ? drift(points,origin,resolved) : distance(points,origin))<.035;
        const predicted = predict(now), dt = Math.max(50,now-last);
        filtered = paper?.neural ? follow(points,filtered) : points.map((point,i) => point.map((n,j) => {
            const error = n-predicted[i][j];
            const speed = .6*velocity[i][j]+.2*error/dt;
            velocity[i][j] = Math.min(.00009,Math.max(-.00009,speed));
            const gain = Math.abs(error)>.018 ? .75 : .46;
            return predicted[i][j]+gain*error;
        }));
        assisted = !!paper?.assisted;
        card = paper?.card ? paper : null;
        // A successful live recheck refreshes only the search hint. Frame
        // spacing and shutter stability still use the original exposure.
        if (card) cardSeen=rechecked ? checkedAt : now;
        count++;
        last = now;
        const confirmed = !held;
        held = false;
        // Give the user a moment to move the highlight off the card.
        // Only a series of sharp, fully measured sheets can finish sooner.
        // Four exposures and two full-resolution stills remain mandatory.
        const delay = paper?.card && glare ? 1000 : steadyPaper ? (resolved ? 420 : 600) : 820;
        const progress = Math.min(1,(now-since)/delay,(count-1)/3);
        return { points:filtered, ready:confirmed && count>=3 && now-since>=320,
            progress:confirmed || card ? progress : 0, capture:confirmed && progress===1 };
    }
    return { update, reset, guide, cardSource };
}
