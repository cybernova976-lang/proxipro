// Asking for an unsupported format may silently return PNG in some browsers.
export function encodeImage(canvas, format, quality = .95) {
    const mime = format === 'jpg' ? 'image/jpeg' : 'image/' + format;
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => {
            if (blob?.type === mime && blob.size) resolve(blob);
            else reject(new Error('Format d’image indisponible.'));
        }, mime, quality);
    });
}
