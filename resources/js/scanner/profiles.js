// Choose a reversible rendering from structure, without loading OCR or
// waiting for a document title. Never use these hints to certify a type.
export const profileLabels = {
    form:'Formulaire · préserver les cases et les couleurs',
    book:'Livret · préserver les photos et les motifs',
    poster:'Fiche illustrée · conserver les nuances',
    notes:'Cahier · faire ressortir l’écriture',
    text:'Texte · neutraliser les ombres du papier',
};

export function folded(a,b) {
    return !!(a && b && Math.min(Math.max(...a),-Math.min(...b))>.024);
}

// A cropped letter may have no long lines to measure. Look for sparse
// strokes on quiet paper in several bands, not just one high-contrast logo.
function sparsePrint({data,width:w,height:h}, [a,b,c,d]) {
    const n=48;
    let quiet=0, edges=0, bands=0;
    for (let y=0;y<n;y++) {
        const v=.07+.86*y/(n-1);
        let strokes=0;
        for (let x=0;x<n;x++) {
            const u=.07+.86*x/(n-1);
            const col=Math.round(((a[0]*(1-u)+b[0]*u)*(1-v)+(d[0]*(1-u)+c[0]*u)*v)*(w-1));
            const row=Math.round(((a[1]*(1-u)+b[1]*u)*(1-v)+(d[1]*(1-u)+c[1]*u)*v)*(h-1));
            if (col<2 || row<2 || col>=w-2 || row>=h-2) continue;
            const i=4*(row*w+col)+1, g=data[i];
            const delta=Math.max(Math.abs(g-data[i-8]),Math.abs(g-data[i+8]),
                Math.abs(g-data[i-8*w]),Math.abs(g-data[i+8*w]));
            if (delta>26) strokes++;
            if (delta<11 && g>=85 && Math.abs(data[i-1]-data[i+1])<65) quiet++;
        }
        edges+=strokes;
        if (strokes>=2) bands++;
    }
    return quiet>n*n*.70 && edges<n*n*.23 && bands>=7;
}

export function printProfile(image,frame,lines,rules) {
    if (!frame || frame.card) return null;
    if (frame.mesh) return 'notes';
    if (frame.printed) return 'poster';
    const [top,right,bottom,left]=frame.curves || [];
    if (folded(left,right) || folded(top,bottom)) return 'book';
    if (rules?.length) return 'form';
    if (lines?.length || sparsePrint(image,frame.corners)) return 'text';
    return null;
}

export function availableProfile(page) {
    if (page.mode!=='document' || page.framing!=='auto' || page.found?.card) return null;
    if (page.profile==='form' && page.turns!==page.autoTurns) return null;
    return page.profile;
}
