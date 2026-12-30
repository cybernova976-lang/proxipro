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
