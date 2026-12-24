import {
    PDFDocument, PDFName, PDFDict, PDFTextField, PDFCheckBox, PDFDropdown, PDFOptionList,
    PDFRadioGroup, PDFSignature, StandardFonts, degrees, rgb, defaultTextFieldAppearanceProvider,
    PDFOperatorNames, setFontAndSize, setTextMatrix, showText, adjustDimsForRotation, reduceRotation
} from 'pdf-lib';
import {ConversionError} from '../pdf-word/reader.js';
import {fontSpec, runs} from './text.js';

const key = PDFName.of;
const load = file => file.arrayBuffer().then(data=>PDFDocument.load(data, {updateMetadata:false}));
const empty = (count) => Array.from({length:count}, () => []);
const textStyle = document.createElement('canvas').getContext('2d');

// Match the form tree to the actual page widgets. A field can occur on several pages.
export async function inspectFields(file, count) {
    const doc = await load(file);
    const pages = empty(count), initial = new Map(), owners = new Map();
    const root = doc.catalog.lookupMaybe(key('AcroForm'), PDFDict);
    if (root?.has(key('XFA'))) throw new ConversionError('Ce PDF utilise un formulaire XFA. Ouvrez-le dans son lecteur dédié ou choisissez une copie PDF classique.');
    const signed = () => { throw new ConversionError('Ce PDF contient une signature numérique. Utilisez un original non signé pour conserver sa validité.'); };
    if (doc.catalog.has(key('Perms'))) signed();
    for (const [index,page] of doc.getPages().entries()) {
        for (const ref of page.node.Annots()?.asArray() || []) {
            const dict = doc.context.lookup(ref);
            if (!(dict instanceof PDFDict) || dict.get(key('Subtype')) !== key('Widget')) continue;
            if (dict.get(key('FT')) === key('Sig') && dict.has(key('V'))) signed();
            owners.set(dict,index);
        }
    }
    const names = new Set();
    if (root) for (const field of doc.getForm().getFields()) {
        const name = field.getName();
        const widgets = field.acroField.getWidgets();
        if (field instanceof PDFSignature && field.acroField.getValue()) signed();
        const metadata = {native:true, name, label:field.acroField.dict.lookup(key('TU'))?.decodeText?.() || name,
            required:field.isRequired(), key:'field-'+initial.size};
        let value, options;
        const skip = field.isReadOnly() || field instanceof PDFSignature;
        if (skip || (field instanceof PDFTextField && (field.isPassword() || field.isRichFormatted()))) {
            for (const widget of widgets) owners.delete(widget.dict);
            continue;
        }
        if (field instanceof PDFTextField) {
            metadata.type = 'text';
            metadata.multiline = field.isMultiline();
            const max = field.getMaxLength();
            metadata.max = Number.isSafeInteger(max) && max>0 ? Math.min(max,3000) : 0;
            metadata.cells = field.isCombed() && max<=128 ? metadata.max : 0;
            if (metadata.cells) {
                const match=field.acroField.getDefaultAppearance()?.match(/([\d.]+)\s+Tf\b/);
                metadata.cellSize=Number(match?.[1]) || 12;
            }
            metadata.align = ['left','center','right'][field.getAlignment()] || 'left';
            value = field.getText() || '';
        } else if (field instanceof PDFCheckBox) {
            metadata.type = 'tick';
            value = field.isChecked();
        } else if (field instanceof PDFRadioGroup) {
            metadata.type = 'radio';
            options = field.getOptions();
            value = field.getSelected() ?? '';
        } else if ((field instanceof PDFDropdown || field instanceof PDFOptionList) && !field.isMultiselect()) {
            metadata.type = 'choice';
            metadata.options = field.acroField.getOptions().map(opt=>({
                value:opt.value.decodeText(), label:(opt.display || opt.value).decodeText(),
            }));
            value = field.getSelected()[0] || '';
            if (value && !metadata.options.some(o=>o.value===value)) metadata.options.push({value,label:value});
        } else continue;
        if (names.has(name)) throw new ConversionError('Ce PDF contient plusieurs champs distincts avec le même nom. Choisissez une copie imprimée en PDF.');
        names.add(name);
        initial.set(metadata.key, value);
        for (const [i, widget] of widgets.entries()) {
            const page = owners.get(widget.dict);
            if (page == null) continue;
            owners.delete(widget.dict);
            if (widget.getFlags() & (1 | 2 | 32)) continue;
            const {x,y,width,height} = widget.getRectangle();
            if (!width || !height || (options && options[i] == null)) continue;
            pages[page].push({...metadata, option:options?.[i], id:metadata.key+'-'+i, page, rect:[x,y,x+width,y+height]});
        }
    }
    return {pages, initial, unsupported:owners.size};
}

