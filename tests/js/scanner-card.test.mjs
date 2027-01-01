import test from 'node:test';
import assert from 'node:assert/strict';
import { cardFrame, trimCardBackground } from '../../resources/js/scanner/card.js';
import { guidance,stillPresent,trackPage } from '../../resources/js/scanner/guide.js';
import { burst } from '../../resources/js/scanner/burst.js';
import { analyse, outline } from '../../resources/js/scanner/analyse.js';
import { render } from '../../resources/js/scanner/render.js';
import { a4,faceBox } from '../../resources/js/scanner/sheet.js';
import { documentKind } from '../../resources/js/document-kind.js';

function photo({bg=[43,55,61],fg=[226,229,243],scale=1,angle=.08,x=180,length=276,portrait=false}={}) {
    const width=360*scale,height=640*scale, data=new Uint8ClampedArray(width*height*4);
    const cos=Math.cos(angle), sin=Math.sin(angle);
    const a=length/(portrait ? 3.17 : 2),b=length/(portrait ? 2 : 3.17);
    const corners=[[-a,-b],[a,-b],[a,b],[-a,b]].map(([u,v])=>[(u*cos-v*sin+x)/360,(v*cos+u*sin+324)/640]);
    for (let j=0;j<height;j++) for (let i=0;i<width;i++) {
        const dx=(i+.5)/scale-x,dy=(j+.5)/scale-324;
        const u=dx*cos+dy*sin,v=dy*cos-dx*sin;
        const inside=Math.hypot(Math.max(0,Math.abs(u)-a+10),Math.max(0,Math.abs(v)-b+10))<10;
        const ink=(Math.abs(v)<b*.68 && Math.abs(u)<a*.75 && (u<-a*.25 || Math.abs(v)%18<4));
        const rgb=inside ? ink ? [29,47,85] : fg : bg;
        const p=4*(j*width+i);
        data[p]=rgb[0]; data[p+1]=rgb[1]; data[p+2]=rgb[2]; data[p+3]=255;
    }
    return {image:{data,width,height},corners};
}

test('landscape card in a tall camera preview can be captured with rounded corners',()=>{
    for (const options of [{},{angle:-.23},{fg:[48,115,142],bg:[239,239,239]},
        {fg:[172,128,172],bg:[111,163,105]},{fg:[208,214,220],bg:[221,228,234]}]) {
        const {image,corners} = photo(options);
        const live = guidance(image,null,true);
        assert.equal(live.tip,undefined,JSON.stringify(options)+' · '+live.tip);
        for (const [i,[x,y]] of live.points.entries()) {
            assert.ok(Math.hypot(360*(x-corners[i][0]),640*(y-corners[i][1]))<3,'wrong corner '+i);
        }
        const {frame,turns,partial,lines}=analyse(image,photo({...options,scale:2}).image,live.paper,null,true);
        assert.ok(!partial && frame.card && !lines && turns===0);
        const out=render({image,corners:frame.corners,mode:'original',auto:true,card:true});
        assert.ok(Math.abs(out.width/out.height-1.585)<.05);
    }
});

test('missing sides, flat scenes and tiny cards do not trigger the shutter',()=>{
    for (const options of [{x:63},{length:128},{fg:[43,55,61]}]) {
        const {image}=photo(options);
        assert.ok(guidance(image,null,true).tip);
    }
    const {image}=photo({x:63});
    const result=analyse(image,image,null,null,true);
    assert.ok(!result.frame && result.partial);
    assert.equal(cardFrame({width:4,height:4,data:new Uint8Array(64)}),null);
    const vertical=photo({portrait:true}).image;
    assert.equal(analyse(vertical,vertical,null,null,true).turns,1);
});

test('a medium card uses saved pixels, still requires four real sides and does not inherit stale corners',()=>{
    const source={width:1080,height:1920};
    const medium=photo({length:209,bg:[213,65,136],angle:.02});
    const small=guidance(medium.image,null,true,{width:480,height:854});
    assert.match(small.tip,/Rapprochez/);
    const good=guidance(medium.image,null,true,source);
    assert.equal(good.tip,undefined);
    source.hint=good.paper;
    for (const k of [{x:52},{fg:[43,55,61]},{length:137}]) {
        assert.ok(guidance(photo(k).image,null,true,source).tip);
    }
    const moved=photo({length:209,bg:[213,65,136],x:220});
    const after=guidance(moved.image,null,true,source);
    assert.ok(after.points.every(([x,y],j)=>Math.hypot(x-moved.corners[j][0],y-moved.corners[j][1])<.014));
});

