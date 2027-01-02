// Keep a small, corrected copy, never a full-resolution canvas per page.
export function thumbnail(canvas) {
    const ratio = Math.min(1, 420 / Math.max(canvas.width, canvas.height));
    const small = document.createElement('canvas');
    small.width = Math.round(canvas.width * ratio);
    small.height = Math.round(canvas.height * ratio);
    const ctx = small.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(canvas, 0, 0, small.width, small.height);
    return small.toDataURL('image/jpeg', .88);
}

// Drag any preview with a mouse. On touch screens only the grip captures
// movement, leaving the rest of the page available for normal scrolling.
export function sortable(strip, available, move) {
    let active;
    function point(x, y) {
        const tile = document.elementFromPoint(x, y)?.closest('.scan-tile');
        active.target?.classList.remove('scan-target');
        active.target = tile?.parentNode === strip && tile !== active.tile ? tile : null;
        active.target?.classList.add('scan-target');
        active.tile.style.translate = (x - active.x) + 'px ' + (y - active.y) + 'px';
    }
    strip.onpointerdown = event => {
        const tile = event.target.closest('.scan-tile');
        if (active || event.button !== 0 || !tile || !available()) return;
        if (!event.target.closest('.scan-grip') &&
            (event.pointerType !== 'mouse' || !event.target.closest('.scan-open-page'))) return;
        active = { tile, id:event.pointerId, x:event.clientX, y:event.clientY };
    };
    strip.onpointermove = event => {
        if (active?.id !== event.pointerId) return;
        if (!event.buttons) return finish(event);
        if (!active.moving) {
            if (Math.hypot(event.clientX - active.x, event.clientY - active.y) < 6) return;
            active.moving = true;
            strip.setPointerCapture(event.pointerId);
            active.tile.classList.add('scan-moving');
        }
        point(event.clientX, event.clientY);
    };
    function finish(event) {
        if (active?.id !== event.pointerId) return;
        if (active.moving && event.type === 'pointerup') point(event.clientX,event.clientY);
        const { tile, target, moving } = active;
        active = null;
        if (!moving) return;
        tile.classList.remove('scan-moving');
        tile.style.translate = '';
        target?.classList.remove('scan-target');
        if (target && event.type === 'pointerup') {
            const tiles = Array.from(strip.children);
            move(tiles.indexOf(tile), tiles.indexOf(target));
        }
    }
    strip.onlostpointercapture = event => { if (event.target === strip) finish(event); };
    window.addEventListener('pointerup', finish);
    window.addEventListener('pointercancel', finish);
    window.addEventListener('blur', () => {
        if (active) finish({pointerId:active.id});
    });
}