export function project(field, viewport) {
    const [x,y] = viewport.convertToViewportPoint(field.rect[0],field.rect[1]);
    const [r,b] = viewport.convertToViewportPoint(field.rect[2],field.rect[3]);
    const w = Math.abs(r-x), h = Math.abs(b-y);
    return {...field, x:Math.min(x,r), y:Math.min(y,b), w,h, size:Math.min(field.cellSize || 12,h*.74), angle:0};
}

// Calculate one layout in page units for both the live preview and the export.
export function layout(item, text) {
    const lines = text.split(/\r?\n/);
    const available = Math.max(1,item.w-2);
    let offset=0;
    const rows=lines.map(line=>{
        const parts=runs(line,item.styles?.slice(offset));
        offset+=line.length+1;
        return parts;
    });
    const width = Math.max(1,...rows.map(row=>row.reduce((sum,part)=>{
        textStyle.font=fontSpec(100,part.style);
        return sum+textStyle.measureText(part.text).width;
    },0)));
    const maxSize = Math.min(item.size, (item.h-.4)/(1.16*lines.length),
        item.cells ? item.w*(item.pitch ? item.pitch*1.5 : .86/item.cells) : available*100/width);
    const size = Math.max(Math.min(5,item.size),Math.floor(maxSize*10)/10);
    return {size, lines, rows, fits:maxSize>=Math.min(5,item.size)-.01};
}

function drawMark(page, item, view, picture) {
    const angle = item.angle*Math.PI/180;
    const px = item.x-Math.sin(angle)*item.h, py = item.y+Math.cos(angle)*item.h;
    const [x,y] = view.convertToPdfPoint ? view.convertToPdfPoint(px,py) : [px,view.height-py];
    const scale = view.scale || 1;
    page.drawImage(picture,{x,y,width:item.w/scale,height:item.h/scale,
        rotate:degrees((view.rotation || 0)-item.angle)});
}

// A single 24 × 24 drawing for the editor and the exported PDF. Leave room
// for the printed border and the round ends of the three-unit stroke.
export function markPath(item) {
    if (item.type==='tick') return item.guide ? 'M6 12L10 17L18 7' : 'M3 12L10 19L22 4';
    return item.guide ? 'M6 6L18 18M6 18L18 6' : 'M5 5L19 19M5 19L19 5';
}

function inkImage(item) {
    if (item.type === 'sign' || item.type === 'photo') return item.value;
    const canvas = document.createElement('canvas');
    const factor = Math.min(item.type==='text'?5:10,4000/Math.max(item.w,item.h),Math.sqrt(4e6/(item.w*item.h)));
    canvas.width = Math.max(1,Math.ceil(item.w*factor));
    canvas.height = Math.max(1,Math.ceil(item.h*factor));
    const ctx = canvas.getContext('2d');
    ctx.scale(canvas.width/item.w,canvas.height/item.h);
    paintInk(ctx,item);
    return canvas;
}