test('a late reading needs the same live scene and two matching shots, with the newest saved',()=>{
    const {image}=photo();
    const result=guidance(image,null,true);
    assert.ok(stillPresent(image,photo().image,result));
    assert.ok(stillPresent(image,photo({x:187}).image,result));
    for (const options of [{x:127},{angle:-.22},{fg:[48,115,142]}, {x:-200}]) {
        assert.equal(stillPresent(image,photo(options).image,result),false);
    }
    const tracker=trackPage();
    assert.deepEqual([0,750,1500,2250].map(t=>tracker.update(result,t,true).capture),[false,false,false,true]);
    assert.equal(tracker.update(result,3400,true).capture,false);
    const buffer=burst(), old={width:400,height:600}, latest={...old};
    assert.equal(buffer.offer(old,result,.95,0,true,true),null);
    assert.equal(buffer.offer(latest,result,.85,720,true,true).photo,latest);
    assert.equal(old.width,0);
});

test('slow card frames keep a search hint across one miss, never an old capture',()=>{
    const tracker=trackPage();
    const {image}=photo({length:209});
    const source=t=>tracker.cardSource(1080,1920,t);
    const front=guidance(image,null,true,source(0));
    assert.ok(front.paper?.card);
    const lost={tip:'Centrez la carte'};
    for (const t of [0,375,750]) assert.equal(tracker.update(front,t).capture,false);
    assert.equal(source(1125).hint,front.paper);
    const held=tracker.update(lost,1125);
    assert.ok(held.holding && !held.ready && !held.capture);
    assert.equal(source(1250).hint,front.paper);
    assert.equal(source(1350).hint,null);
    assert.equal(tracker.update(front,1500).progress,0);
    tracker.update(lost,1625);
    assert.equal(tracker.update(lost,1750).points,undefined);
    assert.equal(source(1875).hint,null);
    assert.equal(tracker.update(front,1875).progress,0);
    tracker.reset();
    assert.equal(source(2000).hint,null);
    assert.deepEqual([2000,2375,2750,3125].map(t=>tracker.update(front,t).capture),[false,false,false,true]);
    tracker.update(lost,3250);
    const fresh=tracker.update(front,3375);
    assert.ok(fresh.progress>0 && !fresh.capture && !fresh.ready);
    assert.equal(tracker.update({...front,print:new Float32Array(front.print.length)},3500).progress,0);
    tracker.reset();
    assert.equal(tracker.update(front,0,true,725).capture,false);
    assert.equal(source(780).hint,front.paper);
    assert.equal(source(1325).hint,null);
    // Elapsed processing time alone cannot refresh an unchecked frame.
    tracker.reset();
    tracker.update(front,0,false,725);
    assert.equal(source(780).hint,null);
});

// A striped background, fine printing and a dark portrait near the left edge.
function desk(angle=.18,x=142,empty=false) {
    const width=288,height=384,data=new Uint8ClampedArray(width*height*4);
    const c=Math.cos(angle),s=Math.sin(angle);
    const corners=[[-84,-53],[84,-53],[84,53],[-84,53]].map(([u,v])=>[(u*c-v*s+x)/width,(u*s+v*c+192)/height]);
    for (let j=0;j<height;j++) for(let i=0;i<width;i++) {
        const u=(i-x)*c+(j-192)*s,v=(j-192)*c-(i-x)*s;
        const grain=84+32*Math.sin(i*.26+j*.05)+29*Math.cos(i*.05-j*.012)+12*Math.cos(i*1.3-j*.04);
        const onCard=!empty && Math.hypot(Math.max(0,Math.abs(u)-77),Math.max(0,Math.abs(v)-46))<7;
        const ink=Math.abs(v)<40 && (u<-30 && u>-73 || Math.abs(u)<72 && Math.abs(v)%12<3);
        data.set(onCard ? ink ? [56,64,82,255]:[164,171,187,255] : [grain+36,grain,grain-18,255],(j*width+i)*4);
    }
    return {image:{data,width,height},corners};
}

test('the live line search recovers a card on a textured desk and stops on removal',()=>{
    const tracker=trackPage();
    const read=(scene,t)=>guidance(scene.image,null,true,tracker.cardSource(1080,1440,t));
    const scene=desk();
    const first=read(scene,0);
    assert.ok(first.searched && first.paper?.recovered && !first.tip);
    for (const [i,[x,y]] of first.points.entries()) {
        const [u,v]=scene.corners[i];
        assert.ok(Math.hypot((u-x)*288,(v-y)*384)<4);
    }
    tracker.update(first,0);
    const blank=desk(.18,142,true);
    for (const t of [125,250,375,500,625,750]) {
        const result=read(blank,t);
        assert.equal(!!result.searched,t%375===0);
        assert.ok(result.tip && !result.points);
        assert.equal(tracker.update(result,t).capture,false);
    }
    tracker.reset();
    const cut=read(desk(.18,40),800);
    assert.ok(cut.searched && cut.tip && !cut.points);
});

