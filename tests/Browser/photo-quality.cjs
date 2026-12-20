// node tests/Browser/photo-quality.cjs <origin> <screenshots> [banner.png phone.jpg font.ttf]
// Fixture photos never leave the browser. Hide a known piece of each texture,
// then compare the downloaded result against the unmarked photograph.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const [base,folder,banner,phone,font]=process.argv.slice(2);
const origin=new URL(base).origin;
const input=(name,kind)=>'data:'+kind+';base64,'+fs.readFileSync(name).toString('base64');
const home=filename=>input('public/images/home/'+filename+'.webp','image/webp');
const cases=[
    {name:'bois',photo:home('artisan-maison-1200'),x:.092,y:.558,diameter:66,label:'SERVICES',font:'900 56px "Arial Black", Arial',dark:true},
    {name:'vetement',photo:home('services-proximite-artisan-homme-1920'),x:.63,y:.625,diameter:52,label:'ATELIERS',font:'bold 52px Georgia'},
];
if(banner) cases.push({name:'cheveux',photo:input(banner,'image/png'),x:.46,y:.2,diameter:34,label:'JARDINS',font:'bold 56px "Courier New"',dark:true});
if(banner) cases.push({name:'feuillage-dense',photo:input(banner,'image/png'),x:.954,y:.68,diameter:44,label:'JARDINS',font:'bold 56px "Courier New"',dark:true});
if(banner) cases.push({name:'feuillage',photo:input(banner,'image/png'),x:.866,y:.676,diameter:62,label:'JARDINS',font:'bold 56px "Courier New"',dark:true});
if(phone) cases.push({name:'papier',photo:input(phone,'image/jpeg'),x:.897,y:.245,diameter:55,label:'MISSIONS',font:'56px Impact'});
async function check(browser,touch) {
    const device=touch?'mobile':'bureau',errors=[];
    const page=await browser.newPage({viewport:touch?{width:390,height:844}:{width:1536,height:970},hasTouch:touch,isMobile:touch,serviceWorkers:'block',locale:'fr-FR'});
    page.setDefaultTimeout(45000);
    page.on('pageerror',err=>errors.push(err.message));
    page.on('dialog',d=>d.accept());
    await page.route('**/*',r=>{
        const req=r.request();
        if(req.method()==='GET' && new URL(req.url()).origin===origin) return r.continue();
        if(req.method()!=='GET' && !req.url().endsWith('/usage/outils')) errors.push(req.url());
        return r.abort();
    });
    const click=selector=>touch?page.tap(selector):page.click(selector);
    const frame=()=>page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(()=>r()))));
    async function stroke(selector,...points) {
        await page.locator('#scroll').evaluate(el=>el.scrollIntoView({block:'center'}));
        const box=await page.locator(selector).boundingBox();
        const coords=points.map(([x,y])=>({x:box.x+x*box.width,y:box.y+y*box.height}));
        if(touch) {
            const cdp=await page.context().newCDPSession(page);
            await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[coords[0]]});
            for(const p of coords.slice(1)) await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[p]});
            await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
            await cdp.detach();
        } else {
            await page.mouse.move(coords[0].x,coords[0].y);
            await page.mouse.down();
            for(const p of coords.slice(1)) await page.mouse.move(p.x,p.y,{steps:4});
            await page.mouse.up();
        }
    }
    const capture=async name=>{
        if(folder) await page.screenshot({path:path.join(folder,device+'-'+name+'.png')});
    };
    async function download() {
        await page.selectOption('#photo-format','png');
        const [file]=await Promise.all([page.waitForEvent('download'),click('#download')]);
        return input(await file.path(),'image/png');
    }
    try {
        await page.goto(origin+'/outils/modifier-photo',{waitUntil:'domcontentloaded'});
        for(const test of cases) {
            const {name,diameter,x,y,label}=test;
            const sample=await page.evaluate(async ({photo,x,y,diameter,label,font,dark=false})=>{
                const img=new Image();
                img.src=photo;
                await img.decode();
                const c=document.createElement('canvas'),ctx=c.getContext('2d',{willReadFrequently:true});
                const scale=Math.min(1,1200/Math.max(img.width,img.height));
                const w=c.width=Math.round(img.width*scale),h=c.height=Math.round(img.height*scale);
                ctx.drawImage(img,0,0,w,h);
                ctx.font=font;
                const m=ctx.measureText(label);
                const left=48,top=30,bottom=top+m.actualBoundingBoxAscent+m.actualBoundingBoxDescent;
                ctx.fillStyle=dark?'#121e69':'#faf9f2';
                ctx.fillRect(0,0,w,bottom+30);
                ctx.fillStyle=dark?'#fff':'#201c2b';
                ctx.fillText(label,left,top+m.actualBoundingBoxAscent);
                const original=ctx.getImageData(0,0,w,h).data;
                window.qualityFixture={original,w,h,top,bottom,left,end:left+ctx.measureText(label.slice(0,-2)).width,dark};
                ctx.fillStyle='#ff00d5';
                ctx.beginPath();
                ctx.arc(x*w,y*h,diameter*.33,0,2*Math.PI);
                ctx.fill();
                return {png:c.toDataURL().split(',')[1],rect:[[(left-18)/w,(top-13)/h],[(left+m.width+18)/w,(bottom+13)/h]]};
            },test);
            await page.setInputFiles('#document-file',{name:name+'.png',mimeType:'image/png',buffer:Buffer.from(sample.png,'base64')});
            await page.waitForSelector('#editor[data-studio=text]');
            await click('#region');
            await stroke('#page-image canvas',...sample.rect);
            await page.waitForFunction(()=>document.querySelector('#text').value.trim(),null,{timeout:35000});
            const read=await page.inputValue('#text'), family=await page.inputValue('#family');
            const detected=await page.isVisible('#original-letters:checked');
            console.log(device,name,{read,family,detected});
            assert.equal(read,label);
            assert.ok(detected);
            await click('#original-letters');
            assert.equal(await page.isChecked('#original-letters'),false);
            if(name==='bois') {
                await click('#font-fine summary');
                const matches=await page.locator('#font-choices button').count();
                assert.ok(matches>0 && matches<=3,'polices proches '+matches);
                await click('#font-choices button:first-child');
                await click('#font-reset');
                if(await page.isChecked('#original-letters')) await click('#original-letters');
                await click('#font-fine summary');
            }
            await click('#original-letters');
            await page.fill('#inline-text',label.slice(0,-1));
            if(await page.isVisible('#review-check')) await click('#review-check');
            await page.waitForSelector('#apply:enabled');
            await capture(name+'-texte');
            await click('#apply');
            await click('[data-studio-mode=retouch]');
            await click('button[data-effect=repair]');
            await page.locator('#retouch-width').evaluate((el,n)=>{el.value=n;el.dispatchEvent(new Event('input',{bubbles:true}));},diameter);
            await capture(name+'-avant');
            await stroke('#photo-surface',[x,y]);
            await page.waitForSelector('#retouch-apply:enabled');
            await frame();
            await capture(name+'-apres');
            const png=await download();
            const metrics=await page.evaluate(async({png,x,y,diameter})=>{
                const {original:a,w,h,top,bottom,left,end,dark}=window.qualityFixture;
                const img=new Image();
                img.src=png;
                await img.decode();
                const c=document.createElement('canvas'),ctx=c.getContext('2d');
                c.width=w;c.height=h;
                ctx.drawImage(img,0,0);
                const b=ctx.getImageData(0,0,w,h).data;
                let union=0,both=0,n=0,original=0,detail=0,mae=0,outside=0,pink=0;
                for(let row=0;row<h;row++) for(let col=0;col<w;col++) {
                    const j=4*(row*w+col);
                    if(col>=left-4 && col<end-2 && row>=top-6 && row<=bottom+6) {
                        const was=(a[j+1]>130)===dark,now=(b[j+1]>130)===dark;
                        if(was||now) union++;
                        if(was&&now) both++;
                    }
                    const dist=Math.hypot(col-x*w,row-y*h);
                    if(dist<diameter*.39) {
                        n++;
                        if(b[j]>230 && b[j+1]<30 && b[j+2]>180) pink++;
                        for(let k=j;k<j+3;k++) {
                            mae+=Math.abs(a[k]-b[k]);
                            original+=Math.abs(a[k]-a[k-4])+Math.abs(a[k]-a[k-4*w]);
                            detail+=Math.abs(b[k]-b[k-4])+Math.abs(b[k]-b[k-4*w]);
                        }
                    } else if(row>bottom+32 && dist>diameter*.5+6 && (a[j]!==b[j] || a[j+1]!==b[j+1] || a[j+2]!==b[j+2])) outside++;
                }
                const round=v=>Math.round(v*1000)/1000;
                return {letters:round(both/union),detail:round(detail/Math.max(1,original)),mae:round(mae/(3*n)),outside,pink};
            },{png,x,y,diameter});
            console.log(device,name,JSON.stringify(metrics));
            assert.ok(metrics.letters>.97,'unchanged contours');
            assert.ok(metrics.detail>.3 && metrics.detail<1.6,'local texture');
            assert.equal(metrics.outside,0);
            assert.equal(metrics.pink,0);
            await click('#close');
            await page.waitForSelector('#intro-editor');
        }
        if(font) {
            await click('#sample');
            await page.waitForSelector('#editor[data-studio=text]');
            await click('#add');
            await stroke('#page-image canvas',[.16,.37]);
            await page.fill('#inline-text','Création');
            await page.setInputFiles('#font-file',{name:'vide.ttf',mimeType:'font/ttf',buffer:Buffer.alloc(0)});
            assert.match(await page.textContent('#font-status'),/8 Mo/);
            const [chooser]=await Promise.all([page.waitForEvent('filechooser'),click('#font-import')]);
            await chooser.setFiles(font);
            await page.waitForFunction(()=>document.querySelector('#family').value.startsWith('photoFont'));
            const name=await page.inputValue('#family');
            assert.ok(await page.evaluate(id=>[...document.fonts].some(f=>f.family===id && f.status==='loaded'),name));
            assert.equal(await page.getAttribute('#bold','aria-pressed'),'false');
            await page.fill('#size','31');
            await page.fill('#text','Création 42');
            if(!await page.locator('#font-fine').evaluate(el=>el.open)) await click('#font-fine summary');
            for(const [id,value] of [['font-width',93],['font-spacing',2]]) {
                await page.locator('#'+id).evaluate((el,n)=>{
                    el.value=n;
                    el.dispatchEvent(new Event('input',{bubbles:true}));
                },value);
            }
            await capture('police-importee');
            await click('#apply');
            await click('#history button');
            assert.equal(await page.inputValue('#family'),name);
            assert.equal(await page.inputValue('#font-width'),'93');
            assert.equal(await page.inputValue('#font-spacing'),'2');
            await click('#cancel');
            const withFont=await download();
            await click('#history button');
            await page.selectOption('#family','sans');
            await click('#apply');
            const without=await download();
            assert.ok(withFont!==without);
            await click('#undo');
            assert.ok((await download())===withFont);
            await click('#close');
            assert.ok(await page.evaluate(id=>![...document.fonts].some(f=>f.family===id),name));
            console.log(device,'OK police locale, remplacement, export, annulation et libération');
        }
        if(phone) {
            // Use the unmodified high-resolution phone JPEG. The preview
            // must agree with the downscaled version of the committed edit.
            await page.setInputFiles('#document-file',phone);
            await page.waitForSelector('#editor[data-studio=text]');
            await click('[data-studio-mode=retouch]');
            await click('button[data-effect=repair]');
            await page.locator('#retouch-width').evaluate(el=>{el.value=120;el.dispatchEvent(new Event('input',{bubbles:true}));});
            await stroke('#photo-surface',[.568,.163]);
            await page.waitForSelector('#retouch-apply:enabled');
            await frame();
            await page.evaluate(()=>{
                const preview=document.querySelector('#retouch-preview');
                const {width:w,height:h}=preview;
                const x=Math.floor(w*.568)-41,y=Math.floor(h*.163)-41;
                const target=preview.getContext('2d').getImageData(x,y,82,82).data;
                window.previewTest={x,y,w,h,target};
            });
            await click('#retouch-apply');
            const delta=await page.evaluate(()=>{
                const {x,y,w,h,target}=window.previewTest;
                const photo=document.querySelector('#page-image canvas');
                const c=document.createElement('canvas'),ctx=c.getContext('2d',{willReadFrequently:true});
                c.width=w;c.height=h;
                ctx.drawImage(photo,0,0,w,h);
                const result=ctx.getImageData(x,y,82,82).data;
                return {width:photo.width,height:photo.height,mae:result.reduce((s,n,i)=>s+Math.abs(n-target[i]),0)/result.length};
            });
            console.log(device,'photo téléphone',delta);
            assert.ok(delta.mae<2);
            await click('#close');
            await page.waitForSelector('#intro-editor');
        }
        assert.deepEqual(errors,[]);
    }catch(error) {
        console.log(device,errors,await page.textContent('#feedback'),await page.textContent('#fit-message'));
        await capture('erreur');
        throw error;
    }finally{await page.close();}
}
(async()=>{
    if(folder) fs.mkdirSync(folder,{recursive:true});
    const browser=await chromium.launch({channel:'chrome',headless:true});
    try{
        for(const touch of [false,true]) await check(browser,touch);
    }finally{await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
