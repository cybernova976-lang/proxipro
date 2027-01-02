import { projection, usable } from './geometry.js';

// The printed face can be surrounded by a narrow transparent rim. Sample
// parallel to that face in its own plane, excluding rounded corners. Keep
// the four offsets separate, in left, top, right, bottom order.
export function cardRim({width,height,data},corners,sleeve=false) {
    if (!usable(corners)) return null;
    const points=corners.map(([x,y])=>[x*(width-1),y*(height-1)]);
    const side=i=>Math.hypot(points[i][0]-points.at(i-1)[0],points[i][1]-points.at(i-1)[1]);
    const axes=[(side(1)+side(3))/2,(side(0)+side(2))/2];
    const length=Math.max(...axes);
    const scale=Math.min(1,600/length);
    const start=Math.max(4,Math.round(length*scale*.011)),end=Math.round(length*scale*.048);
    if (end<=start) return null;
    const [a,b,c,d,e,f,g,h]=projection(points);
    const samples=48, line=new Float32Array(end+3);
    // Only accept very faint transitions when the face detector already
    // found a sleeve. Three sides must still have strong, distributed votes.
    const minContrast=sleeve ? 2 : 8, minVotes=sleeve ? 18 : 22;
    const peaks=[];
    for (let edge=0;edge<4;edge++) {
        const axis=axes[edge%2]*scale;
        const scores=new Float32Array(2*(end+1)),counts=new Uint8Array(scores.length),parts=new Uint8Array(scores.length);
        for (let i=0;i<samples;i++) {
            const t=.1+.8*(i+.5)/samples;
            for (let j=start-2;j<line.length;j++) {
                const k=j/axis;
                const u=edge===0 ? -k : edge===2 ? 1+k : t;
                const v=edge===1 ? -k : edge===3 ? 1+k : t;
                const z=1+g*u+h*v;
                const x=Math.round((a*u+b*v+c)/z),y=Math.round((d*u+e*v+f)/z);
                const p=4*(y*width+x);
                line[j]=x>=0 && y>=0 && x<width && y<height ?
                    (data[p]+2*data[p+1]+data[p+2])/4 : NaN;
            }
            // A colour change must persist at two scales. Limit each vote
            // so that a few high-contrast lines cannot outweigh a faint rim.
            for (let j=start;j<=end;j++) {
                const near=line[j+1]-line[j-1];
                const contrast=Math.min(Math.abs(near),Math.sign(near)*(line[j+2]-line[j-2]));
                if (!(contrast>=minContrast)) continue;
                const pos=2*j+(near<0 ? 1 : 0);
                scores[pos]+=Math.min(contrast,36);
                counts[pos]++;
                parts[pos]|=1<<Math.floor(4*i/samples);
            }
        }
        const candidates=[];
        for (let sign=0;sign<2;sign++) {
            for (let j=start;j<=end;j++) {
                const pos=2*j+sign;
                // Require votes from at least three quarters of this side.
                if (counts[pos]<minVotes || ![7,11,13,14,15].includes(parts[pos])) continue;
                const solid=counts[pos]>=samples/2 && scores[pos]>=samples*5 && (sleeve || parts[pos]===15);
                // Favour the nearer peak when the rim and a line on the
                // support have similar contrast after rotation.
                const score=scores[pos]/(.8+j/end);
                candidates.push({sign,solid,distance:j,score,offset:j/axis});
            }
        }
        if (!candidates.length) return null;
        peaks.push(candidates);
    }

    // All four sides need a coherent second contour. Allow one of them
    // to cross a different background (for example a dark tile joint).
    let best=null, bestScore=4*samples*(sleeve ? 6 : 7.5);
    for (let sign=0;sign<2;sign++) {
        for (let ref=start;ref<=end;ref++) {
            const selected=[];
            let total=0,strong=0;
            for (const candidates of peaks) {
                let score=0,choice;
                for (const candidate of candidates) {
                    const deviation=Math.abs(candidate.distance/ref-1);
                    const value=candidate.score*(1-.55*deviation)*(candidate.sign===sign ? 1 : .4);
                    if (deviation<=.36 && value>score) {
                        score=value;
                        choice=candidate;
                    }
                }
                if (!choice) break;
                if (choice.sign===sign && choice.solid) strong++;
                selected.push(choice);
                total+=score;
            }
            if (selected.length===4 && strong>=3 && total>bestScore) {
                best=selected;
                bestScore=total;
            }
        }
    }
    if (!best) return null;
    // A notebook rule parallel to a sleeve may have a stronger peak.
    // Prefer the nearer measured transition when the opposite rim backs
    // it up. Never manufacture a margin by copying a distance across.
    return best.map((peak,i)=>{
        const opposite=best[(i+2)%4].distance;
        if (!sleeve || peak.distance<1.6*opposite) return peak.offset;
        let nearer;
        for (const p of peaks[i]) {
            if (!p.solid || p.sign!==peak.sign || p.score<peak.score*.35 ||
                p.distance<opposite*.86 || p.distance>opposite*1.35) continue;
            if (!nearer || p.score>nearer.score) nearer=p;
        }
        return (nearer || peak).offset;
    });
}
