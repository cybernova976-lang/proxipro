import {formDrafts} from '../pdf-form/drafts.js';

// Keep the original file and graphic assets separate from editable geometry.
// An incomplete correction may also retain the previous, valid version.
function encode(edits) {
    const marks=[];
    function append({page,graphic,last,...edit},type) {
        marks.push({type,page,edit,value:graphic || true});
        if (last && type==='edit') append(last,'fallback');
    }
    for (const edit of edits) append(edit,'edit');
    return {marks,values:[],colors:[],formats:[]};
}

export function restoreEdits({marks},views) {
    const edits=[];
    for (const {page,edit,type,value} of marks) {
        const view=views[page];
        const safe=box=>box && [box.x,box.y,box.w,box.h].every(Number.isFinite)
            && box.w>0 && box.h>0 && box.x>=-1 && box.y>=-1
            && box.x+box.w<=view.width+1 && box.y+box.h<=view.height+1;
        if (!view || !safe(edit) || (edit.source && !safe(edit.source)) ||
            (edit.text && !edit.unfinished && !safe(edit.layout?.frame)) ||
            !Array.isArray(edit.rules) || (value!==true && !(value instanceof HTMLCanvasElement))) {
            throw new Error('Invalid PDF correction');
        }
        const item={...edit,page,graphic:value===true ? null : value};
        if (type==='edit') edits.push(item);
        else if (type==='fallback' && edits.at(-1)?.unfinished && edits.at(-1).page===page) edits.at(-1).last=item;
        else throw new Error('Invalid PDF history');
    }
    return edits;
}

export function editorDrafts({documentInfo,resume,pause,notify,thumbnail}) {
    const ui=key=>document.getElementById(key==='work'?'editor':key==='scroll'?'scroll':'pf-'+key);
    let state,committed,previewEdits,pending=null,selected=null;
    const drafts=formDrafts(ui,{
        snapshot() {
            if (!state) return;
            const info=documentInfo();
            info.position.selected=selected;
            return {...info,state};
        },
        resume,pause,notify,
        thumbnail:()=>thumbnail(previewEdits),
    });
    return {
        start(edits,draft) {
            committed=previewEdits=edits;
            selected=draft?.row.selected ?? null;
            state=draft?.state || encode(edits);
            drafts.start(draft);
        },
        track(edits,selection) {
            if (!state) return;
            // Do not turn a mere OCR suggestion into a correction. Persist real
            // input even if the user has not left the field or clicked Apply.
            const next=selection?.touched ? selection.draft || selection.edit : null;
            // An unfinished correction is not painted onto the page yet.
            // Restore its input, even when the work panel was closed.
            const current=next || selection?.previous;
            selected=current?.unfinished ? (selection.previous ? edits.indexOf(selection.previous) : edits.length) : null;
            if (committed===edits && pending===next) return;
            committed=edits;
            pending=next;
            const list=!next ? edits : selection.previous
                ? edits.map(edit=>edit===selection.previous ? next : edit)
                : [...edits,next];
            previewEdits=list;
            state=encode(list);
            drafts.changed();
        },
        stop() {
            state=committed=pending=previewEdits=selected=null;
            drafts.stop();
        },
        moved:drafts.moved,
        active:drafts.active,
        saved:()=>drafts.saved(state),
        async flush() {
            await drafts.save();
            return drafts.saved(state);
        },
    };
}
