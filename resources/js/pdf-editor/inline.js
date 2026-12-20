import {cssFont} from './typography.js';

// A native control owns the caret, selection, clipboard, IME and keyboard.
// Once a correction fits, the canvas beneath it supplies the actual scanned
// glyphs. An overflowing draft stays scrollable inside the selected area.
export function attachInline(sidebar, onInput, apply) {
    const field = document.getElementById('inline-text');
    const sheet = document.getElementById('sheet');
    const grip = document.getElementById('grip');
    const help = document.getElementById('inline-help');
    const ctx = document.createElement('canvas').getContext('2d');
    let current;

    function align() {
        if (!current) return;
        const {edit, layout, frame, width} = current;
        const scale = sheet.getBoundingClientRect().width / width;
        const px = (edit.size > 0 && edit.size <= 144 ? edit.size : 12) * scale;
        ctx.font = cssFont(edit, px);
        const metrics = ctx.measureText('Mg');
        const height = layout?.lines.length > 1 ? px*1.18 : Math.min(frame.h*scale,px*1.18);
        const baseline = (metrics.fontBoundingBoxAscent - metrics.fontBoundingBoxDescent + height) / 2;
        const top = layout ? (layout.baseline - frame.y) * scale - baseline : (frame.h * scale - height) / 2;
        const left = layout ? (layout.start - frame.x) * scale : scale;
        Object.assign(field.style, {
            font:ctx.font, lineHeight:height + 'px', paddingLeft:Math.max(0, left)/(edit.widthFactor||1)+'px',
            letterSpacing:(edit.tracking||0)*px/100+'px',
            transformOrigin:'left top',transform:edit.widthFactor?'scaleX('+edit.widthFactor+')':'',
            width:edit.widthFactor?100/edit.widthFactor+'%':'',
            paddingTop:Math.max(0, top) + 'px', caretColor:edit.color,
        });
        field.style.setProperty('--ink-color', edit.color);
        field.style.setProperty('--paper-color', edit.paper);
        grip.classList.toggle('right', frame.x * scale < 25 && (width - frame.x - frame.w) * scale >= 25);
    }
    new ResizeObserver(align).observe(sheet);
    field.addEventListener('input', () => {
        sidebar.value = field.value;
        onInput();
    });
    field.addEventListener('keydown', e => {
        if (e.key !== 'Enter' || e.shiftKey || e.isComposing) return;
        e.preventDefault();
        e.stopPropagation();
        apply();
    });

    return {
        update(state) {
            current = state;
            field.hidden = grip.hidden = help.hidden = !state;
            if (!state) {
                field.value = '';
                return;
            }
            if (field.value !== sidebar.value) field.value = sidebar.value;
            // Leave the actual photo visible until the first keystroke when
            // its lettering has been measured, even during text selection.
            field.classList.toggle('reading', state.reading && !!field.value && !state.layout?.letters);
            field.classList.toggle('incomplete', state.incomplete);
            align();
        },
        focus() {
            if (field.hidden) return;
            field.focus({preventScroll:true});
            field.select();
        },
        selectReading() {
            if (document.activeElement === field || document.activeElement === sidebar) document.activeElement.select();
        },
    };
}
