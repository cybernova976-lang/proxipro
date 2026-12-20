import {encodeImage} from '../image-export.js';
import {paintLayer,placedLayer} from './photo-stack.js';

const $ = id => document.getElementById(id);
const sizes = {square:[1080,1080],portrait:[1080,1350],story:[1080,1920],wide:[1200,630]};

function canvasOf(width,height) {
    const canvas=document.createElement('canvas');
    canvas.width=width;
    canvas.height=height;
    return canvas;
}

// Background artwork is vector-drawn at export resolution. Titles, captions
// and photos are real layers shared by the thumbnail and the editable project.
export function socialProject(key,photo) {
    const [w,h]=sizes[key];
    const canvas=canvasOf(w,h), ctx=canvas.getContext('2d');
    const layers=[];
    function label(text,x,y,width,height,color,bold=true,align='left') {
        layers.push(placedLayer('label',x,y,width,height,{text,color,bold,align}));
    }
    function rect(color,x=0,y=0,width=w,height=h,r=0) {
        ctx.fillStyle=color;
        ctx.beginPath();
        ctx.roundRect(x,y,width,height,r);
        ctx.fill();
    }
    function circle(color,x,y,r) {
        ctx.fillStyle=color;
        ctx.beginPath();
        ctx.arc(x,y,r,0,Math.PI*2);
        ctx.fill();
    }
    function path(color,d) {
        ctx.fillStyle=color;
        ctx.fill(new Path2D(d));
    }
    function star(color,x,y,size) {
        ctx.save();
        ctx.translate(x,y);
        ctx.scale(size,size);
        path(color,'M0 -1Q.12 -.1 1 0Q.12 .1 0 1Q-.12 .1 -1 0Q-.12 -.1 0 -1');
        ctx.restore();
    }
    if (key==='square') {
        rect('#102d42');
        rect('#176b79',0,0,w,555);
        if (photo) {
            const image=canvasOf(w,555);
            image.getContext('2d').drawImage(photo,0,0,640,329,0,0,w,555);
            layers.push(placedLayer('image',0,0,w,555,{image,name:'Photo du service'}));
        }
        rect('#ffb344',0,555,w,15);
        rect('#ffb344',66,936,538,90,45);
        star('#ffb344',954,689,66);
        star('#fff4da',873,766,27);
        label('MON ENTREPRISE',72,610,820,49,'#ffb344');
        label('Demander un devis',90,952,490,58,'#102d42',true,'center');
        label('Petits travaux\nà domicile',66,681,764,224,'#fff8ea');
    } else if (key==='portrait') {
        rect('#eaf3cb');
        circle('#ffab73',828,923,280);
        path('#1a6651','M0 1050Q310 853 602 1070T1080 975V1350H0Z');
        for (const [x,y,angle,s] of [[818,1230,.3,.92],[438,1180,-.8,.82],[416,1170,-.07,.86],[110,1190,-.27,.68]]) {
            ctx.save();
            ctx.translate(x,y);
            ctx.rotate(angle);
            ctx.scale(s,s);
            path('#104036','M-12 0Q-190 -356 38 -616Q243 -361 -12 0');
            path('#5ab577','M-12 0Q-190 -356 38 -616Q-33 -323 -12 0');
            ctx.restore();
        }
        rect('#103c32',0,1203,w,147);
        rect('#103c32',69,70,394,80,40);
        star('#f37b4c',939,150,73);
        label('PAYSAGISTE',88,82,356,56,'#ecfacf',true,'center');
        label('Taille  •  Entretien  •  Plantation',74,529,952,73,'#216249',false);
        label('Prenons rendez-vous  →',75,1233,944,83,'#edfacb');
        label('Un jardin\nqui respire.',65,192,958,309,'#103c32');
    } else if (key==='story') {
        const sky=ctx.createLinearGradient(0,0,0,h);
        sky.addColorStop(0,'#ffcfad');
        sky.addColorStop(.64,'#ff9663');
        rect(sky);
        circle('#fff3b6',595,1069,331);
        path('#187780','M0 1020Q280 1120 542 1080T1080 1031V1920H0Z');
        path('#085b66','M0 1150Q150 1100 438 1150T1080 1110V1920H0Z');
        path('#083f50','M0 1340Q360 1270 606 1290T1080 1190V1920H0Z');
        for (const [x,y,r] of [[510,1094,106],[580,1124,86],[565,1161,51],[623,1190,42]]) {
            rect('#fff4bf',x,y,r*2,8,4);
        }
        star('#fff7d6',207,762,45);
        star('#fff7d6',906,615,58);
        rect('#fff3ce',163,1575,754,128,64);
        label('ESCAPADE   /   01',80,162,920,69,'#073e4d',true,'center');
        label('Un moment rien que pour vous',57,1380,966,74,'#fff4d1',false,'center');
        label('Réserver ma sortie',187,1598,706,88,'#073e4d',true,'center');
        label('Cap sur\nle lagon',65,313,950,337,'#073e4d',true,'center');
    } else {
        rect('#402797');
        circle('#573fc1',1050,275,394);
        circle('#745bd8',971,301,245);
        ctx.save();
        ctx.translate(893,310);
        ctx.rotate(-.25);
        rect('#302160',-104,35,57,153,16);
        rect('#ffb950',-166,-65,135,130,33);
        path('#fff3d4','M-77 -65 138 -145V145L-77 65Z');
        rect('#ffac37',120,-160,49,320,24);
        ctx.restore();
        star('#fff3d4',754,90,36);
        star('#ffbe51',1105,443,55);
        rect('#ffbf56',65,444,526,108,54);
        label('REJOIGNEZ NOTRE ÉQUIPE',72,71,620,57,'#ffcc74');
        label('Candidature ouverte',89,466,478,64,'#301a71',true,'center');
        label('On recrute !',63,211,630,129,'#fff5dc');
    }
    return {canvas,layers};
}