test('card highlights allow a provisional capture, favour a clear shot and block a washed out card',()=>{
    const take=radius=>{
        const {image}=photo({length:209,bg:[213,65,136],fg:[192,201,214],angle:0});
        for(let y=240;y<410;y++)for(let x=90;x<285;x++) {
            if(Math.hypot(x-232,y-297)<radius) image.data.fill(255,4*(y*image.width+x),4*(y*image.width+x)+3);
        }
        return guidance(image,null,true,{width:1080,height:1920});
    };
    const clear=take(0),glint=take(17),blocked=take(51);
    assert.equal(clear.glare,null);
    assert.ok(glint.glare?.spot);
    assert.ok(!glint.tip);
    assert.match(blocked.tip,/Reflet/);
    const tracker=trackPage();
    for(const now of [0,200,400,600,800]) assert.equal(tracker.update(glint,now).capture,false);
    assert.equal(tracker.update(glint,1000).capture,true);
    assert.equal(tracker.update(blocked,1200).capture,false);
    const picks=burst(),a={width:1080,height:1920},b={...a};
    picks.offer(a,clear,.69,0,false);
    const winner=picks.offer(b,glint,.75,140,true);
    assert.equal(winner?.photo,a);
    assert.equal(b.width,0);
});

test('A4 front and back use the same physical long side, no stretching or overlap',()=>{
    const [w,h]=a4;
    for (const length of [85.6,130]) for(const [a,b] of [[1510,960],[359,609],[300,300]]) {
        const front=faceBox(a,b,0,length),back=faceBox(a,b,1,length);
        assert.ok(front.y>h/2 && front.y+front.height<h && back.y>0 && back.y+back.height<h/2);
        assert.ok(Math.abs(front.width/front.height-a/b)<.001);
        assert.ok(Math.abs(Math.max(front.width,front.height)*210/w-length)<.001);
        assert.equal(front.width,back.width);
        assert.equal(front.x,(w-front.width)/2);
    }
});

test('document type needs matching clues in addition to the heading',()=>{
    for (const [text,kind] of [
        ['CARTE NATIONALE D’IDENTITÉ\nNom et prénoms','Carte d’identité'],
        ['PASSEPORT Passport Nom Surname','Passeport'],
        ['Page réservée aux autorités compétentes pour délivrer le passeport. Composant électronique.','Passeport'],
        ['Pièces nécessaires pour délivrer le passeport sur demande électronique',null],
        ['Procédure de service. Consignes et prévention.','Fiche de procédure'],
        ['Procédure de remboursement et accès au service client',null],
        ['ACTE DE NAISSANCE Centre d’État civil','Acte de naissance'],
        ['Déclaration préremplie REVENUS 2025','Déclaration de revenus'],
        ['Cerfa 12345 Déclaration pré-remplie 25 REVENUS 2025','Déclaration de revenus'],
        ['Bulletin de salaire montant brut','Bulletin de paie'],
        ['CONTRAT DE TRAVAIL À DURÉE INDÉTERMINÉE','Contrat de travail'],
        ['DEVIS 42 Total TTC','Devis'],['Facture date de facturation','Facture'],
        ['Veuillez fournir une carte d’identité et une facture.',null],
        ['Pièces demandées · Nom Carte nationale d’identité Passeport Nationalité',null],
        ['Document flou',null],
    ]) assert.equal(documentKind(text),kind);
});

test('remove only matching desk corners and leave isolated marks intact',()=>{
    const source={width:400,height:400,data:new Uint8ClampedArray(400*400*4)};
    const corners=[[.1,.1],[.9,.1],[.9,.9],[.1,.9]];
    const data=new Uint8ClampedArray(320*200*4).fill(255);
    const output={width:320,height:200,data};
    for (const [i,[x,y]] of [[0,0],[319,0],[319,199],[0,199]].entries()) {
        for (let u=0;u<5;u++) for(let v=0;v<5-u;v++) {
            const p=4*(Math.abs(x-u)+320*Math.abs(y-v));
            data.fill(0,p,p+3);
        }
        if (!i) {
            trimCardBackground(source,output,corners);
            assert.equal(data[0],0);
        }
    }
    data[60]=0;
    trimCardBackground(source,output,corners);
    assert.equal(data[0],255);
    assert.equal(data[60],0);
});

