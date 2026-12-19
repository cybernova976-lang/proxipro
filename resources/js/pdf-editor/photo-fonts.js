// Font files stay in the tab. CSS receives generated identifiers only.
const faces=new Map();
const display={
    black:'Arial Black', narrow:'Arial Narrow', impact:'Impact', gothic:'Century Gothic',
    trebuchet:'Trebuchet MS', montserrat:'Montserrat', poppins:'Poppins', oswald:'Oswald',
    raleway:'Raleway', lato:'Lato', roboto:'Roboto', nunito:'Nunito',
};

export function photoFamily(id) {
    return faces.get(id)?.family;
}

export function photoCandidates() {
    return [...faces.keys()];
}

export function attachPhotoFonts({current,choose}) {
    const select=document.getElementById('family'), file=document.getElementById('font-file');
    const load=document.getElementById('font-import');
    const info=document.getElementById('font-status');
    const probe=document.createElement('canvas').getContext('2d');
    const add=(id,name,family,face)=>{
        const option=new Option(name,id);
        faces.set(id,{option,family,face});
        select.add(option);
    };
    for(const [id,name] of Object.entries(display)) {
        const measure=fallback=>{
            probe.font='64px "' + name + '", '+fallback;
            return probe.measureText('WimQeg8@012399').width;
        };
        if(measure('monospace')===measure('serif')) add(id,name,'"'+name+'", sans-serif');
    }
    let count=0, generation=0;
    load.onclick=()=>file.click();
    file.onchange=async()=>{
        const input=file.files[0],target=current(),version=generation;
        file.value='';
        if(!input || !target) return;
        if(!/\.(woff2?|otf|ttf)$/i.test(input.name) || !input.size || input.size>8*1024*1024) {
            info.textContent='Choisissez un fichier TTF, OTF, WOFF ou WOFF2 de 8 Mo maximum.';
            return;
        }
        if(count>=8) {
            info.textContent='Huit polices sont déjà chargées pour cette photo.';
            return;
        }
        load.disabled=true;
        const id='photoFont'+(count+1);
        try {
            const face=new FontFace(id,await input.arrayBuffer());
            await face.load();
            if(version!==generation || current()!==target) return;
            document.fonts.add(face);
            count++;
            add(id,input.name.replace(/\.[^.]+$/,''),id,face);
            select.value=id;
            choose();
            info.textContent='Police appliquée sur cet appareil. Le fichier reste local.';
        } catch {
            if(version===generation && current()===target) info.textContent='Impossible de lire cette police. Essayez un autre fichier.';
        } finally {
            load.disabled=false;
        }
    };
    return ()=>{
        generation++;
        count=0;
        for(const [key,{face,option}] of faces) if(face) {
            document.fonts.delete(face);
            option.remove();
            faces.delete(key);
        }
    };
}
