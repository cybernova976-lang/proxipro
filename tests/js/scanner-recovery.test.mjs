import test from 'node:test';
import assert from 'node:assert/strict';
import { documentKind } from '../../resources/js/document-kind.js';
import { recoverSheet } from '../../resources/js/scanner/edge-recovery.js';
import { guidance, trackPage } from '../../resources/js/scanner/guide.js';
import { liftCreases } from '../../resources/js/scanner/creases.js';
import { render } from '../../resources/js/scanner/render.js';
import { fullPage } from '../../resources/js/scanner/geometry.js';

function image(width,height,pixel) {
    const data=new Uint8ClampedArray(width*height*4);
    for(let y=0;y<height;y++) for(let x=0;x<width;x++) data.set([...pixel(x,y),255],4*(y*width+x));
    return {width,height,data};
}

test('type uses the footer for evidence but never as the heading',()=>{
    const body='libellé de la prestation et quantité '.repeat(130);
    assert.equal(documentKind('FACTURE '+body+' TTC 50 €'),'Facture');
    assert.equal(documentKind(body+' Facture totale TTC'),null);
    assert.equal(documentKind('Contrat d’engagement à respecter les principes de la République'),'Contrat d’engagement');
    assert.equal(documentKind('Relevé d’identité bancaire IBAN'),'Relevé d’identité bancaire');
    assert.equal(documentKind('Quittance de loyer du locataire'),'Quittance de loyer');
    assert.equal(documentKind('Bon de commande quantité'),'Bon de commande');
    assert.equal(documentKind('Devis et facture. Total TTC'),null);
});

test('different casts separate a narrow page and its pale support on a wide preview',()=>{
    const scene=image(400,225,(x,y)=>{
        const v=124+Math.round(.22*x);
        if (x<145 || x>=255 || y<36 || y>=189) return [v+26,v-5,v-12];
        if (x>168 && x<237 && y>62 && y%14<2) return [35,35,35];
        return [v+8,v+18,v+51];
    });
    const recovered=recoverSheet(scene,null,null);
    assert.ok(recovered?.verified);
    assert.ok(Math.abs(recovered.corners[0][0]*400-145)<3);
    const shot=guidance(scene);
    assert.ok(shot.points && !shot.tip, shot.tip);
    const tracker=trackPage();
    assert.deepEqual([0,210,420,630].map(t=>tracker.update(shot,t).capture),[false,false,false,true]);
});

test('a stale prediction, a blank desk and an interior hairline cannot supply four supported edges',()=>{
    const corners=[[.14,.12],[.86,.12],[.86,.88],[.14,.88]];
    for (const scene of [image(320,400,()=>[180,180,180]),image(320,400,(x,y)=>{
        const edge=(x===45 || x===275) && y>=48 && y<=352 || (y===48 || y===352) && x>=45 && x<=275;
        return edge ? [44,44,44] : [220,220,220];
    })]) {
        assert.equal(recoverSheet(scene,corners,null),null);
        assert.ok(guidance(scene,corners).tip);
    }
});

test('broad creases on sparse letters lift without changing ink or original mode',()=>{
    const page=image(320,340,(x,y)=>{
        if (y===82) return [35,78,180];
        if (y>193 && y<211 && x%12<6) return [44,44,44];
        const shade=250-69*Math.exp(-(((x-160)/29)**2))-50*Math.exp(-(((x-70-y*.06)/9)**2));
        return [shade,shade,shade];
    });
    const restored={...page,data:page.data.slice()};
    assert.ok(liftCreases(restored,true));
    const at=(x,y)=>(320*y+x)*4;
    assert.ok(restored.data[at(160,172)]>227);
    for(const i of [at(160,82),at(157,195)]) assert.deepEqual(restored.data.slice(i,i+4),page.data.slice(i,i+4));
    const draw=(mode,reduceFold)=>render({image:page,auto:true,profile:'text',mode,corners:fullPage(),reduceFold});
    assert.ok(draw('document',true).crease);
    assert.deepEqual(draw('original',true).data,draw('original',false).data);
});