function paintInk(ctx,item) {
    ctx.strokeStyle = ctx.fillStyle = item.color;
    const {w,h} = item;
    if (item.optionGroup) {
        ctx.fillRect(0,h*.91,w,h*.09);
        return;
    }
    if (item.type === 'text') {
        const {size,rows} = layout(item,item.value);
        ctx.textBaseline = 'middle';
        if (item.cells) {
            ctx.textAlign = 'center';
            [...item.value].forEach((ch,i)=>{
                ctx.font=fontSpec(size,item.styles?.[i]);
                ctx.fillText(ch,(item.centers?.[i] ?? (i+.5)/item.cells)*w,h/2);
            });
        } else {
            rows.forEach((row,i)=>{
                let x=1;
                for (const part of row) {
                    ctx.font=fontSpec(size,part.style);
                    ctx.fillText(part.text,x,h-(rows.length-i-.5)*size*1.16);
                    x+=ctx.measureText(part.text).width;
                }
            });
        }
    } else {
        const side = Math.min(w,h);
        ctx.translate((w-side)/2,(h-side)/2);
        ctx.scale(side/24,side/24);
        ctx.lineWidth = 3;
        ctx.lineCap = ctx.lineJoin = 'round';
        ctx.stroke(new Path2D(markPath(item)));
    }
}

// Draw a small working preview without exporting a fresh PDF on every keypress.
export function paintThumbnail(target,original,view,entries) {
    const ctx=target.getContext('2d');
    ctx.drawImage(original,0,0);
    if (!view) return;
    for (const item of entries) {
        ctx.save();
        ctx.scale(target.width/view.width,target.height/view.height);
        ctx.translate(item.x,item.y);
        ctx.rotate(item.angle*Math.PI/180);
        const {w,h,type,value}=item;
        if (item.native && (!item.cells || item.prefilled)) {
            ctx.fillStyle='#fff';
            ctx.fillRect(0,0,w,h);
        }
        if (value) {
            ctx.beginPath();
            ctx.rect(0,0,w,h);
            ctx.clip();
            if (type==='sign' || type==='photo') ctx.drawImage(value,0,0,w,h);
            else if (type==='choice') {
                const text=item.options.find(o=>o.value===value)?.label || value;
                paintInk(ctx,{...item,type:'text',value:text});
            } else if (type==='radio') {
                ctx.fillStyle=item.color;
                ctx.beginPath();
                ctx.arc(w/2,h/2,Math.min(w,h)/3,0,Math.PI*2);
                ctx.fill();
            } else paintInk(ctx,item);
        }
        ctx.restore();
    }
}

const png = canvas => new Promise((resolve,reject)=>canvas.toBlob(blob=>blob ? resolve(blob.arrayBuffer()) : reject(new Error('PNG')), 'image/png'));

// Preserve the widget, value, border, rotation and clipping. A plain PDF field
// has just one default font. Its appearance can still show several fonts.
function mixedAppearance(field, widget, fonts, mask, cellSize) {
    const ops=defaultTextFieldAppearanceProvider(field,widget,fonts[0]);
    const start=ops.findIndex(op=>op.name===PDFOperatorNames.SetFontAndSize);
    const end=ops.findIndex(op=>op.name===PDFOperatorNames.EndText);
    const rotation=reduceRotation(widget.getAppearanceCharacteristics()?.getRotation());
    const rect=adjustDimsForRotation(widget.getRectangle(),rotation);
    const cells=field.isCombed() && field.getMaxLength();
    const inset=(widget.getBorderStyle()?.getWidth() || 0)+(cells ? 0 : 1);
    const w=rect.width-2*inset, h=rect.height-2*inset;
    if (start<0 || end<=start || w<=0 || h<=0) throw new ConversionError('Impossible de mettre en forme le champ « '+field.getName()+' ».');
    let offset=0;
    const rows=field.getText().split('\n').map(line=>{
        const parts=cells ? Array.from(line,(text,i)=>({text,style:Number(mask[i])})) : runs(line,mask.slice(offset));
        offset+=line.length+1;
        const widths=parts.map(p=>fonts[p.style].widthOfTextAtSize(p.text,1));
        return {parts,widths,width:widths.reduce((sum,n)=>sum+n,0)};
    });
    const width=cells ? Math.max(...rows[0].widths)*cells : Math.max(...rows.map(r=>r.width));
    const size=Math.min(cellSize || 12,h/(1.16*rows.length),w/Math.max(.01,width));
    const text=[];
    rows.forEach(({parts,widths,width},i)=>{
        let x=inset+(w-width*size)*field.getAlignment()/2;
        const y=rect.height/2+((rows.length-1)/2-i)*size*1.16-.35*size;
        parts.forEach((p,j)=>{
            const font=fonts[p.style];
            if (cells) x=inset+(j+.5)*w/cells-widths[j]*size/2;
            text.push(setFontAndSize(font.name,size),setTextMatrix(1,0,0,1,x,y),showText(font.encodeText(p.text)));
            x+=widths[j]*size;
        });
    });
    ops.splice(start,end-start,...text);
    return ops;
}

