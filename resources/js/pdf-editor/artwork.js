export async function picture(file) {
    if (file.size > 10 * 1024 * 1024) throw new Error('Choisissez une image de moins de 10 Mo.');
    const header = new Uint8Array(await file.slice(0, 8).arrayBuffer());
    const jpeg = header[0] === 255 && header[1] === 216 && header[2] === 255;
    const png = header[0] === 137 && header[1] === 80 && header[2] === 78 && header[3] === 71;
    if (!jpeg && !png) throw new Error('Choisissez une image PNG ou JPEG.');
    const image = new Image();
    const url = URL.createObjectURL(file);
    try {
        image.src = url;
        await image.decode();
        const scale = Math.min(1, 2000 / Math.max(image.naturalWidth, image.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        return canvas;
    } catch {
        throw new Error('Image illisible. Essayez un autre fichier PNG ou JPEG.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

// Store a tightly cropped copy after each completed stroke. Subsequent
// drawing must not change earlier edits in the undo stack.
export function attachPen(canvas, ink, onChange) {
    const ctx = canvas.getContext('2d');
    ctx.lineWidth = 6;
    ctx.lineJoin = ctx.lineCap = 'round';
    let active = null, bounds;
    function trace(e) {
        const rect = canvas.getBoundingClientRect();
        const x = (e.clientX - rect.left) * canvas.width / rect.width;
        const y = (e.clientY - rect.top) * canvas.height / rect.height;
        bounds.left = Math.max(0, Math.min(bounds.left, Math.floor(x - 6)));
        bounds.top = Math.max(0, Math.min(bounds.top, Math.floor(y - 6)));
        bounds.right = Math.min(canvas.width, Math.max(bounds.right, Math.ceil(x + 6)));
        bounds.bottom = Math.min(canvas.height, Math.max(bounds.bottom, Math.ceil(y + 6)));
        ctx.lineTo(x, y);
        ctx.stroke();
        ctx.beginPath();
        ctx.moveTo(x, y);
    }
    function clear() {
        active = null;
        bounds = {left:canvas.width, top:canvas.height, right:0, bottom:0};
        ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
    clear();
    canvas.onpointerdown = e => {
        if (!e.isPrimary || e.button !== 0) return;
        active = e.pointerId;
        canvas.setPointerCapture(active);
        ctx.strokeStyle = ink.value;
        ctx.beginPath();
        trace(e);
    };
    canvas.onpointermove = e => {
        if (e.pointerId === active) trace(e);
    };
    canvas.onlostpointercapture = e => {
        if (e.pointerId !== active) return;
        active = null;
        const copy = document.createElement('canvas');
        copy.width = bounds.right - bounds.left;
        copy.height = bounds.bottom - bounds.top;
        copy.getContext('2d').drawImage(canvas, -bounds.left, -bounds.top);
        onChange(copy);
    };
    return clear;
}