export function attachStart(open) {
    const grid=$('template-grid'), blank=$('photo-blank');
    const cards=[...grid.querySelectorAll('button')];
    const transparent=$('blank-transparent'), color=$('blank-color');
    let waiting=false, image;
    async function create(canvas,layers,name) {
        if (waiting) return;
        waiting=true;
        for (const b of [...cards,$('blank-create')]) b.disabled=true;
        try {
            const blob=await encodeImage(canvas,'png');
            await open(new File([blob],name+'.png',{type:'image/png'}),layers);
        } catch {
            $('notice').textContent='Impossible de créer cette toile. Réduisez les dimensions puis réessayez.';
            $('notice').hidden=false;
        } finally {
            canvas.width=canvas.height=0;
            waiting=false;
            for (const b of [...cards,$('blank-create')]) b.disabled=false;
        }
    }
    transparent.onchange=()=>{color.disabled=transparent.checked;};
    $('blank-create').disabled=false;
    blank.onsubmit=e=>{
        e.preventDefault();
        const width=$('blank-w').valueAsNumber, height=$('blank-h').valueAsNumber;
        if (!blank.checkValidity() || width*height>16000000) {
            $('blank-info').textContent='Réduisez la largeur ou la hauteur pour rester sous 16 mégapixels.';
            return;
        }
        $('blank-info').textContent='16 mégapixels maximum';
        if(width*height>10000000 || Math.max(width,height)>5400) $('photo-hd').checked=true;
        const canvas=canvasOf(width,height);
        if (!transparent.checked) {
            const ctx=canvas.getContext('2d');
            ctx.fillStyle=color.value;
            ctx.fillRect(0,0,width,height);
        }
        create(canvas,[],'Ma création');
    };
    function thumbnail(button) {
        const key=button.dataset.social;
        const {canvas,layers}=socialProject(key,image);
        const ctx=canvas.getContext('2d');
        for (const layer of layers) paintLayer(ctx,layer);
        const preview=button.querySelector('canvas');
        preview.height=410;
        preview.width=Math.round(canvas.width*410/canvas.height);
        preview.getContext('2d').drawImage(canvas,0,0,preview.width,preview.height);
        canvas.width=canvas.height=0;
        button.disabled=waiting;
        button.onclick=()=>{
            const project=socialProject(key,image);
            const name=button.querySelector('strong').firstChild.textContent.trim();
            create(project.canvas,project.layers,'Visuel '+name);
        };
    }
    const photo=new Image();
    photo.src=grid.dataset.example;
    photo.decode().then(()=>{image=photo;}).catch(()=>{}).finally(()=>thumbnail(cards[0]));
    cards.slice(1).forEach(thumbnail);
}