async function applyFields(doc, {values:changes,colors,formats}, native) {
    if (!changes.size) return;
    const fields = new Map(doc.getForm().getFields().map(field=>[field.getName(), field]));
    const font = await doc.embedFont(StandardFonts.Helvetica);
    const fonts=[font];
    const variants=[StandardFonts.Helvetica,StandardFonts.HelveticaBold,StandardFonts.HelveticaOblique,StandardFonts.HelveticaBoldOblique];
    for (const [id,value] of changes) {
        const meta = native.get(id);
        const field = fields.get(meta.name);
        if (!field) throw new ConversionError('Champ introuvable. Vérifiez le formulaire original.');
        if (meta.type === 'text') {
            const {free,styles=''}=formats.get(id) || {};
            if (free) {
                if (field.isCombed()) field.disableCombing();
                if (field.getMaxLength()) field.removeMaxLength();
                // In continuous mode the fine printed date separators would cross the text.
                if (meta.cells) for (const widget of field.acroField.getWidgets()) {
                    widget.getOrCreateAppearanceCharacteristics().setBackgroundColor([1,1,1]);
                }
            }
            try { font.encodeText(value.replace(/[\r\n]/g,'')); }
            catch { throw new ConversionError('Le champ « '+meta.label+' » contient des caractères incompatibles avec la police PDF. Vérifiez votre saisie.'); }
            field.setText(value || undefined);
            // pdf-lib's automatic comb sizing can make digits touch the borders.
            // Cap these using the same dimensions and author size as the editor.
            const cellSize=field.isCombed() && meta.cells ? Math.min(meta.cellSize,
                ...field.acroField.getWidgets().map(widget=>{
                    const {width,height}=widget.getRectangle();
                    return Math.min(height*.74,width/meta.cells*.86);
                })) : 0;
            const color = colors.get(id) || '#000000';
            const components = [1,3,5].map(i=>(parseInt(color.slice(i,i+2),16)/255).toFixed(5));
            const appearance = '/Helv '+Math.max(0,Math.floor(cellSize*10)/10)+' Tf '+components.join(' ')+' rg';
            field.acroField.setDefaultAppearance(appearance);
            // A widget-specific appearance takes precedence over the shared field.
            for (const widget of field.acroField.getWidgets()) {
                if (widget.getDefaultAppearance()) widget.setDefaultAppearance(appearance);
            }
            if (!styles) field.updateAppearances(font);
            else {
                for (const code of new Set(styles)) {
                    if (!fonts[code]) fonts[code]=await doc.embedFont(variants[code]);
                }
                const mixed=new Set(styles).size>1;
                field.updateAppearances(mixed ? font : fonts[styles[0]],mixed ?
                    (field,widget)=>mixedAppearance(field,widget,fonts,styles,cellSize) : undefined);
                if (mixed) for (const widget of field.acroField.getWidgets()) {
                    const stream=doc.context.lookup(widget.getNormalAppearance());
                    const resources=stream.dict.lookup(key('Resources')).lookup(key('Font'));
                    for (const code of new Set(styles)) resources.set(key(fonts[code].name),fonts[code].ref);
                }
            }
        } else if (meta.type === 'choice') {
            if (value === '') field.clear();
            else {
                const option = field.acroField.getOptions().find(o=>o.value.decodeText() === value);
                if (!option) throw new ConversionError('Sélectionnez une option proposée par le formulaire.');
                field.acroField.setValues([option.value]);
            }
            field.updateAppearances(font);
        } else if (meta.type === 'tick') {
            if (value) field.check();
            else field.uncheck();
            if (field.needsAppearancesUpdate()) field.updateAppearances();
        } else if (meta.type === 'radio') {
            if (value === '') field.clear();
            else field.select(value);
            if (field.needsAppearancesUpdate()) field.updateAppearances();
        }
    }
}