function flatPage(points,background,scale) {
    const width=420*scale, height=560*scale, data=new Uint8ClampedArray(width*height*4);
    for(let y=0;y<height;y++) for(let x=0;x<width;x++) {
        const u=(x+.5)/scale, v=(y+.5)/scale;
        let inside=true;
        for(let i=0;i<4;i++) {
            const [a,b]=points[i], [c,d]=points[(i+1)%4];
            if ((c-a)*(v-b)<(d-b)*(u-a)) {inside=false;break;}
        }
        const ink=y/scale>180 && y/scale<340 && x/scale>120 && x/scale<270 && y/scale%27<3;
        const color=inside ? ink ? [32,38,43] : [220,221,233] : background;
        const p=4*(y*width+x);
        data[p]=color[0];data[p+1]=color[1];data[p+2]=color[2];data[p+3]=255;
    }
    return {width,height,data};
}

test('flat pages use the higher-resolution image to refine all four corners',()=>{
    for(const points of [
        [[55,52],[354,53],[360,488],[52,486]], [[80,44],[361,76],[345,522],[36,487]],
        [[91,88],[322,57],[385,498],[38,472]], [[38,74],[354,62],[372,505],[45,492]],
    ]) for(const bg of [[51,52,60],[162,61,73]]) {
        const im=flatPage(points,bg,1), detail=flatPage(points,bg,2);
        const errors=frame=>frame.corners.map(([x,y],i)=>Math.hypot(x*420-points[i][0],y*560-points[i][1]));
        const before=errors(outline(im).frame), after=errors(analyse(im,detail).frame);
        assert.ok(Math.max(...after)<1.5);
        assert.ok(after.reduce((a,b)=>a+b)<before.reduce((a,b)=>a+b));
    }
});

// A softly lit desk, a transparent outer rim and a patterned card with
// dark print running closer to the top edge than the usual search radius.
function sleevedCard({width=360,angle=-.04,clip=false,flat=false}={}) {
    const height=Math.round(width*4/3), data=new Uint8ClampedArray(width*height*4);
    const cos=Math.cos(angle), sin=Math.sin(angle);
    const ox=clip ? 75 : 180, oy=242;
    const corners=[[-131,-83],[131,-83],[131,83],[-131,83]]
        .map(([u,v])=>[(u*cos-v*sin+ox)/360,(v*cos+u*sin+oy)/480]);
    for(let j=0;j<height;j++) for(let i=0;i<width;i++) {
        const x=(i+.5)*360/width-ox, y=(j+.5)*480/height-oy;
        const u=x*cos+y*sin, v=y*cos-x*sin;
        const d=Math.hypot(Math.max(0,Math.abs(u)-123),Math.max(0,Math.abs(v)-75));
        const light=x*.21+y*.04+Math.sin(y*.17)*2;
        const base=165+light;
        let colour=[base+26,base,base-15];
        if (!flat && d<16) colour=[base-7,base-22,base-29];
        if (!flat && d<8) {
            const paper=base+Math.cos(u*.3+v*.17)*5;
            const bars=(v<-62 || v>54 || u<-102 || u>111) && Math.abs(u)<124 && Math.abs(v)<76;
            const ink=bars || (Math.abs(v)<60 && (u<-53 || (v+90)%16<4));
            colour=ink ? [39,54,93] : [paper-19,paper,paper+35];
        }
        const pos=(j*width+i)*4;
        data.set(colour,pos);
        data[pos+3]=255;
    }
    return {image:{data,width,height},corners};
}

test('sleeved cards on shaded desks keep the four edges on import, in the viewfinder and after capture',()=>{
    for (const opts of [{},{width:280},{width:420},{angle:.18},{angle:-.22}]) {
        const {image,corners}=sleevedCard(opts);
        const detail=sleevedCard({...opts,width:720}).image;
        const live=guidance(image,null,true);
        assert.equal(live.tip,undefined);
        for (const hint of [null,live.paper]) {
            const {frame,partial}=analyse(image,detail,hint,null,true);
            assert.ok(!partial && frame?.card);
            for (let i=0;i<4;i++) {
                const [x,y]=corners[i];
                for (const [u,v] of [live.points[i],frame.corners[i]]) {
                    assert.ok(Math.hypot((u-x)*360,(v-y)*480)<3,'wrong side of sleeve or printed stripe');
                }
            }
        }
    }
});

test('a shaded desk or a clipped sleeve never supplies the missing boundaries',()=>{
    for (const options of [{clip:true},{flat:true}]) {
        const {image}=sleevedCard(options);
        assert.equal(cardFrame(image),null);
        assert.ok(guidance(image,null,true).tip);
        assert.equal(analyse(image,image,null,null,true).partial,true);
    }
});

test('the general guide also accepts a broad landscape card centred on the desk',()=>{
    const {image}=sleevedCard();
    const shot=guidance(image);
    assert.ok(shot.points && !shot.tip);
    assert.equal(guidance(sleevedCard({flat:true}).image).points,undefined);
});
