/*
 * Kit de partage : « Télécharger l'image » transforme le QR code affiché (SVG)
 * en image PNG, dans le navigateur. Si le navigateur ne sait pas le faire,
 * le fichier SVG est téléchargé tel quel.
 */
(function () {
    'use strict';

    var button = document.querySelector('[data-share-kit-download]');
    var svg = document.querySelector('[data-share-kit-qr] svg');
    if (!button || !svg) return;

    var SIZE = 1024;

    function save(url, name) {
        var link = document.createElement('a');
        link.href = url;
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
    }

    button.addEventListener('click', function () {
        var name = button.getAttribute('data-share-kit-download') || 'QR-code.png';
        var source = new XMLSerializer().serializeToString(svg);
        var svgUrl = URL.createObjectURL(new Blob([source], { type: 'image/svg+xml;charset=utf-8' }));
        var fallback = function () {
            save(svgUrl, name.replace(/\.png$/, '.svg'));
            setTimeout(function () { URL.revokeObjectURL(svgUrl); }, 2000);
        };

        var image = new Image();
        image.onload = function () {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = SIZE;
                canvas.height = SIZE;
                var context = canvas.getContext('2d');
                context.imageSmoothingEnabled = false;
                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, SIZE, SIZE);
                context.drawImage(image, 0, 0, SIZE, SIZE);
                canvas.toBlob(function (blob) {
                    if (!blob) { fallback(); return; }
                    var pngUrl = URL.createObjectURL(blob);
                    save(pngUrl, name);
                    setTimeout(function () { URL.revokeObjectURL(pngUrl); URL.revokeObjectURL(svgUrl); }, 2000);
                }, 'image/png');
            } catch (error) {
                fallback();
            }
        };
        image.onerror = fallback;
        image.src = svgUrl;
    });
})();