// Save from a pristine source on each download. Never rasterize a supplied PDF.
export async function exportCopy(file, photo, views, native, state) {
    const doc = photo ? await PDFDocument.create() : await load(file);
    if (photo) {
        const {width,height} = views[0];
        const page = doc.addPage([width,height]);
        const image = await doc.embedJpg(await new Promise((resolve,reject)=>photo.toBlob(
            blob=>blob ? resolve(blob.arrayBuffer()) : reject(new Error('JPEG')), 'image/jpeg',.97)));
        page.drawImage(image,{x:0,y:0,width,height});
    }
    await applyFields(doc,state,native);
    const signatures = new Map();
    for (const item of state.marks) {
        if (!item.value) continue;
        let picture = signatures.get(item.value);
        if (!picture) {
            picture = await doc.embedPng(await png(inkImage(item)));
            if (item.type === 'sign' || item.type === 'photo') signatures.set(item.value,picture);
        }
        drawMark(doc.getPage(item.page),item,views[item.page],picture);
    }
    return doc.save({updateFieldAppearances:false});
}

// The example is made locally and never contains a visitor's personal details.
export async function example() {
    const doc = await PDFDocument.create();
    const font = await doc.embedFont(StandardFonts.Helvetica);
    const bold = await doc.embedFont(StandardFonts.HelveticaBold);
    const page = doc.addPage([595,842]);
    const dark = rgb(.075,.12,.24), purple = rgb(.31,.28,.88);
    const label = (text,x,y,size=12,strong=false,color=dark)=>page.drawText(text,{x,y,size,font:strong?bold:font,color});
    label('ATELIER  /  DÉCOUVERTE',44,782,12,true,purple);
    label('Fiche d’inscription',44,737,30,true);
    label('Exemple à compléter',44,708,13);
    const section = (name,y)=>{
        page.drawRectangle({x:44,y,width:507,height:33,color:rgb(.94,.94,1)});
        label(name,56,y+11,12,true,purple);
    };
    section('01     Vos coordonnées',645);
    for (const [i,name] of ['Nom et prénom','Adresse e-mail','Téléphone','Ville'].entries()) {
        const y = 606-i*46;
        label(name,47,y);
        page.drawLine({start:{x:161,y:y-2},end:{x:548,y:y-2},thickness:1,dashArray:[1.4,2.1],color:dark});
    }
    section('02     Vos disponibilités',390);
    for (const [i,name] of ['Le matin','L’après-midi'].entries()) {
        page.drawRectangle({x:48+220*i,y:340,width:12,height:12,borderColor:dark,borderWidth:1});
        label(name,69+i*220,341);
    }
    section('03     Date et signature',270);
    label('Fait le',48,212);
    page.drawLine({start:{x:102,y:210},end:{x:242,y:210},thickness:1,color:dark});
    label('Signature',310,212);
    label('Document de démonstration   /   Prokejem Outils',44,45,10);
    return new File([await doc.save()],'Exemple - Fiche d’inscription.pdf',{type:'application/pdf'});
}
