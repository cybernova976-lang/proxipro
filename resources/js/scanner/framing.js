import { projection, usable } from './geometry.js';

// Keep measurements and tracking on the true edges. Expand in the plane
// of the document so the far edge of a tilted page gets fewer pixels.
const clamp = x => Math.max(0,Math.min(1,x));

// Optional extra room when the user explicitly widens a single contour.
function extraRoom(points,aspect,card) {
    const side = i => Math.hypot((points[i][0]-points.at(i-1)[0])*aspect, points[i][1]-points.at(i-1)[1]);
    const landscape = side(1)*side(3) > side(0)*side(2);
    const [long,short] = card ? [.025,.04] : [.01,.014];
    return landscape ? [long,short,long,short] : [short,long,short,long];
}

export function outerFrame(points,offsets) {
    if (!usable(points)) return null;
    const [a,b,c,d,e,f,g,h] = projection(points);
    const margin = offsets.slice();
    // Each photo boundary is a half-plane in document space. Reduce
    // only the extensions that hit it, keeping the original perspective.
    function limit(x,y,z) {
        const i=x<0 ? 2 : 0, j=y<0 ? 3 : 1;
        const room=Math.max(0,z+Math.min(0,x)+Math.min(0,y));
        const need=Math.abs(x)*margin[i]+Math.abs(y)*margin[j];
        if (need<=room) return;
        if (Math.abs(x)>1e-10) margin[i]*=room/need;
        if (Math.abs(y)>1e-10) margin[j]*=room/need;
    }
    limit(a,b,c);
    limit(d,e,f);
    limit(g-a,h-b,1-c);
    limit(g-d,h-e,1-f);
    const [left,top,right,bottom]=margin;
    if (!margin.some(n=>n>1e-8)) return null;
    const corners=points.map((_,i)=>{
        const u=i===0 || i===3 ? -left : 1+right, v=i<2 ? -top : 1+bottom;
        const z=1+g*u+h*v;
        return [(a*u+b*v+c)/z,(d*u+e*v+f)/z];
    });
    if (!usable(corners) || !corners.flat().every(Number.isFinite)) return null;
    return { corners:corners.map(p=>p.map(clamp)), margin };
}

// The ruled notebook mesh replaces the perspective transform. Continue
// its edge cells by the same amount, retaining existing off-photo padding.
function outerMesh(mesh,[left,top,right,bottom]) {
    function stretch(row,before,after) {
        const n=row.length-1;
        return row.map((point,i)=>{
            const pos=i*(1+before+after)-n*before;
            const j=Math.max(0,Math.min(n-1,Math.floor(pos)));
            return point.map((value,k)=>{
                const next=row[j][k]+(pos-j)*(row[j+1][k]-row[j][k]);
                return Math.max(Math.min(0,value),Math.min(Math.max(1,value),next));
            });
        });
    }
    const rows=mesh.map(row=>stretch(row,left,right));
    const columns=rows[0].map((_,i)=>stretch(rows.map(row=>row[i]),top,bottom));
    return rows.map((_,i)=>columns.map(col=>col[i]));
}

export const includesBorder = page => page.includeBorder ?? !!page.found?.rimOffsets;

export function cropFrame(page) {
    if (page.framing!=='auto') return {corners:page.corners};
    const {found,turns,aspect}=page;
    if (!includesBorder(page)) return found;
    const points=found.bounds || found.corners;
    const offsets=found.rimOffsets || extraRoom(points,turns%2 ? 1/aspect : aspect,found.card || found.cardFormat);
    const outer=outerFrame(points,offsets);
    if (!outer) return found;
    const mesh=page.flatten && found.mesh ? outerMesh(found.mesh,outer.margin) : null;
    return {...outer,mesh};
}

// Coordinates refer to the displayed page. When a spread has turned we
// must point to the corner in the preview, not the original camera sensor.
const cornerNames = ['en haut à gauche','en haut à droite','en bas à droite','en bas à gauche'];
const sides = ['supérieur','droit','inférieur','gauche'];
const ends = [[0,1],[1,2],[2,3],[3,0]];

export function edgeIssue(frame) {
    const points = frame.corners;
    const gaps = points.map(([x,y])=>Math.min(x,1-x,y,1-y));
    const minimum = Math.min(...gaps);
    // Ignore a neighbouring, merely close corner when another touches the edge.
    const corners = gaps.flatMap((gap,i)=>gap<Math.min(.025,minimum+.006) ? [i] : []);
    if (corners.length===1) {
        const name = 'le coin '+cornerNames[corners[0]];
        return { corners, tip:'Reculez un peu pour dégager '+name+'.', detail:'Vérifiez '+name+'.' };
    }
    const touched = ends.flatMap(([a,b],i)=>{
        const gap = ([x,y])=>[y,1-x,1-y,x][i];
        return Math.max(gap(points[a]),gap(points[b]))<.017 ? [i] : [];
    });
    if (touched.length===1) {
        const name = 'le bord '+sides[touched[0]];
        return { corners:ends[touched[0]], tip:'Reculez un peu pour dégager '+name+'.', detail:'Vérifiez '+name+'.' };
    }
    if (touched.length===3) {
        const side = sides.findIndex((_,i)=>!touched.includes(i));
        const towards = ['le bas','la gauche','le haut','la droite'][side];
        return { corners, tip:'Reculez et recentrez vers '+towards+' pour voir les trois autres bords.',
            detail:'Seul le bord '+sides[side]+' est repéré. Vérifiez les trois autres côtés.' };
    }
    return { corners, tip:'Reculez un peu pour voir les quatre coins.', detail:'Vérifiez les quatre coins avant de télécharger.' };
}

// Draw short segments along the detected sides. Leave the picture and
// the centre of the edge clear so that the paper remains visible.
export function cornerMarks(points,indices) {
    if (!points || !indices) return '';
    return indices.map(i=>{
        const [x,y]=points[i];
        const at=([u,v])=>[x+(u-x)*.095,y+(v-y)*.095].map(n=>Math.min(.991,Math.max(.009,n))).join(' ');
        return 'M'+at(points.at(i-1))+'L'+at(points[i])+'L'+at(points[(i+1)%4]);
    }).join('');
}
